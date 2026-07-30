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
        $plate = trim($_POST['plate_number'] ?? '');
        $type = $_POST['type'] ?? 'passenger';
        $ownership = $_POST['ownership'] ?? 'owned';
        $rental_company = trim($_POST['rental_company'] ?? '');
        $fuel_rate = (float)($_POST['fuel_consumption_rate'] ?? 0);
        $region_id = (int)($_POST['region_id'] ?? 0);
        $status = $_POST['status'] ?? 'available';

        if ($ownership === 'owned') {
            $rental_company = null;
        }

        if (!empty($name) && !empty($plate) && $fuel_rate > 0 && $region_id > 0) {
            try {
                // Check duplicate plate
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE plate_number = ?");
                $stmt->execute([$plate]);
                if ($stmt->fetchColumn() > 0) {
                    $error = "Plate number '$plate' already exists.";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO vehicles (name, plate_number, type, ownership, rental_company, fuel_consumption_rate, status, region_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$name, $plate, $type, $ownership, $rental_company, $fuel_rate, $status, $region_id]);
                    
                    logActivity($currentUser['id'], 'Add Vehicle', "Added vehicle: $name ($plate)");
                    $success = "Vehicle successfully added!";
                }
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
            $stmt = $pdo->prepare("UPDATE vehicles SET status = ? WHERE id = ?");
            $stmt->execute([$new_status, $id]);

            // Fetch name for logging
            $stmtName = $pdo->prepare("SELECT name, plate_number FROM vehicles WHERE id = ?");
            $stmtName->execute([$id]);
            $veh = $stmtName->fetch();

            logActivity($currentUser['id'], 'Update Vehicle Status', "Updated vehicle status for {$veh['name']} ({$veh['plate_number']}) to $new_status");
            $success = "Vehicle status updated successfully.";
        } catch (PDOException $e) {
            $error = "Failed to update status: " . $e->getMessage();
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = (int)$_POST['id'];

        try {
            // Fetch name for logging
            $stmtName = $pdo->prepare("SELECT name, plate_number FROM vehicles WHERE id = ?");
            $stmtName->execute([$id]);
            $veh = $stmtName->fetch();

            $stmt = $pdo->prepare("DELETE FROM vehicles WHERE id = ?");
            $stmt->execute([$id]);

            logActivity($currentUser['id'], 'Delete Vehicle', "Deleted vehicle: {$veh['name']} ({$veh['plate_number']})");
            $success = "Vehicle deleted successfully.";
        } catch (PDOException $e) {
            $error = "Failed to delete vehicle: " . $e->getMessage();
        }
    }
}

// Fetch all vehicles
$vehicles = $pdo->query("SELECT v.*, r.name as region_name 
                        FROM vehicles v 
                        JOIN regions r ON v.region_id = r.id 
                        ORDER BY v.id DESC")->fetchAll();

// Fetch regions for dropdown
$regions = $pdo->query("SELECT * FROM regions")->fetchAll();
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Fleet Vehicle Management</h1>
        <button class="btn btn-primary btn-sm font-weight-bold shadow-sm" data-toggle="modal" data-target="#addVehicleModal">
            <i class="fas fa-plus fa-sm text-white-50 mr-2"></i> Add New Vehicle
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
            <h6 class="m-0 font-weight-bold text-primary">All Vehicles</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped" id="dataTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Vehicle Name</th>
                            <th>Plate Number</th>
                            <th>Type</th>
                            <th>Ownership</th>
                            <th>Fuel Cons. (Km/L)</th>
                            <th>Current Region</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($vehicles)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-4">No vehicles found in fleet.</td>
                            </tr>
                        <?php else: $no = 1; ?>
                            <?php foreach ($vehicles as $v): ?>
                                <tr>
                                    <td><?php echo $no++; ?></td>
                                    <td class="font-weight-bold text-dark"><?php echo htmlspecialchars($v['name']); ?></td>
                                    <td><span class="badge badge-dark"><?php echo htmlspecialchars($v['plate_number']); ?></span></td>
                                    <td style="text-transform: capitalize;"><?php echo $v['type']; ?></td>
                                    <td>
                                        <?php if ($v['ownership'] === 'owned'): ?>
                                            <span class="badge badge-success">Company Owned</span>
                                        <?php else: ?>
                                            <span class="badge badge-info">Rented (<?php echo htmlspecialchars($v['rental_company']); ?>)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo number_format($v['fuel_consumption_rate'], 1); ?> Km/L</td>
                                    <td><?php echo htmlspecialchars($v['region_name']); ?></td>
                                    <td>
                                        <?php if ($v['status'] === 'available'): ?>
                                            <span class="badge badge-success">Available</span>
                                        <?php elseif ($v['status'] === 'in_use'): ?>
                                            <span class="badge badge-primary">In Use</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Maintenance</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <!-- Update Status Form inline -->
                                        <form method="POST" action="vehicles.php" class="d-inline-block">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="id" value="<?php echo $v['id']; ?>">
                                            <select name="status" class="form-control form-control-sm d-inline-block w-auto" onchange="this.form.submit()">
                                                <option value="available" <?php echo $v['status'] === 'available' ? 'selected' : ''; ?>>Available</option>
                                                <option value="in_use" <?php echo $v['status'] === 'in_use' ? 'selected' : ''; ?>>In Use</option>
                                                <option value="maintenance" <?php echo $v['status'] === 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                            </select>
                                        </form>

                                        <!-- Delete Form -->
                                        <form method="POST" action="vehicles.php" class="d-inline-block" onsubmit="return confirm('Are you sure you want to delete this vehicle?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $v['id']; ?>">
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

<!-- Add Vehicle Modal -->
<div class="modal fade" id="addVehicleModal" tabindex="-1" role="dialog" aria-labelledby="addVehicleModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold" id="addVehicleModalLabel">Add Fleet Vehicle</h5>
                <button class="close" type="button" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span>
                </button>
            </div>
            <form method="POST" action="vehicles.php">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <div class="form-group">
                        <label for="name" class="font-weight-bold">Vehicle Name / Brand</label>
                        <input type="text" class="form-control" id="name" name="name" placeholder="e.g. Toyota Hilux 4x4" required>
                    </div>
                    <div class="form-group">
                        <label for="plate_number" class="font-weight-bold">Plate Number</label>
                        <input type="text" class="form-control" id="plate_number" name="plate_number" placeholder="e.g. B 1234 NIK" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="type" class="font-weight-bold">Type</label>
                            <select id="type" name="type" class="form-control">
                                <option value="passenger">Passenger Transport (Angkutan Orang)</option>
                                <option value="cargo">Cargo/Logistics (Angkutan Barang)</option>
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="ownership" class="font-weight-bold">Ownership</label>
                            <select id="ownership" name="ownership" class="form-control" onchange="toggleRentalInput(this.value)">
                                <option value="owned">Owned (Milik Perusahaan)</option>
                                <option value="rented">Rented (Sewa)</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group" id="rental-comp-container" style="display: none;">
                        <label for="rental_company" class="font-weight-bold">Rental Company Name</label>
                        <input type="text" class="form-control" id="rental_company" name="rental_company" placeholder="e.g. Trans Rent Utama">
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="fuel_consumption_rate" class="font-weight-bold">Fuel Cons. Rate (Km/L)</label>
                            <input type="number" step="0.1" class="form-control" id="fuel_consumption_rate" name="fuel_consumption_rate" placeholder="e.g. 10.5" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="region_id" class="font-weight-bold">Operational Region/Mine</label>
                            <select id="region_id" name="region_id" class="form-control" required>
                                <option value="" disabled selected>Select Region...</option>
                                <?php foreach ($regions as $r): ?>
                                    <option value="<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="status" class="font-weight-bold">Initial Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="available">Available</option>
                            <option value="maintenance">Maintenance</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" type="submit">Add Vehicle</button>
                </div>
            </form>
        </div>
    </div>
</div>

</div>
<!-- End of Main Content -->

<?php include "includes/footer.php"; ?>

<script>
function toggleRentalInput(val) {
    var container = document.getElementById("rental-comp-container");
    var input = document.getElementById("rental_company");
    if (val === 'rented') {
        container.style.display = 'block';
        input.setAttribute('required', 'required');
    } else {
        container.style.display = 'none';
        input.removeAttribute('required');
        input.value = '';
    }
}
</script>
