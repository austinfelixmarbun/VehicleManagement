<?php
include "includes/header.php";

$pdo = getDB();
$success = '';
$error = '';

// Handle actions (Only Admin can add/delete bookings)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $currentUser['role'] === 'admin') {
    if (isset($_POST['action']) && $_POST['action'] === 'add') {
        $vehicle_id = (int)($_POST['vehicle_id'] ?? 0);
        $driver_id = (int)($_POST['driver_id'] ?? 0);
        $approver_1_id = (int)($_POST['approver_1_id'] ?? 0);
        $approver_2_id = (int)($_POST['approver_2_id'] ?? 0);
        $start_date = $_POST['start_date'] ?? '';
        $end_date = $_POST['end_date'] ?? '';
        $purpose = trim($_POST['purpose'] ?? '');

        if ($vehicle_id > 0 && $driver_id > 0 && $approver_1_id > 0 && $approver_2_id > 0 && !empty($start_date) && !empty($end_date) && !empty($purpose)) {
            if ($start_date > $end_date) {
                $error = "Start date cannot be after end date.";
            } else {
                try {
                    // Check if vehicle is already booked for these dates (overlapping)
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings 
                                           WHERE vehicle_id = ? AND status != 'rejected' 
                                           AND ((start_date <= ? AND end_date >= ?) OR (start_date <= ? AND end_date >= ?))");
                    $stmt->execute([$vehicle_id, $end_date, $start_date, $start_date, $end_date]);
                    
                    if ($stmt->fetchColumn() > 0) {
                        $error = "Selected vehicle is already booked during these dates.";
                    } else {
                        // Insert booking
                        $stmt = $pdo->prepare("INSERT INTO bookings (vehicle_id, driver_id, admin_id, approver_1_id, approver_2_id, start_date, end_date, purpose, status_1, status_2, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', 'pending')");
                        $stmt->execute([$vehicle_id, $driver_id, $currentUser['id'], $approver_1_id, $approver_2_id, $start_date, $end_date, $purpose]);

                        // Fetch vehicle and driver names for logging
                        $vName = $pdo->query("SELECT name, plate_number FROM vehicles WHERE id = $vehicle_id")->fetch();
                        $dName = $pdo->query("SELECT name FROM drivers WHERE id = $driver_id")->fetchColumn();
                        
                        logActivity($currentUser['id'], 'Create Booking', "Created booking for {$vName['name']} ({$vName['plate_number']}) driven by $dName from $start_date to $end_date.");
                        $success = "Booking submitted successfully! Awaiting multi-level approvals.";
                    }
                } catch (PDOException $e) {
                    $error = "Database error: " . $e->getMessage();
                }
            }
        } else {
            $error = "Please fill in all required fields.";
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = (int)$_POST['id'];

        try {
            // Log action
            logActivity($currentUser['id'], 'Delete Booking', "Deleted booking ID: $id");
            
            $stmt = $pdo->prepare("DELETE FROM bookings WHERE id = ?");
            $stmt->execute([$id]);

            $success = "Booking deleted successfully.";
        } catch (PDOException $e) {
            $error = "Failed to delete booking: " . $e->getMessage();
        }
    }
}

// Fetch bookings
$bookings = $pdo->query("SELECT b.*, v.name as vehicle_name, v.plate_number, d.name as driver_name, 
                                u_admin.name as admin_name, u_app1.name as app1_name, u_app2.name as app2_name
                        FROM bookings b
                        JOIN vehicles v ON b.vehicle_id = v.id
                        JOIN drivers d ON b.driver_id = d.id
                        JOIN users u_admin ON b.admin_id = u_admin.id
                        JOIN users u_app1 ON b.approver_1_id = u_app1.id
                        JOIN users u_app2 ON b.approver_2_id = u_app2.id
                        ORDER BY b.id DESC")->fetchAll();

// Fetch available vehicles (status = 'available')
$vehicles = $pdo->query("SELECT * FROM vehicles WHERE status = 'available'")->fetchAll();

// Fetch available drivers (status = 'available')
$drivers = $pdo->query("SELECT * FROM drivers WHERE status = 'available'")->fetchAll();

// Fetch Level 1 Approvers (Supervisor)
$approvers1 = $pdo->query("SELECT * FROM users WHERE role = 'approver' AND approval_level = 1")->fetchAll();

// Fetch Level 2 Approvers (Manager)
$approvers2 = $pdo->query("SELECT * FROM users WHERE role = 'approver' AND approval_level = 2")->fetchAll();
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Vehicle Bookings</h1>
        <?php if ($currentUser['role'] === 'admin'): ?>
            <button class="btn btn-primary btn-sm font-weight-bold shadow-sm" data-toggle="modal" data-target="#addBookingModal">
                <i class="fas fa-plus fa-sm text-white-50 mr-2"></i> Book a Vehicle
            </button>
        <?php endif; ?>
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

    <!-- Data Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Booking History & Approvals</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped" id="dataTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Vehicle</th>
                            <th>Driver</th>
                            <th>Dates</th>
                            <th>Purpose</th>
                            <th>Supervisor (Lvl 1)</th>
                            <th>Manager (Lvl 2)</th>
                            <th>Overall Status</th>
                            <?php if ($currentUser['role'] === 'admin'): ?>
                                <th>Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($bookings)): ?>
                            <tr>
                                <td colspan="<?php echo $currentUser['role'] === 'admin' ? '9' : '8'; ?>" class="text-center py-4">No bookings found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($bookings as $b): ?>
                                <tr>
                                    <td><?php echo $b['id']; ?></td>
                                    <td class="font-weight-bold text-dark">
                                        <?php echo htmlspecialchars($b['vehicle_name']); ?>
                                        <br><span class="badge badge-dark"><?php echo htmlspecialchars($b['plate_number']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($b['driver_name']); ?></td>
                                    <td class="small">
                                        <strong>Start:</strong> <?php echo date('d M Y', strtotime($b['start_date'])); ?>
                                        <br><strong>End:</strong> <?php echo date('d M Y', strtotime($b['end_date'])); ?>
                                    </td>
                                    <td class="small"><?php echo htmlspecialchars($b['purpose']); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($b['app1_name']); ?>
                                        <br>
                                        <?php if ($b['status_1'] === 'approved'): ?>
                                            <span class="badge badge-success"><i class="fas fa-check"></i> Approved</span>
                                        <?php elseif ($b['status_1'] === 'rejected'): ?>
                                            <span class="badge badge-danger"><i class="fas fa-times"></i> Rejected</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning"><i class="fas fa-clock"></i> Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($b['app2_name']); ?>
                                        <br>
                                        <?php if ($b['status_2'] === 'approved'): ?>
                                            <span class="badge badge-success"><i class="fas fa-check"></i> Approved</span>
                                        <?php elseif ($b['status_2'] === 'rejected'): ?>
                                            <span class="badge badge-danger"><i class="fas fa-times"></i> Rejected</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning"><i class="fas fa-clock"></i> Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($b['status'] === 'approved'): ?>
                                            <span class="badge badge-success px-3 py-2 font-weight-bold" style="font-size: 0.85rem;">Fully Approved</span>
                                        <?php elseif ($b['status'] === 'rejected'): ?>
                                            <span class="badge badge-danger px-3 py-2 font-weight-bold" style="font-size: 0.85rem;">Rejected</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning px-3 py-2 font-weight-bold text-dark" style="font-size: 0.85rem;">
                                                <?php 
                                                    if ($b['status_1'] === 'approved') {
                                                        echo 'Awaiting Manager';
                                                    } else {
                                                        echo 'Awaiting Supervisor';
                                                    }
                                                ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($currentUser['role'] === 'admin'): ?>
                                        <td>
                                            <!-- Delete Form -->
                                            <form method="POST" action="bookings.php" onsubmit="return confirm('Are you sure you want to delete this booking record?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo $b['id']; ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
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

<!-- Add Booking Modal (Admins Only) -->
<?php if ($currentUser['role'] === 'admin'): ?>
<div class="modal fade" id="addBookingModal" tabindex="-1" role="dialog" aria-labelledby="addBookingModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold" id="addBookingModalLabel">Book a Vehicle</h5>
                <button class="close" type="button" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span>
                </button>
            </div>
            <form method="POST" action="bookings.php">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="form-group">
                        <label for="vehicle_id" class="font-weight-bold">Select Vehicle (Available)</label>
                        <select id="vehicle_id" name="vehicle_id" class="form-control" required>
                            <option value="" disabled selected>Choose Vehicle...</option>
                            <?php foreach ($vehicles as $v): ?>
                                <option value="<?php echo $v['id']; ?>"><?php echo htmlspecialchars($v['name']); ?> [<?php echo htmlspecialchars($v['plate_number']); ?>] - (<?php echo $v['ownership'] == 'owned' ? 'Owned' : 'Rented'; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="driver_id" class="font-weight-bold">Select Driver (Available)</label>
                        <select id="driver_id" name="driver_id" class="form-control" required>
                            <option value="" disabled selected>Choose Driver...</option>
                            <?php foreach ($drivers as $d): ?>
                                <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?> [<?php echo htmlspecialchars($d['phone']); ?>]</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="start_date" class="font-weight-bold">Start Date</label>
                            <input type="date" class="form-control" id="start_date" name="start_date" min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="end_date" class="font-weight-bold">End Date</label>
                            <input type="date" class="form-control" id="end_date" name="end_date" min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="purpose" class="font-weight-bold">Purpose of Use</label>
                        <textarea class="form-control" id="purpose" name="purpose" rows="3" placeholder="Describe the operational purpose (e.g. transport nickel ore to port)" required></textarea>
                    </div>

                    <h6 class="font-weight-bold text-primary mt-4 border-bottom pb-2">Hierarchical Approvers (Min. 2 Levels)</h6>

                    <div class="form-group">
                        <label for="approver_1_id" class="font-weight-bold text-dark">Level 1 Approver (Supervisor)</label>
                        <select id="approver_1_id" name="approver_1_id" class="form-control" required>
                            <option value="" disabled selected>Choose Supervisor...</option>
                            <?php foreach ($approvers1 as $a): ?>
                                <option value="<?php echo $a['id']; ?>"><?php echo htmlspecialchars($a['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="approver_2_id" class="font-weight-bold text-dark">Level 2 Approver (Manager)</label>
                        <select id="approver_2_id" name="approver_2_id" class="form-control" required>
                            <option value="" disabled selected>Choose Manager...</option>
                            <?php foreach ($approvers2 as $a): ?>
                                <option value="<?php echo $a['id']; ?>"><?php echo htmlspecialchars($a['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" type="submit">Submit Booking</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

</div>
<!-- End of Main Content -->

<?php include "includes/footer.php"; ?>
