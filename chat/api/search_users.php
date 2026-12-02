<?php
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
json_require_login();
$me = current_user();
$pdo = get_db();

$q = trim($_GET['q'] ?? '');
if ($q === '') {
    echo json_encode(['users' => []]);
    exit;
}

$stmt = $pdo->prepare("SELECT id, username, display_name, avatar_color, avatar_photo FROM users WHERE username LIKE ? AND id != ? LIMIT 15");
$stmt->execute(['%' . $q . '%', $me['id']]);
$users = $stmt->fetchAll();
foreach ($users as &$u) {
    $u['show_name'] = $u['display_name'] ?: $u['username'];
    $u['initials'] = initials($u['show_name']);
}
unset($u);
echo json_encode(['users' => $users]);
