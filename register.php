<?php
require_once __DIR__ . '/user_auth.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $role = $_POST['role'] ?? 'admin';
    $approval_level = isset($_POST['approval_level']) ? (int)$_POST['approval_level'] : 0;

    if ($role !== 'approver') {
        $approval_level = 0;
    }

    if (!empty($username) && !empty($password) && !empty($name)) {
        try {
            $pdo = getDB();
            
            // Check if username exists
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetchColumn() > 0) {
                $error = 'Username already exists.';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, name, role, approval_level) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$username, $hashed_password, $name, $role, $approval_level]);
                
                logActivity(null, 'User Registration', "New user registered: $username ($role)");
                $success = 'Account successfully registered! You can now login.';
            }
        } catch (PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    } else {
        $error = 'Please fill out all required fields.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="description" content="Vehicle Booking System Registration">
    <title>Niko Mining - Register</title>

    <!-- Custom fonts for this template-->
    <link href="admin/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">

    <!-- Custom styles for this template-->
    <link href="admin/css/sb-admin-2.min.css" rel="stylesheet">
    <style>
        .bg-register-image-mining {
            background: url('https://images.unsplash.com/photo-1579546929518-9e396f3cc809?ixlib=rb-1.2.1&auto=format&fit=crop&w=600&q=80');
            background-position: center;
            background-size: cover;
        }
        .bg-gradient-mining {
            background-color: #1a3c5a;
            background-image: linear-gradient(180deg, #1a3c5a 10%, #0d1f2d 100%);
            background-size: cover;
        }
    </style>
</head>

<body class="bg-gradient-mining">

    <div class="container">

        <div class="card o-hidden border-0 shadow-lg my-5" style="margin-top: 5% !important;">
            <div class="card-body p-0">
                <!-- Nested Row within Card Body -->
                <div class="row">
                    <div class="col-lg-5 d-none d-lg-block bg-register-image-mining"></div>
                    <div class="col-lg-7">
                        <div class="p-5">
                            <div class="text-center">
                                <h1 class="h4 text-gray-900 mb-2 font-weight-bold">Create an Account</h1>
                                <p class="mb-4 small text-gray-600">Register as a pool Admin or Booking Approver (Supervisor / Manager)</p>
                            </div>

                            <?php if (!empty($error)): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="fas fa-exclamation-circle mr-2"></i> <?php echo htmlspecialchars($error); ?>
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($success)): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <i class="fas fa-check-circle mr-2"></i> <?php echo htmlspecialchars($success); ?>
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                            <?php endif; ?>

                            <form class="user" method="POST" action="register.php">
                                <div class="form-group">
                                    <input type="text" class="form-control form-control-user" id="name" name="name"
                                        placeholder="Full Name" required>
                                </div>
                                <div class="form-group">
                                    <input type="text" class="form-control form-control-user" id="username" name="username"
                                        placeholder="Username" required>
                                </div>
                                <div class="form-group">
                                    <input type="password" class="form-control form-control-user" id="password" name="password"
                                        placeholder="Password" required>
                                </div>
                                <div class="form-group row">
                                    <div class="col-sm-6 mb-3 mb-sm-0">
                                        <label for="role" class="small ml-3 text-gray-600">Role</label>
                                        <select class="form-control" id="role" name="role" style="border-radius: 10rem; height: 50px; font-size: 0.8rem; padding: 0 15px;" onchange="toggleLevel()">
                                            <option value="admin">Admin</option>
                                            <option value="approver">Approver</option>
                                        </select>
                                    </div>
                                    <div class="col-sm-6" id="level-container" style="display: none;">
                                        <label for="approval_level" class="small ml-3 text-gray-600">Approval Level</label>
                                        <select class="form-control" id="approval_level" name="approval_level" style="border-radius: 10rem; height: 50px; font-size: 0.8rem; padding: 0 15px;">
                                            <option value="1">Level 1 (Supervisor)</option>
                                            <option value="2">Level 2 (Manager)</option>
                                        </select>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary btn-user btn-block font-weight-bold" style="background-color: #1a3c5a; border-color: #1a3c5a;">
                                    Register Account
                                </button>
                            </form>
                            <hr>
                            <div class="text-center">
                                <a class="small" href="login.php">Already have an account? Login!</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- Bootstrap core JavaScript-->
    <script src="admin/vendor/jquery/jquery.min.js"></script>
    <script src="admin/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

    <!-- Core plugin JavaScript-->
    <script src="admin/vendor/jquery-easing/jquery.easing.min.js"></script>

    <!-- Custom scripts for all pages-->
    <script src="admin/js/sb-admin-2.min.js"></script>
    
    <script>
        function toggleLevel() {
            var roleSelect = document.getElementById("role");
            var levelContainer = document.getElementById("level-container");
            if (roleSelect.value === "approver") {
                levelContainer.style.display = "block";
            } else {
                levelContainer.style.display = "none";
            }
        }
    </script>
</body>

</html>
