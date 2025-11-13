<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Panel Recepción</title>
<style>
:root {
    --beige: #c8b89b;
    --gris-oscuro: #4a4a4a;
    --blanco-roto: #f9f9f9;
    --azul: #4a90e2;
    --verde: #6fa36f;
}
body {
    font-family: 'Segoe UI', sans-serif;
    background: linear-gradient(135deg, var(--beige) 0%, var(--blanco-roto) 100%);
    height: 100vh;
    margin: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.card {
    background: var(--blanco-roto);
    padding: 30px;
    border-radius: 16px;
    text-align: center;
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
}
h1 {
    color: var(--gris-oscuro);
    margin-bottom: 20px;
}
a.btn {
    display: inline-block;
    background: var(--azul);
    color: white;
    padding: 10px 20px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: bold;
    margin: 10px;
    transition: background 0.3s;
}
a.btn:hover {
    background: var(--verde);
}
.logout {
    margin-top: 20px;
}
</style>
</head>
<body>
    <div class="card">
        <h1>Bienvenido, <?= htmlspecialchars($_SESSION['usuario']) ?></h1>
        <p>Selecciona una opción:</p>
        <a href="../html/registrar_pacientes.php" class="btn">Registrar Paciente</a>
        <a href="../html/generar_cita.php" class="btn">Generar Cita</a>

        <div class="logout">
            <a href="logout.php" class="btn" style="background:#d9534f;">Cerrar Sesión</a>
        </div>
    </div>
</body>
</html>
