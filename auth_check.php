<?php
// auth_check.php
// Semakan sesi log masuk dan kawalan akses peranan (student, ptj, admin)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$timeoutDuration = 1800; // 30 minit

if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeoutDuration) {
    session_unset();
    session_destroy();
    header('Location: login.php?timeout=1');
    exit();
}
$_SESSION['last_activity'] = time();

if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
    header('Location: login.php');
    exit();
}

function requireRole(array $allowedRoles): void
{
    $currentRole = $_SESSION['role'] ?? '';
    if (!in_array($currentRole, $allowedRoles, true)) {
        http_response_code(403);
        die('Access denied: You do not have permission to access this page.');
    }
}