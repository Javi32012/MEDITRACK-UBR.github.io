<?php
                                  // registrar_notas.php - versión con paleta proporcionada y formularios colapsables
    ini_set('display_errors', 1); // desactivar en producción
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);

    date_default_timezone_set('America/Mexico_City');

    session_start();
    if (! isset($_SESSION['id_usuario'])) {
        header("Location: login.php");
        exit;
    }

    require 'conexion.php'; // Debe exponer $conn (PDO)
    if (! isset($conn) || ! ($conn instanceof PDO)) {
        die("Error de configuración: conexion.php debe crear \$conn como PDO.");
    }

    // CSRF token
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }

    // Helper de escape
    function h($s)
    {return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');}
    function is_post_action($name)
    {
        return $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === $name;
    }

    // Crear tabla signos si no existe (no obligatorio si ya existe)
    $create_table_sql = <<<SQL
CREATE TABLE IF NOT EXISTS signos_vitales (
  id_signo INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fk_id_paciente INT(11) NOT NULL,
  fk_id_nota INT(11) DEFAULT NULL,
  fk_id_especialista INT(11) DEFAULT NULL,
  fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  presion_sistolica SMALLINT UNSIGNED DEFAULT NULL,
  presion_diastolica SMALLINT UNSIGNED DEFAULT NULL,
  pulso SMALLINT UNSIGNED DEFAULT NULL,
  temperatura DECIMAL(4,1) DEFAULT NULL,
  respiracion SMALLINT UNSIGNED DEFAULT NULL,
  saturacion SMALLINT UNSIGNED DEFAULT NULL,
  peso DECIMAL(6,2) DEFAULT NULL,
  talla DECIMAL(4,2) DEFAULT NULL,
  imc DECIMAL(5,2) DEFAULT NULL,
  observaciones TEXT DEFAULT NULL,
  creado_por INT(11) DEFAULT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_paciente (fk_id_paciente),
  INDEX idx_nota (fk_id_nota),
  INDEX idx_fecha (fecha_registro)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL;

    try {
        $conn->exec($create_table_sql);
    } catch (Exception $e) {
        $tabla_signos_error = $e->getMessage();
    }

    // Inicializar variables
    $mensaje                  = null;
    $signos_msg               = null;
    $idPaciente               = null;
    $hasAppointments          = false;
    $notas_count              = 0;
    $signos_count_for_patient = 0;
    $signos_rows              = [];
    $citasPaciente            = [];
    $pacientes                = [];

    try {
        // Cargar lista de pacientes para selector
        $pacientes = $conn->query("SELECT id_paciente, nombre, apellido FROM pacientes ORDER BY nombre, apellido")->fetchAll(PDO::FETCH_ASSOC);

        // Traer área del especialista (si existe)
        $stmt = $conn->prepare("
        SELECT e.id_usuario, esp.nombre AS especialidad_nombre
        FROM especialistas e
        LEFT JOIN especialidades esp ON e.fk_id_especialidad = esp.id_especialidad
        WHERE e.id_usuario = :id_usuario
    ");
        $stmt->execute([':id_usuario' => $_SESSION['id_usuario']]);
        $especialista     = $stmt->fetch(PDO::FETCH_ASSOC);
        $mapArea          = ['Doctor' => 'médico', 'Psicología' => 'psicología', 'Fisioterapia' => 'fisioterapia'];
        $areaEspecialista = $mapArea[$especialista['especialidad_nombre']] ?? 'médico';

        // Si viene paciente por GET (selección)
        if (isset($_GET['paciente']) && filter_var($_GET['paciente'], FILTER_VALIDATE_INT)) {
            $idPaciente = intval($_GET['paciente']);

            // comprobar si tiene citas válidas con este especialista
            $apptStmt = $conn->prepare("
            SELECT COUNT(*) FROM citas
            WHERE fk_id_especialista = :id_esp
              AND fk_id_paciente = :id_pac
              AND estado NOT IN ('no se presentó','reprogramado','cancelado')
        ");
            $apptStmt->execute([':id_esp' => $_SESSION['id_usuario'], ':id_pac' => $idPaciente]);
            $hasAppointments = ((int) $apptStmt->fetchColumn() > 0);

            if ($hasAppointments) {
                $stmt = $conn->prepare("SELECT id_cita, fecha_y_hora_de_inicio, fecha_y_hora_de_fin, estado FROM citas WHERE fk_id_especialista = :id_esp AND fk_id_paciente = :id_pac ORDER BY fecha_y_hora_de_inicio ASC");
                $stmt->execute([':id_esp' => $_SESSION['id_usuario'], ':id_pac' => $idPaciente]);
                $citasPaciente = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            // contar notas previas
            $cstmt = $conn->prepare("SELECT COUNT(*) as cnt FROM notas_de_sesion WHERE fk_id_paciente = :id_paciente AND fk_id_especialista = :id_esp");
            $cstmt->execute([':id_paciente' => $idPaciente, ':id_esp' => $_SESSION['id_usuario']]);
            $notas_count = (int) ($cstmt->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0);

            // contar signos
            $scstmt = $conn->prepare("SELECT COUNT(*) as cnt FROM signos_vitales WHERE fk_id_paciente = :id_pac AND fk_id_especialista = :id_esp");
            $scstmt->execute([':id_pac' => $idPaciente, ':id_esp' => $_SESSION['id_usuario']]);
            $signos_count_for_patient = (int) ($scstmt->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0);

            // últimos signos
            $sStmt = $conn->prepare("SELECT * FROM signos_vitales WHERE fk_id_paciente = :id ORDER BY fecha_registro DESC LIMIT 0, 10");
            $sStmt->execute([':id' => $idPaciente]);
            $signos_rows = $sStmt->fetchAll(PDO::FETCH_ASSOC);
        }

    } catch (Exception $e) {
        error_log("Error al cargar datos iniciales en registrar_notas.php: " . $e->getMessage());
        $mensaje = "Ocurrió un error al cargar los datos. Contacta al administrador.";
    }

    // POST: Guardar signos
    if (is_post_action('save_signos')) {
        // CSRF
        if (empty($_POST['csrf_token']) || ! hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            $signos_msg = ['type' => 'error', 'text' => 'Token inválido. Refresca la página y vuelve a intentar.'];
        } else {
            $fk_id_paciente = intval($_POST['fk_id_paciente_signos'] ?? 0);

            // validar que paciente existe y tenga citas (seguridad)
            $apptStmt = $conn->prepare("
            SELECT COUNT(*) FROM citas
            WHERE fk_id_especialista = :id_esp
              AND fk_id_paciente = :id_pac
              AND estado NOT IN ('no se presentó','reprogramado','cancelado')
        ");
            $apptStmt->execute([':id_esp' => $_SESSION['id_usuario'], ':id_pac' => $fk_id_paciente]);
            $hasApptsSrv = ((int) $apptStmt->fetchColumn() > 0);

            if (! $hasApptsSrv) {
                $signos_msg = ['type' => 'error', 'text' => 'El paciente no tiene citas válidas con usted.'];
            } else {
                // sanitizar numéricos
                $ps         = ($_POST['presion_sistolica'] !== '') ? filter_var($_POST['presion_sistolica'], FILTER_VALIDATE_INT) : null;
                $pd         = ($_POST['presion_diastolica'] !== '') ? filter_var($_POST['presion_diastolica'], FILTER_VALIDATE_INT) : null;
                $pulso      = ($_POST['pulso'] !== '') ? filter_var($_POST['pulso'], FILTER_VALIDATE_INT) : null;
                $temp       = ($_POST['temperatura'] !== '') ? str_replace(',', '.', $_POST['temperatura']) : null;
                $temp       = ($temp !== null && is_numeric($temp)) ? round(floatval($temp), 1) : null;
                $resp       = ($_POST['respiracion'] !== '') ? filter_var($_POST['respiracion'], FILTER_VALIDATE_INT) : null;
                $sat        = ($_POST['saturacion'] !== '') ? filter_var($_POST['saturacion'], FILTER_VALIDATE_INT) : null;
                $peso       = ($_POST['peso'] !== '') ? str_replace(',', '.', $_POST['peso']) : null;
                $peso       = ($peso !== null && is_numeric($peso)) ? round(floatval($peso), 2) : null;
                $talla      = ($_POST['talla'] !== '') ? str_replace(',', '.', $_POST['talla']) : null;
                $talla      = ($talla !== null && is_numeric($talla)) ? round(floatval($talla), 2) : null;
                $obs        = trim($_POST['observaciones_signos'] ?? '');
                $fk_id_nota = isset($_POST['fk_id_nota_signos']) && intval($_POST['fk_id_nota_signos']) > 0 ? intval($_POST['fk_id_nota_signos']) : null;

                // calcular IMC
                $imc = null;
                if ($peso !== null && $talla !== null && $talla > 0) {
                    $imc = round($peso / ($talla * $talla), 2);
                }

                try {
                    $stmt = $conn->prepare("
                    INSERT INTO signos_vitales
                    (fk_id_paciente, fk_id_nota, fk_id_especialista, presion_sistolica, presion_diastolica, pulso, temperatura, respiracion, saturacion, peso, talla, imc, observaciones, creado_por)
                    VALUES
                    (:fk_id_paciente, :fk_id_nota, :fk_id_especialista, :ps, :pd, :pulso, :temp, :resp, :sat, :peso, :talla, :imc, :obs, :creado_por)
                ");
                    $stmt->execute([
                        ':fk_id_paciente'     => $fk_id_paciente,
                        ':fk_id_nota'         => $fk_id_nota,
                        ':fk_id_especialista' => $_SESSION['id_usuario'],
                        ':ps'                 => $ps,
                        ':pd'                 => $pd,
                        ':pulso'              => $pulso,
                        ':temp'               => $temp,
                        ':resp'               => $resp,
                        ':sat'                => $sat,
                        ':peso'               => $peso,
                        ':talla'              => $talla,
                        ':imc'                => $imc,
                        ':obs'                => $obs,
                        ':creado_por'         => $_SESSION['id_usuario'],
                    ]);

                    header("Location: registrar_notas.php?paciente=" . intval($fk_id_paciente) . "&signos_saved=1");
                    exit;
                } catch (Exception $e) {
                    error_log("Error insertar signos: " . $e->getMessage());
                    $signos_msg = ['type' => 'error', 'text' => 'Error al guardar signos. Intenta de nuevo.'];
                }
            }
        }
    }

    // POST: Guardar nota
    if (is_post_action('save_note')) {
        if (empty($_POST['csrf_token']) || ! hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            $mensaje = "Token inválido. Refresca la página e intenta de nuevo.";
        } else {
            $fk_id_paciente = intval($_POST['fk_id_paciente'] ?? 0);
            $fk_id_cita     = isset($_POST['fk_id_cita']) && intval($_POST['fk_id_cita']) > 0 ? intval($_POST['fk_id_cita']) : null;

            // verificar citas válidas (server-side)
            $apptStmt = $conn->prepare("
            SELECT COUNT(*) FROM citas
            WHERE fk_id_especialista = :id_esp
              AND fk_id_paciente = :id_pac
              AND estado NOT IN ('no se presentó','reprogramado','cancelado')
        ");
            $apptStmt->execute([':id_esp' => $_SESSION['id_usuario'], ':id_pac' => $fk_id_paciente]);
            $hasApptsSrv = ((int) $apptStmt->fetchColumn() > 0);

            if (! $hasApptsSrv) {
                $mensaje = "No se puede registrar nota: el paciente no tiene citas válidas con usted.";
            } else {
                // recalcular condiciones
                $cstmt = $conn->prepare("SELECT COUNT(*) as cnt FROM notas_de_sesion WHERE fk_id_paciente = :id_paciente AND fk_id_especialista = :id_esp");
                $cstmt->execute([':id_paciente' => $fk_id_paciente, ':id_esp' => $_SESSION['id_usuario']]);
                $notas_count_srv  = (int) ($cstmt->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0);
                $is_first_srv     = ($notas_count_srv === 0);
                $next_session_srv = $notas_count_srv + 1;
                $is_tenth_srv     = ($next_session_srv % 10 === 0);

                $scstmt = $conn->prepare("SELECT COUNT(*) as cnt FROM signos_vitales WHERE fk_id_paciente = :id_paciente AND fk_id_especialista = :id_esp");
                $scstmt->execute([':id_paciente' => $fk_id_paciente, ':id_esp' => $_SESSION['id_usuario']]);
                $signos_count_srv = (int) ($scstmt->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0);

                // validar estado cita si se seleccionó
                if ($fk_id_cita) {
                    $stmt = $conn->prepare("SELECT estado FROM citas WHERE id_cita = :id_cita LIMIT 1");
                    $stmt->execute([':id_cita' => $fk_id_cita]);
                    $cita = $stmt->fetch(PDO::FETCH_ASSOC);
                } else {
                    $cita = null;
                }

                if ($fk_id_cita && (! $cita || in_array($cita['estado'], ['no se presentó', 'reprogramado', 'cancelado']))) {
                    $mensaje = "No se puede registrar nota para esta cita debido a su estado.";
                } elseif (($is_first_srv || $is_tenth_srv) && $signos_count_srv === 0) {
                    $mensaje = "Debes ingresar signos vitales antes de guardar la nota (primera nota o revaloración).";
                } elseif ($is_tenth_srv && empty($_POST['valoracion_realizada'])) {
                    $mensaje = "En sesiones cada 10 es obligatorio marcar 'Valoración realizada'.";
                } else {
                    // insertar nota
                    $fecha_y_hora_de_nota = date("Y-m-d H:i:s");
                    $area                 = $_POST['area'] ?? $areaEspecialista;
                    $razon                = trim($_POST['razon'] ?? null);
                    $diagnostico          = trim($_POST['diagnostico'] ?? null);
                    $plan_tratamiento     = trim($_POST['plan_tratamiento'] ?? null);
                    $observaciones        = trim($_POST['observaciones'] ?? null);
                    $nivel_privacidad     = in_array($_POST['nivel_privacidad'] ?? 'normal', ['normal', 'sensible']) ? $_POST['nivel_privacidad'] : 'normal';

                    try {
                        $stmt = $conn->prepare("
                        INSERT INTO notas_de_sesion
                        (fk_id_paciente, fk_id_especialista, fk_id_cita, fecha_y_hora_de_nota, area, razon, diagnostico, plan_tratamiento, observaciones, nivel_privacidad)
                        VALUES
                        (:fk_id_paciente, :fk_id_especialista, :fk_id_cita, :fecha_y_hora_de_nota, :area, :razon, :diagnostico, :plan_tratamiento, :observaciones, :nivel_privacidad)
                    ");
                        $stmt->execute([
                            ':fk_id_paciente'       => $fk_id_paciente,
                            ':fk_id_especialista'   => $_SESSION['id_usuario'],
                            ':fk_id_cita'           => $fk_id_cita ?: null,
                            ':fecha_y_hora_de_nota' => $fecha_y_hora_de_nota,
                            ':area'                 => $area,
                            ':razon'                => $razon,
                            ':diagnostico'          => $diagnostico,
                            ':plan_tratamiento'     => $plan_tratamiento,
                            ':observaciones'        => $observaciones,
                            ':nivel_privacidad'     => $nivel_privacidad,
                        ]);

                        header("Location: registrar_notas.php?paciente=" . intval($fk_id_paciente) . "&saved_note=1");
                        exit;
                    } catch (Exception $e) {
                        error_log("Error insertar nota: " . $e->getMessage());
                        $mensaje = "Error al guardar la nota. Intenta de nuevo.";
                    }
                }
            }
        }
    }

    // Mostrar flash messages (si existen)
    $flash = $_SESSION['flash_msg'] ?? null;
    if (isset($_SESSION['flash_msg'])) {
        unset($_SESSION['flash_msg']);
    }

    // Ver indicadores por GET (resultado de acciones)
    $signos_saved_flag = isset($_GET['signos_saved']);
    $saved_note_flag   = isset($_GET['saved_note']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Registrar Nota y Signos - UBR</title>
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
    --rojo-oscuro: #c0392b;
    --azul: #4a90e2;
    --azul-oscuro: #357abd;
    --sombra: rgba(0, 0, 0, 0.15);
}

/* Reset + base */
*{box-sizing:border-box;margin:0;padding:0;font-family:Arial, sans-serif}
body{background:var(--gris-claro);color:var(--gris-oscuro);min-height:100vh}
.sidebar{width:220px;background:var(--gris-oscuro);color:var(--blanco-roto);position:fixed;height:100%;padding:20px 0;display:flex;flex-direction:column}
.sidebar h2{text-align:center;color:var(--verde);margin-bottom:20px;font-size:18px}
.sidebar a{color:var(--blanco-roto);padding:10px 18px;text-decoration:none;display:block;transition:background .2s}
.sidebar a:hover{background:var(--verde-oscuro)}
.sidebar a.active{background:var(--beige);color:var(--gris-oscuro)}

.main{margin-left:220px;padding:24px;}

/* Cards */
.card{background:var(--blanco-roto);padding:18px;border-radius:12px;box-shadow:0 8px 20px var(--sombra);margin-bottom:16px}
h1{color:var(--gris-oscuro);margin-bottom:12px}
.small{font-size:13px;color:var(--gris-medio)}

/* Buttons */
.btn{padding:10px 14px;border-radius:8px;border:none;background:var(--beige);color:#fff;cursor:pointer}
.btn.secondary{background:var(--beige);color:var(--gris-oscuro);border:1px solid rgba(0,0,0,0.06)}
.btn.ghost{background:transparent;border:1px dashed var(--gris-medio);color:var(--gris-oscuro)}

/* Forms */
label{display:block;margin-top:12px;font-weight:700;color:var(--gris-oscuro)}
input[type=text],input[type=number],input[type=date],select,textarea{width:100%;padding:8px;margin-top:6px;border-radius:8px;border:1px solid var(--gris-medio);background:#fff}
textarea{min-height:90px}

/* Sections hidden by default */
.collapsible { display:none; transition: all .25s ease; }

/* Signos and alert styling compact */
.signs-row{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}
@media(max-width:800px){.signs-row{grid-template-columns:repeat(2,1fr)}}
.sign-field{background:#fff;padding:8px;border-radius:8px;border:1px solid var(--gris-medio)}

/* Alert pill */
.alert-pill{display:inline-block;padding:6px 10px;border-radius:8px;background:var(--blanco-roto);border:1px solid rgba(0,0,0,0.04);color:var(--rojo);font-weight:600}

/* Table */
.table{width:100%;border-collapse:collapse;margin-top:12px}
.table th,.table td{padding:8px;border-bottom:1px solid var(--gris-claro);text-align:left}

/* utility */
.right{display:flex;justify-content:flex-end;gap:8px;align-items:center}
.hidden{display:none}
</style>
<script>
function toggle(id, btn){
    const el = document.getElementById(id);
    if(!el) return;
    if(el.style.display === 'block'){
        el.style.display = 'none';
        if(btn) btn.textContent = btn.dataset.showText || 'Mostrar';
    } else {
        el.style.display = 'block';
        if(btn) btn.textContent = btn.dataset.hideText || 'Ocultar';
        // scroll into view
        setTimeout(()=> el.scrollIntoView({behavior:'smooth', block:'center'}),100);
    }
}
</script>
</head>
<body>

<div class="sidebar">
    <h2>Panel Especialista</h2>
    <a href="dashboard.php">Inicio</a>
    <a href="pacientes.php">Pacientes</a>
    <a href="agenda.php">Agenda</a>
    <a href="registrar_notas.php" class="active">Registrar Nota</a>
    <a href="historial_libro.php?paciente=<?php echo $idPaciente ? intval($idPaciente) : '' ?>">Ver historial (libro)</a>
</div>

<div class="main">
    <h1>Registrar Nota y Signos</h1>

    <?php if ($flash): ?>
        <div class="card"><div class="small"><?php echo h($flash); ?></div></div>
    <?php endif; ?>

    <?php if ($signos_saved_flag): ?>
        <div class="card"><div class="small">Signos guardados correctamente.</div></div>
    <?php endif; ?>

    <?php if ($saved_note_flag): ?>
        <div class="card"><div class="small">Nota guardada correctamente.</div></div>
    <?php endif; ?>

    <?php if ($mensaje): ?>
        <div class="card"><div class="small"><?php echo h($mensaje); ?></div></div>
    <?php endif; ?>

    <div class="card">
        <form method="get">
            <label>Selecciona Paciente</label>
            <select name="paciente" onchange="this.form.submit()">
                <option value="">-- Selecciona --</option>
                <?php foreach ($pacientes as $p): ?>
                    <option value="<?php echo intval($p['id_paciente']); ?>"<?php echo($idPaciente && $idPaciente == $p['id_paciente']) ? 'selected' : ''; ?>>
                        <?php echo h($p['nombre'] . ' ' . $p['apellido']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <small class="small">Selecciona aquí para cargar al paciente.</small>
        </form>
    </div>

    <?php if ($idPaciente && ! $hasAppointments): ?>
        <div class="card">
            <div class="small">Este paciente <strong>no tiene citas válidas</strong> con usted. Crea una cita antes de registrar signos o notas.</div>
            <div style="margin-top:12px"><a class="btn secondary" href="agenda.php">Ir a Agenda / Crear cita</a></div>
        </div>
    <?php endif; ?>

    <?php if ($idPaciente && $hasAppointments): ?>

        <?php
            $is_first     = ($notas_count === 0);
            $next_session = $notas_count + 1;
            $is_tenth     = ($next_session % 10 === 0);
        ?>

        <?php if ($is_first): ?>
            <div class="card"><div class="small">Esta es la <strong>primera nota</strong> del paciente con este especialista. Debes registrar signos antes de guardar la nota.</div></div>
        <?php endif; ?>

        <?php if ($is_tenth): ?>
            <div class="card"><div class="small">Esta sesión es la <strong><?php echo intval($next_session); ?></strong> (revaloración cada 10 sesiones). Registra signos y realiza valoración antes de guardar la nota.</div></div>
        <?php endif; ?>

        <!-- Buttons to show other forms -->
        <div class="card">
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button class="btn" type="button" id="btn_signos" data-show-text="Mostrar registrar signos" data-hide-text="Ocultar registrar signos" onclick="toggle('panel_signos', this)">Mostrar registrar signos</button>
                <button class="btn" type="button" id="btn_alerta" data-show-text="Mostrar alerta clínica" data-hide-text="Ocultar alerta clínica" onclick="toggle('panel_alerta', this)">Mostrar alerta clínica</button>
                <button class="btn" type="button" id="btn_contacto" data-show-text="Mostrar contacto emergencia" data-hide-text="Ocultar contacto emergencia" onclick="toggle('panel_contacto', this)">Mostrar contacto emergencia</button>
            </div>
        </div>

        <!-- Registrar Signos (oculto por defecto) -->
        <div id="panel_signos" class="card collapsible">
            <h3>Registrar / Ver Signos Vitales</h3>
            <?php if (isset($tabla_signos_error)): ?>
                <div class="small">Error con tabla signos_vitales:<?php echo h($tabla_signos_error); ?></div>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="action" value="save_signos">
                <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">

                <label>Paciente (para signos)</label>
                <select name="fk_id_paciente_signos" required>
                    <option value="">-- Selecciona paciente --</option>
                    <?php foreach ($pacientes as $p): ?>
                        <option value="<?php echo intval($p['id_paciente']); ?>"<?php echo($idPaciente && $idPaciente == $p['id_paciente']) ? 'selected' : ''; ?>>
                            <?php echo h($p['nombre'] . ' ' . $p['apellido']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label style="margin-top:8px;">Relacionar con nota (opcional)</label>
                <select name="fk_id_nota_signos">
                    <option value="">(no vincular)</option>
                    <?php
                        $stmt = $conn->prepare("SELECT id_nota, fecha_y_hora_de_nota FROM notas_de_sesion WHERE fk_id_paciente = :id_paciente AND fk_id_especialista = :id_esp ORDER BY fecha_y_hora_de_nota DESC LIMIT 50");
                        $stmt->execute([':id_paciente' => $idPaciente ?: 0, ':id_esp' => $_SESSION['id_usuario']]);
                        $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($notes as $n) {
                            echo '<option value="' . intval($n['id_nota']) . '">' . h($n['fecha_y_hora_de_nota']) . ' (nota ' . intval($n['id_nota']) . ')</option>';
                        }
                    ?>
                </select>

                <div class="signs-row" style="margin-top:10px">
                    <div class="sign-field"><label>Presión sistólica</label><input type="number" name="presion_sistolica" min="0"></div>
                    <div class="sign-field"><label>Presión diastólica</label><input type="number" name="presion_diastolica" min="0"></div>
                    <div class="sign-field"><label>Pulso</label><input type="number" name="pulso" min="0"></div>
                    <div class="sign-field"><label>Temperatura (°C)</label><input type="text" name="temperatura" placeholder="36.6"></div>

                    <div class="sign-field"><label>Respiración</label><input type="number" name="respiracion" min="0"></div>
                    <div class="sign-field"><label>Saturación (%)</label><input type="number" name="saturacion" min="0" max="100"></div>
                    <div class="sign-field"><label>Peso (kg)</label><input type="text" name="peso" placeholder="70.5"></div>
                    <div class="sign-field"><label>Talla (m)</label><input type="text" name="talla" placeholder="1.70"></div>
                </div>

                <label style="margin-top:8px;">Observaciones</label>
                <textarea name="observaciones_signos"></textarea>

                <div style="margin-top:10px" class="right">
                    <button class="btn" type="submit">Guardar signos</button>
                    <button type="button" class="btn ghost" onclick="document.querySelectorAll('#panel_signos input[type=text], #panel_signos input[type=number], #panel_signos textarea').forEach(i=>i.value='')">Limpiar</button>
                </div>
            </form>

            <?php if ($signos_msg): ?>
                <div style="margin-top:12px" class="small"><?php echo h($signos_msg['text']); ?></div>
            <?php endif; ?>

            <h4 style="margin-top:12px">Últimos signos</h4>
            <?php if (empty($signos_rows)): ?>
                <div class="small">No hay registros de signos para este paciente.</div>
            <?php else: ?>
                <table class="table">
                    <thead><tr><th>Fecha</th><th>PA</th><th>Pulso</th><th>Temp</th><th>Resp</th><th>SpO₂</th><th>Peso</th><th>Talla</th><th>IMC</th></tr></thead>
                    <tbody>
                        <?php foreach ($signos_rows as $s): ?>
                            <tr>
                                <td><?php echo h($s['fecha_registro']); ?></td>
                                <td><?php echo($s['presion_sistolica'] || $s['presion_diastolica']) ? h(($s['presion_sistolica'] ?? '-') . '/' . ($s['presion_diastolica'] ?? '-')) : '-'; ?></td>
                                <td><?php echo $s['pulso'] ? h($s['pulso']) : '-'; ?></td>
                                <td><?php echo $s['temperatura'] ? h($s['temperatura']) : '-'; ?></td>
                                <td><?php echo $s['respiracion'] ? h($s['respiracion']) : '-'; ?></td>
                                <td><?php echo $s['saturacion'] ? h($s['saturacion']) : '-'; ?></td>
                                <td><?php echo $s['peso'] ? h($s['peso']) : '-'; ?></td>
                                <td><?php echo $s['talla'] ? h($s['talla']) : '-'; ?></td>
                                <td><?php echo $s['imc'] ? h($s['imc']) : '-'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- Alerta clínica (oculto por defecto) -->
        <div id="panel_alerta" class="card collapsible">
            <h3>Agregar Alerta Clínica</h3>
            <form method="post" action="guardar_alerta.php" id="form_alerta">
                <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="id_paciente" value="<?php echo intval($idPaciente); ?>">

                <label>Clave (tipo de alerta)</label>
                <input list="claves_list" name="clave_alerta" id="clave_alerta" placeholder="Ej: Alergias, Diabetes, Hipertensión" required>
                <datalist id="claves_list">
                    <option value="Alergias">
                    <option value="Alergias alimentarias">
                    <option value="Diabetes">
                    <option value="Hipertensión">
                    <option value="Asma">
                    <option value="Cardiopatía">
                    <option value="Epilepsia">
                    <option value="Obesidad">
                    <option value="Discapacidad">
                    <option value="Medicamentos permanentes">
                    <option value="Cirugías previas">
                    <option value="Embarazo">
                </datalist>

                <label>Valor (detalle)</label>
                <input list="valores_list" name="valor_alerta" id="valor_alerta" placeholder="Ej: Penicilina" required>
                <datalist id="valores_list"></datalist>
                <small class="small" id="help_valor">Selecciona o escribe el valor correspondiente.</small>

                <div style="margin-top:10px" class="right">
                    <button class="btn" type="submit">Guardar Alerta</button>
                    <button type="button" class="btn ghost" onclick="document.getElementById('clave_alerta').value='';document.getElementById('valor_alerta').value=''">Limpiar</button>
                </div>
            </form>

            <h4 style="margin-top:12px">Alertas Actuales</h4>
            <?php
                $bstmt = $conn->prepare("SELECT clave_bandera, valor_bandera FROM banderas_paciente WHERE fk_id_paciente = :id AND activo = 1");
                $bstmt->execute([':id' => $idPaciente ?: 0]);
                $banderas = $bstmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            <?php if (! empty($banderas)): ?>
                <?php foreach ($banderas as $b): ?>
                    <div class="alert-pill" style="margin-right:8px;margin-top:6px"><?php echo h($b['clave_bandera'] . ': ' . $b['valor_bandera']); ?></div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="small">No hay alertas activas.</div>
            <?php endif; ?>
        </div>

        <!-- Contacto emergencia (oculto por defecto) -->
        <div id="panel_contacto" class="card collapsible">
            <h3>Contacto de Emergencia</h3>
            <form method="post" action="guardar_contacto.php">
                <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="id_paciente" value="<?php echo intval($idPaciente); ?>">

                <label>Nombre del contacto</label>
                <input type="text" name="nombre_contacto" value="<?php
                                                                     $cur = $conn->prepare("SELECT nombre_de_contacto_de_emergencia, numero_de_contacto_de_emergencia FROM pacientes WHERE id_paciente = :id LIMIT 1");
                                                                     $cur->execute([':id' => $idPaciente ?: 0]);
                                                                     $cval = $cur->fetch(PDO::FETCH_ASSOC);
                                                                 echo h($cval['nombre_de_contacto_de_emergencia'] ?? '');
                                                                 ?>">

                <label>Teléfono del contacto</label>
                <input type="text" name="telefono_contacto" value="<?php echo h($cval['numero_de_contacto_de_emergencia'] ?? ''); ?>">

                <div style="margin-top:10px" class="right">
                    <button class="btn secondary" type="submit">Guardar Contacto</button>
                    <button type="button" class="btn ghost" onclick="document.querySelector('#panel_contacto input[name=nombre_contacto]').value='';document.querySelector('#panel_contacto input[name=telefono_contacto]').value=''">Limpiar</button>
                </div>
            </form>
        </div>

        <!-- Formulario Nota: dejar como estaba originalmente (visible siempre) -->
        <div class="card">
            <h3>Registrar Nota</h3>
            <form method="post">
                <input type="hidden" name="action" value="save_note">
                <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="fk_id_paciente" value="<?php echo intval($idPaciente); ?>">

                <label>Área</label>
                <select name="area" required>
                    <option value="<?php echo h($areaEspecialista); ?>"><?php echo h(ucfirst($areaEspecialista)); ?></option>
                </select>

                <label>Cita</label>
                <select name="fk_id_cita" required>
                    <option value="">-- Selecciona una cita --</option>
                    <?php foreach ($citasPaciente as $c):
                            if (in_array($c['estado'], ['no se presentó', 'reprogramado', 'cancelado'])) {
                                continue;
                            }

                        ?>
	                        <option value="<?php echo intval($c['id_cita']); ?>"><?php echo h(date("Y-m-d H:i", strtotime($c['fecha_y_hora_de_inicio'])) . ' - ' . date("H:i", strtotime($c['fecha_y_hora_de_fin'])) . ' (' . h($c['estado']) . ')'); ?></option>
	                    <?php endforeach; ?>
                </select>

                <?php if ($is_tenth): ?>
                    <label style="margin-top:10px;"><input id="valoracion_realizada" type="checkbox" name="valoracion_realizada" value="1"> Valoración realizada (obligatorio en sesiones cada 10)</label>
                <?php endif; ?>

                <label>Razón</label>
                <input type="text" name="razon" placeholder="Ej: Dolor lumbar">

                <label>Diagnóstico</label>
                <input type="text" name="diagnostico" placeholder="Ej: Lumbalgia">

                <label>Plan de tratamiento</label>
                <textarea name="plan_tratamiento"></textarea>

                <label>Observaciones</label>
                <textarea name="observaciones"></textarea>

                <label>Nivel de privacidad</label>
                <select name="nivel_privacidad">
                    <option value="normal">Normal</option>
                    <option value="sensible">Sensible</option>
                </select>

                <div style="margin-top:10px">
                    <?php if (($is_first || $is_tenth) && $signos_count_for_patient === 0): ?>
                        <div class="small" style="color:var(--rojo)">No puedes guardar la nota: primero registra signos vitales para este paciente.</div>
                    <?php endif; ?>
                </div>

                <div style="margin-top:12px;display:flex;gap:8px;align-items:center">
                    <button class="btn" type="submit">Guardar Nota</button>
                    <div class="small" style="margin-left:auto">Signos registrados para este paciente con usted: <strong><?php echo intval($signos_count_for_patient); ?></strong></div>
                </div>
            </form>
        </div>

    <?php endif; // hasAppointments ?>

</div>

<script>
// Dinámica ligerita para datalist de alertas (igual que antes)
(function(){
  const sugerencias = {
    "Alergias": ["Penicilina","Ibuprofeno","Mariscos","Látex","Polen","Ninguna"],
    "Alergias alimentarias": ["Maní","Lácteos","Gluten","Mariscos","Soja","Ninguna"],
    "Diabetes": ["Tipo I","Tipo II","Gestacional","Controlada con medicación","No aplica"],
    "Hipertensión": ["Sí","No","Controlada con medicamento","En seguimiento"]
    // puedes añadir más...
  };

  const claveEl = document.getElementById('clave_alerta');
  const valorEl = document.getElementById('valor_alerta');
  const valoresList = document.getElementById('valores_list');
  const helpValor = document.getElementById('help_valor');

  function rellenarValoresParaClave(clave) {
    if (!valoresList) return;
    valoresList.innerHTML = '';
    if (!clave) { if (helpValor) helpValor.textContent = 'Selecciona o escribe el valor correspondiente.'; return; }
    const claves = Object.keys(sugerencias);
    let keyFound = claves.find(k => k.toLowerCase() === clave.toLowerCase());
    if (!keyFound) keyFound = claves.find(k => k.toLowerCase().includes(clave.toLowerCase()));
    if (!keyFound) { if (helpValor) helpValor.textContent = 'No hay sugerencias específicas.'; return; }
    const opciones = sugerencias[keyFound];
    opciones.forEach(v => {
      const opt = document.createElement('option'); opt.value = v; valoresList.appendChild(opt);
    });
    if (helpValor) helpValor.textContent = 'Sugerencias para "' + keyFound + '": ' + opciones.join(', ');
  }

  if (claveEl) claveEl.addEventListener('input', function(){ rellenarValoresParaClave(this.value); });
  if (valorEl) valorEl.addEventListener('focus', function(){ if (!this.value) rellenarValoresParaClave(claveEl ? claveEl.value : ''); });

  const formAviso = document.getElementById('form_alerta');
  formAviso && formAviso.addEventListener('submit', function(e){
    if (!document.querySelector('[name="clave_alerta"]').value.trim() || !document.querySelector('[name="valor_alerta"]').value.trim()) {
      e.preventDefault(); alert('Por favor completa la clave y el valor de la alerta antes de guardar.');
    }
  });
})();
</script>
</body>
</html>