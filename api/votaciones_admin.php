<?php
// api/votaciones_admin.php — Endpoint auxiliar para el panel admin
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['error' => 'No autorizado']); exit;
}

$action = $_GET['action'] ?? '';

if ($action === 'get_preguntas') {
    $vid = (int)($_GET['id'] ?? 0);

    $stmt = $conn->prepare("SELECT * FROM votacion_preguntas WHERE votacion_id = ? ORDER BY orden ASC, id ASC");
    $stmt->execute([$vid]);
    $preguntas_raw = $stmt->fetchAll();

    $preguntas = [];
    foreach ($preguntas_raw as $p) {
        $stmt2 = $conn->prepare("SELECT texto FROM votacion_opciones WHERE pregunta_id = ? ORDER BY orden ASC");
        $stmt2->execute([$p['id']]);
        $opciones = array_column($stmt2->fetchAll(), 'texto');
        $preguntas[] = [
            'texto'   => $p['pregunta'],
            'imagen'  => $p['imagen'] ?? '',   // ← nuevo campo
            'opciones'=> $opciones
        ];
    }

    echo json_encode(['preguntas' => $preguntas]);
    exit;
}

echo json_encode(['error' => 'Acción desconocida']);
