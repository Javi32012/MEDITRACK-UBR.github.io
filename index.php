<?php
session_start();
// Si ya hay sesión activa, redirige según el rol
if (isset($_SESSION['rol'])) {
    switch ($_SESSION['rol']) {
        case 'admin':
            header("Location: admin/html/panel_del_administrador.html");
            exit;
        case 'especialista':
            header("Location: dashboard/php/dashboard.php");
            exit;
        case 'recepcion':
            header("Location: recepcion/php/inicio.php");
            exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Centro UBR DIF Tlanepantla</title>
<style>
:root {
    --beige: #c8b89b;
    --gris-claro: #e5e5e5;
    --gris-medio: #8f8f8f;
    --gris-oscuro: #4a4a4a;
    --blanco-roto: #f9f9f9;
}
body {
    margin: 0;
    font-family: 'Segoe UI', sans-serif;
    background-color: var(--blanco-roto);
    color: var(--gris-oscuro);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    height: 100vh;
}
header {
    font-size: 2rem;
    font-weight: bold;
    color: var(--gris-oscuro);
    margin-bottom: 1.5rem;
}
.container {
    background-color: var(--gris-claro);
    border-radius: 20px;
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
    padding: 2rem 3rem;
    text-align: center;
}
h2 {
    margin-bottom: 1rem;
    color: var(--gris-oscuro);
}
.buttons {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}
button {
    background-color: var(--beige);
    border: none;
    padding: 0.8rem 1.5rem;
    border-radius: 12px;
    font-size: 1.1rem;
    cursor: pointer;
    transition: 0.3s ease;
    color: var(--gris-oscuro);
}
button:hover {
    background-color: var(--gris-medio);
    color: white;
}
footer {
    margin-top: 2rem;
    color: var(--gris-medio);
    font-size: 0.9rem;
}
</style>
</head>
<body>

<header>Bienvenido al Sistema UBR DIF Tlanepantla</header>

<div class="container">
    <h2>Selecciona tu área de acceso</h2>
    <div class="buttons">
        <button onclick="location.href='admin/php/login.php'">Administrador</button>
        <button onclick="location.href='dashboard/php/login.php'">Especialista</button>
        <button onclick="location.href='recepcion/php/login.php'">Recepción</button>
    </div>
</div>

<footer>© <?php echo date('Y'); ?> Centro UBR DIF Tlanepantla</footer>

</body>
</html>