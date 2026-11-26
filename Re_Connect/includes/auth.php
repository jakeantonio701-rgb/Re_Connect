<?php
require_once __DIR__ . '/functions.php';

if (!current_user()) {
    flash('error', 'Please sign in to continue.');
    redirect('auth/login.php');
}

if (!in_array(current_user()['role'] ?? '', ['student', 'registrar', 'admin', 'staff'], true)) {
    http_response_code(403);
    exit('Your account does not have access to this system.');
}

$scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
if (preg_match('~/(?:modules/(?:categories|products|suppliers|stock|reports|users))/~', $scriptPath)) {
    redirect(dashboard_path());
}

$statement = $pdo->prepare(
    'SELECT id, full_name AS name, email, student_no, role, profile_photo
     FROM users WHERE id = ? AND is_active = 1'
);
$statement->execute([current_user()['id']]);
$authenticatedUser = $statement->fetch();
if (!$authenticatedUser) {
    unset($_SESSION['user']);
    session_regenerate_id(true);
    flash('error', 'Your account is no longer available. Please sign in again.');
    redirect('auth/login.php');
}
$_SESSION['user'] = $authenticatedUser;
