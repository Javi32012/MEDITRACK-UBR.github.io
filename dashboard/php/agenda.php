<?php
// Desarrollo: mostrar errores (quita en producción)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Zona horaria consistente
date_default_timezone_set('America/Mexico_City');

session_start();
require 'conexion.php';

// Verificar sesión
if (!isset($_SESSION['id_usuario'])) {
    header("Location: login.php");
    exit;
}
$id_especialista = (int) $_SESSION['id_usuario'];

// CSRF token simple para formularios POST (validar en cambiar_estado.php)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

// Fecha seleccionada (validar formato YYYY-MM-DD)
$fechaInput = filter_input(INPUT_GET, 'fecha', FILTER_SANITIZE_STRING);
if (!$fechaInput) {
    $fecha = date("Y-m-d");
} else {
    // validar con DateTime
    $d = DateTime::createFromFormat('Y-m-d', $fechaInput);
    $fecha = ($d && $d->format('Y-m-d') === $fechaInput) ? $fechaInput : date("Y-m-d");
}

// (opcional) idPaciente para el link de historial en sidebar
$idPaciente = filter_input(INPUT_GET, 'paciente', FILTER_VALIDATE_INT);

// Lista de estados
$estados = [
    "programado" => "Programado",
    "asistio" => "Asistió",
    "no-se-presento" => "No se presentó",
    "cancelado" => "Cancelado",
    "reprogramado" => "Reprogramado"
];

// función slug robusta
function slug($text) {
    // translitera acentos
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
    $text = preg_replace('/[^a-zA-Z0-9]+/', '-', $text);
    $text = trim($text, '-');
    $text = strtolower($text);
    if ($text === '') return 'estado-desconocido';
    // evitar que haya guiones dobles etc.
    $text = preg_replace('/-+/', '-', $text);
    return $text;
}

$citas = [];
$errorMensaje = null;

try {
    if (!isset($conn) || !$conn instanceof PDO) {
        throw new Exception("Conexión inválida. Verifica conexion.php");
    }

    $stmt = $conn->prepare("
        SELECT c.id_cita, c.estado, c.fecha_y_hora_de_inicio, c.fecha_y_hora_de_fin,
               p.nombre, p.apellido, COALESCE(c.razon,'') as razon
        FROM citas c
        JOIN pacientes p ON c.fk_id_paciente = p.id_paciente
        WHERE c.fk_id_especialista = :id_especialista
          AND DATE(c.fecha_y_hora_de_inicio) = :fecha
        ORDER BY c.fecha_y_hora_de_inicio ASC
    ");
    $stmt->execute([
        ':id_especialista' => $id_especialista,
        ':fecha' => $fecha
    ]);
    $citas = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $ex) {
    error_log("Error agenda.php: " . $ex->getMessage());
    $errorMensaje = "Ocurrió un error al cargar la agenda. Contacta al administrador.";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Agenda diaria</title>
<style>
:root{--beige:#c8b89b;--gris-claro:#e5e5e5;--gris-medio:#8f8f8f;--gris-oscuro:#4a4a4a;--blanco-roto:#f9f9f9;--verde:#6fa36f;--verde-oscuro:#4e7c4e;--rojo:#d9534f;--gris-text:#666;--sombra:rgba(0,0,0,0.15)}
*{box-sizing:border-box;margin:0;padding:0;font-family:Arial,Helvetica,sans-serif}
body{display:flex;min-height:100vh;background:var(--gris-claro)}
.sidebar{width:220px;background:var(--gris-oscuro);color:var(--blanco-roto);display:flex;flex-direction:column;padding:20px 0;position:fixed;height:100%}
.sidebar h2{text-align:center;color:var(--verde);margin-bottom:30px;font-size:20px}
.sidebar a{color:var(--blanco-roto);padding:12px 20px;text-decoration:none;display:block;transition:background .3s}
.sidebar a:hover{background:var(--verde-oscuro)}
.main-content{margin-left:220px;flex-grow:1;padding:20px}
.container{background:var(--blanco-roto);padding:20px;border-radius:12px;box-shadow:0 8px 20px var(--sombra)}
.selector-fecha{margin-bottom:16px}
.horario{display:flex;flex-direction:column}
.hora{display:flex;margin-bottom:12px;position:relative}
.hora-label{width:120px;font-weight:bold;color:var(--gris-text)}
.citas{flex:1;position:relative}
.cita{position:absolute;left:0;right:0;padding:6px 10px;border-radius:6px;color:white;font-size:14px;overflow:hidden}
.cita button{position:absolute;top:6px;right:6px;background:var(--blanco-roto);border:none;color:#333;padding:4px 6px;border-radius:4px;cursor:pointer;font-size:12px}
.cita.estado-programado{background:var(--verde)}
.cita.estado-asistio{background:var(--azul, #4a90e2)}
.cita.estado-no-se-presento{background:var(--rojo)}
.cita.estado-cancelado{background:var(--gris-medio)}
.cita.estado-reprogramado{background:var(--verde-oscuro)}
select{padding:4px;font-size:13px;border-radius:4px;border:1px solid #ddd}
.error-box{background:#ffe6e6;padding:10px;border-radius:8px;color:#7a1b1b;margin-bottom:12px}
.small{font-size:13px;color:#555;margin-top:6px}
</style>
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script>
$(function(){
    // AJAX para cambiar estado. Se espera JSON {ok:true,msg:''}
    $(document).on('submit', '.form-cambiar-estado', function(e){
        e.preventDefault();
        var form = $(this);
        var action = form.attr('action');
        var data = form.serialize();
        var btn = form.find('button[type="submit"]');
        btn.prop('disabled', true).text('Guardando...');
        $.post(action, data, function(res){
            try {
                var json = (typeof res === 'object') ? res : JSON.parse(res);
                if (json.ok) {
                    alert(json.msg || 'Estado actualizado');
                    location.reload();
                } else {
                    alert(json.msg || 'Error al actualizar');
                    btn.prop('disabled', false).text('Cambiar');
                }
            } catch(err) {
                alert('Respuesta inválida del servidor');
                btn.prop('disabled', false).text('Cambiar');
            }
        }).fail(function(){
            alert('Error de red o servidor.');
            btn.prop('disabled', false).text('Cambiar');
        });
    });

    // cambiar fecha
    $('#fechaSelector').on('change', function(){
        var fecha = $(this).val();
        window.location.href = 'agenda.php?fecha=' + encodeURIComponent(fecha);
    });
});
</script>
</head>
<body>

<div class="sidebar">
    <h2>Panel Especialista</h2>
    <a href="dashboard.php">Inicio</a>
    <a href="pacientes.php">Pacientes</a>
    <a href="agenda.php" style="background:var(--beige);color:var(--gris-oscuro)">Agenda</a>
    <a href="registrar_notas.php">Registrar Nota</a>
    <a href="historial_libro.php?paciente=<?php echo $idPaciente ? (int)$idPaciente : ''; ?>">Ver historial (libro)</a>
</div>

<div class="main-content">
    <div class="container">
        <?php if ($errorMensaje): ?>
            <div class="error-box"><?php echo htmlspecialchars($errorMensaje); ?></div>
        <?php endif; ?>

        <div class="selector-fecha">
            <label for="fechaSelector">Seleccionar día: </label>
            <input type="date" id="fechaSelector" value="<?php echo htmlspecialchars($fecha); ?>">
        </div>

        <h2>Mi agenda - <?php echo htmlspecialchars($fecha); ?></h2>

        <div class="horario">
        <?php
        // Configuración de la vista (puedes ajustar)
        $inicioDia = 9;
        $finDia = 15;
        $alturaHora = 60; // px por hora

        // Preprocesar citas: convertir a timestamps para eficiencia
        $pre = [];
        foreach ($citas as $c) {
            $inicioC = strtotime($c['fecha_y_hora_de_inicio']);
            $finC = strtotime($c['fecha_y_hora_de_fin']);
            $pre[] = array_merge($c, ['ts_inicio' => $inicioC, 'ts_fin' => $finC]);
        }

        for ($h = $inicioDia; $h <= $finDia; $h++) {
            $horaInicio = sprintf("%02d:00", $h);
            $horaFin = sprintf("%02d:00", $h+1);
            echo "<div class='hora'>";
            echo "<div class='hora-label'>" . htmlspecialchars($horaInicio . " - " . $horaFin) . "</div>";
            echo "<div class='citas' style='height:{$alturaHora}px;position:relative;'>";

            // slot timestamp
            $slotInicioStr = $fecha . ' ' . sprintf("%02d:00:00", $h);
            $slotInicio = strtotime($slotInicioStr);
            $slotFin = $slotInicio + 3600;

            foreach ($pre as $c) {
                // comprobar solapamiento
                if ($c['ts_fin'] > $slotInicio && $c['ts_inicio'] < $slotFin) {
                    // calcular top y altura en px relativos al slot
                    $topMinutes = max(0, ($c['ts_inicio'] - $slotInicio) / 60);
                    $durMinutes = ($c['ts_fin'] - $c['ts_inicio']) / 60;
                    if ($durMinutes < 20) $durMinutes = 20; // mínimo visual
                    // convertir minutos a px (1 min => alturaHora/60 px)
                    $topPx = round(($topMinutes * $alturaHora) / 60);
                    $heightPx = round(($durMinutes * $alturaHora) / 60);
                    // clase de estado
                    $estadoSlug = slug($c['estado'] ?? 'programado');
                    // normalizar nombres de clase: prefijo 'estado-'
                    $classEstado = 'estado-' . $estadoSlug;
                    // imprimir caja de cita (escapar salidas)
                    $inicioH = htmlspecialchars(date("H:i", $c['ts_inicio']));
                    $nombre = htmlspecialchars(($c['nombre'] ?? '') . ' ' . ($c['apellido'] ?? ''));
                    $razon = htmlspecialchars($c['razon'] ?? '');
                    $idCita = (int)$c['id_cita'];
                    echo "<div class='cita {$classEstado}' style='top:{$topPx}px;height:{$heightPx}px;'>";
                    echo "{$inicioH} - {$nombre} - {$razon}";
                    // formulario para cambiar estado (POST) -> cambiar_estado.php (debe validar CSRF)
                    echo "<form class='form-cambiar-estado' method='post' action='cambiar_estado.php' style='display:inline;margin:0;padding:0;'>";
                    echo "<input type='hidden' name='id_cita' value='{$idCita}'>";
                    echo "<input type='hidden' name='csrf_token' value='" . htmlspecialchars($_SESSION['csrf_token']) . "'>";
                    echo "<select name='nuevo_estado' aria-label='Nuevo estado'>";
                    foreach ($estados as $clave => $texto) {
                        // comparar normalizado (slug) con estado actual slug
                        $optSlug = slug($clave);
                        $selected = ($optSlug === $estadoSlug) ? 'selected' : '';
                        echo "<option value='" . htmlspecialchars($clave) . "' {$selected}>" . htmlspecialchars($texto) . "</option>";
                    }
                    echo "</select>";
                    echo "<button type='submit'>Cambiar</button>";
                    echo "</form>";

                    echo "</div>";
                }
            }

            echo "</div></div>";
        }
        ?>
        </div>
    </div>
</div>

</body>
</html>