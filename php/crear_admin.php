<?php
// crear_admin.php
// Uso: colocar en admin/php/ y abrir por navegador una sola vez.
// Crea o actualiza el usuario 'admin' con contraseña 'admin' y email indicado.

ini_set('display_errors',1);
ini_set('display_startup_errors',1);
error_reporting(E_ALL);

require __DIR__ . '/conexion.php'; // ajusta si tu conexion.php está en otra ruta

// Datos del admin que quieres crear
$username = 'admin';
$password_plain = 'admin'; // contraseña temporal: cambia luego
$email = 'javier2aisc@gmail.com';

try {
    // validar conexión
    if (!isset($conn) || !($conn instanceof PDO)) {
        throw new Exception('Conexion PDO no encontrada en conexion.php');
    }

    // generar hash seguro
    $password_hash = password_hash($password_plain, PASSWORD_DEFAULT);
    if ($password_hash === false) throw new Exception('Error al hashear la contraseña');

    // comprobar si ya existe (por usuario o email)
    $stmt = $conn->prepare("SELECT id_usuario FROM usuarios WHERE usuario = :usuario OR email = :email LIMIT 1");
    $stmt->execute([':usuario' => $username, ':email' => $email]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        // actualizar
        $upd = $conn->prepare("UPDATE usuarios SET usuario = :usuario, password_hash = :ph, email = :email WHERE id_usuario = :id");
        $upd->execute([':usuario' => $username, ':ph' => $password_hash, ':email' => $email, ':id' => $row['id_usuario']]);
        echo "Usuario existente actualizado correctamente. Usuario: {$username} — Email: {$email}";
    } else {
        // insertar
        $ins = $conn->prepare("INSERT INTO usuarios (usuario, password_hash, email) VALUES (:usuario, :ph, :email)");
        $ins->execute([':usuario' => $username, ':ph' => $password_hash, ':email' => $email]);
        echo "Usuario admin creado correctamente. Usuario: {$username} — Email: {$email}";
    }

    echo "\n\n¡Recuerda eliminar este archivo (crear_admin.php) después de usarlo!";
    echo "\nCambia la contraseña lo antes posible desde el panel o usando la función de restablecimiento por correo.";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
    // en producción no muestres el mensaje completo
}