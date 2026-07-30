<?php
include "includes/header.php";
requireAdmin(); // Admin only

$pdo = getDB();
$success = '';
$error = '';

// Handle actions (Add, Delete, Edit Status)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'add') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $status = $_POST['status'] ?? 'available';

        if (!empty($name) && !empty($phone)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO drivers (name, phone, status) VALUES (?, ?, ?)");
                $stmt->execute([$name, $phone, $status]);
                
                logActivity($currentUser['id'], 'Add Driver', "Added driver: $name ($phone)");
                $success = "Driver successfully registered!";
            } catch (PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required fields.";
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'update_status') {
        $id = (int)$_POST['id'];
        $new_status = $_POST['status'];

        try {
            $stmt = $pdo->prepare("UPDATE drivers SET status = ? WHERE id = ?");
            $stmt->execute([$new_status, $id]);

            // Fetch name for logging
            $stmtName = $pdo->prepare("SELECT name FROM drivers WHERE id = ?");
            $stmtName->execute([$id]);
            $drv_name = $stmtName->fetchColumn();

            logActivity($currentUser['id'], 'Update Driver Status', "Updated driver status for $drv_name to $new_status");
            $success = "Driver status updated successfully.";
        } catch (PDOException $e) {
            $error = "Failed to update driver status: " . $e->getMessage();
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = (int)$_POST['id'];

        try {
            // Fetch name for logging
            $stmtName = $pdo->prepare("SELECT name FROM drivers WHERE id = ?");
            $stmtName->execute([$id]);
            $drv_name = $stmtName->fetchColumn();

            $stmt = $pdo->prepare("DELETE FROM drivers WHERE id = ?");
            $stmt->execute([$id]);

            logActivity($currentUser['id'], 'Delete Driver', "Deleted driver: $drv_name");
            $success = "Driver deleted successfully.";
        } catch (PDOException $e) {
            $error = "Failed to delete driver: " . $e->getMessage();
        }
    }
}

// Fetch all drivers
$drivers = $pdo->query("SELECT * FROM drivers ORDER BY id DESC")->fetchAll();
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Driver Management</h1>
        <button class="btn btn-primary btn-sm font-weight-bold shadow-sm" data-toggle="modal" data-target="#addDriverModal">
            <i class="fas fa-plus fa-sm text-white-50 mr-2"></i> Add New Driver
        </button>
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
            <h6 class="m-0 font-weight-bold text-primary">All Registered Drivers</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped" id="dataTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Driver Name</th>
                            <th>Phone Number</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($drivers)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-4">No drivers found.</td>
                            </tr>
                        <?php else: $no = 1; ?>
                            <?php foreach ($drivers as $d): ?>
                                <tr>
                                    <td><?php echo $no++; ?></td>
                                    <td class="font-weight-bold text-dark"><?php echo htmlspecialchars($d['name']); ?></td>
                                    <td><?php echo htmlspecialchars($d['phone']); ?></td>
                                    <td>
                                        <?php if ($d['status'] === 'available'): ?>
                                            <span class="badge badge-success">Available</span>
                                        <?php elseif ($d['status'] === 'active'): ?>
                                            <span class="badge badge-primary">Active (On Duty)</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">Inactive / Suspended</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <!-- Update Status Form inline -->
                                        <form method="POST" action="drivers.php" class="d-inline-block">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="id" value="<?php echo $d['id']; ?>">
                                            <select name="status" class="form-control form-control-sm d-inline-block w-auto" onchange="this.form.submit()">
                                                <option value="available" <?php echo $d['status'] === 'available' ? 'selected' : ''; ?>>Available</option>
                                                <option value="active" <?php echo $d['status'] === 'active' ? 'selected' : ''; ?>>Active (On Duty)</option>
                                                <option value="inactive" <?php echo $d['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                            </select>
                                        </form>

                                        <!-- Delete Form -->
                                        <form method="POST" action="drivers.php" class="d-inline-block" onsubmit="return confirm('Are you sure you want to delete this driver?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $d['id']; ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">
                                                <i class="fas fa-trash"></i>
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

</div>
<!-- /.container-fluid -->

<!-- Add Driver Modal -->
<div class="modal fade" id="addDriverModal" tabindex="-1" role="dialog" aria-labelledby="addDriverModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold" id="addDriverModalLabel">Register Driver</h5>
                <button class="close" type="button" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span>
                </button>
            </div>
            <form method="POST" action="drivers.php">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <div class="form-group">
                        <label for="name" class="font-weight-bold">Driver Full Name</label>
                        <input type="text" class="form-control" id="name" name="name" placeholder="e.g. Budi Santoso" required>
                    </div>
                    <div class="form-group">
                        <label for="phone" class="font-weight-bold">Phone Number</label>
                        <input type="text" class="form-control" id="phone" name="phone" placeholder="e.g. 081234567890" required>
                    </div>
                    <div class="form-group">
                        <label for="status" class="font-weight-bold">Initial Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="available">Available</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" type="submit">Register Driver</button>
                </div>
            </form>
        </div>
    </div>
</div>

</div>
<!-- End of Main Content -->

<?php include "includes/footer.php"; ?>
