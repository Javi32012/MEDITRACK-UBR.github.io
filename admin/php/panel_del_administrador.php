<?php
// panel_del_administrador.php  (colócalo en admin/ o admin/php/ según tu estructura)
// Protegido por sesión

session_start();
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}
$admin_usuario = $_SESSION['admin_usuario'] ?? 'Administrador';
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Panel del Administrador</title>
  <link rel="stylesheet" href="../css/panel_del_administrador.css">
</head>
<body>
  <header class="header">
    <div class="header-title">UBR DIF - Panel del Administrador</div>
    <div class="header-right">
      <span class="badge">Sesión: <?= htmlspecialchars($admin_usuario) ?></span>
      <a class="logout" href="logout.php">Cerrar sesión</a>
    </div>
  </header>

  <main class="container">
    <nav class="nav">
      <button id="btnRegistrarEspecialista" class="btn primary">Registrar Especialista</button>
      <button id="btnCambiarHorarios" class="btn">Cambiar horarios</button>
    </nav>

    <!-- Paneles -->
    <section id="panel_form_especialista" class="panel hidden">
      <form id="formulario_especialista" action="insertar_especialista.php" method="post" onsubmit="return false;">
        <h2>Datos del Especialista</h2>
        <div class="row">
          <label>Nombre*</label><input id="nombre" name="nombre" type="text" required>
          <label>Apellido*</label><input id="apellido" name="apellido" type="text" required>
        </div>
        <div class="row">
          <label>Fecha de Nacimiento*</label><input id="fecha_de_nacimiento" name="fecha_de_nacimiento" type="date" required>
          <label>Cédula Profesional*</label><input id="cedula_profesional" name="cedula_profesional" type="text" required>
        </div>
        <div class="row">
          <label>Especialidad*</label>
          <select id="especialidad" name="especialidad" required>
            <option value="">-- Selecciona --</option>
            <option value="1">Doctor</option>
            <option value="2">Psicología</option>
            <option value="3">Fisioterapia</option>
          </select>
        </div>
        <div class="actions">
          <button id="btnSiguiente" class="btn primary">Siguiente</button>
          <button id="btnCancelarEspec" class="btn secondary">Cancelar</button>
        </div>
      </form>
    </section>

    <section id="panel_form_usuario" class="panel hidden">
      <form id="formulario_usuario" action="insertar_especialista.php" method="post" onsubmit="return false;">
        <h2>Datos de Usuario</h2>
        <div class="row">
          <label>Correo*</label><input id="email" name="email" type="email" required>
          <label>Confirmar Correo*</label><input id="email_confirmacion" name="email_confirmacion" type="email" required>
        </div>
        <div class="row">
          <label>Usuario*</label><input id="usuario" name="usuario" type="text" required>
          <label>Contraseña*</label><input id="password" name="password" type="password" required>
        </div>
        <div class="row">
          <label>Confirmar Contraseña*</label><input id="password_confirmacion" name="password_confirmacion" type="password" required>
        </div>
        <div class="actions">
          <button id="btnRegistrar" class="btn primary">Registrar Especialista</button>
          <button id="btnCancelarUser" class="btn secondary">Cancelar</button>
        </div>
      </form>
    </section>

    <div id="message" class="message" style="display:none"></div>
  </main>

  <script src="../js/panel_del_administrador.js"></script>
</body>
</html>