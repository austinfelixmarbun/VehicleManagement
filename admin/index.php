<?php 
include "includes/header.php";

$pdo = getDB();

// Fetch metric values
// 1. Pending approvals
if ($currentUser['role'] === 'admin') {
    $pending_count = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetchColumn();
} else {
    $uid = $currentUser['id'];
    $lvl = $currentUser['approval_level'];
    if ($lvl == 1) {
        $pending_count = $pdo->query("SELECT COUNT(*) FROM bookings WHERE approver_1_id = $uid AND status_1 = 'pending'")->fetchColumn();
    } else {
        $pending_count = $pdo->query("SELECT COUNT(*) FROM bookings WHERE approver_2_id = $uid AND status_1 = 'approved' AND status_2 = 'pending'")->fetchColumn();
    }
}

// 2. Approved (Active) bookings
$active_bookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'approved'")->fetchColumn();

// 3. Total vehicles
$total_vehicles = $pdo->query("SELECT COUNT(*) FROM vehicles")->fetchColumn();

// 4. Available drivers
$available_drivers = $pdo->query("SELECT COUNT(*) FROM drivers WHERE status = 'available'")->fetchColumn();

// Chart 1: Vehicle usage count (Approved bookings)
$usage_query = "SELECT v.name, v.plate_number, COUNT(b.id) as cnt 
                FROM vehicles v 
                LEFT JOIN bookings b ON v.id = b.vehicle_id AND b.status = 'approved' 
                GROUP BY v.id";
$usage_data = $pdo->query($usage_query)->fetchAll();
$vehicle_names = [];
$vehicle_usages = [];
foreach ($usage_data as $row) {
    $vehicle_names[] = $row['name'] . " (" . $row['plate_number'] . ")";
    $vehicle_usages[] = (int)$row['cnt'];
}

// Chart 2: Fuel cost breakdown per vehicle
$fuel_query = "SELECT v.name, SUM(fl.cost) as total_cost 
               FROM vehicles v 
               JOIN fuel_logs fl ON v.id = fl.vehicle_id 
               GROUP BY v.id";
$fuel_data = $pdo->query($fuel_query)->fetchAll();
$fuel_vehicle_names = [];
$fuel_costs = [];
foreach ($fuel_data as $row) {
    $fuel_vehicle_names[] = $row['name'];
    $fuel_costs[] = (float)$row['total_cost'];
}

// Recent activities (last 5 logs)
$logs_query = "SELECT l.*, u.name as user_name 
               FROM app_logs l 
               LEFT JOIN users u ON l.user_id = u.id 
               ORDER BY l.created_at DESC LIMIT 5";
$recent_logs = $pdo->query($logs_query)->fetchAll();
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Operational Overview</h1>
    </div>

    <!-- Content Row -->
    <div class="row">

        <!-- Pending Bookings Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                <?php echo $currentUser['role'] === 'admin' ? 'Total Pending Bookings' : 'Pending Approvals for You'; ?>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $pending_count; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Active Bookings Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Approved / Active Bookings
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $active_bookings; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-calendar-check fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vehicles Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Fleet Vehicles
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $total_vehicles; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-truck fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Drivers Card -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Available Drivers
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $available_drivers; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-tie fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- Content Row (Charts) -->
    <div class="row">

        <!-- Bar Chart: Vehicle Usage -->
        <div class="col-xl-7 col-lg-7">
            <div class="card shadow mb-4">
                <!-- Card Header - Dropdown -->
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Vehicle Usage Summary (Times Booked)</h6>
                </div>
                <!-- Card Body -->
                <div class="card-body">
                    <div class="chart-bar">
                        <canvas id="vehicleUsageChart" style="height: 250px;"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pie Chart: Fuel Cost Distribution -->
        <div class="col-xl-5 col-lg-5">
            <div class="card shadow mb-4">
                <!-- Card Header - Dropdown -->
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Fuel Cost Distribution (IDR)</h6>
                </div>
                <!-- Card Body -->
                <div class="card-body">
                    <div class="chart-pie pt-4 pb-2">
                        <canvas id="fuelCostChart" style="height: 220px;"></canvas>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- Content Row (Activity Logs) -->
    <div class="row">
        <div class="col-lg-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Recent System Activities</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="px-4">Time</th>
                                    <th>User</th>
                                    <th>Action</th>
                                    <th class="pr-4">Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_logs)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center py-4">No recent logs found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent_logs as $log): ?>
                                        <tr>
                                            <td class="px-4"><?php echo date('d M Y H:i:s', strtotime($log['created_at'])); ?></td>
                                            <td><span class="badge badge-info"><?php echo htmlspecialchars($log['user_name'] ?? 'System'); ?></span></td>
                                            <td class="font-weight-bold text-dark"><?php echo htmlspecialchars($log['action']); ?></td>
                                            <td class="pr-4 text-secondary"><?php echo htmlspecialchars($log['details']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>
<!-- /.container-fluid -->

</div>
<!-- End of Main Content -->

<?php include "includes/footer.php"; ?>

<!-- Custom Script for Dashboard Charts -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    // 1. Vehicle Usage Chart
    var ctxUsage = document.getElementById("vehicleUsageChart");
    var usageChart = new Chart(ctxUsage, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($vehicle_names); ?>,
            datasets: [{
                label: "Bookings Count",
                backgroundColor: "#1a3c5a",
                hoverBackgroundColor: "#0d1f2d",
                borderColor: "#1a3c5a",
                data: <?php echo json_encode($vehicle_usages); ?>,
            }],
        },
        options: {
            maintainAspectRatio: false,
            layout: {
                padding: {
                    left: 10,
                    right: 25,
                    top: 25,
                    bottom: 0
                }
            },
            scales: {
                xAxes: [{
                    gridLines: {
                        display: false,
                        drawBorder: false
                    },
                    ticks: {
                        maxTicksLimit: 6
                    }
                }],
                yAxes: [{
                    ticks: {
                        minAtZero: true,
                        stepSize: 1,
                        maxTicksLimit: 5,
                        padding: 10,
                    },
                    gridLines: {
                        color: "rgb(234, 236, 244)",
                        zeroLineColor: "rgb(234, 236, 244)",
                        drawBorder: false,
                        borderDash: [2],
                        zeroLineBorderDash: [2]
                    }
                }],
            },
            legend: {
                display: false
            },
            tooltips: {
                titleMarginBottom: 10,
                titleFontColor: '#6e707e',
                titleFontSize: 14,
                backgroundColor: "rgb(255,255,255)",
                bodyFontColor: "#858796",
                borderColor: '#dddfeb',
                borderWidth: 1,
                xPadding: 15,
                yPadding: 15,
                displayColors: false,
                caretPadding: 10,
            }
        }
    });

    // 2. Fuel Cost Chart
    var ctxFuel = document.getElementById("fuelCostChart");
    
    // Generate colors for the pie pieces
    var colors = ['#1a3c5a', '#36b9cc', '#1cc88a', '#f6c23e', '#e74a3b', '#858796', '#5a5c69'];
    var hoverColors = ['#0d1f2d', '#2c9faf', '#17a673', '#dfa12a', '#be2617', '#60616f', '#373840'];

    var fuelChart = new Chart(ctxFuel, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($fuel_vehicle_names); ?>,
            datasets: [{
                data: <?php echo json_encode($fuel_costs); ?>,
                backgroundColor: colors.slice(0, <?php echo count($fuel_vehicle_names); ?>),
                hoverBackgroundColor: hoverColors.slice(0, <?php echo count($fuel_vehicle_names); ?>),
                hoverBorderColor: "rgba(234, 236, 244, 1)",
            }],
        },
        options: {
            maintainAspectRatio: false,
            tooltips: {
                backgroundColor: "rgb(255,255,255)",
                bodyFontColor: "#858796",
                borderColor: '#dddfeb',
                borderWidth: 1,
                xPadding: 15,
                yPadding: 15,
                displayColors: true,
                caretPadding: 10,
                callbacks: {
                    label: function(tooltipItem, data) {
                        var val = data.datasets[tooltipItem.datasetIndex].data[tooltipItem.index];
                        var label = data.labels[tooltipItem.index];
                        return label + ': Rp ' + val.toLocaleString('id-ID');
                    }
                }
            },
            legend: {
                display: true,
                position: 'bottom',
                labels: {
                    boxWidth: 12
                }
            },
            cutoutPercentage: 65,
        },
    });
});
</script>