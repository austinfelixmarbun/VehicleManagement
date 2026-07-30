<?php
require_once __DIR__ . '/../user_auth.php';
requireLogin(); // Ensure logged in

$pdo = getDB();

$start_filter = $_GET['start_date'] ?? '';
$end_filter = $_GET['end_date'] ?? '';

// Build query
$query = "SELECT b.*, v.name as vehicle_name, v.plate_number, d.name as driver_name, 
                 u_admin.name as admin_name, u_app1.name as app1_name, u_app2.name as app2_name
          FROM bookings b
          JOIN vehicles v ON b.vehicle_id = v.id
          JOIN drivers d ON b.driver_id = d.id
          JOIN users u_admin ON b.admin_id = u_admin.id
          JOIN users u_app1 ON b.approver_1_id = u_app1.id
          JOIN users u_app2 ON b.approver_2_id = u_app2.id";

$params = [];
$conditions = [];

if (!empty($start_filter)) {
    $conditions[] = "b.start_date >= ?";
    $params[] = $start_filter;
}
if (!empty($end_filter)) {
    $conditions[] = "b.end_date <= ?";
    $params[] = $end_filter;
}

if (count($conditions) > 0) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}

$query .= " ORDER BY b.id DESC";

// Handle Excel Export
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Track export in logs
        logActivity($_SESSION['user_id'], 'Export Report', "Exported bookings report Excel for date range: $start_filter to $end_filter");

        // Clean output buffers to avoid any HTML leakage
        if (ob_get_level()) {
            ob_end_clean();
        }

        // Set Headers for MS Excel Download
        header("Content-Type: application/vnd.ms-excel; charset=utf-8");
        header("Content-Disposition: attachment; filename=Laporan_Pemesanan_Kendaraan_" . date('Ymd_His') . ".xls");
        header("Pragma: no-cache");
        header("Expires: 0");

        // Output XLS content as structured XML/HTML table for maximum Excel compatibility
        echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
        echo '<head>';
        echo '<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">';
        echo '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Laporan Pemesanan</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->';
        echo '<style>';
        echo 'table { border-collapse: collapse; width: 100%; }';
        echo 'th { background-color: #1a3c5a; color: white; font-weight: bold; text-align: center; border: 1px solid #000; padding: 6px; }';
        echo 'td { border: 1px solid #000; padding: 6px; text-align: left; }';
        echo '.text-center { text-align: center; }';
        echo '.bg-gray { background-color: #f2f2f2; }';
        echo '</style>';
        echo '</head>';
        echo '<body>';
        echo '<h2>LAPORAN PERIODIK PEMESANAN KENDARAAN</h2>';
        echo '<p><strong>Periode:</strong> ' . (!empty($start_filter) ? date('d-m-Y', strtotime($start_filter)) : 'Awal') . ' s/d ' . (!empty($end_filter) ? date('d-m-Y', strtotime($end_filter)) : 'Akhir') . '</p>';
        echo '<p><strong>Tanggal Unduh:</strong> ' . date('d-m-Y H:i:s') . '</p>';
        echo '<table>';
        echo '<thead>';
        echo '<tr>';
        echo '<th>ID</th>';
        echo '<th>Nama Kendaraan</th>';
        echo '<th>Nomor Polisi</th>';
        echo '<th>Nama Driver</th>';
        echo '<th>Dipesan Oleh</th>';
        echo '<th>Tanggal Mulai</th>';
        echo '<th>Tanggal Selesai</th>';
        echo '<th>Tujuan Pemakaian</th>';
        echo '<th>Penyetuju 1 (Supervisor)</th>';
        echo '<th>Status Lvl 1</th>';
        echo '<th>Penyetuju 2 (Manager)</th>';
        echo '<th>Status Lvl 2</th>';
        echo '<th>Status Akhir</th>';
        echo '<th>Waktu Pemesanan</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';

        if (empty($data)) {
            echo '<tr><td colspan="14" class="text-center">Tidak ada data.</td></tr>';
        } else {
            foreach ($data as $row) {
                // Map status values to clean label strings
                $status1 = strtoupper($row['status_1']);
                $status2 = strtoupper($row['status_2']);
                $statusFinal = strtoupper($row['status']);

                echo '<tr>';
                echo '<td class="text-center">' . $row['id'] . '</td>';
                echo '<td>' . htmlspecialchars($row['vehicle_name']) . '</td>';
                echo '<td class="text-center">' . htmlspecialchars($row['plate_number']) . '</td>';
                echo '<td>' . htmlspecialchars($row['driver_name']) . '</td>';
                echo '<td>' . htmlspecialchars($row['admin_name']) . '</td>';
                echo '<td class="text-center">' . date('d-m-Y', strtotime($row['start_date'])) . '</td>';
                echo '<td class="text-center">' . date('d-m-Y', strtotime($row['end_date'])) . '</td>';
                echo '<td>' . htmlspecialchars($row['purpose']) . '</td>';
                echo '<td>' . htmlspecialchars($row['app1_name']) . '</td>';
                echo '<td class="text-center">' . $status1 . '</td>';
                echo '<td>' . htmlspecialchars($row['app2_name']) . '</td>';
                echo '<td class="text-center">' . $status2 . '</td>';
                echo '<td class="text-center font-weight-bold">' . $statusFinal . '</td>';
                echo '<td class="text-center">' . date('d-m-Y H:i:s', strtotime($row['created_at'])) . '</td>';
                echo '</tr>';
            }
        }
        echo '</tbody>';
        echo '</table>';
        echo '</body>';
        echo '</html>';
        exit();

    } catch (PDOException $e) {
        die("Export failed: " . $e->getMessage());
    }
}

// Fetch report data for normal web display
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$report_data = $stmt->fetchAll();

include "includes/header.php";
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Laporan Periodik Pemesanan</h1>
    </div>

    <!-- Filter Control Card -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 bg-light">
            <h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-filter mr-2"></i> Filter Laporan</h6>
        </div>
        <div class="card-body">
            <form method="GET" action="reports.php" class="form-inline">
                <div class="form-group mr-3 mb-2">
                    <label for="start_date" class="font-weight-bold mr-2">Tanggal Mulai:</label>
                    <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_filter); ?>">
                </div>
                <div class="form-group mr-3 mb-2">
                    <label for="end_date" class="font-weight-bold mr-2">Tanggal Selesai:</label>
                    <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_filter); ?>">
                </div>
                <button type="submit" class="btn btn-primary font-weight-bold mr-2 mb-2">
                    <i class="fas fa-search mr-1"></i> Filter
                </button>
                <a href="reports.php" class="btn btn-secondary font-weight-bold mr-auto mb-2">
                    Reset
                </a>
                
                <?php if (!empty($report_data)): ?>
                    <a href="reports.php?export=excel&start_date=<?php echo urlencode($start_filter); ?>&end_date=<?php echo urlencode($end_filter); ?>" class="btn btn-success font-weight-bold shadow-sm mb-2">
                        <i class="fas fa-file-excel mr-1"></i> Export Excel (.xls)
                    </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Results Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Hasil Filter Laporan</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama Kendaraan</th>
                            <th>No. Polisi</th>
                            <th>Driver</th>
                            <th>Dipesan Oleh</th>
                            <th>Tanggal Sewa</th>
                            <th>Persetujuan Lvl 1 (Spv)</th>
                            <th>Persetujuan Lvl 2 (Mgr)</th>
                            <th>Status Akhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($report_data)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-4 text-secondary">
                                    Tidak ada data untuk filter tanggal terpilih.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($report_data as $row): ?>
                                <tr>
                                    <td><?php echo $row['id']; ?></td>
                                    <td class="font-weight-bold text-dark"><?php echo htmlspecialchars($row['vehicle_name']); ?></td>
                                    <td><span class="badge badge-dark"><?php echo htmlspecialchars($row['plate_number']); ?></span></td>
                                    <td><?php echo htmlspecialchars($row['driver_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['admin_name']); ?></td>
                                    <td class="small">
                                        <strong>Mulai:</strong> <?php echo date('d M Y', strtotime($row['start_date'])); ?><br>
                                        <strong>Selesai:</strong> <?php echo date('d M Y', strtotime($row['end_date'])); ?>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($row['app1_name']); ?><br>
                                        <?php if ($row['status_1'] === 'approved'): ?>
                                            <span class="badge badge-success">Approved</span>
                                        <?php elseif ($row['status_1'] === 'rejected'): ?>
                                            <span class="badge badge-danger">Rejected</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning text-dark">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($row['app2_name']); ?><br>
                                        <?php if ($row['status_2'] === 'approved'): ?>
                                            <span class="badge badge-success">Approved</span>
                                        <?php elseif ($row['status_2'] === 'rejected'): ?>
                                            <span class="badge badge-danger">Rejected</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning text-dark">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($row['status'] === 'approved'): ?>
                                            <span class="badge badge-success px-2 py-1">Fully Approved</span>
                                        <?php elseif ($row['status'] === 'rejected'): ?>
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
