<?php
session_start();

// requiere login
if (!isset($_SESSION['usuario'])) {
    header("Location: ../php/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Registro Pacientes - UBR DIF</title>
  <link rel="stylesheet" href="../css/registro_pacientes.css">
</head>
<body>
  <header>UBR DIF - Registro de Pacientes</header>

  <main>
    <div class="tarjeta">
      <h2>Nuevo Paciente</h2>

      <form id="form_paciente" autocomplete="off" novalidate>
        <div class="formulario_fila">
          <div class="columna">
            <label for="expediente">Expediente *</label>
            <input type="text" id="expediente" name="expediente" placeholder="Ejemplo: 5000/2025" required>
            <small id="expediente_help">Haz click para obtener el siguiente expediente disponible.</small>
          </div>
          <div class="columna">
            <label for="fecha_de_nacimiento">Fecha Nac.</label>
            <input type="date" id="fecha_de_nacimiento" name="fecha_de_nacimiento">
          </div>
        </div>

        <div class="formulario_fila">
          <div class="columna">
            <label for="nombre">Nombre *</label>
            <input type="text" id="nombre" name="nombre" placeholder="Juan" required>
          </div>
          <div class="columna">
            <label for="apellido">Apellido *</label>
            <input type="text" id="apellido" name="apellido" placeholder="Perez Arroyo" required>
          </div>
        </div>

        <div class="formulario_fila">
          <div class="columna">
            <label for="sexo">Sexo *</label>
            <select name="sexo" id="sexo" required>
              <option value="">--</option>
              <option value="M">Masculino</option>
              <option value="F">Femenino</option>
              <option value="O">Otro</option>
            </select>
          </div>
          <div class="columna">
            <label for="telefono">Teléfono</label>
            <input type="text" id="telefono" name="telefono" placeholder="2231275988">
          </div>
        </div>

        <div class="formulario_fila">
          <div class="columna">
            <label for="localidad">Localidad *</label>
            <input type="text" id="localidad" name="localidad" placeholder="Tlanepantla" required>
          </div>
          <div class="columna">
            <label for="direccion">Dirección</label>
            <input type="text" id="direccion" name="direccion" placeholder="Calle Bustamante #8">
          </div>
        </div>

        <div class="actions">
          <button type="button" class="btn secondary" id="btnCancelar">Cancelar</button>
          <button type="submit" class="btn" id="btnRegistrar">Registrar Paciente</button>
        </div>
      </form>
    </div>
  </main>

  <script src="../js/registro_pacientes.js"></script>
</body>
</html>