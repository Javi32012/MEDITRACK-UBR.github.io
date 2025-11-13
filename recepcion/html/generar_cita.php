<?php
session_start();

// requiere login
if (!isset($_SESSION['usuario'])) {
    header("Location: ../php/login.php");
    exit;
}

// --- CONFIGURA ESTO ---
$db_host = 'localhost';
$db_user = 'ubr';
$db_pass = 'admin';
$db_name = 'ubr';
// -------------------------

$mysqli = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($mysqli->connect_errno) {
    die("Error conexión BD: " . $mysqli->connect_error);
}

$mysqli->set_charset("utf8mb4");

$msg = '';

// Manejo de POST: insertar cita
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fk_id_especialista = intval($_POST['fk_id_especialista'] ?? 0);
    $fk_id_paciente     = intval($_POST['fk_id_paciente'] ?? 0);
    $fecha              = trim($_POST['fecha'] ?? '');
    $hora               = trim($_POST['hora'] ?? '');
    $duracion_minutos   = intval($_POST['duracion_minutos'] ?? 60);
    $razon              = trim($_POST['razon'] ?? '');
    $estado             = trim($_POST['estado'] ?? 'programado');

    // created_by viene de la sesión: user_id
    $created_by = intval($_SESSION['user_id'] ?? 0);

    $errors_js = [];

    if ($fk_id_especialista <= 0) {
        $errors_js[] = "Selecciona un especialista.";
    }

    if ($fk_id_paciente <= 0) {
        $errors_js[] = "Selecciona un paciente.";
    }

    if (! $fecha || ! $hora) {
        $errors_js[] = "Selecciona fecha y hora.";
    }

    $inicio_str = "$fecha $hora:00";
    $inicio_dt  = date_create_from_format('Y-m-d H:i:s', $inicio_str);

    if (! $inicio_dt) {
        $errors_js[] = "Formato de fecha/hora inválido.";
    } else {
        $now = new DateTime();
        if ($inicio_dt < $now) {
            $errors_js[] = "No puedes seleccionar una fecha/hora pasada.";
        }

        // Verificar día de semana (0 = domingo, 6 = sábado)
        $dow = (int) $inicio_dt->format('w');
        if ($dow === 0 || $dow === 6) {
            $errors_js[] = "No se pueden generar citas en sábado o domingo.";
        }

        // Verificar horario permitido
        $hora_int = (int) $inicio_dt->format('H');
        if ($hora_int < 9 || $hora_int >= 16) {
            $errors_js[] = "Horario permitido: de 9:00 a 16:00.";
        }

        // Calcular fin
        $fin_dt = clone $inicio_dt;
        $fin_dt->modify("+{$duracion_minutos} minutes");
        $fecha_inicio_mysql = $inicio_dt->format('Y-m-d H:i:s');
        $fecha_fin_mysql    = $fin_dt->format('Y-m-d H:i:s');

        // 1) Verificar disponibilidad del especialista (solapamiento)
        $stmt = $mysqli->prepare("
            SELECT COUNT(*)
            FROM citas
            WHERE fk_id_especialista = ?
              AND estado = 'programado'
              AND (fecha_y_hora_de_inicio < ? AND fecha_y_hora_de_fin > ?)
        ");
        if (! $stmt) {
            $errors_js[] = "Error en consulta (especialista): " . $mysqli->error;
        } else {
            $stmt->bind_param("iss", $fk_id_especialista, $fecha_fin_mysql, $fecha_inicio_mysql);
            $stmt->execute();
            $stmt->bind_result($count_especialista);
            $stmt->fetch();
            $stmt->close();
            if ($count_especialista > 0) {
                $errors_js[] = "El especialista ya tiene una cita en ese horario.";
            }
        }

        // 2) Verificar disponibilidad del paciente (solapamiento)
        if (empty($errors_js)) {
            $stmt2 = $mysqli->prepare("
                SELECT COUNT(*)
                FROM citas
                WHERE fk_id_paciente = ?
                  AND estado = 'programado'
                  AND (fecha_y_hora_de_inicio < ? AND fecha_y_hora_de_fin > ?)
            ");
            if (! $stmt2) {
                $errors_js[] = "Error en consulta (paciente): " . $mysqli->error;
            } else {
                $stmt2->bind_param("iss", $fk_id_paciente, $fecha_fin_mysql, $fecha_inicio_mysql);
                $stmt2->execute();
                $stmt2->bind_result($count_paciente);
                $stmt2->fetch();
                $stmt2->close();
                if ($count_paciente > 0) {
                    $errors_js[] = "El paciente ya tiene otra cita en ese horario.";
                }
            }
        }
    }

    if (empty($errors_js)) {
        $sql = "INSERT INTO citas
            (fk_id_especialista,fk_id_paciente,fecha_y_hora_de_inicio,fecha_y_hora_de_fin,duracion_minutos,estado,razon,created_by)
            VALUES (?,?,?,?,?,?,?,?)";
        $stmt = $mysqli->prepare($sql);
        if (! $stmt) {
            $errors_js[] = "Error en preparación de inserción: " . $mysqli->error;
        } else {
            $stmt->bind_param("iississi", $fk_id_especialista, $fk_id_paciente, $fecha_inicio_mysql, $fecha_fin_mysql, $duracion_minutos, $estado, $razon, $created_by);
            if ($stmt->execute()) {
                $msg = "Cita creada correctamente. ID: " . $stmt->insert_id;
            } else {
                $errors_js[] = "Error al insertar: " . $stmt->error;
            }

            $stmt->close();
        }
    }

    if (! empty($errors_js)) {
        // muestra alert en la página (puedes cambiar por manejo JS si prefieres)
        echo "<script>alert('" . implode("\\n", $errors_js) . "');</script>";
    }
}

// Obtener listas para selects
$especialidades = [];
$pacientes      = [];

$res = $mysqli->query("SELECT id_especialidad, nombre FROM especialidades ORDER BY nombre");
while ($r = $res->fetch_assoc()) {
    $especialidades[] = $r;
}

$res = $mysqli->query("SELECT id_paciente, nombre, apellido FROM pacientes ORDER BY nombre, apellido");
while ($r = $res->fetch_assoc()) {
    $pacientes[] = $r;
}

$mysqli->close();
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Generar cita - UBR</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<!-- tu CSS... (mantengo original) -->
<style>
/* (Corta por brevedad: pega tu CSS original aquí o mantenlo como estaba) */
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
body{font-family:Arial, sans-serif;background:var(--gris-claro);padding:20px;}
/* resto del CSS igual al original... */
.card{background:var(--blanco-roto);padding:20px;border-radius:10px;max-width:780px;margin:18px auto;box-shadow:0 8px 24px var(--sombra);border-left:6px solid var(--beige);}
h2{color:var(--gris-oscuro);margin:0 0 12px 0;}
label{display:block;margin-top:10px;font-weight:600;color:var(--gris-oscuro);}
select,input,textarea,button{width:100%;padding:10px;margin-top:6px;border-radius:8px;border:1px solid var(--gris-claro);background:white;color:var(--gris-oscuro);}
.row{display:flex;gap:12px;}
.col{flex:1;}
button{border:none;background:var(--azul);color:#fff;cursor:pointer;font-weight:700;margin-top:12px;padding:10px;border-radius:8px;box-shadow:0 4px 12px rgba(53,122,189,0.12);}
button:hover{background:var(--azul-oscuro);}
.success{background:#e8f8ee;border-left:4px solid var(--verde);padding:10px;margin-bottom:10px;color:var(--verde-oscuro);}
.error{background:#fff1f0;border-left:4px solid var(--rojo);padding:10px;margin-bottom:10px;color:var(--rojo-oscuro);}
#sugerencias{margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;}
.sugerencia-btn{padding:8px 10px;background:var(--verde);color:#fff;border-radius:6px;border:none;cursor:pointer;box-shadow:0 2px 6px rgba(0,0,0,0.06);}
.sugerencia-btn:hover{background:var(--verde-oscuro);}
small{color:var(--gris-medio);display:block;margin-top:6px;}
</style>
</head>
<body>
<div class="card">
<h2>Generar cita</h2>
<?php if ($msg) {
        echo "<div class='success'>" . htmlspecialchars($msg) . "</div>";
    }
?>

<form id="form_cita" method="post">
<label for="fk_id_especialidad">Especialidad</label>
<select id="fk_id_especialidad" name="fk_id_especialidad">
<option value="">-- Selecciona especialidad --</option>
<?php foreach ($especialidades as $esp): ?>
<option value="<?php echo (int) $esp['id_especialidad']?>"><?php echo htmlspecialchars($esp['nombre'])?></option>
<?php endforeach; ?>
</select>

<label for="fk_id_especialista">Especialista</label>
<select id="fk_id_especialista" name="fk_id_especialista" required>
<option value="">-- Selecciona especialista --</option>
</select>

<label for="fk_id_paciente">Paciente</label>
<select id="fk_id_paciente" name="fk_id_paciente" required>
<option value="">-- Selecciona paciente --</option>
<?php foreach ($pacientes as $pac): ?>
<option value="<?php echo (int) $pac['id_paciente']?>" <?php echo (isset($_POST['fk_id_paciente']) && $_POST['fk_id_paciente'] == $pac['id_paciente']) ? 'selected' : ''?>>
    <?php echo htmlspecialchars($pac['nombre'] . ' ' . $pac['apellido'])?>
</option>
<?php endforeach; ?>
</select>

<div class="row">
<div class="col">
<label for="fecha">Fecha</label>
<input type="date" id="fecha" name="fecha" required value="<?php echo htmlspecialchars($_POST['fecha'] ?? '')?>">
</div>
<div class="col">
<label for="hora">Hora</label>
<input type="time" id="hora" name="hora" required value="<?php echo htmlspecialchars($_POST['hora'] ?? '')?>">
</div>
<div class="col">
<label for="duracion_minutos">Duración (minutos)</label>
<input type="number" id="duracion_minutos" name="duracion_minutos" value="<?php echo (int) ($_POST['duracion_minutos'] ?? 60)?>" min="1">
</div>
</div>

<label>Fecha y hora de fin</label>
<input type="text" id="fecha_y_hora_de_fin_display" readonly>

<label>Sugerencias de horarios</label>
<div id="sugerencias"></div>
<small>Haz clic en una sugerencia para completarla automáticamente.</small>

<label for="razon">Razón / Motivo</label>
<textarea id="razon" name="razon" rows="3"><?php echo htmlspecialchars($_POST['razon'] ?? '')?></textarea>

<label for="estado">Estado</label>
<select id="estado" name="estado" required>
<option value="programado" <?php echo (($_POST['estado'] ?? '') === 'programado') ? 'selected' : ''?>>programado</option>
<option value="asistió" <?php echo (($_POST['estado'] ?? '') === 'asistió') ? 'selected' : ''?>>asistió</option>
<option value="no se presentó" <?php echo (($_POST['estado'] ?? '') === 'no se presentó') ? 'selected' : ''?>>no se presentó</option>
<option value="cancelado" <?php echo (($_POST['estado'] ?? '') === 'cancelado') ? 'selected' : ''?>>cancelado</option>
<option value="reprogramado" <?php echo (($_POST['estado'] ?? '') === 'reprogramado') ? 'selected' : ''?>>reprogramado</option>
</select>

<button type="submit">Crear cita</button>
</form>
</div>

<script>
/* tu JS original: filtrar especialistas, sugerencias, calcular fin, etc. */
const espEl=document.getElementById('fk_id_especialidad');
const especialistaEl=document.getElementById('fk_id_especialista');
const pacienteEl=document.getElementById('fk_id_paciente');
const fechaEl=document.getElementById('fecha');
const horaEl=document.getElementById('hora');
const durEl=document.getElementById('duracion_minutos');
const finDisplay=document.getElementById('fecha_y_hora_de_fin_display');
const sugerenciasEl=document.getElementById('sugerencias');

function actualizarFin(){
    const f=fechaEl.value, h=horaEl.value;
    const dur=parseInt(durEl.value)||60;
    if(!f||!h){ finDisplay.value=''; return; }
    const dt=new Date(f+'T'+h);
    dt.setMinutes(dt.getMinutes()+dur);
    const y=dt.getFullYear(), m=String(dt.getMonth()+1).padStart(2,'0'), d=String(dt.getDate()).padStart(2,'0');
    const hh=String(dt.getHours()).padStart(2,'0'), mm=String(dt.getMinutes()).padStart(2,'0');
    finDisplay.value=`${y}-${m}-${d} ${hh}:${mm}`;
}

function actualizarSugerencias(){
    sugerenciasEl.innerHTML = '';
    const esp = especialistaEl.value;
    const fecha = fechaEl.value;
    const paciente = pacienteEl.value;
    if(!esp || !fecha || !paciente) return;

    fetch(`../php/get_sugerencias.php?especialista_id=${encodeURIComponent(esp)}&fecha=${encodeURIComponent(fecha)}&paciente_id=${encodeURIComponent(paciente)}`)
    .then(res => res.json())
    .then(data=>{
        if(!Array.isArray(data) || data.length===0){
            const info=document.createElement('div');
            info.style.color='var(--gris-medio)';
            info.textContent='No hay sugerencias disponibles para este especialista/paciente en la fecha seleccionada.';
            sugerenciasEl.appendChild(info);
            return;
        }
        data.forEach(datetime_str=>{
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = datetime_str; // ahora muestra "YYYY-MM-DD HH:MM"
            btn.className = 'sugerencia-btn';
            btn.addEventListener('click', ()=>{
                const [date, time] = datetime_str.split(' ');
                fechaEl.value = date;
                horaEl.value = time.substring(0,5); // HH:MM
                actualizarFin();
            });
            sugerenciasEl.appendChild(btn);
        });
    })
    .catch(err=>{
        console.error('Error al cargar sugerencias:', err);
        const info=document.createElement('div');
        info.style.color='var(--rojo-oscuro)';
        info.textContent='No se pudieron cargar sugerencias (revisa consola).';
        sugerenciasEl.appendChild(info);
    });
}

especialistaEl.addEventListener('change', actualizarSugerencias);
fechaEl.addEventListener('change', actualizarSugerencias);
pacienteEl.addEventListener('change', actualizarSugerencias);

fechaEl.addEventListener('input', actualizarFin);
horaEl.addEventListener('input', actualizarFin);
durEl.addEventListener('input', actualizarFin);
actualizarFin();

// Filtrar especialistas según especialidad
espEl.addEventListener('change',()=>{
    const id=espEl.value;
    especialistaEl.innerHTML='<option value="">-- Selecciona especialista --</option>';
    if(!id) return;
    fetch('../php/get_especialistas.php?especialidad_id='+id)
    .then(res=>res.json())
    .then(data=>{
        data.forEach(e=>{
            const opt=document.createElement('option');
            opt.value=e.id_usuario;
            opt.textContent=e.nombre+' '+e.apellido;
            especialistaEl.appendChild(opt);
        });
        actualizarSugerencias();
    })
    .catch(err=>console.error(err));
});
</script>
</body>
</html>