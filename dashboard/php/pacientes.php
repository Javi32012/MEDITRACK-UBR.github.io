<?php
// Desarrollo: mostrar errores (quitar en producción)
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
// Forzar entero
$id_especialista = (int) $_SESSION['id_usuario'];

// Generar token CSRF si no existe (usar en formularios POST)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

require 'conexion.php'; // Debe definir $conn como PDO

$ahora = date("Y-m-d H:i:s");

// Inicializar variables
$proxCitas = [];
$pacienteSeleccionado = null;
$alertasPaciente = [];
$errorMensaje = null;

try {
    // Validar conexión
    if (!isset($conn) || !$conn instanceof PDO) {
        throw new Exception("Conexión a base de datos no válida. Verifica conexion.php.");
    }

    // Traer próximas citas del especialista (>= ahora)
    $stmt = $conn->prepare("
        SELECT c.id_cita, p.id_paciente, p.nombre, p.apellido, p.fecha_de_nacimiento, p.telefono,
               c.fecha_y_hora_de_inicio, c.fecha_y_hora_de_fin
        FROM citas c
        JOIN pacientes p ON c.fk_id_paciente = p.id_paciente
        WHERE c.fk_id_especialista = :id_especialista
          AND c.fecha_y_hora_de_inicio >= :ahora
        ORDER BY c.fecha_y_hora_de_inicio ASC
    ");
    $stmt->execute([
        ':id_especialista' => $id_especialista,
        ':ahora' => $ahora,
    ]);
    $proxCitas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Si seleccionó un paciente (validar entero desde GET)
    $idPaciente = filter_input(INPUT_GET, 'paciente', FILTER_VALIDATE_INT);
    if ($idPaciente !== false && $idPaciente !== null) {
        // Opcional: validar que el paciente esté vinculado con este especialista
        // (recomendado) — aquí se obtiene el paciente por id
        $stmt = $conn->prepare("SELECT * FROM pacientes WHERE id_paciente = :id LIMIT 1");
        $stmt->execute([':id' => $idPaciente]);
        $pacienteSeleccionado = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($pacienteSeleccionado) {
            // Traer banderas/alertas activas
            $stmt = $conn->prepare("
                SELECT id_bandera, clave_bandera, valor_bandera
                FROM banderas_paciente
                WHERE fk_id_paciente = :id AND activo = 1
            ");
            $stmt->execute([':id' => $idPaciente]);
            $alertasPaciente = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            // paciente no existe o id inválido
            $errorMensaje = "Paciente no encontrado.";
        }
    }

} catch (Exception $ex) {
    error_log("Error en agenda.php: " . $ex->getMessage());
    $errorMensaje = "Ocurrió un error al obtener los datos. Contacta al administrador.";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>Agenda de Pacientes</title>
<style>
:root{--beige:#c8b89b;--gris-claro:#e5e5e5;--gris-medio:#8f8f8f;--gris-oscuro:#4a4a4a;--blanco-roto:#f9f9f9;--verde:#6fa36f;--verde-oscuro:#4e7c4e;--rojo:#d9534f;--azul:#4a90e2;--sombra:rgba(0,0,0,0.15)}
*{box-sizing:border-box;margin:0;padding:0;font-family:Arial,sans-serif}
body{display:flex;min-height:100vh;background-color:var(--gris-claro)}
.sidebar{width:220px;background-color:var(--gris-oscuro);color:var(--blanco-roto);display:flex;flex-direction:column;padding:20px 0;position:fixed;height:100%}
.sidebar h2{text-align:center;color:var(--verde);margin-bottom:30px;font-size:20px}
.sidebar a{color:var(--blanco-roto);padding:12px 20px;text-decoration:none;display:block;transition:background .3s}
.sidebar a:hover{background-color:var(--verde-oscuro)}
.main-content{margin-left:220px;flex-grow:1;padding:20px;display:flex;flex-wrap:wrap;gap:20px}
.paciente-ficha,.agenda,.formulario{background-color:var(--blanco-roto);padding:20px;border-radius:12px;box-shadow:0 8px 20px var(--sombra)}
.paciente-ficha{flex:1 1 250px;max-width:320px}.agenda{flex:2 1 600px}.formulario{flex:1 1 300px}
h2,h3,h4{color:var(--gris-oscuro);margin-bottom:15px}table{width:100%;border-collapse:collapse}th,td{padding:10px;text-align:left;border-bottom:1px solid var(--gris-claro)}th{background-color:var(--gris-medio);color:var(--blanco-roto)}tr:hover{background-color:var(--gris-claro)}
button{padding:6px 12px;background-color:var(--verde);color:white;border:none;border-radius:6px;cursor:pointer;transition:background-color .3s}button:hover{background-color:var(--verde-oscuro)}
.alerta{background-color:var(--rojo);color:white;padding:6px 10px;border-radius:6px;margin-bottom:5px;display:inline-block}
form input,form textarea{width:100%;padding:8px;margin-bottom:10px;border-radius:6px;border:1px solid #ccc}
.small{font-size:13px;color:#555}
.error-box{background:#ffe6e6;padding:10px;border-radius:8px;color:#7a1b1b;margin-bottom:12px}
</style>
</head>
<body>

<div class="sidebar">
    <h2>Panel Especialista</h2>
    <a href="dashboard.php">Inicio</a>
    <a href="pacientes.php" style="background:var(--beige);color:var(--gris-oscuro)">Pacientes</a>
    <a href="agenda.php">Agenda</a>
    <a href="registrar_notas.php">Registrar Nota</a>
    <a href="historial_libro.php">Ver historial (libro)</a>
</div>

<div class="main-content">

    <?php if ($errorMensaje): ?>
        <div class="error-box"><?php echo htmlspecialchars($errorMensaje); ?></div>
    <?php endif; ?>

    <!-- Ficha del Paciente -->
    <div class="paciente-ficha">
        <h3>Ficha del Paciente</h3>
        <?php if ($pacienteSeleccionado): ?>
            <p><strong>Nombre:</strong> <?php echo htmlspecialchars(($pacienteSeleccionado['nombre'] ?? '') . ' ' . ($pacienteSeleccionado['apellido'] ?? '')); ?></p>
            <p><strong>Fecha de Nacimiento:</strong> <?php echo htmlspecialchars($pacienteSeleccionado['fecha_de_nacimiento'] ?? ''); ?></p>
            <p><strong>Teléfono:</strong> <?php echo htmlspecialchars($pacienteSeleccionado['telefono'] ?? ''); ?></p>
            <p><strong>Contacto de Emergencia:</strong> <?php
                $nomContacto = $pacienteSeleccionado['nombre_de_contacto_de_emergencia'] ?? '';
                $numContacto = $pacienteSeleccionado['numero_de_contacto_de_emergencia'] ?? '';
                echo htmlspecialchars($nomContacto . ($numContacto ? ' (' . $numContacto . ')' : ''));
            ?></p>
        <?php else: ?>
            <p>Selecciona un paciente para ver su ficha.</p>
        <?php endif; ?>
    </div>

    <!-- Próximas Citas -->
    <div class="agenda">
        <h2>Próximas Citas</h2>
        <?php if (empty($proxCitas)): ?>
            <p>No tienes citas próximas.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Paciente</th>
                        <th>Fecha</th>
                        <th>Hora Inicio</th>
                        <th>Hora Fin</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($proxCitas as $c): ?>
                        <tr>
                            <td><?php echo htmlspecialchars(($c['nombre'] ?? '') . ' ' . ($c['apellido'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(date("Y-m-d", strtotime($c['fecha_y_hora_de_inicio'] ?? ''))); ?></td>
                            <td><?php echo htmlspecialchars(date("H:i", strtotime($c['fecha_y_hora_de_inicio'] ?? ''))); ?></td>
                            <td><?php echo htmlspecialchars(date("H:i", strtotime($c['fecha_y_hora_de_fin'] ?? ''))); ?></td>
                            <td>
                                <a href="pacientes.php?paciente=<?php echo (int)($c['id_paciente'] ?? 0); ?>">
                                    <button type="button">Ver Ficha</button>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <?php if ($pacienteSeleccionado): ?>
        <!-- Formulario Contacto de Emergencia -->
        <div class="formulario">
            <h3>Actualizar Contacto de Emergencia</h3>
            <form action="guardar_contacto.php" method="post">
                <input type="hidden" name="id_paciente" value="<?php echo (int) $pacienteSeleccionado['id_paciente']; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <label>Nombre del contacto:</label>
                <input type="text" name="nombre_contacto" value="<?php echo htmlspecialchars($pacienteSeleccionado['nombre_de_contacto_de_emergencia'] ?? ''); ?>" required>
                <label>Teléfono del contacto:</label>
                <input type="text" name="telefono_contacto" value="<?php echo htmlspecialchars($pacienteSeleccionado['numero_de_contacto_de_emergencia'] ?? ''); ?>" required>
                <button type="submit">Guardar Contacto</button>
                <p class="small">Se guardará el contacto de emergencia para este paciente.</p>
            </form>
        </div>

        <!-- Formulario Alertas Clínicas -->
        <div class="formulario">
            <h3>Agregar Alerta Clínica</h3>
            <form action="guardar_alerta.php" method="post" id="form_alerta">
                <input type="hidden" name="id_paciente" value="<?php echo (int) $pacienteSeleccionado['id_paciente']; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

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
                <small class="small">Elige una clave sugerida o escribe una personalizada.</small>

                <label>Valor (detalle)</label>
                <input list="valores_list" name="valor_alerta" id="valor_alerta" placeholder="Ej: Penicilina, Tipo II, Controlada con medicamento" required>
                <datalist id="valores_list"></datalist>
                <small id="help_valor" class="small">Selecciona o escribe el valor correspondiente.</small>

                <button type="submit">Guardar Alerta</button>
            </form>

            <h4>Alertas Actuales</h4>
            <?php if (!empty($alertasPaciente)): ?>
                <?php foreach ($alertasPaciente as $a): ?>
                    <div class="alerta"><?php echo htmlspecialchars($a['clave_bandera'] . ': ' . $a['valor_bandera']); ?></div>
                <?php endforeach; ?>
            <?php else: ?>
                <p>No hay alertas activas.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<script>
(function(){
  const sugerencias = {
    "Alergias": ["Penicilina","Ibuprofeno","Mariscos","Látex","Polen","Ninguna"],
    "Alergias alimentarias": ["Maní","Lácteos","Gluten","Mariscos","Soja","Ninguna"],
    "Diabetes": ["Tipo I","Tipo II","Gestacional","Controlada con medicación","No aplica"],
    "Hipertensión": ["Sí","No","Controlada con medicamento","En seguimiento"],
    "Asma": ["Leve","Moderada","Grave","No aplica"],
    "Cardiopatía": ["Isquémica","Arritmias","Insuficiencia cardíaca","No presenta"],
    "Epilepsia": ["Sí","No","Controlada con medicación"],
    "Obesidad": ["Grado I","Grado II","Grado III"],
    "Discapacidad": ["Auditiva","Visual","Motriz","Intelectual","Ninguna"],
    "Medicamentos permanentes": ["Metformina","Losartán","Insulina","Aspirina"],
    "Cirugías previas": ["Apendicectomía","Cesárea","Cirugía de rodilla"],
    "Embarazo": ["Embarazada","No embarazada","Posparto"]
  };

  const claveEl = document.getElementById('clave_alerta');
  const valorEl = document.getElementById('valor_alerta');
  const valoresList = document.getElementById('valores_list');
  const helpValor = document.getElementById('help_valor');

  function rellenarValoresParaClave(clave) {
    valoresList.innerHTML = '';
    helpValor.textContent = 'Selecciona o escribe el valor correspondiente.';
    if (!clave) return;

    const claves = Object.keys(sugerencias);
    let keyFound = claves.find(k => k.toLowerCase() === clave.toLowerCase());
    if (!keyFound) keyFound = claves.find(k => k.toLowerCase().includes(clave.toLowerCase()));
    if (!keyFound) return;

    const opciones = sugerencias[keyFound];
    opciones.forEach(v => {
      const opt = document.createElement('option');
      opt.value = v;
      valoresList.appendChild(opt);
    });
    helpValor.textContent = 'Sugerencias para "' + keyFound + '": ' + opciones.join(', ');
  }

  claveEl && claveEl.addEventListener('input', function() { rellenarValoresParaClave(this.value); });
  valorEl && valorEl.addEventListener('focus', function(){ if (!this.value) rellenarValoresParaClave(claveEl.value); });

  const formAviso = document.getElementById('form_alerta');
  formAviso && formAviso.addEventListener('submit', function(e){
    if (!claveEl.value.trim() || !valorEl.value.trim()) {
      e.preventDefault();
      alert('Por favor completa la clave y el valor de la alerta antes de guardar.');
    }
  });

})();
</script>

</body>
</html>
