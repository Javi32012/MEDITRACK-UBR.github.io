<?php
// historial_libro.php - versión corregida (eliminado uso de columna inexistente creado_en)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

date_default_timezone_set('America/Mexico_City');

session_start();
if (! isset($_SESSION['id_usuario'])) {
    header("Location: login.php");
    exit;
}

require 'conexion.php'; // debe definir $conn (PDO)
if (!isset($conn) || !($conn instanceof PDO)) {
    die("Error de configuración: conexion.php debe crear \$conn como PDO.");
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

// helpers
function h($s) { return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function sanitize_date($d) {
    if (!$d) return '';
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt ? $dt->format('Y-m-d') : '';
}
function int_or_zero($v){ return isset($v) && is_numeric($v) ? intval($v) : 0; }
function flash_set($k,$v){ $_SESSION['flash_'.$k] = $v; }
function flash_get($k){ $t = $_SESSION['flash_'.$k] ?? null; if(isset($_SESSION['flash_'.$k])) unset($_SESSION['flash_'.$k]); return $t; }

// --------------------
// POST handlers: guardar contacto / alerta (con CSRF)
// --------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validaciones básicas
        $paciente_id = int_or_zero($_POST['paciente_id'] ?? $_POST['paciente'] ?? 0);
        if ($paciente_id <= 0) throw new Exception('Paciente no especificado.');

        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception('Token CSRF inválido. Refresca la página e intenta de nuevo.');
        }

        if (isset($_POST['action']) && $_POST['action'] === 'guardar_contacto') {
            $nombre_contacto = trim($_POST['nombre_contacto'] ?? '');
            $telefono_contacto = trim($_POST['telefono_contacto'] ?? '');
            if ($nombre_contacto === '' || $telefono_contacto === '') throw new Exception('Nombre y teléfono del contacto son obligatorios.');

            $stmt = $conn->prepare("UPDATE pacientes SET nombre_de_contacto_de_emergencia = :nom, numero_de_contacto_de_emergencia = :tel WHERE id_paciente = :id");
            $stmt->execute([':nom'=>$nombre_contacto, ':tel'=>$telefono_contacto, ':id'=>$paciente_id]);

            flash_set('success', 'Contacto de emergencia actualizado correctamente.');
            header("Location: historial_libro.php?paciente=".$paciente_id);
            exit;
        }

        if (isset($_POST['action']) && $_POST['action'] === 'guardar_alerta') {
            $clave = trim($_POST['clave_alerta'] ?? '');
            $valor = trim($_POST['valor_alerta'] ?? '');
            if ($clave === '' || $valor === '') throw new Exception('Clave y valor de la alerta son obligatorios.');

            // Insert con creado_at y creado_por
            $stmt = $conn->prepare("INSERT INTO banderas_paciente (fk_id_paciente, clave_bandera, valor_bandera, activo, creado_por, creado_at) VALUES (:id, :clave, :valor, 1, :creador, NOW())");
            $stmt->execute([':id'=>$paciente_id, ':clave'=>$clave, ':valor'=>$valor, ':creador'=>$_SESSION['id_usuario']]);

            flash_set('success', 'Alerta clínica agregada correctamente.');
            header("Location: historial_libro.php?paciente=".$paciente_id);
            exit;
        }

    } catch (Exception $e) {
        flash_set('error', $e->getMessage());
        header("Location: historial_libro.php?paciente=".$paciente_id);
        exit;
    }
}

// --------------------
// GET filtros / parámetros
// --------------------
$paciente_id     = isset($_GET['paciente']) && intval($_GET['paciente']) > 0 ? intval($_GET['paciente']) : 0;
$especialidad_id = isset($_GET['especialidad']) && intval($_GET['especialidad']) > 0 ? intval($_GET['especialidad']) : 0;
$fecha_from      = sanitize_date($_GET['fecha_from'] ?? '');
$fecha_to        = sanitize_date($_GET['fecha_to'] ?? '');

// paginación para "todos los signos"
$sv_page = max(1, int_or_zero($_GET['sv_page'] ?? 1));
$sv_limit = 50; // registros por página
$sv_offset = ($sv_page - 1) * $sv_limit;

// --------------------
// Listas (selects)
// --------------------
$pacientes = $conn->query("SELECT id_paciente, nombre, apellido, expediente FROM pacientes ORDER BY nombre, apellido")->fetchAll(PDO::FETCH_ASSOC);
$especialidades = $conn->query("SELECT id_especialidad, nombre FROM especialidades ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);

// --------------------
// Datos del paciente seleccionado
// --------------------
$pac = null;
$banderas = [];
$notas = [];
$last_vital = null;
$all_vitals = [];
$total_vitals_count = 0;

if ($paciente_id) {
    // paciente
    $stmt = $conn->prepare("SELECT id_paciente, nombre, apellido, expediente, fecha_de_registro, fecha_de_nacimiento, sexo, telefono, localidad, direccion, nombre_de_contacto_de_emergencia, numero_de_contacto_de_emergencia FROM pacientes WHERE id_paciente = :id LIMIT 1");
    $stmt->execute([':id'=>$paciente_id]);
    $pac = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($pac) {
        // banderas activas: ORDER BY usando COALESCE(creado_at, NOW())
        $bst = $conn->prepare("SELECT id_bandera, clave_bandera, valor_bandera, activo, creado_por, COALESCE(creado_at, NOW()) AS creado_when FROM banderas_paciente WHERE fk_id_paciente = :id AND activo = 1 ORDER BY creado_when DESC");
        $bst->execute([':id'=>$paciente_id]);
        $banderas = $bst->fetchAll(PDO::FETCH_ASSOC);

        // último signo
        $stmt = $conn->prepare("SELECT id_signo, fecha_registro, presion_sistolica, presion_diastolica, pulso, temperatura, respiracion, saturacion, peso, talla, imc, observaciones, fk_id_nota FROM signos_vitales WHERE fk_id_paciente = :id ORDER BY fecha_registro DESC LIMIT 1");
        $stmt->execute([':id'=>$paciente_id]);
        $last_vital = $stmt->fetch(PDO::FETCH_ASSOC);

        // total de signos (para paginación)
        $cnt = $conn->prepare("SELECT COUNT(*) AS cnt FROM signos_vitales WHERE fk_id_paciente = :id");
        $cnt->execute([':id'=>$paciente_id]);
        $total_vitals_count = intval($cnt->fetchColumn() ?? 0);

        // signos paginados (todos los signos - tabla paginada)
        $stmt = $conn->prepare("SELECT id_signo, fecha_registro, presion_sistolica, presion_diastolica, pulso, temperatura, respiracion, saturacion, peso, talla, imc, observaciones, fk_id_nota FROM signos_vitales WHERE fk_id_paciente = :id ORDER BY fecha_registro DESC LIMIT :lim OFFSET :off");
        $stmt->bindValue(':id', $paciente_id, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $sv_limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $sv_offset, PDO::PARAM_INT);
        $stmt->execute();
        $all_vitals = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // notas con joins, aplicar filtros de especialidad y fechas si vienen
        $sql = "SELECT n.id_nota, n.fk_id_especialista, n.fk_id_cita, n.fecha_y_hora_de_nota, n.area, n.razon, n.diagnostico, n.plan_tratamiento, n.observaciones,
                       e.id_usuario AS esp_id, e.nombre AS esp_nombre, e.apellido AS esp_apellido, esp.id_especialidad AS esp_id_especialidad, esp.nombre AS especialidad_nombre
                FROM notas_de_sesion n
                LEFT JOIN especialistas e ON e.id_usuario = n.fk_id_especialista
                LEFT JOIN especialidades esp ON e.fk_id_especialidad = esp.id_especialidad
                WHERE n.fk_id_paciente = :id_paciente";
        $params = [':id_paciente' => $paciente_id];

        if ($especialidad_id) {
            $sql .= " AND esp.id_especialidad = :esp_id";
            $params[':esp_id'] = $especialidad_id;
        }
        if ($fecha_from) {
            $sql .= " AND n.fecha_y_hora_de_nota >= :ffrom";
            $params[':ffrom'] = $fecha_from . " 00:00:00";
        }
        if ($fecha_to) {
            $sql .= " AND n.fecha_y_hora_de_nota <= :fto";
            $params[':fto'] = $fecha_to . " 23:59:59";
        }

        $sql .= " ORDER BY n.fecha_y_hora_de_nota ASC";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $notas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// --------------------
// Preparar páginas HTML (buffer) - tipo "libro"
// --------------------
$pages = [];
if ($pac) {
    ob_start();
    ?>
    <div class="page page-idx" data-idx="1" data-nota-id="">
      <div class="page-controls">
        <button type="button" class="btn small" onclick="togglePanelInPage('contact-panel')">Contacto</button>
        <button type="button" class="btn small" onclick="togglePanelInPage('alert-panel')">Alertas</button>
        <button type="button" class="btn small" onclick="toggleAllVitals()">Ver todos signos</button>
      </div>

      <h3>Ficha: <?php echo h($pac['nombre'] . ' ' . $pac['apellido'])?></h3>
      <div class="meta">Expediente: <?php echo h($pac['expediente'])?> — Registrado: <?php echo h($pac['fecha_de_registro'] ?? '')?></div>

      <p><strong>Fecha de nacimiento:</strong> <?php echo h($pac['fecha_de_nacimiento'] ?? '')?></p>
      <p><strong>Sexo:</strong> <?php echo h($pac['sexo'] ?? '')?></p>
      <p><strong>Teléfono:</strong> <?php echo h($pac['telefono'] ?? '')?></p>
      <p><strong>Localidad:</strong> <?php echo h($pac['localidad'] ?? '')?></p>
      <p><strong>Dirección:</strong><br><?php echo nl2br(h($pac['direccion'] ?? ''))?></p>
      <p><strong>Contacto emergencia:</strong> <?php echo h($pac['nombre_de_contacto_de_emergencia'] ?? '')?> (<?php echo h($pac['numero_de_contacto_de_emergencia'] ?? '')?>)</p>

      <?php if (! empty($banderas)): ?>
        <div style="margin-top:10px">
          <strong>Alertas:</strong><br>
          <?php foreach ($banderas as $b): ?>
            <span class="alerta"><?php echo h($b['clave_bandera'])?>: <?php echo h($b['valor_bandera'])?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <hr style="margin:12px 0">

      <h4>Últimos signos vitales</h4>
      <?php if ($last_vital): ?>
        <div class="last-vitals">
          <div><strong>Registrado:</strong> <?php echo h($last_vital['fecha_registro'])?></div>
          <div><strong>Presión:</strong> <?php echo h($last_vital['presion_sistolica'] ?? '-')?> / <?php echo h($last_vital['presion_diastolica'] ?? '-')?> mmHg</div>
          <div><strong>Pulso:</strong> <?php echo h($last_vital['pulso'] ?? '-')?> /min</div>
          <div><strong>Temperatura (°C):</strong> <?php echo h($last_vital['temperatura'] ?? '-')?></div>
          <div><strong>Respiración:</strong> <?php echo h($last_vital['respiracion'] ?? '-')?> /min</div>
          <div><strong>Saturación:</strong> <?php echo h($last_vital['saturacion'] ?? '-')?> %</div>
          <div><strong>Peso:</strong> <?php echo h($last_vital['peso'] ?? '-')?> kg</div>
          <div><strong>Talla:</strong> <?php echo h($last_vital['talla'] ?? '-')?> m</div>
          <?php if (! empty($last_vital['observaciones'])): ?>
            <div style="margin-top:8px"><strong>Observaciones:</strong> <?php echo nl2br(h($last_vital['observaciones']))?></div>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div style="color:var(--gris-medio)">No hay signos vitales registrados aún.</div>
      <?php endif; ?>

      <!-- formularios ocultos dentro de la página -->
      <div id="contact-panel" class="inline-panel" style="display:none">
        <h4>Actualizar Contacto de Emergencia</h4>
        <form method="post" action="historial_libro.php?paciente=<?php echo $paciente_id?>">
          <input type="hidden" name="paciente_id" value="<?php echo $paciente_id?>">
          <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
          <input type="hidden" name="action" value="guardar_contacto">
          <label>Nombre del contacto</label>
          <input type="text" name="nombre_contacto" value="<?php echo h($pac['nombre_de_contacto_de_emergencia'] ?? '')?>" required>
          <label>Teléfono</label>
          <input type="text" name="telefono_contacto" value="<?php echo h($pac['numero_de_contacto_de_emergencia'] ?? '')?>" required>
          <div style="margin-top:8px">
            <button type="submit" class="btn">Guardar</button>
            <button type="button" class="btn secondary" onclick="togglePanelInPage('contact-panel')">Cerrar</button>
          </div>
        </form>
      </div>

      <div id="alert-panel" class="inline-panel" style="display:none">
        <h4>Agregar Alerta Clínica</h4>
        <form method="post" action="historial_libro.php?paciente=<?php echo $paciente_id?>" id="form_alerta_page">
          <input type="hidden" name="paciente_id" value="<?php echo $paciente_id?>">
          <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
          <input type="hidden" name="action" value="guardar_alerta">
          <label>Clave (tipo)</label>
          <input list="claves_list" name="clave_alerta" id="clave_alerta" placeholder="Ej: Alergias, Diabetes" required>
          <datalist id="claves_list">
            <option value="Alergias"><option value="Alergias alimentarias"><option value="Diabetes"><option value="Hipertensión"><option value="Asma"><option value="Cardiopatía"><option value="Epilepsia"><option value="Obesidad">
          </datalist>

          <label>Valor (detalle)</label>
          <input list="valores_list" name="valor_alerta" id="valor_alerta" placeholder="Ej: Penicilina, Tipo II" required>
          <datalist id="valores_list"></datalist>

          <div style="margin-top:8px">
            <button type="submit" class="btn">Guardar alerta</button>
            <button type="button" class="btn secondary" onclick="togglePanelInPage('alert-panel')">Cerrar</button>
          </div>
        </form>
      </div>

    </div>
    <?php
    $pages[] = ob_get_clean();

    // Si no hay notas, página 2 informativa
    if (empty($notas)) {
        ob_start();
        ?>
        <div class="page page-idx" data-idx="2" data-nota-id="">
          <h3>No hay notas registradas</h3>
          <p class="meta">No se encontraron notas con los filtros aplicados.</p>
        </div>
        <?php
        $pages[] = ob_get_clean();
    } else {
        $idx = 2;
        foreach ($notas as $n) {
            // tomar signos asociados a nota
            $stmtVitals = $conn->prepare("SELECT id_signo, fecha_registro, presion_sistolica, presion_diastolica, pulso, temperatura, respiracion, saturacion, peso, talla, imc, observaciones FROM signos_vitales WHERE fk_id_nota = :id_nota ORDER BY fecha_registro DESC");
            $stmtVitals->execute([':id_nota' => $n['id_nota']]);
            $vitals_for_note = $stmtVitals->fetchAll(PDO::FETCH_ASSOC);

            ob_start();
            ?>
            <div class="page page-idx" data-idx="<?php echo $idx?>" data-nota-id="<?php echo intval($n['id_nota'])?>">
              <h3>Nota - <?php echo h(date("Y-m-d", strtotime($n['fecha_y_hora_de_nota'])))?></h3>
              <div class="meta">
                <?php echo h(date("H:i", strtotime($n['fecha_y_hora_de_nota'])))?> — <?php echo h($n['area'] ?? '')?>
                <?php if (! empty($n['esp_nombre'])): ?> — <?php echo h($n['esp_nombre'] . ' ' . $n['esp_apellido'])?> (<?php echo h($n['especialidad_nombre'] ?? '')?>)<?php endif; ?>
              </div>

              <div class="note-section">
                <strong>Razón:</strong>
                <p><?php echo nl2br(h($n['razon'] ?? ''))?></p>
              </div>

              <div class="note-section">
                <strong>Diagnóstico:</strong>
                <p><?php echo nl2br(h($n['diagnostico'] ?? ''))?></p>
              </div>

              <?php if (! empty($n['plan_tratamiento'])): ?>
                <div class="note-section">
                  <strong>Plan de tratamiento:</strong>
                  <p><?php echo nl2br(h($n['plan_tratamiento']))?></p>
                </div>
              <?php endif; ?>

              <?php if (! empty($n['observaciones'])): ?>
                <div class="note-section">
                  <strong>Observaciones:</strong>
                  <p><?php echo nl2br(h($n['observaciones']))?></p>
                </div>
              <?php endif; ?>

              <?php if (! empty($vitals_for_note)): ?>
                <div style="margin-top:12px;">
                  <button type="button" class="btn btn-vitals" onclick="toggleVitals('vitals-<?php echo intval($n['id_nota'])?>')">Ver signos vitales de esta nota (<?php echo count($vitals_for_note)?>)</button>
                </div>

                <div id="vitals-<?php echo intval($n['id_nota'])?>" class="vitals-panel" style="display:none;margin-top:10px;border:1px solid #eee;padding:10px;border-radius:6px;background:#fff;">
                  <strong>Signos vitales registrados para esta nota</strong>
                  <div style="margin-top:8px;font-size:14px;">
                    <?php foreach ($vitals_for_note as $v): ?>
                      <div style="margin-top:8px;padding:8px;border-bottom:1px dashed #eee">
                        <div><strong>Registrado:</strong> <?php echo h($v['fecha_registro'])?></div>
                        <div><strong>Presión:</strong> <?php echo h($v['presion_sistolica'] ?? '-')?> / <?php echo h($v['presion_diastolica'] ?? '-')?> mmHg</div>
                        <div><strong>Pulso:</strong> <?php echo h($v['pulso'] ?? '-')?> /min</div>
                        <div><strong>Temperatura (°C):</strong> <?php echo h($v['temperatura'] ?? '-')?></div>
                        <div><strong>Respiración:</strong> <?php echo h($v['respiracion'] ?? '-')?> /min</div>
                        <div><strong>Saturación:</strong> <?php echo h($v['saturacion'] ?? '-')?> %</div>
                        <div><strong>Peso:</strong> <?php echo h($v['peso'] ?? '-')?> kg</div>
                        <div><strong>Talla:</strong> <?php echo h($v['talla'] ?? '-')?> m</div>
                        <?php if (! empty($v['observaciones'])): ?>
                          <div style="margin-top:6px"><strong>Observaciones:</strong> <?php echo nl2br(h($v['observaciones']))?></div>
                        <?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>

            </div>
            <?php
            $pages[] = ob_get_clean();
            $idx++;
        }
    }
}

$total_pages = max(1, count($pages));
$flash_success = flash_get('success');
$flash_error = flash_get('error');
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Historial (Libro)</title>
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
*{box-sizing:border-box}
body{font-family:Arial, Helvetica, sans-serif;margin:0;background:var(--gris-claro);color:var(--gris-oscuro)}
.app {display:flex;min-height:100vh;}
.sidebar {width:220px;background:var(--gris-oscuro);color:var(--blanco-roto);padding:18px;position:fixed;height:100%;}
.sidebar h2{color:var(--verde);text-align:center;margin:0 0 12px}
.sidebar a{display:block;color:var(--blanco-roto);text-decoration:none;padding:10px;border-radius:6px;margin-bottom:6px}
.sidebar a:hover{background:var(--verde-oscuro)}
.content{margin-left:220px;padding:18px;flex:1}
.book-wrap{max-width:980px;margin:0 auto}
.book-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;gap:12px;flex-wrap:wrap}
.book-title{font-size:20px;font-weight:700}
.controls{display:flex;gap:8px;align-items:center}
.btn{background:var(--beige);color:#fff;padding:8px 12px;border-radius:8px;text-decoration:none;border:none;cursor:pointer}
.btn.secondary{background:var(--verde)}
.btn-vitals{background:var(--beige); color:var(--gris-oscuro); border:1px solid rgba(0,0,0,0.06); padding:8px 10px; border-radius:6px; cursor:pointer}
.info{color:var(--gris-medio);font-size:14px}
.filter-row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.filter-row select, .filter-row input[type="date"]{padding:8px;border-radius:6px;border:1px solid #ddd;background:white}
.book {position:relative; height:560px; perspective:1400px; margin-top:10px}
.page { position:absolute;width:100%;height:100%;left:0;top:0;background:linear-gradient(180deg,#fff 0%,#fbfbfb 100%);border-radius:6px;box-shadow:0 6px 18px rgba(0,0,0,0.12);padding:28px;transform-origin:left center;backface-visibility:hidden;transform-style:preserve-3d;transition:transform 650ms cubic-bezier(.2,.9,.3,1),box-shadow 300ms;overflow:auto;}
.page.hidden { display:none; }

/* controls inside page */
.page-controls { position:absolute; right:20px; top:18px; display:flex; gap:8px; z-index:30; }
.page-controls .btn.small{ padding:6px 8px; font-size:13px; background:var(--gris-claro); color:black; border-radius:6px; border:none; cursor:pointer; box-shadow:0 4px 10px rgba(0,0,0,0.06) }
.page-controls .btn.small.secondary{ background:var(--verde) }

/* inline panels inside page */
.inline-panel{ background:#fff; border:1px solid #eee; padding:12px; border-radius:8px; margin-top:12px; box-shadow:0 6px 18px rgba(0,0,0,0.04) }
.inline-panel input, .inline-panel textarea{ width:100%; padding:8px; margin-top:6px; border-radius:6px; border:1px solid #ddd; }
.inline-panel h4{ margin-top:6px; margin-bottom:6px }

/* page content */
.page h3{margin-top:0;margin-bottom:6px;color:var(--gris-oscuro)}
.meta{font-size:13px;color:var(--gris-medio);margin-bottom:12px}
.note-section{margin-bottom:10px;border-top:1px dotted #eee;padding-top:10px}
.alerta{display:inline-block;background:var(--rojo);color:white;padding:6px 10px;border-radius:6px;margin:4px 6px 6px 0;font-weight:700;font-size:13px}
.pager{margin-top:12px;display:flex;align-items:center;gap:12px}
.page-num{font-weight:700;color:var(--gris-medio)}
.all-vitals-panel{background:#fff;padding:12px;border-radius:8px;border:1px solid #eee;margin-top:12px;display:none}
.all-vitals-panel table{width:100%;border-collapse:collapse}
.all-vitals-panel th, .all-vitals-panel td{padding:8px;border-bottom:1px solid #f0f0f0;text-align:left;font-size:13px}
@media (max-width:900px){ .book{height:480px} .page-controls{right:12px;top:12px} }
.small{font-size:13px;color:var(--gris-medio)}
</style>
</head>
<body>
<div class="app">
  <nav class="sidebar">
    <h2>Panel Especialista</h2>
    <a href="dashboard.php">Inicio</a>
    <a href="pacientes.php">Pacientes</a>
    <a href="agenda.php">Agenda</a>
    <a href="registrar_notas.php">Registrar Notas</a>
    <a href="historial_libro.php" style="background:var(--beige);color:var(--gris-oscuro)">Ver historial (libro)</a>
  </nav>

  <main class="content">
    <div class="book-wrap">
      <div class="book-header">
        <div>
          <div class="book-title">Historial tipo libro</div>
          <div class="info"><?php echo $pac ? h($pac['nombre'] . ' ' . $pac['apellido']) : 'Selecciona paciente y filtros para ver historial'?></div>
          <?php if ($flash_success): ?><div style="color:green;margin-top:6px"><?php echo h($flash_success)?></div><?php endif; ?>
          <?php if ($flash_error): ?><div style="color:var(--rojo);margin-top:6px"><?php echo h($flash_error)?></div><?php endif; ?>
        </div>

        <div class="controls">
          <form id="filtrosForm" method="get" style="display:flex;gap:8px;align-items:center" class="filter-row">
            <label for="paciente">Paciente</label>
            <select name="paciente" id="paciente" onchange="document.getElementById('filtrosForm').submit()">
              <option value="">-- Todos --</option>
              <?php foreach ($pacientes as $p): ?>
                <option value="<?php echo $p['id_paciente']?>" <?php echo ($paciente_id && $paciente_id == $p['id_paciente']) ? 'selected' : ''?>>
                  <?php echo h($p['nombre'] . ' ' . $p['apellido'])?> (<?php echo h($p['expediente'])?>)
                </option>
              <?php endforeach; ?>
            </select>

            <label for="especialidad">Especialidad</label>
            <select name="especialidad" id="especialidad" onchange="document.getElementById('filtrosForm').submit()">
              <option value="">-- Todas --</option>
              <?php foreach ($especialidades as $esp): ?>
                <option value="<?php echo $esp['id_especialidad']?>" <?php echo ($especialidad_id && $especialidad_id == $esp['id_especialidad']) ? 'selected' : ''?>>
                  <?php echo h($esp['nombre'])?>
                </option>
              <?php endforeach; ?>
            </select>

            <label for="fecha_from">Desde</label>
            <input type="date" name="fecha_from" id="fecha_from" value="<?php echo h($fecha_from)?>">

            <label for="fecha_to">Hasta</label>
            <input type="date" name="fecha_to" id="fecha_to" value="<?php echo h($fecha_to)?>">

            <button class="btn" type="submit">Aplicar</button>
            <a class="btn secondary" href="historial_libro.php" style="text-decoration:none;padding:8px 10px">Limpiar</a>
          </form>
        </div>
      </div>

      <?php if (! $pac): ?>
        <div style="background:white;padding:18px;border-radius:8px;box-shadow:0 6px 18px rgba(0,0,0,0.06)">
          <p>Selecciona un paciente y aplica filtros para ver el historial tipo libro. Si no seleccionas paciente, se mostrará un listado vacío hasta elegir uno.</p>
        </div>
      <?php else: ?>
        <div class="book" id="book">
          <?php for ($i = 0; $i < $total_pages; $i++) { echo $pages[$i]; } ?>
        </div>

        <!-- Panel todos los signos (paginado) -->
        <div id="all-vitals-panel" class="all-vitals-panel">
          <h4>Signos vitales (página <?php echo $sv_page ?> / <?php echo max(1, ceil($total_vitals_count / $sv_limit)) ?>)</h4>
          <?php if (empty($all_vitals)): ?>
            <div class="small">No hay registros en esta página.</div>
          <?php else: ?>
            <table>
              <thead>
                <tr><th>Fecha</th><th>Presión</th><th>Pulso</th><th>Temp</th><th>Saturación</th><th>Peso</th><th>Talla</th><th>Nota</th></tr>
              </thead>
              <tbody>
                <?php foreach ($all_vitals as $v): ?>
                  <tr>
                    <td><?php echo h($v['fecha_registro'])?></td>
                    <td><?php echo h($v['presion_sistolica'] ?? '-')?>/<?php echo h($v['presion_diastolica'] ?? '-')?></td>
                    <td><?php echo h($v['pulso'] ?? '-')?></td>
                    <td><?php echo h($v['temperatura'] ?? '-')?></td>
                    <td><?php echo h($v['saturacion'] ?? '-')?>%</td>
                    <td><?php echo h($v['peso'] ?? '-')?></td>
                    <td><?php echo h($v['talla'] ?? '-')?></td>
                    <td><?php if ($v['fk_id_nota']) { echo '<a href="#" onclick="gotoNoteById(' . intval($v['fk_id_nota']) . ');return false;">Ir a nota</a>'; } else { echo '-'; } ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>

            <div style="display:flex;gap:8px;align-items:center;margin-top:8px">
              <?php
                $total_sv_pages = max(1, ceil($total_vitals_count / $sv_limit));
                $base_url = 'historial_libro.php?paciente='.$paciente_id;
                if ($especialidad_id) $base_url .= '&especialidad='.intval($especialidad_id);
                if ($fecha_from) $base_url .= '&fecha_from='.urlencode($fecha_from);
                if ($fecha_to) $base_url .= '&fecha_to='.urlencode($fecha_to);
              ?>
              <a class="btn" href="<?php echo $base_url . '&sv_page=' . max(1, $sv_page-1) ?>">Anterior</a>
              <a class="btn" href="<?php echo $base_url . '&sv_page=' . min($total_sv_pages, $sv_page+1) ?>">Siguiente</a>
              <div class="small" style="margin-left:auto">Mostrando <?php echo count($all_vitals)?> de <?php echo $total_vitals_count ?> registros</div>
            </div>

          <?php endif; ?>
        </div>

        <div class="pager" style="max-width:980px;margin:12px auto;display:flex;align-items:center;gap:10px">
          <button class="btn" id="prevBtn">Anterior</button>
          <button class="btn" id="nextBtn">Siguiente</button>
          <div class="page-num" id="pagePos">Página <span id="curPage">1</span> / <span id="totalPages"><?php echo $total_pages?></span></div>
          <div style="margin-left:auto">
            <label style="font-size:13px;color:var(--gris-medio)">Ir a:</label>
            <input type="number" id="gotoInput" min="1" max="<?php echo $total_pages?>" style="width:70px;padding:6px;border-radius:6px;border:1px solid #ddd">
            <button class="btn secondary" id="gotoBtn">Ir</button>
          </div>
        </div>
      <?php endif; ?>

    </div>
  </main>
</div>

<script>
// Toggle inline panels in the current visible page
function togglePanelInPage(id){
    const el = document.getElementById(id);
    if (!el) return;
    el.style.display = (el.style.display === 'block') ? 'none' : 'block';
    if (el.style.display === 'block') el.scrollIntoView({behavior:'smooth', block:'center'});
}

function toggleVitals(id){
    const el = document.getElementById(id);
    if(!el) return;
    el.style.display = (el.style.display === 'block') ? 'none' : 'block';
    if(el.style.display === 'block') el.scrollIntoView({behavior:'smooth', block:'center'});
}

function toggleAllVitals(){
    const el = document.getElementById('all-vitals-panel');
    if(!el) return;
    el.style.display = (el.style.display === 'block') ? 'none' : 'block';
    if(el.style.display === 'block') el.scrollIntoView({behavior:'smooth', block:'center'});
}

// Libro navigation
(function(){
  const pages = Array.from(document.querySelectorAll('.book .page-idx'));
  if (!pages.length) return;

  let current = 0;
  const total = pages.length;
  const curPageEl = document.getElementById('curPage');
  const totalPagesEl = document.getElementById('totalPages');

  function showIndex(i){
    if (i < 0 || i >= total) return;
    pages.forEach((p, idx) => {
      if (idx === i) { p.style.display='block'; p.classList.remove('hidden'); p.style.transform='rotateY(0deg)'; p.style.zIndex = total-idx; }
      else { p.style.display='none'; p.classList.add('hidden'); p.style.zIndex = 0; }
    });
    current = i;
    if (curPageEl) curPageEl.textContent = (current+1);
  }

  // init
  showIndex(0);

  document.getElementById('prevBtn') && document.getElementById('prevBtn').addEventListener('click', ()=> showIndex(Math.max(0,current-1)));
  document.getElementById('nextBtn') && document.getElementById('nextBtn').addEventListener('click', ()=> showIndex(Math.min(total-1,current+1)));
  document.getElementById('gotoBtn') && document.getElementById('gotoBtn').addEventListener('click', ()=> {
    const v = parseInt(document.getElementById('gotoInput').value,10);
    if (!isNaN(v) && v>=1 && v<=total) showIndex(v-1);
  });

  document.addEventListener('keydown', function(e){
    if (e.key === 'ArrowRight') showIndex(Math.min(total-1,current+1));
    if (e.key === 'ArrowLeft') showIndex(Math.max(0,current-1));
  });

  // expose function to go to note by id using data-nota-id
  window.gotoNoteById = function(id_nota){
    const pagesArr = Array.from(document.querySelectorAll('.book .page-idx'));
    for (let i=0;i<pagesArr.length;i++){
      const dataNota = pagesArr[i].dataset.notaId;
      if (dataNota && parseInt(dataNota,10) === parseInt(id_nota,10)) {
        showIndex(i);
        // open vitals panel if present
        setTimeout(()=> {
          const panel = document.getElementById('vitals-' + id_nota);
          if (panel) panel.style.display = 'block';
        }, 200);
        return;
      }
    }
    alert('No se encontró la nota en las páginas visibles.');
  };
})();

// Alertas datalist sugerencias (simple)
(function(){
  const sugerencias = {
    "Alergias": ["Penicilina","Ibuprofeno","Mariscos","Látex","Polen","Ninguna"],
    "Diabetes": ["Tipo I","Tipo II","Gestacional","Controlada con medicación"],
    "Hipertensión": ["Controlada con medicamento","En seguimiento"]
  };
  const claveEl = document.getElementById('clave_alerta');
  const valorEl = document.getElementById('valor_alerta');
  const valoresList = document.getElementById('valores_list');
  function rellenarValoresParaClave(clave) {
    if (!valoresList) return;
    valoresList.innerHTML = '';
    if (!clave) return;
    const claves = Object.keys(sugerencias);
    let keyFound = claves.find(k => k.toLowerCase() === clave.toLowerCase());
    if (!keyFound) keyFound = claves.find(k => k.toLowerCase().includes(clave.toLowerCase()));
    if (!keyFound) return;
    const opciones = sugerencias[keyFound];
    opciones.forEach(v => { const opt=document.createElement('option'); opt.value=v; valoresList.appendChild(opt); });
  }
  if (claveEl) claveEl.addEventListener('input', function(){ rellenarValoresParaClave(this.value); });
  if (valorEl) valorEl.addEventListener('focus', function(){ if (!this.value && claveEl) rellenarValoresParaClave(claveEl.value); });
})();
</script>
</body>
</html>