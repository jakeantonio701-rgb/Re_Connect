<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!defined('APP_URL')) {
    $defaultAppUrl = '/Re_Connect';
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $applicationRoot = realpath(__DIR__ . '/..');

    if ($documentRoot !== false && $applicationRoot !== false) {
        $documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
        $applicationRoot = str_replace('\\', '/', $applicationRoot);
        $documentRootPrefix = strtolower($documentRoot . '/');

        if (strtolower(substr($applicationRoot, 0, strlen($documentRootPrefix))) === $documentRootPrefix) {
            $defaultAppUrl = substr($applicationRoot, strlen($documentRoot));
        } elseif (strtolower($applicationRoot) === strtolower($documentRoot)) {
            $defaultAppUrl = '';
        }
    }

    define('APP_URL', rtrim(getenv('APP_URL') ?: $defaultAppUrl, '/'));
}

function e($value): string
{
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return APP_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh the page, and try again.');
    }
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $value;
}

function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }
}

function post_string(string $key, string $label, int $maxLength = 255, bool $required = true): string
{
    $rawValue = $_POST[$key] ?? '';
    if (!is_string($rawValue)) {
        throw new InvalidArgumentException($label . ' must be text.');
    }
    $value = trim($rawValue);
    if ($required && $value === '') {
        throw new InvalidArgumentException($label . ' is required.');
    }
    if (mb_strlen($value) > $maxLength) {
        throw new InvalidArgumentException($label . ' must be ' . $maxLength . ' characters or fewer.');
    }
    return $value;
}

function post_id(string $key, string $label, bool $required = true): ?int
{
    $value = $_POST[$key] ?? '';
    if ($value === '' && !$required) {
        return null;
    }
    if (!is_string($value) && !is_int($value)) {
        throw new InvalidArgumentException('Choose a valid ' . strtolower($label) . '.');
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new InvalidArgumentException('Choose a valid ' . strtolower($label) . '.');
    }
    return $id;
}

function post_number(string $key, string $label, float $minimum = 0): float
{
    $value = $_POST[$key] ?? '';
    if (!is_numeric($value) || (float) $value < $minimum) {
        throw new InvalidArgumentException($label . ' must be a number greater than or equal to ' . $minimum . '.');
    }
    return (float) $value;
}

function post_integer(string $key, string $label, int $minimum = 0): int
{
    $rawValue = $_POST[$key] ?? '';
    if (!is_string($rawValue) && !is_int($rawValue)) {
        throw new InvalidArgumentException($label . ' must be a whole number greater than or equal to ' . $minimum . '.');
    }
    $value = filter_var($rawValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
    if ($value === false) {
        throw new InvalidArgumentException($label . ' must be a whole number greater than or equal to ' . $minimum . '.');
    }
    return $value;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function profile_photo_url(?string $filename): ?string
{
    if ($filename === null || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $filename)) {
        return null;
    }

    return url('uploads/profile-photos/' . $filename);
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function is_staff(): bool
{
    return in_array(current_user()['role'] ?? '', ['admin', 'registrar', 'staff'], true);
}

function require_admin(): void
{
    if (!is_admin()) {
        http_response_code(403);
        exit('Administrator access is required.');
    }
}

function require_staff(): void
{
    if (!is_staff()) {
        http_response_code(403);
        exit('Registrar staff access is required.');
    }
}

function dashboard_path(): string
{
    return 'modules/dashboard/index.php';
}

function document_types(PDO $pdo): array
{
    return $pdo->query(
        'SELECT id, name FROM document_types WHERE is_active = 1 ORDER BY sort_order, name'
    )->fetchAll();
}

function request_statuses(): array
{
    return [
        'Pending' => 'Pending review',
        'Under Review' => 'Under review',
        'Processing' => 'Processing',
        'Ready for Release' => 'Ready for release',
        'Completed' => 'Completed',
        'Rejected' => 'Declined',
    ];
}

function request_status_class(string $status): string
{
    $classes = [
        'Pending' => 'pending',
        'Under Review' => 'review',
        'Processing' => 'processing',
        'Ready for Release' => 'ready',
        'Completed' => 'completed',
        'Rejected' => 'rejected',
    ];
    return 'status-' . ($classes[$status] ?? 'unknown');
}
