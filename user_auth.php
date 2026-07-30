<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getLoggedInUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return null;
    }
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: /login.php");
        exit();
    }
}

function requireAdmin() {
    requireLogin();
    $user = getLoggedInUser();
    if (!$user || $user['role'] !== 'admin') {
        header("Location: /admin/index.php?error=unauthorized");
        exit();
    }
}

function requireApprover() {
    requireLogin();
    $user = getLoggedInUser();
    if (!$user || $user['role'] !== 'approver') {
        header("Location: /admin/index.php?error=unauthorized");
        exit();
    }
}
