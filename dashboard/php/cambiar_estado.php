<?php
// cambiar_estado.php
header('Content-Type: application/json; charset=utf-8');
session_start();
require 'conexion.php';

if (!isset($_SESSION['id_usuario'])) {
    echo json_encode(['ok' => false, 'msg' => 'No autorizado.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'msg' => 'Método no permitido.']);
    exit;
}

// CSRF
$csrf = $_POST['csrf_token'] ?? '';
if (empty($csrf) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf)) {
    echo json_encode(['ok' => false, 'msg' => 'Token inválido.']);
    exit;
}

$id_cita = isset($_POST['id_cita']) ? intval($_POST['id_cita']) : 0;
$nuevo_estado = trim($_POST['nuevo_estado'] ?? '');

$allowed_states = [
    'programado' => 'Programado',
    'asistio' => 'Asistió',
    'no-se-presento' => 'No se presentó',
    'cancelado' => 'Cancelado',
    'reprogramado' => 'Reprogramado'
];

if ($id_cita <= 0 || $nuevo_estado === '' || !array_key_exists($nuevo_estado, $allowed_states)) {
    echo json_encode(['ok' => false, 'msg' => 'Datos inválidos.']);
    exit;
}

try {
    if (!isset($conn) || !($conn instanceof PDO)) {
        throw new Exception("DB no disponible");
    }

    // Verificar que la cita exista y pertenezca al especialista logueado
    $q = $conn->prepare("SELECT fk_id_especialista FROM citas WHERE id_cita = :id LIMIT 1");
    $q->execute([':id' => $id_cita]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        echo json_encode(['ok' => false, 'msg' => 'Cita no encontrada.']);
        exit;
    }
    if ((int)$row['fk_id_especialista'] !== (int)$_SESSION['id_usuario']) {
        echo json_encode(['ok' => false, 'msg' => 'No tiene permiso para modificar esta cita.']);
        exit;
    }

    // Actualizar estado
    $u = $conn->prepare("UPDATE citas SET estado = :estado WHERE id_cita = :id");
    $u->execute([':estado' => $nuevo_estado, ':id' => $id_cita]);

    echo json_encode(['ok' => true, 'msg' => 'Estado actualizado.']);
    exit;

} catch (Exception $e) {
    error_log("cambiar_estado.php error: " . $e->getMessage());
    echo json_encode(['ok' => false, 'msg' => 'Error del servidor.']);
    exit;
}