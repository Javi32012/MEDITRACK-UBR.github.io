<?php
session_start();
require 'conexion.php';

// Opcional: mostrar errores en desarrollo (comentar en producción)
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Saneamos entradas
    $usuario = isset($_POST['usuario']) ? trim($_POST['usuario']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    // Consulta segura
    $stmt = $conn->prepare("SELECT id_usuario, password_hash, nombre, apellido FROM especialistas WHERE usuario = :usuario AND is_active = 1 LIMIT 1");
    $stmt->execute([':usuario' => $usuario]);
    $especialista = $stmt->fetch(PDO::FETCH_ASSOC);

    $login_ok = false;

    if ($especialista) {
        $dbHash = $especialista['password_hash'];

        // 1) Intentamos con bcrypt / password_verify
        if (!empty($dbHash) && password_get_info($dbHash)['algo'] !== 0) {
            if (password_verify($password, $dbHash)) {
                $login_ok = true;
                // Si bcrypt necesita rehash (cost cambiado), actualizamos
                if (password_needs_rehash($dbHash, PASSWORD_DEFAULT)) {
                    $nuevoHash = password_hash($password, PASSWORD_DEFAULT);
                    $upd = $conn->prepare("UPDATE especialistas SET password_hash = :h WHERE id_usuario = :id");
                    $upd->execute([':h' => $nuevoHash, ':id' => $especialista['id_usuario']]);
                }
            }
        } 

        // 2) Si no era bcrypt o falló, intentamos SHA-256 legacy
        if (!$login_ok && !empty($dbHash)) {
            $sha256 = hash('sha256', $password);
            // Usamos hash_equals para comparación segura
            if (hash_equals($sha256, $dbHash)) {
                $login_ok = true;
                // Migramos a bcrypt automáticamente
                $nuevoHash = password_hash($password, PASSWORD_DEFAULT);
                $upd = $conn->prepare("UPDATE especialistas SET password_hash = :h WHERE id_usuario = :id");
                $upd->execute([':h' => $nuevoHash, ':id' => $especialista['id_usuario']]);
            }
        }
    }

    if ($login_ok) {
        // Iniciar sesión y redirigir
        $_SESSION['id_usuario'] = $especialista['id_usuario'];
        $_SESSION['nombre'] = $especialista['nombre'];
        $_SESSION['apellido'] = $especialista['apellido'];
        header("Location: registrar_notas.php");
        exit;
    } else {
        $error = "Usuario o contraseña incorrectos";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login Especialista</title>
<style>
:root {
    --beige: #c8b89b;
    --gris-claro: #e5e5e5;
    --gris-medio: #8f8f8f;
    --gris-oscuro: #4a4a4a;
    --blanco-roto: #f9f9f9;
    --verde: #6fa36f;
    --verde-oscuro: #4e7c4e;
    --rojo: #d9534f;
    --rojo-oscuro: #c0392b;
    --azul: #4a90e2;
    --azul-oscuro: #357abd;
    --sombra: rgba(0, 0, 0, 0.15);
}

body {
    font-family: Arial, sans-serif;
    background-color: var(--gris-claro);
    display: flex;
    justify-content: center;
    align-items: center;
    height: 100vh;
    margin: 0;
}

.login-container {
    background-color: var(--blanco-roto);
    padding: 40px;
    border-radius: 12px;
    box-shadow: 0 8px 20px var(--sombra);
    width: 320px;
    text-align: center;
}

h2 {
    color: var(--gris-oscuro);
    margin-bottom: 30px;
}

input[type="text"], input[type="password"] {
    width: 100%;
    padding: 12px 15px;
    margin: 10px 0;
    border: 1px solid var(--gris-medio);
    border-radius: 8px;
    background-color: var(--gris-claro);
    font-size: 16px;
    transition: border 0.3s;
}

input[type="text"]:focus, input[type="password"]:focus {
    border-color: var(--azul);
    outline: none;
}

button {
    width: 100%;
    padding: 12px;
    background-color: var(--verde);
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    cursor: pointer;
    transition: background-color 0.3s;
}

button:hover {
    background-color: var(--verde-oscuro);
}

.error {
    color: var(--rojo);
    margin-bottom: 15px;
    font-weight: bold;
}
</style>
</head>
<body>
<div class="login-container">
    <h2>Login Especialista</h2>
    <?php if(isset($error)) echo "<p class='error'>$error</p>"; ?>
    <form method="post" autocomplete="off">
        <input type="text" name="usuario" placeholder="Usuario" required>
        <input type="password" name="password" placeholder="Contraseña" required>
        <button type="submit">Iniciar sesión</button>
    </form>
</div>
</body>
</html>
