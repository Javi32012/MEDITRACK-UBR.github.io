<?php
// login.php
session_start();
require 'conexion.php';

if (isset($_SESSION['admin_usuario'])) {
    header("Location: panel_del_administrador.php");
    exit;
}

$error = '';
// simple rate limiting por sesión (puedes mejorar/usar redis)
if (!isset($_SESSION['login_attempts'])) $_SESSION['login_attempts'] = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_SESSION['login_attempts'] >= 6) {
        $error = "Demasiados intentos. Intenta más tarde.";
    } else {
        $usuario = trim($_POST['usuario'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($usuario === '' || $password === '') {
            $error = "Completa usuario y contraseña.";
        } else {
            $stmt = $conn->prepare("SELECT id_usuario, usuario, password_hash, email FROM usuarios WHERE usuario = :usuario LIMIT 1");
            $stmt->execute([':usuario' => $usuario]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                // Login OK
                session_regenerate_id(true);
                $_SESSION['admin_usuario'] = $user['usuario'];
                $_SESSION['admin_id'] = $user['id_usuario'];
                // opcional: hora login
                $_SESSION['login_at'] = date('Y-m-d H:i:s');
                header("Location: panel_del_administrador.php");
                exit;
            } else {
                $_SESSION['login_attempts']++;
                $error = "Usuario o contraseña incorrectos.";
            }
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login Administrador</title>
<style>
:root {
    --beige: #c8b89b; --gris-claro: #bfbfbf; --gris-medio: #8f8f8f;
    --gris-oscuro: #4a4a4a; --blanco-roto: #f9f9f9; --verde: #6fa36f;
    --rojo: #d9534f; --azul: #4a90e2;
}
body{font-family:Arial,Helvetica,sans-serif;background:linear-gradient(135deg,var(--beige),var(--blanco-roto));display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
.card{background:var(--blanco-roto);padding:28px;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,0.12);width:360px}
h2{color:var(--gris-oscuro);margin:0 0 14px}
label{display:block;margin-top:8px;color:var(--gris-oscuro);font-weight:600}
.input{width:100%;padding:10px;border:1px solid #ddd;border-radius:8px;margin-top:6px}
.btn{width:100%;padding:10px;border-radius:8px;border:none;background:var(--azul);color:#fff;margin-top:12px;cursor:pointer}
.alert{background:var(--rojo);color:#fff;padding:8px;border-radius:6px;margin-bottom:10px}
.links{margin-top:8px;text-align:right}
.links a{color:var(--azul);text-decoration:none;font-size:14px}
.small{font-size:13px;color:var(--gris-medio);margin-top:6px}
</style>
</head>
<body>
<div class="card">
  <h2>Iniciar sesión - Administrador</h2>

  <?php if ($error): ?>
    <div class="alert"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="post" autocomplete="off">
    <label for="usuario">Usuario</label>
    <input id="usuario" name="usuario" class="input" required>

    <label for="password">Contraseña</label>
    <input id="password" name="password" type="password" class="input" required>

    <button class="btn" type="submit">Entrar</button>
  </form>

  <div class="links">
    <a href="forgot_password.php">¿Olvidaste tu contraseña?</a>
  </div>
  <div class="small">Inicia sesión con tu usuario administrativo.</div>
</div>
</body>
</html>