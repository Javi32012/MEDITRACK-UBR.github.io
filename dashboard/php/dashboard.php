<?php
// Mostrar errores para desarrollo (quita o cambia en producción)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Zona horaria consistente
date_default_timezone_set('America/Mexico_City');

session_start();

// Verificar sesión
if (!isset($_SESSION['id_usuario'])) {
    header("Location: login.php");
    exit;
}

// Validar/forzar tipo entero del id de usuario
$id_especialista = (int) $_SESSION['id_usuario'];

require 'conexion.php'; // Asegúrate que esto define $conn como PDO con ERRMODE_EXCEPTION

$hoy = date("Y-m-d");
$inicioDia = $hoy . ' 00:00:00';
$finDia    = $hoy . ' 23:59:59';

// Valores por defecto
$totalProximas = 0;
$totalHoy      = 0;
$totalAlertas  = 0;
$citasHoy      = [];

try {
    if (!isset($conn) || !$conn instanceof PDO) {
        throw new Exception("Conexión a base de datos no válida. Verifica conexion.php (debe crear \$conn como PDO).");
    }

    // 1️⃣ Próximas citas (futuras) - futuro respecto a NOW()
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total_proximas
        FROM citas
        WHERE fk_id_especialista = :id_especialista
          AND fecha_y_hora_de_inicio > NOW()
    ");
    $stmt->execute([':id_especialista' => $id_especialista]);
    $totalProximas = (int) $stmt->fetchColumn();

    // 2️⃣ Pacientes de hoy (distinct por paciente)
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT fk_id_paciente) as total_hoy
        FROM citas
        WHERE fk_id_especialista = :id_especialista
          AND fecha_y_hora_de_inicio BETWEEN :inicioDia AND :finDia
    ");
    $stmt->execute([
        ':id_especialista' => $id_especialista,
        ':inicioDia' => $inicioDia,
        ':finDia' => $finDia
    ]);
    $totalHoy = (int) $stmt->fetchColumn();

    // 3️⃣ Alertas activas de pacientes de hoy (contar pacientes distintos con bandera activa)
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT bp.fk_id_paciente) as total_alertas
        FROM banderas_paciente bp
        JOIN citas c ON bp.fk_id_paciente = c.fk_id_paciente
        WHERE c.fk_id_especialista = :id_especialista
          AND c.fecha_y_hora_de_inicio BETWEEN :inicioDia AND :finDia
          AND bp.activo = 1
    ");
    $stmt->execute([
        ':id_especialista' => $id_especialista,
        ':inicioDia' => $inicioDia,
        ':finDia' => $finDia
    ]);
    $totalAlertas = (int) $stmt->fetchColumn();

    // 4️⃣ Desglose de citas de hoy
    $stmt = $conn->prepare("
        SELECT c.fecha_y_hora_de_inicio, c.fecha_y_hora_de_fin, p.nombre, p.apellido, e.nombre AS especialidad
        FROM citas c
        JOIN pacientes p ON c.fk_id_paciente = p.id_paciente
        JOIN especialistas s ON c.fk_id_especialista = s.id_usuario
        LEFT JOIN especialidades e ON s.fk_id_especialidad = e.id_especialidad
        WHERE c.fk_id_especialista = :id_especialista
          AND c.fecha_y_hora_de_inicio BETWEEN :inicioDia AND :finDia
        ORDER BY c.fecha_y_hora_de_inicio ASC
    ");
    $stmt->execute([
        ':id_especialista' => $id_especialista,
        ':inicioDia' => $inicioDia,
        ':finDia' => $finDia
    ]);
    $citasHoy = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $ex) {
    // Loguear error en archivo de log (opcional) y mostrar mensaje amigable
    error_log("Error en page pacientes_hoy: " . $ex->getMessage());
    $errorMensaje = "Ocurrió un error al obtener los datos. Contacta al administrador.";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pacientes de Hoy</title>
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
    --azul: #4a90e2;
    --azul-oscuro: #357abd;
    --sombra: rgba(0,0,0,0.15);
}

* { box-sizing: border-box; margin:0; padding:0; font-family: Arial, sans-serif; }
body { display:flex; min-height:100vh; background-color: var(--gris-claro); }
.sidebar {
    width: 220px; background-color: var(--gris-oscuro); color: var(--blanco-roto);
    display:flex; flex-direction: column; padding:20px 0; position: fixed; height:100%;
}
.sidebar h2 { text-align:center; color: var(--verde); margin-bottom:30px; font-size:20px; }
.sidebar a { color: var(--blanco-roto); padding:12px 20px; text-decoration:none; display:block; transition:background 0.3s; }
.sidebar a:hover { background-color: var(--verde-oscuro); }
.main-content { margin-left:220px; flex-grow:1; padding:20px; }
.resumen { display:flex; gap:20px; margin-bottom:20px; flex-wrap: wrap; }
.cuadro { flex: 1 1 200px; background-color: var(--blanco-roto); padding:20px; border-radius:12px; box-shadow:0 8px 20px var(--sombra); text-align:center; }
.cuadro h3 { margin-bottom:10px; color: var(--gris-oscuro); }
.cuadro p { font-size:24px; font-weight:bold; color: var(--azul-oscuro); }
.agenda { background-color: var(--blanco-roto); padding:20px; border-radius:12px; box-shadow:0 8px 20px var(--sombra); }
.agenda table { width:100%; border-collapse: collapse; }
.agenda th, .agenda td { padding:10px; text-align:left; border-bottom:1px solid var(--gris-claro); }
.agenda th { background-color: var(--gris-medio); color: var(--blanco-roto); }
.agenda tr:hover { background-color: var(--gris-claro); }
.badge { display:inline-block; padding:4px 8px; border-radius:999px; background:var(--beige); color:var(--gris-oscuro); font-size:12px; }
.top-actions { display:flex; gap:10px; align-items:center; margin-bottom:12px; }
.logout { margin-left:auto; color:#fff; text-decoration:none; background:var(--rojo); padding:8px 12px; border-radius:8px; }
</style>
</head>
<body>

<div class="sidebar">
    <h2>Panel Especialista</h2>
    <a href="dashboard.php" style="background:var(--beige);color:var(--gris-oscuro)">Inicio</a>
    <a href="pacientes.php">Pacientes</a>
    <a href="agenda.php">Agenda</a>
    <a href="registrar_notas.php">Registrar Nota</a>
    <a href="historial_libro.php">Ver historial (libro)</a>
</div>

<div class="main-content">
    <div class="top-actions">
        <div class="badge">Hoy: <?php echo htmlspecialchars($hoy); ?></div>
        <a class="logout" href="logout.php">Cerrar sesión</a>
    </div>

    <?php if (!empty($errorMensaje)): ?>
        <div style="background:#ffe6e6;padding:12px;border-radius:8px;margin-bottom:12px;color:#7a1b1b;">
            <?php echo htmlspecialchars($errorMensaje); ?>
        </div>
    <?php endif; ?>

    <div class="resumen">
        <div class="cuadro">
            <h3>Próximas Citas</h3>
            <p><?php echo htmlspecialchars((string)$totalProximas); ?></p>
        </div>
        <div class="cuadro">
            <h3>Pacientes Hoy</h3>
            <p><?php echo htmlspecialchars((string)$totalHoy); ?></p>
        </div>
        <div class="cuadro">
            <h3>Alertas Activas</h3>
            <p><?php echo htmlspecialchars((string)$totalAlertas); ?></p>
        </div>
    </div>

    <div class="agenda">
        <h3>Agenda de Hoy</h3>
        <?php if(empty($citasHoy)): ?>
            <p>No tienes citas hoy.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Hora Inicio</th>
                        <th>Hora Fin</th>
                        <th>Paciente</th>
                        <th>Especialidad</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($citasHoy as $c): ?>
                        <tr>
                            <td><?php echo htmlspecialchars(date("H:i", strtotime($c['fecha_y_hora_de_inicio']))); ?></td>
                            <td><?php echo htmlspecialchars(date("H:i", strtotime($c['fecha_y_hora_de_fin']))); ?></td>
                            <td><?php echo htmlspecialchars($c['nombre'] . ' ' . $c['apellido']); ?></td>
                            <td><?php echo htmlspecialchars(ucfirst((string)$c['especialidad'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

</div>

</body>
</html>