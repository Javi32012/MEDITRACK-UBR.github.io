<?php
// forgot_password.php
session_start();
require 'conexion.php';

$info = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? ''); // puede ser usuario o email
    if ($identifier === '') {
        $error = "Ingresa tu usuario o correo.";
    } else {
        // buscar usuario por usuario o email
        $stmt = $conn->prepare("SELECT id_usuario, usuario, email FROM usuarios WHERE usuario = :id OR email = :id LIMIT 1");
        $stmt->execute([':id' => $identifier]);
        $user = $stmt->fetch();

        if (!$user) {
            // Por seguridad, no revelar si existe o no. Mostrar mensaje genérico.
            $info = "Si el usuario/correo existe, recibirás un correo con instrucciones.";
        } else {
            // crear token seguro
            $token = bin2hex(random_bytes(32));
            $expires = (new DateTime())->add(new DateInterval('PT1H'))->format('Y-m-d H:i:s'); // 1 hora

            // insertar token
            $ins = $conn->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (:uid, :token, :exp)");
            $ins->execute([':uid' => $user['id_usuario'], ':token' => $token, ':exp' => $expires]);

            // construir link (ajusta host/ruta)
            $host = $_SERVER['HTTP_HOST'];
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $resetLink = $protocol . '://' . $host . '/reset_password.php?token=' . $token;

            // enviar correo (ajusta encabezados y contenido)
            $to = $user['email'];
            $subject = "Recuperación de contraseña - UBR";
            $message = "Hola " . $user['usuario'] . ",\n\n";
            $message .= "Has solicitado restablecer tu contraseña. Haz clic en el enlace o cópialo en tu navegador:\n\n";
            $message .= $resetLink . "\n\n";
            $message .= "El enlace expira en 1 hora.\n\nSi no solicitaste este cambio, ignora este correo.\n";
            $headers = "From: no-reply@tu-dominio.com\r\n";
            // mail(): en muchos servidores no funciona sin configuración; en producción usar PHPMailer+SMTP.
            @mail($to, $subject, $message, $headers);

            $info = "Si el usuario/correo existe, recibirás un correo con instrucciones.";
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Recuperar contraseña</title>
<style>
body{font-family:Arial;background:#f6f6f6;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
.card{background:#fff;padding:20px;border-radius:10px;box-shadow:0 6px 18px rgba(0,0,0,0.06);width:420px}
.success{background:#e8f8ee;border-left:6px solid #6fa36f;padding:10px;margin-bottom:10px}
.error{background:#fff1f0;border-left:6px solid #d9534f;padding:10px;margin-bottom:10px}
.input{width:100%;padding:10px;border-radius:6px;border:1px solid #ddd}
.btn{background:#4a90e2;color:#fff;padding:10px;border:none;border-radius:6px;margin-top:10px;width:100%;cursor:pointer}
.small{font-size:13px;color:#777;margin-top:8px}
</style>
</head>
<body>
<div class="card">
  <h3>Recuperar contraseña</h3>
  <?php if ($info): ?><div class="success"><?=htmlspecialchars($info)?></div><?php endif; ?>
  <?php if ($error): ?><div class="error"><?=htmlspecialchars($error)?></div><?php endif; ?>

  <form method="post">
    <label>Usuario o correo</label>
    <input name="identifier" class="input" placeholder="usuario o correo" required>
    <button class="btn" type="submit">Enviar enlace de recuperación</button>
  </form>
  <div class="small">Te llegará (si existe) un correo con un enlace para cambiar la contraseña.</div>
</div>
</body>
</html>