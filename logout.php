<?php
require_once __DIR__ . '/user_auth.php';

if (isLoggedIn()) {
    $user = getLoggedInUser();
    if ($user) {
        logActivity($user['id'], 'User Logout', 'User ' . $user['username'] . ' logged out.');
    }
}

$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();

header("Location: /login.php");
exit();
