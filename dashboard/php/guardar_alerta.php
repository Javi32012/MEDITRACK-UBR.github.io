<?php
// guardar_alerta.php
session_start();
require 'conexion.php';

if (!isset($_SESSION['id_usuario'])) {
    header("Location: login.php");
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: registrar_notas.php");
    exit;
}

// CSRF
if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    $_SESSION['flash_msg'] = "Token inválido. Refresca la página e intenta de nuevo.";
    header("Location: registrar_notas.php");
    exit;
}

$id_paciente = isset($_POST['id_paciente']) ? intval($_POST['id_paciente']) : 0;
$clave_alerta = trim($_POST['clave_alerta'] ?? '');
$valor_alerta = trim($_POST['valor_alerta'] ?? '');

if ($id_paciente <= 0 || $clave_alerta === '' || $valor_alerta === '') {
    $_SESSION['flash_msg'] = "Completa clave y valor de la alerta.";
    header("Location: registrar_notas.php?paciente=" . ($id_paciente ?: ''));
    exit;
}

try {
    if (!isset($conn) || !($conn instanceof PDO)) {
        throw new Exception("DB no disponible");
    }

    // Verificar paciente existe
    $p = $conn->prepare("SELECT id_paciente FROM pacientes WHERE id_paciente = :id LIMIT 1");
    $p->execute([':id' => $id_paciente]);
    if (!$p->fetch(PDO::FETCH_ASSOC)) {
        $_SESSION['flash_msg'] = "Paciente no encontrado.";
        header("Location: registrar_notas.php");
        exit;
    }

    // Insertar alerta (activo = 1)
    $ins = $conn->prepare("
        INSERT INTO banderas_paciente (fk_id_paciente, clave_bandera, valor_bandera, activo, creado_por)
        VALUES (:pac, :clave, :valor, 1, :user)
    ");
    $ins->execute([
        ':pac' => $id_paciente,
        ':clave' => $clave_alerta,
        ':valor' => $valor_alerta,
        ':user' => $_SESSION['id_usuario']
    ]);

    $_SESSION['flash_msg'] = "Alerta guardada correctamente.";
    header("Location: registrar_notas.php?paciente=" . $id_paciente);
    exit;

} catch (Exception $e) {
    error_log("guardar_alerta.php error: " . $e->getMessage());
    $_SESSION['flash_msg'] = "Error al guardar alerta.";
    header("Location: registrar_notas.php?paciente=" . ($id_paciente ?: ''));
    exit;
}