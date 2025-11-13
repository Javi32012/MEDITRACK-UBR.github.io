<?php
// admin/php/insertar_especialista.php
// Espera POST: nombre, apellido, fecha_de_nacimiento, cedula_profesional, especialidad, email, usuario, password
// Responde JSON: { success: bool, message: string }

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors',1);
ini_set('display_startup_errors',1);
error_reporting(E_ALL);

try {
    require __DIR__ . '/conexion.php'; // debe exponer $conn (PDO)
    if (!isset($conn) || !($conn instanceof PDO)) {
        http_response_code(500);
        echo json_encode(['success'=>false,'message'=>'Error de configuración: conexion.php debe crear $conn como PDO.']);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success'=>false,'message'=>'Método no permitido']);
        exit;
    }

    // Obtener y sanitizar
    $nombre = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $fecha_de_nacimiento = trim($_POST['fecha_de_nacimiento'] ?? '');
    $cedula = trim($_POST['cedula_profesional'] ?? '');
    $especialidad = intval($_POST['especialidad'] ?? 0);
    $email = trim($_POST['email'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validaciones básicas
    if ($nombre === '' || $apellido === '' || $fecha_de_nacimiento === '' || $cedula === '' ||
        $especialidad <= 0 || $email === '' || $usuario === '' || $password === '') {
        http_response_code(400);
        echo json_encode(['success'=>false,'message'=>'Faltan campos obligatorios.']);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['success'=>false,'message'=>'Correo no válido.']);
        exit;
    }

    if (strlen($password) < 6) {
        http_response_code(400);
        echo json_encode(['success'=>false,'message'=>'La contraseña debe tener al menos 6 caracteres.']);
        exit;
    }

    // Comprobar duplicados: usuario o email en tabla especialistas
    $stmt = $conn->prepare("SELECT id_usuario, usuario, email FROM especialistas WHERE usuario = :usuario OR email = :email LIMIT 1");
    $stmt->execute([':usuario' => $usuario, ':email' => $email]);
    $ex = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($ex) {
        if ($ex['usuario'] === $usuario) {
            http_response_code(409);
            echo json_encode(['success'=>false,'message'=>'El nombre de usuario ya existe.']);
            exit;
        }
        if ($ex['email'] === $email) {
            http_response_code(409);
            echo json_encode(['success'=>false,'message'=>'El correo ya está registrado.']);
            exit;
        }
    }

    // Hashear contraseña
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    if ($password_hash === false) {
        http_response_code(500);
        echo json_encode(['success'=>false,'message'=>'Error al procesar la contraseña.']);
        exit;
    }

    // Insertar en especialistas dentro de transacción
    $conn->beginTransaction();
    $sql = "INSERT INTO especialistas (usuario, nombre, apellido, fecha_de_nacimiento, cedula_profesional, fk_id_especialidad, email, password_hash, is_active)
            VALUES (:usuario, :nombre, :apellido, :fecnac, :cedula, :esp, :email, :pass, 1)";
    $stmt = $conn->prepare($sql);
    $ok = $stmt->execute([
        ':usuario' => $usuario,
        ':nombre' => $nombre,
        ':apellido' => $apellido,
        ':fecnac' => $fecha_de_nacimiento,
        ':cedula' => $cedula,
        ':esp' => $especialidad,
        ':email' => $email,
        ':pass' => $password_hash
    ]);
    if (!$ok) {
        $conn->rollBack();
        http_response_code(500);
        echo json_encode(['success'=>false,'message'=>'Error al guardar en la base de datos.']);
        exit;
    }
    $newId = $conn->lastInsertId();
    $conn->commit();

    echo json_encode(['success'=>true,'message'=>'Especialista registrado correctamente.','id'=>$newId]);
    exit;

} catch (Exception $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) $conn->rollBack();
    http_response_code(500);
    error_log("insertar_especialista error: ".$e->getMessage());
    echo json_encode(['success'=>false,'message'=>'Error del servidor: '.$e->getMessage()]);
    exit;
}