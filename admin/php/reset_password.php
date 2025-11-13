<?php
// reset_password.php
session_start();
require 'conexion.php';

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$error = '';
$success = '';

if (!$token) {
    die("Token inválido.");
}

// comprobar token válido y no usado
$stmt = $conn->prepare("SELECT pr.id, pr.user_id, pr.expires_at, pr.used, u.usuario, u.email FROM password_resets pr JOIN usuarios u ON u.id_usuario = pr.user_id WHERE pr.token = :token LIMIT 1");
$stmt->execute([':token' => $token]);
$row = $stmt->fetch();

if (!$row) {
    die("Token no encontrado o inválido.");
}
if ($row['used']) {
    die("El token ya fue utilizado.");
}
if (new DateTime() > new DateTime($row['expires_at'])) {
    die("El token ha expirado.");
}

// Si POST -> actualizar contraseña
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass1 = $_POST['password'] ?? '';
    $pass2 = $_POST['password_confirm'] ?? '';
    if ($pass1 === '' || $pass2 === '') {
        $error = "Completa ambos campos.";
    } elseif ($pass1 !== $pass2) {
        $error = "Las contraseñas no coinciden.";
    } elseif (strlen($pass1) < 8) {
        $error = "La contraseña debe tener al menos 8 caracteres.";
    } else {
        // actualizar password_hash en usuarios y marcar token como usado
        $hash = password_hash($pass1, PASSWORD_DEFAULT);
        $conn->beginTransaction();
        try {
            $up = $conn->prepare("UPDATE usuarios SET password_hash = :ph WHERE id_usuario = :uid");
            $up->execute([':ph' => $hash, ':uid' => $row['user_id']]);

            $mark = $conn->prepare("UPDATE password_resets SET used = 1 WHERE id = :id");
            $mark->execute([':id' => $row['id']]);

            $conn->commit();
            $success = "Contraseña actualizada correctamente. Puedes <a href='login.php'>iniciar sesión</a>.";
        } catch (Exception $e) {
            $conn->rollBack();
            $error = "Error al guardar la contraseña. Intenta de nuevo.";
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Cambiar contraseña</title>
<style>
body{font-family:Arial;background:#f6f6f6;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
.card{background:#fff;padding:20px;border-radius:10px;box-shadow:0 6px 18px rgba(0,0,0,0.06);width:420px}
.success{background:#e8f8ee;border-left:6px solid #6fa36f;padding:10px;margin-bottom:10px}
.error{background:#fff1f0;border-left:6px solid #d9534f;padding:10px;margin-bottom:10px}
.input{width:100%;padding:10px;border-radius:6px;border:1px solid #ddd;margin-top:6px}
.btn{background:#4a90e2;color:#fff;padding:10px;border:none;border-radius:6px;margin-top:10px;width:100%;cursor:pointer}
.small{font-size:13px;color:#777;margin-top:8px}
</style>
</head>
<body>
<div class="card">
  <h3>Cambiar contraseña para <?=htmlspecialchars($row['usuario'])?></h3>

  <?php if ($success): ?><div class="success"><?=$success?></div><?php else: ?>
    <?php if ($error): ?><div class="error"><?=htmlspecialchars($error)?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="token" value="<?=htmlspecialchars($token)?>">
      <label>Nueva contraseña</label>
      <input name="password" type="password" class="input" required>
      <label>Confirmar contraseña</label>
      <input name="password_confirm" type="password" class="input" required>
      <button class="btn" type="submit">Guardar nueva contraseña</button>
    </form>
    <div class="small">La contraseña debe tener al menos 8 caracteres.</div>
  <?php endif; ?>
</div>
</body>
</html>