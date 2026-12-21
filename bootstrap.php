<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
date_default_timezone_set($config['timezone'] ?? 'Asia/Kuala_Lumpur');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name($config['session_name'] ?? 'ESPRINTSESSID');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 14,
        'path' => '/',
        'domain' => '',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

if (!function_exists('mb_strlen')) { function mb_strlen(string $value, ?string $encoding = null): int { return strlen($value); } }
if (!function_exists('mb_substr')) { function mb_substr(string $value, int $start, ?int $length = null, ?string $encoding = null): string { return $length === null ? substr($value, $start) : substr($value, $start, $length); } }
if (!function_exists('mb_strimwidth')) { function mb_strimwidth(string $value, int $start, int $width, string $trim_marker = '', ?string $encoding = null): string { $slice = substr($value, $start, $width); return strlen($value) > $start + $width ? substr($slice, 0, max(0, $width - strlen($trim_marker))) . $trim_marker : $slice; } }

function app_config(?string $key = null): mixed {
    global $config;
    return $key === null ? $config : ($config[$key] ?? null);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', app_config('db_host'), app_config('db_port'), app_config('db_name'));
    try {
        $pdo = new PDO($dsn, (string) app_config('db_user'), (string) app_config('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        $message = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><title>e-SPRINT database connection</title><link rel="stylesheet" href="assets/css/styles.css"></head><body><main style="max-width:760px;margin:8vh auto;padding:28px;background:#fff;border-radius:14px"><h1>Database connection failed</h1><p>Check <code>config/config.php</code> and confirm that MySQL is running and <code>database/esprint.sql</code> has been imported.</p><pre style="white-space:pre-wrap;color:#a33">' . $message . '</pre></main></body></html>';
        exit;
    }
    return $pdo;
}

function h(mixed $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never {
    header('Location: ' . $path);
    exit;
}

function flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function consume_flash(): ?array {
    $value = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($value) ? $value : null;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void {
    $token = (string)($_POST['csrf_token'] ?? '');
    if ($token === '' || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
        http_response_code(419);
        exit('Your form session expired. Go back, refresh the page and try again.');
    }
}

function current_user(bool $refresh = false): ?array {
    static $cached = null;
    static $loaded = false;
    if ($loaded && !$refresh) return $cached;
    $loaded = true;
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) return $cached = null;
    $expiresAt = (int)($_SESSION['auth_expires_at'] ?? 0);
    if ($expiresAt > 0 && $expiresAt < time()) { $_SESSION = []; session_regenerate_id(true); return $cached = null; }
    $stmt = db()->prepare('SELECT id, staff_id, full_name, email, phone, designation, department, employment_start_date, role, reporting_manager_id, account_status, must_change_password, theme, profile_photo_path, last_login_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$id]);
    $user = $stmt->fetch();
    if (!$user || $user['account_status'] !== 'active') {
        unset($_SESSION['user_id']);
        return $cached = null;
    }
    return $cached = $user;
}

function require_login(bool $allowPasswordChange = false): array {
    $user = current_user();
    if (!$user) redirect('login.php');

    // The forced password-change page must be able to render its shared layout.
    // The layout calls helpers such as get_notifications() and visible_projects(),
    // which in turn call require_login() with the default argument. Without this
    // request-level exception, those helpers redirect back to this same page and
    // create an ERR_TOO_MANY_REDIRECTS loop while must_change_password is still 1.
    $requestScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $isPasswordChangePage = ($requestScript === 'change_password.php');

    if (!$allowPasswordChange && !$isPasswordChangePage && (int)$user['must_change_password'] === 1) {
        redirect('change_password.php?required=1');
    }
    return $user;
}

function require_role(array $roles): array {
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        echo '<!doctype html><html><head><meta charset="utf-8"><title>Access denied</title><link rel="stylesheet" href="assets/css/styles.css"></head><body><main class="access-denied"><h2>Access restricted</h2><p>Your account does not have permission to perform this action.</p><a class="btn btn-primary" href="dashboard.php">Return to dashboard</a></main></body></html>';
        exit;
    }
    return $user;
}

function role_label(string $role): string {
    return ['hod' => 'Head of Department', 'pm' => 'Project Manager', 'exec' => 'Project Executive'][$role] ?? 'User';
}

function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $parts = array_slice(array_filter($parts), 0, 2);
    return strtoupper(implode('', array_map(static fn($part) => mb_substr($part, 0, 1), $parts)));
}

function date_display(?string $date, bool $short = false): string {
    if (!$date) return '—';
    try { return (new DateTimeImmutable($date))->format($short ? 'd M' : 'd M Y'); }
    catch (Throwable) { return '—'; }
}

function status_class(string $status): string {
    return match ($status) {
        'Active', 'In Progress', 'Mitigation In Progress' => 'status-active',
        'Completed', 'Resolved', 'Closed', 'Approved' => 'status-completed',
        'Delayed', 'Open', 'Returned', 'Overdue' => 'status-delayed',
        'Blocked' => 'status-blocked',
        'On Hold', 'Not Started', 'Inactive', 'Deferred', 'Cancelled' => 'status-on-hold',
        'Pending Review', 'Pending Verification', 'Pending', 'Submitted', 'Pending Activation', 'Identified', 'Under Assessment' => 'status-pending',
        default => 'status-active',
    };
}

function badge(string $status): string {
    return '<span class="status-pill ' . h(status_class($status)) . '">' . h($status) . '</span>';
}

function page_heading(string $eyebrow, string $title, string $description, string $actions = ''): string {
    return '<div class="page-heading"><div><div class="eyebrow">' . h($eyebrow) . '</div><h1>' . h($title) . '</h1>' . ($description !== '' ? '<p>' . h($description) . '</p>' : '') . '</div><div class="heading-actions">' . $actions . '</div></div>';
}

function icon(string $name, string $class = ''): string {
    return '<i data-lucide="' . h($name) . '" class="' . h($class) . '"></i>';
}

function visible_projects(bool $includeCompleted = true): array {
    $user = require_login();
    if ($user['role'] === 'hod') {
        $sql = 'SELECT p.*, u.full_name AS manager_name FROM projects p LEFT JOIN users u ON u.id=p.manager_id';
        if (!$includeCompleted) $sql .= " WHERE p.status <> 'Completed'";
        $sql .= ' ORDER BY p.created_at DESC';
        return db()->query($sql)->fetchAll();
    }
    $sql = 'SELECT DISTINCT p.*, u.full_name AS manager_name FROM projects p LEFT JOIN users u ON u.id=p.manager_id LEFT JOIN project_executives pe ON pe.project_id=p.id WHERE (p.manager_id=:uid_manager OR pe.user_id=:uid_exec)';
    if (!$includeCompleted) $sql .= " AND p.status <> 'Completed'";
    $sql .= ' ORDER BY p.created_at DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute(['uid_manager' => $user['id'], 'uid_exec' => $user['id']]);
    return $stmt->fetchAll();
}

function can_access_project(int $projectId): bool {
    $user = require_login();
    if ($user['role'] === 'hod') return true;
    $stmt = db()->prepare('SELECT 1 FROM projects p LEFT JOIN project_executives pe ON pe.project_id=p.id WHERE p.id=? AND (p.manager_id=? OR pe.user_id=?) LIMIT 1');
    $stmt->execute([$projectId, $user['id'], $user['id']]);
    return (bool)$stmt->fetchColumn();
}

function require_project_access(int $projectId): void {
    if (!can_access_project($projectId)) {
        http_response_code(403);
        exit('You do not have access to this project.');
    }
}

function can_manage_project(int $projectId): bool {
    $user = require_login();
    if ($user['role'] === 'hod') return true;
    if ($user['role'] !== 'pm') return false;
    $stmt = db()->prepare('SELECT 1 FROM projects WHERE id=? AND manager_id=?');
    $stmt->execute([$projectId, $user['id']]);
    return (bool)$stmt->fetchColumn();
}

function project_options(?int $selected = null, bool $ownedOnly = false): string {
    $projects = visible_projects();
    if ($ownedOnly && current_user()['role'] === 'pm') $projects = array_values(array_filter($projects, fn($p) => (int)$p['manager_id'] === (int)current_user()['id']));
    $html = '';
    foreach ($projects as $p) $html .= '<option value="' . (int)$p['id'] . '" ' . ((int)$selected === (int)$p['id'] ? 'selected' : '') . '>' . h($p['project_code'] . ' · ' . $p['project_name']) . '</option>';
    return $html;
}

function project_members(int $projectId, array $roles = ['pm','exec']): array {
    require_project_access($projectId);
    $holders = implode(',', array_fill(0, count($roles), '?'));
    $sql = "SELECT DISTINCT u.id,u.full_name,u.role FROM users u WHERE u.account_status='active' AND u.role IN ($holders) AND (u.id=(SELECT manager_id FROM projects WHERE id=?) OR u.id IN (SELECT user_id FROM project_executives WHERE project_id=?)) ORDER BY u.full_name";
    $stmt = db()->prepare($sql);
    $stmt->execute([...$roles, $projectId, $projectId]);
    return $stmt->fetchAll();
}

function log_activity(string $action, string $message, ?int $projectId = null, string $module = 'Workspace'): void {
    $user = current_user();
    if (!$user) return;
    $stmt = db()->prepare('INSERT INTO activity_logs (user_id, project_id, module, action, message, created_at) VALUES (?,?,?,?,?,NOW())');
    $stmt->execute([$user['id'], $projectId, $module, $action, $message]);
}

function create_notification(int $userId, ?int $projectId, string $type, string $title, string $message, string $targetPage): void {
    $stmt = db()->prepare('INSERT INTO notifications (user_id, project_id, type, title, message, target_page, created_at) VALUES (?,?,?,?,?,?,NOW())');
    $stmt->execute([$userId, $projectId, $type, $title, $message, $targetPage]);
}

function notify_project_team(int $projectId, string $type, string $title, string $message, string $targetPage, array $excludeIds = []): void {
    $stmt = db()->prepare('SELECT manager_id FROM projects WHERE id=?');
    $stmt->execute([$projectId]);
    $managerId = (int)($stmt->fetchColumn() ?: 0);
    $stmt = db()->prepare('SELECT user_id FROM project_executives WHERE project_id=?');
    $stmt->execute([$projectId]);
    $ids = array_unique(array_filter(array_merge([$managerId], array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN))), fn($id) => $id > 0 && !in_array($id, $excludeIds, true)));
    $hodIds = db()->query("SELECT id FROM users WHERE role='hod' AND account_status='active'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (array_unique(array_merge($ids, array_map('intval', $hodIds))) as $id) create_notification((int)$id, $projectId, $type, $title, $message, $targetPage);
}

function get_notifications(int $limit = 12): array {
    $user = require_login();
    $stmt = db()->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT ' . max(1, min(50, $limit)));
    $stmt->execute([$user['id']]);
    return $stmt->fetchAll();
}

function notification_count(): int {
    $user = require_login();
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL');
    $stmt->execute([$user['id']]);
    return (int)$stmt->fetchColumn();
}

function render_flash(): string {
    $flash = consume_flash();
    if (!$flash) return '';

    $isError = ($flash['type'] ?? 'success') === 'error';
    $rawMessage = (string)($flash['message'] ?? '');
    $isSignIn = !$isError && str_starts_with(strtolower($rawMessage), 'signed in successfully');
    $variant = $isError ? 'error' : 'success';
    $title = $isError ? 'Action needs attention' : ($isSignIn ? 'Signed in successfully' : 'Success');
    $detail = $isSignIn
        ? (preg_replace('/^Signed in successfully\.\s*/i', '', $rawMessage) ?: $rawMessage)
        : $rawMessage;
    $ariaLive = $isError ? 'assertive' : 'polite';

    if ($isError) {
        $symbol = '<svg class="global-toast__symbol" viewBox="0 0 48 48" aria-hidden="true"><circle class="global-toast__outline" cx="24" cy="24" r="19"/><path class="global-toast__error-mark" d="M17 17l14 14M31 17L17 31"/></svg>';
    } else {
        $symbol = '<svg class="global-toast__symbol" viewBox="0 0 48 48" aria-hidden="true"><circle class="global-toast__outline" cx="24" cy="24" r="19"/><path class="global-toast__check-mark" d="M14 24.5l7 7L34 17"/></svg>';
    }

    return '<section class="global-toast global-toast--' . $variant . '" role="status" aria-live="' . $ariaLive . '" aria-atomic="true" data-global-toast data-toast-duration="6200">'
        . '<span class="global-toast__icon">' . $symbol . '</span>'
        . '<span class="global-toast__copy"><strong class="global-toast__title">' . h($title) . '</strong><span class="global-toast__message">' . h($detail) . '</span></span>'
        . '<button class="global-toast__close" type="button" aria-label="Dismiss notification"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>'
        . '<span class="global-toast__timer" aria-hidden="true"></span></section>';
}

function get_project(int $id): ?array {
    $stmt = db()->prepare('SELECT p.*, u.full_name AS manager_name FROM projects p LEFT JOIN users u ON u.id=p.manager_id WHERE p.id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function get_staff(int $id): ?array {
    $stmt = db()->prepare('SELECT * FROM users WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function random_temp_password(): string {
    return 'ES-' . strtoupper(bin2hex(random_bytes(5))) . '!';
}

function setting_value(string $key, string $default = ''): string {
    $stmt = db()->prepare('SELECT setting_value FROM system_settings WHERE setting_key=?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false ? $default : (string)$value;
}

function set_setting(string $key, string $value): void {
    $stmt = db()->prepare('INSERT INTO system_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
    $stmt->execute([$key, $value]);
}

function format_file_size(int $bytes): string {
    if ($bytes >= 1024 * 1024) return number_format($bytes / (1024 * 1024), 1) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 0) . ' KB';
    return $bytes . ' B';
}
