<?php
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'vehicle_management');

function getDB() {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    try {
        // Connect to MySQL server without database first to ensure database exists
        $dsn = "mysql:host=" . DB_HOST . ";charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        
        $temp_pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $temp_pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $temp_pdo = null;

        // Connect to the specific database
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

        // Auto-create tables if they do not exist
        initializeSchema($pdo);

        return $pdo;
    } catch (PDOException $e) {
        die("Database Connection Error: " . $e->getMessage());
    }
}

function initializeSchema($pdo) {
    // 1. Regions table
    $pdo->exec("CREATE TABLE IF NOT EXISTS regions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL UNIQUE
    ) ENGINE=InnoDB");

    // 2. Users table
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        name VARCHAR(100) NOT NULL,
        role ENUM('admin', 'approver') NOT NULL,
        approval_level INT DEFAULT 0
    ) ENGINE=InnoDB");

    // 3. Drivers table
    $pdo->exec("CREATE TABLE IF NOT EXISTS drivers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        status ENUM('available', 'active', 'inactive') DEFAULT 'available'
    ) ENGINE=InnoDB");

    // 4. Vehicles table
    $pdo->exec("CREATE TABLE IF NOT EXISTS vehicles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        plate_number VARCHAR(20) NOT NULL UNIQUE,
        type ENUM('passenger', 'cargo') NOT NULL,
        ownership ENUM('owned', 'rented') NOT NULL,
        rental_company VARCHAR(100) DEFAULT NULL,
        fuel_consumption_rate FLOAT NOT NULL COMMENT 'Km per liter',
        status ENUM('available', 'in_use', 'maintenance') DEFAULT 'available',
        region_id INT NOT NULL,
        FOREIGN KEY (region_id) REFERENCES regions(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    // 5. Bookings table
    $pdo->exec("CREATE TABLE IF NOT EXISTS bookings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        vehicle_id INT NOT NULL,
        driver_id INT NOT NULL,
        admin_id INT NOT NULL,
        approver_1_id INT NOT NULL,
        approver_2_id INT NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        purpose TEXT NOT NULL,
        status_1 ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
        status_2 ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
        status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
        approved_date_1 DATETIME DEFAULT NULL,
        approved_date_2 DATETIME DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
        FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE,
        FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (approver_1_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (approver_2_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    // 6. Fuel Logs table
    $pdo->exec("CREATE TABLE IF NOT EXISTS fuel_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        booking_id INT DEFAULT NULL,
        vehicle_id INT NOT NULL,
        log_date DATE NOT NULL,
        fuel_amount FLOAT NOT NULL COMMENT 'Liters',
        cost DECIMAL(10,2) NOT NULL,
        odometer INT NOT NULL,
        FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
        FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    // 7. Service Schedules table
    $pdo->exec("CREATE TABLE IF NOT EXISTS service_schedules (
        id INT AUTO_INCREMENT PRIMARY KEY,
        vehicle_id INT NOT NULL,
        service_date DATE NOT NULL,
        description TEXT NOT NULL,
        cost DECIMAL(10,2) NOT NULL,
        status ENUM('scheduled', 'completed') DEFAULT 'scheduled',
        FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    // 8. Application Logs table
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT DEFAULT NULL,
        action VARCHAR(100) NOT NULL,
        details TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB");

    // Seed data if regions is empty
    $count = $pdo->query("SELECT COUNT(*) FROM regions")->fetchColumn();
    if ($count == 0) {
        // Regions
        $regions = ['Kantor Pusat', 'Kantor Cabang', 'Tambang Lokasi 1', 'Tambang Lokasi 2', 'Tambang Lokasi 3', 'Tambang Lokasi 4', 'Tambang Lokasi 5', 'Tambang Lokasi 6'];
        $stmt = $pdo->prepare("INSERT INTO regions (name) VALUES (?)");
        foreach ($regions as $r) {
            $stmt->execute([$r]);
        }

        // Users (passwords are 'admin123' and 'approver123')
        $users = [
            ['admin', password_hash('admin123', PASSWORD_DEFAULT), 'Administrator Pool', 'admin', 0],
            ['approver1', password_hash('approver123', PASSWORD_DEFAULT), 'John Doe (Supervisor)', 'approver', 1],
            ['approver2', password_hash('approver123', PASSWORD_DEFAULT), 'Jane Smith (Manager)', 'approver', 2],
            ['approver_spv2', password_hash('approver123', PASSWORD_DEFAULT), 'David Lee (Supervisor B)', 'approver', 1],
            ['approver_mgr2', password_hash('approver123', PASSWORD_DEFAULT), 'Sarah Connor (Manager B)', 'approver', 2]
        ];
        $stmt = $pdo->prepare("INSERT INTO users (username, password, name, role, approval_level) VALUES (?, ?, ?, ?, ?)");
        foreach ($users as $u) {
            $stmt->execute($u);
        }

        // Drivers
        $drivers = [
            ['Budi Santoso', '081234567890', 'available'],
            ['Ahmad Hidayat', '082234567891', 'available'],
            ['Wawan Setiawan', '083234567892', 'available'],
            ['Eko Prasetyo', '085234567893', 'available'],
            ['Siti Aminah', '087234567894', 'available']
        ];
        $stmt = $pdo->prepare("INSERT INTO drivers (name, phone, status) VALUES (?, ?, ?)");
        foreach ($drivers as $d) {
            $stmt->execute($d);
        }

        // Vehicles (linked to regions)
        // Let's retrieve region IDs
        $regionIds = $pdo->query("SELECT id, name FROM regions")->fetchAll(PDO::FETCH_KEY_PAIR);
        $kp = array_search('Kantor Pusat', $regionIds);
        $kc = array_search('Kantor Cabang', $regionIds);
        $t1 = array_search('Tambang Lokasi 1', $regionIds);
        $t2 = array_search('Tambang Lokasi 2', $regionIds);

        $vehicles = [
            ['Toyota Hilux Double Cab', 'B 9123 NIK', 'passenger', 'owned', null, 10.5, 'available', $t1],
            ['Mitsubishi Triton', 'B 9456 NIK', 'passenger', 'owned', null, 11.2, 'available', $t2],
            ['Isuzu Elf Bus', 'B 7123 PUS', 'passenger', 'rented', 'Trans Rental Corp', 8.5, 'available', $kp],
            ['Mitsubishi Fuso Fighter', 'B 8456 CAR', 'cargo', 'owned', null, 6.2, 'available', $t1],
            ['Toyota Dyna Dump Truck', 'B 8123 CAR', 'cargo', 'rented', 'Logistics Utama', 7.0, 'available', $t2],
            ['Toyota Fortuner 4x4', 'B 1 NIK', 'passenger', 'owned', null, 9.0, 'available', $kp],
            ['Mitsubishi Pajero Sport', 'B 2 NIK', 'passenger', 'rented', 'Eksekutif Rent', 9.5, 'available', $kc]
        ];
        $stmt = $pdo->prepare("INSERT INTO vehicles (name, plate_number, type, ownership, rental_company, fuel_consumption_rate, status, region_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($vehicles as $v) {
            $stmt->execute($v);
        }

        // Seed some history logs & bookings to populate dashboard charts
        seedSampleData($pdo);
    }
}

function seedSampleData($pdo) {
    // Fetch users, vehicles, drivers for seeding
    $adminId = $pdo->query("SELECT id FROM users WHERE username='admin'")->fetchColumn();
    $app1Id = $pdo->query("SELECT id FROM users WHERE username='approver1'")->fetchColumn();
    $app2Id = $pdo->query("SELECT id FROM users WHERE username='approver2'")->fetchColumn();

    $vehicles = $pdo->query("SELECT id FROM vehicles")->fetchAll(PDO::FETCH_COLUMN);
    $drivers = $pdo->query("SELECT id FROM drivers")->fetchAll(PDO::FETCH_COLUMN);

    if (!$adminId || !$app1Id || !$app2Id || count($vehicles) < 4 || count($drivers) < 4) {
        return; // Safety check
    }

    // Insert 5 past bookings, some completed, some approved, some pending
    // Date formats
    $today = date('Y-m-d');
    $daysAgo5 = date('Y-m-d', strtotime('-5 days'));
    $daysAgo3 = date('Y-m-d', strtotime('-3 days'));
    $daysAgo1 = date('Y-m-d', strtotime('-1 days'));
    $daysNext2 = date('Y-m-d', strtotime('+2 days'));
    $daysNext5 = date('Y-m-d', strtotime('+5 days'));

    $bookings = [
        // 1. Fully Approved & completed
        [$vehicles[0], $drivers[0], $adminId, $app1Id, $app2Id, $daysAgo5, $daysAgo3, 'Pengiriman sampel nikel ke lab pusat', 'approved', 'approved', 'approved', $daysAgo5 . ' 09:00:00', $daysAgo5 . ' 10:15:00'],
        // 2. Fully Approved & active
        [$vehicles[1], $drivers[1], $adminId, $app1Id, $app2Id, $daysAgo3, $daysAgo1, 'Inspeksi area tambang 2 oleh Geologist', 'approved', 'approved', 'approved', $daysAgo3 . ' 08:30:00', $daysAgo3 . ' 11:00:00'],
        // 3. Level 1 Approved, Level 2 Pending
        [$vehicles[2], $drivers[2], $adminId, $app1Id, $app2Id, $daysAgo1, $daysNext2, 'Antar jemput tim audit K3', 'approved', 'pending', 'pending', $daysAgo1 . ' 14:00:00', null],
        // 4. Pending Level 1
        [$vehicles[3], $drivers[3], $adminId, $app1Id, $app2Id, $today, $daysNext5, 'Distribusi logistik makanan ke mess Tambang 1', 'pending', 'pending', 'pending', null, null],
        // 5. Rejected by Level 1
        [$vehicles[4], $drivers[4], $adminId, $app1Id, $app2Id, $daysAgo5, $daysAgo3, 'Keperluan pribadi karyawan kantor cabang', 'rejected', 'pending', 'rejected', $daysAgo5 . ' 15:30:00', null],
        // 6. Fully Approved cargo transport
        [$vehicles[3], $drivers[3], $adminId, $app1Id, $app2Id, $daysAgo5, $daysAgo1, 'Pengangkutan material besi konstruksi tambang', 'approved', 'approved', 'approved', $daysAgo5 . ' 08:00:00', $daysAgo5 . ' 09:45:00']
    ];

    $stmt = $pdo->prepare("INSERT INTO bookings (vehicle_id, driver_id, admin_id, approver_1_id, approver_2_id, start_date, end_date, purpose, status_1, status_2, status, approved_date_1, approved_date_2) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($bookings as $b) {
        $stmt->execute($b);
    }

    // Insert Fuel Logs for the approved vehicle usages
    // Retrieve the bookings we just inserted
    $bookingIds = $pdo->query("SELECT id, vehicle_id FROM bookings WHERE status='approved'")->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $fuelLogs = [
        [null, $vehicles[0], $daysAgo5, 45.5, 546000, 120500],
        [null, $vehicles[1], $daysAgo3, 50.0, 600000, 85200],
        [null, $vehicles[3], $daysAgo5, 120.5, 1446000, 45100],
        [null, $vehicles[0], $daysAgo1, 30.0, 360000, 120800],
        [null, $vehicles[5], $daysAgo5, 95.0, 1140000, 65900]
    ];
    // Map some fuel logs to bookings
    $idx = 0;
    foreach ($bookingIds as $bId => $vId) {
        if ($idx < count($fuelLogs)) {
            $fuelLogs[$idx][0] = $bId;
            $fuelLogs[$idx][1] = $vId;
            $idx++;
        }
    }

    $stmt = $pdo->prepare("INSERT INTO fuel_logs (booking_id, vehicle_id, log_date, fuel_amount, cost, odometer) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($fuelLogs as $fl) {
        $stmt->execute($fl);
    }

    // Insert Service Schedules
    $services = [
        [$vehicles[0], $daysAgo5, 'Ganti oli mesin, filter oli, dan rotasi ban', 850000, 'completed'],
        [$vehicles[1], $daysAgo1, 'Perbaikan rem berbunyi dan spooring balancing', 1200000, 'completed'],
        [$vehicles[2], date('Y-m-d', strtotime('+7 days')), 'Service rutin kelipatan 40.000 KM', 2500000, 'scheduled'],
        [$vehicles[3], date('Y-m-d', strtotime('+12 days')), 'Tune up dan ganti filter solar', 1800000, 'scheduled']
    ];
    $stmt = $pdo->prepare("INSERT INTO service_schedules (vehicle_id, service_date, description, cost, status) VALUES (?, ?, ?, ?, ?)");
    foreach ($services as $srv) {
        $stmt->execute($srv);
    }

    // Insert App Logs
    $logs = [
        [$adminId, 'Database Seeding', 'System database initialized and sample data seeded successfully.'],
        [$adminId, 'User Login', 'Admin logged in from IP 127.0.0.1'],
        [$adminId, 'Create Booking', 'Admin created booking for vehicle ID ' . $vehicles[0] . ' and driver ID ' . $drivers[0]],
        [$app1Id, 'Approve Booking', 'Approver 1 (Supervisor) approved booking ID 1.'],
        [$app2Id, 'Approve Booking', 'Approver 2 (Manager) approved booking ID 1. Booking is now fully approved.'],
        [$adminId, 'Create Vehicle', 'Admin added new vehicle Toyota Fortuner 4x4.']
    ];
    $stmt = $pdo->prepare("INSERT INTO app_logs (user_id, action, details) VALUES (?, ?, ?)");
    foreach ($logs as $l) {
        $stmt->execute($l);
    }
}

// Log helper function to log user actions to db
function logActivity($userId, $action, $details) {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("INSERT INTO app_logs (user_id, action, details) VALUES (?, ?, ?)");
        $stmt->execute([$userId, $action, $details]);
    } catch (PDOException $e) {
        // Fail silently or write to error log
        error_log("Failed to write app log: " . $e->getMessage());
    }
}
