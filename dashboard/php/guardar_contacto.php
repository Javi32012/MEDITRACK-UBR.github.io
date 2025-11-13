<?php
// guardar_contacto.php
session_start();
require 'conexion.php'; // Debe exponer $conn (PDO)

if (!isset($_SESSION['id_usuario'])) {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: registrar_notas.php");
    exit;
}

// CSRF: requerimos que el formulario envíe csrf_token en POST
if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    $_SESSION['flash_msg'] = "Token inválido. Refresca la página e intenta de nuevo.";
    header("Location: registrar_notas.php");
    exit;
}

$id_paciente = isset($_POST['id_paciente']) ? intval($_POST['id_paciente']) : 0;
$nombreContacto = trim($_POST['nombre_contacto'] ?? '');
$telefonoContacto = trim($_POST['telefono_contacto'] ?? '');

if ($id_paciente <= 0 || $nombreContacto === '' || $telefonoContacto === '') {
    $_SESSION['flash_msg'] = "Datos incompletos. Por favor completa nombre y teléfono del contacto.";
    header("Location: registrar_notas.php?paciente=" . ($id_paciente ?: ''));
    exit;
}

try {
    if (!isset($conn) || !($conn instanceof PDO)) {
        throw new Exception("Error de configuración de la base de datos.");
    }

    // Verificar que exista paciente
    $p = $conn->prepare("SELECT id_paciente FROM pacientes WHERE id_paciente = :id LIMIT 1");
    $p->execute([':id' => $id_paciente]);
    if (!$p->fetch(PDO::FETCH_ASSOC)) {
        $_SESSION['flash_msg'] = "Paciente no encontrado.";
        header("Location: registrar_notas.php");
        exit;
    }

    // Opcional: verificar que el especialista tenga relación con el paciente (al menos 1 cita válida).
    $check = $conn->prepare("
        SELECT COUNT(*) as cnt FROM citas
        WHERE fk_id_paciente = :id_pac
          AND fk_id_especialista = :id_esp
    ");
    $check->execute([':id_pac' => $id_paciente, ':id_esp' => $_SESSION['id_usuario']]);
    $cnt = (int)($check->fetchColumn() ?? 0);

    if ($cnt === 0) {
        // Si prefieres permitir actualización sin citas, comenta este bloque.
        $_SESSION['flash_msg'] = "No tiene citas con este paciente. No se puede actualizar el contacto desde aquí.";
        header("Location: registrar_notas.php?paciente=" . $id_paciente);
        exit;
    }

    // Actualizar contacto
    $stmt = $conn->prepare("
        UPDATE pacientes
        SET nombre_de_contacto_de_emergencia = :nombre,
            numero_de_contacto_de_emergencia = :telefono
        WHERE id_paciente = :id
    ");
    $stmt->execute([
        ':nombre' => $nombreContacto,
        ':telefono' => $telefonoContacto,
        ':id' => $id_paciente
    ]);

    $_SESSION['flash_msg'] = "Contacto de emergencia actualizado.";
    header("Location: registrar_notas.php?paciente=" . $id_paciente);
    exit;

} catch (Exception $e) {
    error_log("guardar_contacto.php error: " . $e->getMessage());
    $_SESSION['flash_msg'] = "Error al actualizar contacto. Inténtalo de nuevo.";
    header("Location: registrar_notas.php?paciente=" . ($id_paciente ?: ''));
    exit;
}