<?php
session_start();
require 'conexion.php';

// Si ya hay sesión activa → redirigir
if (isset($_SESSION['usuario'])) {
    header("Location: inicio.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario']);
    $password = trim($_POST['password']);

    $stmt = $conn->prepare("SELECT id_usuario, usuario, password_hash FROM usuarios WHERE usuario = :usuario LIMIT 1");
    $stmt->bindParam(':usuario', $usuario);
    $stmt->execute();

    if ($stmt->rowCount() > 0) {
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (password_verify($password, $user['password_hash'])) {
            $_SESSION['usuario'] = $user['usuario'];
            $_SESSION['user_id'] = $user['id_usuario'];
            header("Location: inicio.php");
            exit;
        } else {
            $error = "Contraseña incorrecta.";
        }
    } else {
        $error = "Usuario no encontrado.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login Recepción</title>
<style>
:root {
    --beige: #c8b89b;
    --gris-claro: #bfbfbf;
    --gris-medio: #8f8f8f;
    --gris-oscuro: #4a4a4a;
    --blanco-roto: #f9f9f9;
    --verde: #6fa36f;
    --rojo: #d9534f;
    --azul: #4a90e2;
}
body {
    font-family: 'Segoe UI', sans-serif;
    background: linear-gradient(135deg, var(--beige) 0%, var(--blanco-roto) 100%);
    display: flex;
    justify-content: center;
    align-items: center;
    height: 100vh;
    margin: 0;
}
.card {
    background: var(--blanco-roto);
    border: 2px solid var(--gris-claro);
    box-shadow: 0 8px 24px rgba(0,0,0,0.15);
    border-radius: 12px;
    padding: 32px 28px;
    width: 320px;
    text-align: center;
}
h2 {
    margin-bottom: 20px;
    color: var(--gris-oscuro);
}
label {
    display: block;
    text-align: left;
    color: var(--gris-oscuro);
    font-weight: 600;
    margin-top: 10px;
}
.input {
    width: 100%;
    padding: 10px;
    border: 1px solid var(--gris-medio);
    border-radius: 6px;
    margin-top: 4px;
    background: #fff;
    color: var(--gris-oscuro);
    transition: border-color 0.3s;
}
.input:focus {
    border-color: var(--azul);
    outline: none;
}
.btn {
    width: 100%;
    background: var(--azul);
    color: white;
    border: none;
    padding: 10px;
    font-size: 16px;
    border-radius: 6px;
    margin-top: 16px;
    cursor: pointer;
    transition: background 0.3s;
}
.btn:hover {
    background: var(--verde);
}
.alert {
    background: var(--rojo);
    color: white;
    padding: 8px;
    border-radius: 6px;
    margin-bottom: 10px;
    font-size: 14px;
}
</style>
</head>
<body>
<div class="card">
    <h2>Iniciar Sesión</h2>

    <?php if (!empty($error)): ?>
        <div class="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <label for="usuario">Usuario</label>
        <input type="text" id="usuario" name="usuario" class="input" required>

        <label for="password">Contraseña</label>
        <input type="password" id="password" name="password" class="input" required>

        <button type="submit" class="btn">Entrar</button>
    </form>
</div>
</body>
</html>
