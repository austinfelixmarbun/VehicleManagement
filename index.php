<?php
require_once __DIR__ . '/user_auth.php';

if (isLoggedIn()) {
    header("Location: /admin/index.php");
} else {
    header("Location: /login.php");
}
exit();
