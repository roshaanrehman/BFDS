<?php
// ============================================================
// includes/auth.php — Authentication & session helpers
// ============================================================
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => false,   // set true on HTTPS
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/db.php';

// ── Require login ────────────────────────────────────────────
function requireLogin(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ../index.php');
        exit;
    }
}

// ── Require admin role ───────────────────────────────────────
function requireAdmin(): void {
    requireLogin();
    if ($_SESSION['role'] !== 'Admin') {
        header('Location: ../pages/dashboard.php?error=access_denied');
        exit;
    }
}

// ── Current user helpers ─────────────────────────────────────
function currentUserId(): int   { return (int)($_SESSION['user_id'] ?? 0); }
function currentUserRole(): string { return $_SESSION['role'] ?? ''; }
function currentUserName(): string { return $_SESSION['full_name'] ?? 'Unknown'; }
function isAdmin(): bool        { return currentUserRole() === 'Admin'; }

// ── Login ────────────────────────────────────────────────────
function attemptLogin(string $username, string $password): array {
    $db  = getDB();
    $username = trim($username);

    // Lock check
    $stmt = $db->prepare("SELECT * FROM USERS WHERE Username = ? AND Is_Active = 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user) return ['ok' => false, 'msg' => 'Invalid username or password.'];

    if ($user['Locked_Until'] && strtotime($user['Locked_Until']) > time()) {
        return ['ok' => false, 'msg' => 'Account locked. Try again after ' . $user['Locked_Until'] . '.'];
    }

    if (!password_verify($password, $user['Password_Hash'])) {
        $attempts = $user['Login_Attempts'] + 1;
        $lockUntil = $attempts >= 5 ? date('Y-m-d H:i:s', strtotime('+15 minutes')) : null;
        $upd = $db->prepare("UPDATE USERS SET Login_Attempts = ?, Locked_Until = ? WHERE User_ID = ?");
        $upd->execute([$attempts, $lockUntil, $user['User_ID']]);
        $remaining = max(0, 5 - $attempts);
        return ['ok' => false, 'msg' => "Invalid password. $remaining attempt(s) remaining before lockout."];
    }

    // Reset attempts, record login
    $upd = $db->prepare("UPDATE USERS SET Login_Attempts = 0, Locked_Until = NULL, Last_Login = NOW() WHERE User_ID = ?");
    $upd->execute([$user['User_ID']]);

    // Set session
    session_regenerate_id(true);
    $_SESSION['user_id']   = $user['User_ID'];
    $_SESSION['username']  = $user['Username'];
    $_SESSION['full_name'] = $user['Full_Name'];
    $_SESSION['role']      = $user['Role'];
    $_SESSION['email']     = $user['Email'];

    auditLog($user['User_ID'], 'LOGIN', 'Authentication', null, 'Logged in successfully');
    return ['ok' => true];
}

// ── Logout ───────────────────────────────────────────────────
function logout(): void {
    auditLog(currentUserId(), 'LOGOUT', 'Authentication', null, 'Logged out');
    session_unset();
    session_destroy();
    header('Location: ../index.php');
    exit;
}

// ── Audit log ────────────────────────────────────────────────
function auditLog(int $userId = 0, string $action = '', string $module = '', ?int $recordId = null, string $newValue = ''): void {
    try {
        $db   = getDB();
        $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $uid  = $userId ?: null;
        $stmt = $db->prepare("INSERT INTO AUDIT_LOG (User_ID, Action, Module, Record_ID, New_Value, IP_Address) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$uid, $action, $module, $recordId, $newValue, $ip]);
    } catch (Exception $e) { /* never crash on audit */ }
}

// ── CSRF ─────────────────────────────────────────────────────
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function verifyCsrf(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die(json_encode(['error' => 'CSRF token mismatch.']));
    }
}

// ── Input sanitizer ──────────────────────────────────────────
function clean(string $val): string {
    return htmlspecialchars(strip_tags(trim($val)), ENT_QUOTES, 'UTF-8');
}
function cleanInt(mixed $val): int {
    return (int) filter_var($val, FILTER_SANITIZE_NUMBER_INT);
}
function cleanDecimal(mixed $val): float {
    return (float) filter_var($val, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
}

// ── JSON response helper ─────────────────────────────────────
function jsonResponse(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
