<?php
include "includes/header.php";
requireAdmin(); // Admin only

$pdo = getDB();

// Fetch all application logs
$logs = $pdo->query("SELECT l.*, u.name as user_name, u.username as user_username, u.role as user_role 
                    FROM app_logs l 
                    LEFT JOIN users u ON l.user_id = u.id 
                    ORDER BY l.id DESC")->fetchAll();
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">System Logs</h1>
    </div>

    <!-- Data Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">System Activity Logs</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped" id="dataTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Timestamp</th>
                            <th>Operator Name</th>
                            <th>Role</th>
                            <th>Action Action</th>
                            <th>Details Description</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4">No system logs found.</td>
                            </tr>
                        <?php else: $no = 1; ?>
                            <?php foreach ($logs as $l): ?>
                                <tr>
                                    <td><?php echo $no++; ?></td>
                                    <td><?php echo date('d M Y H:i:s', strtotime($l['created_at'])); ?></td>
                                    <td>
                                        <?php if ($l['user_name']): ?>
                                            <span class="font-weight-bold text-dark"><?php echo htmlspecialchars($l['user_name']); ?></span>
                                            <br><small class="text-secondary">(<?php echo htmlspecialchars($l['user_username']); ?>)</small>
                                        <?php else: ?>
                                            <span class="text-muted">System (Auto)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($l['user_role'] === 'admin'): ?>
                                            <span class="badge badge-primary text-uppercase">Admin</span>
                                        <?php elseif ($l['user_role'] === 'approver'): ?>
                                            <span class="badge badge-secondary text-uppercase">Approver</span>
                                        <?php else: ?>
                                            <span class="badge badge-dark">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-weight-bold text-dark"><?php echo htmlspecialchars($l['action']); ?></td>
                                    <td><?php echo htmlspecialchars($l['details']); ?></td>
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

<!-- Enable DataTable Plugin -->
<link href="vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
<script src="vendor/datatables/jquery.dataTables.min.js" defer></script>
<script src="vendor/datatables/dataTables.bootstrap4.min.js" defer></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    // Initialize DataTables
    setTimeout(function() {
        $('#dataTable').DataTable({
            "order": [[ 0, "asc" ]],
            "pageLength": 25
        });
    }, 500);
});
</script>
