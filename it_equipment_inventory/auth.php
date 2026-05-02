<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function require_login() {
    if (!isset($_SESSION['user'])) {
        header('Location: login.php');
        exit;
    }
}

function require_admin() {
    require_login();
    if (($_SESSION['user']['role'] ?? '') !== 'admin') {
        header('Location: dashboard.php');
        exit;
    }
}

function require_finance_or_admin() {
    require_login();
    $role = $_SESSION['user']['role'] ?? '';
    if (!in_array($role, ['finance', 'admin'], true)) {
        header('Location: dashboard.php');
        exit;
    }
}

function current_user() {
    return $_SESSION['user'] ?? null;
}

function is_admin() {
    return (current_user()['role'] ?? '') === 'admin';
}

function is_finance() {
    return (current_user()['role'] ?? '') === 'finance';
}
