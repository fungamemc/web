<?php
require_once __DIR__ . '/db.php';

function current_user() {
    if (!isset($_SESSION['user_id'])) return null;
    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'],
        'is_admin' => $_SESSION['is_admin'] ?? false,
    ];
}

function require_login() {
    if (!current_user()) {
        header('Location: login.php');
        exit;
    }
    touch_last_seen($_SESSION['user_id']);
}

function require_admin() {
    $u = current_user();
    if (!$u || !$u['is_admin']) {
        header('Location: login.php');
        exit;
    }
}

function json_require_login() {
    if (!current_user()) {
        http_response_code(401);
        echo json_encode(['error' => 'No autenticado']);
        exit;
    }
    touch_last_seen($_SESSION['user_id']);
}

function h($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

// Iniciales para el avatar (hasta 2 letras)
function initials($name) {
    $name = trim($name);
    if ($name === '') return '?';
    $parts = preg_split('/\s+/', $name);
    if (count($parts) >= 2) {
        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return mb_strtoupper(mb_substr($name, 0, 2));
}

// Actualiza la marca de "última conexión" del usuario autenticado
function touch_last_seen($userId) {
    $pdo = get_db();
    $stmt = $pdo->prepare("UPDATE users SET last_seen_at = NOW() WHERE id = ?");
    $stmt->execute([$userId]);
}

// ¿Hay bloqueo entre dos usuarios en cualquier dirección?
function block_status($pdo, $userA, $userB) {
    $stmt = $pdo->prepare("SELECT blocker_id FROM user_blocks WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)");
    $stmt->execute([$userA, $userB, $userB, $userA]);
    $rows = $stmt->fetchAll();
    $iBlocked = false;
    $blockedByOther = false;
    foreach ($rows as $r) {
        if ((int)$r['blocker_id'] === (int)$userA) $iBlocked = true;
        if ((int)$r['blocker_id'] === (int)$userB) $blockedByOther = true;
    }
    return ['i_blocked' => $iBlocked, 'blocked_by_other' => $blockedByOther];
}

// Texto de "en línea" / "última vez ..." a partir de last_seen_at
function presence_text($lastSeenAt) {
    if (!$lastSeenAt) return null;
    $diff = time() - strtotime($lastSeenAt);
    if ($diff < 25) return ['online' => true, 'text' => 'en línea'];
    if ($diff < 60) return ['online' => false, 'text' => 'últ. vez hace un momento'];
    if ($diff < 3600) return ['online' => false, 'text' => 'últ. vez hace ' . floor($diff / 60) . ' min'];
    if ($diff < 86400) return ['online' => false, 'text' => 'últ. vez hace ' . floor($diff / 3600) . ' h'];
    return ['online' => false, 'text' => 'últ. vez el ' . date('d/m/Y', strtotime($lastSeenAt))];
}
