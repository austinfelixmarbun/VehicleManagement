<?php
include "includes/header.php";
requireApprover(); // Approver only

$pdo = getDB();
$success = '';
$error = '';

$userId = $currentUser['id'];
$userLvl = (int)$currentUser['approval_level'];

// Handle Approve / Reject actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action = $_POST['status_action'] ?? ''; // 'approve' or 'reject'

    if ($booking_id > 0 && ($action === 'approve' || $action === 'reject')) {
        try {
            // Verify booking exists and is assigned to this approver
            $stmt = $pdo->prepare("SELECT * FROM bookings WHERE id = ?");
            $stmt->execute([$booking_id]);
            $booking = $stmt->fetch();

            if ($booking) {
                $status = ($action === 'approve') ? 'approved' : 'rejected';
                $now = date('Y-m-d H:i:s');

                if ($userLvl === 1 && $booking['approver_1_id'] == $userId && $booking['status_1'] === 'pending') {
                    // Update Level 1 status
                    if ($status === 'rejected') {
                        $stmtUpdate = $pdo->prepare("UPDATE bookings SET status_1 = 'rejected', status = 'rejected', approved_date_1 = ? WHERE id = ?");
                        $stmtUpdate->execute([$now, $booking_id]);
                        logActivity($userId, 'Reject Booking', "Supervisor rejected booking ID $booking_id");
                        $success = "Booking rejected successfully.";
                    } else {
                        $stmtUpdate = $pdo->prepare("UPDATE bookings SET status_1 = 'approved', approved_date_1 = ? WHERE id = ?");
                        $stmtUpdate->execute([$now, $booking_id]);
                        logActivity($userId, 'Approve Booking', "Supervisor approved booking ID $booking_id. Pending manager approval.");
                        $success = "Booking approved! Now awaiting Level 2 Manager approval.";
                    }
                } 
                elseif ($userLvl === 2 && $booking['approver_2_id'] == $userId && $booking['status_1'] === 'approved' && $booking['status_2'] === 'pending') {
                    // Update Level 2 status
                    if ($status === 'rejected') {
                        $stmtUpdate = $pdo->prepare("UPDATE bookings SET status_2 = 'rejected', status = 'rejected', approved_date_2 = ? WHERE id = ?");
                        $stmtUpdate->execute([$now, $booking_id]);
                        logActivity($userId, 'Reject Booking', "Manager rejected booking ID $booking_id");
                        $success = "Booking rejected successfully.";
                    } else {
                        // Level 2 approved -> Booking is fully approved!
                        $stmtUpdate = $pdo->prepare("UPDATE bookings SET status_2 = 'approved', status = 'approved', approved_date_2 = ? WHERE id = ?");
                        $stmtUpdate->execute([$now, $booking_id]);
                        
                        // Update vehicle status to 'in_use' and driver to 'active'
                        $pdo->exec("UPDATE vehicles SET status = 'in_use' WHERE id = " . $booking['vehicle_id']);
                        $pdo->exec("UPDATE drivers SET status = 'active' WHERE id = " . $booking['driver_id']);

                        logActivity($userId, 'Approve Booking', "Manager approved booking ID $booking_id. Booking is now fully approved.");
                        $success = "Booking fully approved! Fleet status updated.";
                    }
                } else {
                    $error = "Unauthorized action or invalid booking status.";
                }
            } else {
                $error = "Booking record not found.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    } else {
        $error = "Invalid parameters.";
    }
}

// Fetch pending approvals for current user based on level
if ($userLvl === 1) {
    // Level 1: Bookings assigned to user where status_1 is pending
    $query = "SELECT b.*, v.name as vehicle_name, v.plate_number, d.name as driver_name, u_admin.name as admin_name
              FROM bookings b
              JOIN vehicles v ON b.vehicle_id = v.id
              JOIN drivers d ON b.driver_id = d.id
              JOIN users u_admin ON b.admin_id = u_admin.id
              WHERE b.approver_1_id = ? AND b.status_1 = 'pending'
              ORDER BY b.id ASC";
} else {
    // Level 2: Bookings assigned to user where level 1 has approved, and level 2 is pending
    $query = "SELECT b.*, v.name as vehicle_name, v.plate_number, d.name as driver_name, u_admin.name as admin_name
              FROM bookings b
              JOIN vehicles v ON b.vehicle_id = v.id
              JOIN drivers d ON b.driver_id = d.id
              JOIN users u_admin ON b.admin_id = u_admin.id
              WHERE b.approver_2_id = ? AND b.status_1 = 'approved' AND b.status_2 = 'pending'
              ORDER BY b.id ASC";
}
$stmt = $pdo->prepare($query);
$stmt->execute([$userId]);
$pending_bookings = $stmt->fetchAll();

// Fetch historic approvals completed by current user (for logging and tracking)
$queryHistory = "SELECT b.*, v.name as vehicle_name, v.plate_number, d.name as driver_name, u_admin.name as admin_name
                 FROM bookings b
                 JOIN vehicles v ON b.vehicle_id = v.id
                 JOIN drivers d ON b.driver_id = d.id
                 JOIN users u_admin ON b.admin_id = u_admin.id
                 WHERE (b.approver_1_id = ? AND b.status_1 != 'pending') 
                    OR (b.approver_2_id = ? AND b.status_2 != 'pending')
                 ORDER BY b.id DESC LIMIT 10";
$stmtHistory = $pdo->prepare($queryHistory);
$stmtHistory->execute([$userId, $userId]);
$history_bookings = $stmtHistory->fetchAll();
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Booking Approvals Panel</h1>
    </div>

    <!-- Alert Messages -->
    <?php if (!empty($success)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle mr-2"></i> <?php echo htmlspecialchars($success); ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle mr-2"></i> <?php echo htmlspecialchars($error); ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    <?php endif; ?>

    <!-- Pending Approvals Section -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 bg-light">
            <h6 class="m-0 font-weight-bold text-warning"><i class="fas fa-clipboard-list mr-2"></i> Awaiting Your Action</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Requested By</th>
                            <th>Vehicle</th>
                            <th>Driver</th>
                            <th>Dates</th>
                            <th>Purpose</th>
                            <th>Current Level Status</th>
                            <th>Decision Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pending_bookings)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-secondary">
                                    <i class="fas fa-laugh-beam fa-2x mb-2 text-gray-300 d-block"></i>
                                    No pending approvals found. You are all caught up!
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($pending_bookings as $b): ?>
                                <tr>
                                    <td><?php echo $b['id']; ?></td>
                                    <td><span class="badge badge-info"><?php echo htmlspecialchars($b['admin_name']); ?></span></td>
                                    <td class="font-weight-bold text-dark">
                                        <?php echo htmlspecialchars($b['vehicle_name']); ?>
                                        <br><span class="badge badge-dark"><?php echo htmlspecialchars($b['plate_number']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($b['driver_name']); ?></td>
                                    <td class="small">
                                        <strong>Start:</strong> <?php echo date('d M Y', strtotime($b['start_date'])); ?><br>
                                        <strong>End:</strong> <?php echo date('d M Y', strtotime($b['end_date'])); ?>
                                    </td>
                                    <td class="small"><?php echo htmlspecialchars($b['purpose']); ?></td>
                                    <td>
                                        <?php if ($userLvl === 1): ?>
                                            <span class="badge badge-warning text-dark">Awaiting Supervisor (Level 1)</span>
                                        <?php else: ?>
                                            <span class="badge badge-success mb-1">Approved by Supervisor (Level 1)</span><br>
                                            <span class="badge badge-warning text-dark">Awaiting Manager (Level 2)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <!-- Approve Action Form -->
                                        <form method="POST" action="approvals.php" class="d-inline-block">
                                            <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                            <input type="hidden" name="status_action" value="approve">
                                            <button type="submit" class="btn btn-success btn-sm font-weight-bold">
                                                <i class="fas fa-check mr-1"></i> Approve
                                            </button>
                                        </form>

                                        <!-- Reject Action Form -->
                                        <form method="POST" action="approvals.php" class="d-inline-block ml-1" onsubmit="return confirm('Are you sure you want to REJECT this booking?');">
                                            <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                                            <input type="hidden" name="status_action" value="reject">
                                            <button type="submit" class="btn btn-danger btn-sm font-weight-bold">
                                                <i class="fas fa-times mr-1"></i> Reject
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Approval History Section -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-history mr-2"></i> Your Decisions History (Recent 10)</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Admin</th>
                            <th>Vehicle</th>
                            <th>Driver</th>
                            <th>Dates</th>
                            <th>Supervisor Status (Lvl 1)</th>
                            <th>Manager Status (Lvl 2)</th>
                            <th>Final Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($history_bookings)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">No historic decision records found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($history_bookings as $hb): ?>
                                <tr>
                                    <td><?php echo $hb['id']; ?></td>
                                    <td><?php echo htmlspecialchars($hb['admin_name']); ?></td>
                                    <td class="font-weight-bold text-dark">
                                        <?php echo htmlspecialchars($hb['vehicle_name']); ?><br>
                                        <span class="badge badge-dark"><?php echo htmlspecialchars($hb['plate_number']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($hb['driver_name']); ?></td>
                                    <td class="small">
                                        <strong>Start:</strong> <?php echo date('d M Y', strtotime($hb['start_date'])); ?><br>
                                        <strong>End:</strong> <?php echo date('d M Y', strtotime($hb['end_date'])); ?>
                                    </td>
                                    <td>
                                        <?php if ($hb['status_1'] === 'approved'): ?>
                                            <span class="badge badge-success">Approved</span>
                                        <?php elseif ($hb['status_1'] === 'rejected'): ?>
                                            <span class="badge badge-danger">Rejected</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning text-dark">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($hb['status_2'] === 'approved'): ?>
                                            <span class="badge badge-success">Approved</span>
                                        <?php elseif ($hb['status_2'] === 'rejected'): ?>
                                            <span class="badge badge-danger">Rejected</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning text-dark">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center font-weight-bold">
                                        <?php if ($hb['status'] === 'approved'): ?>
                                            <span class="badge badge-success px-2 py-1">Approved</span>
                                        <?php elseif ($hb['status'] === 'rejected'): ?>
                                            <span class="badge badge-danger px-2 py-1">Rejected</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning text-dark px-2 py-1">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
<!-- /.container-fluid -->

</div>
<!-- End of Main Content -->

<?php include "includes/footer.php"; ?>
