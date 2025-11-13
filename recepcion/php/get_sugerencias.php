<?php
// get_sugerencias.php
header('Content-Type: application/json');
session_start();
$db = new mysqli('localhost','ubr','admin','ubr');
$db->set_charset('utf8mb4');

$esp = intval($_GET['especialista_id'] ?? 0);
$pac = intval($_GET['paciente_id'] ?? 0);
$fecha = $_GET['fecha'] ?? '';

if(!$esp || !$pac || !$fecha){
    echo json_encode([]);
    exit;
}

$duracion = 60; // duración de la cita en minutos
$horario_inicio = 9;
$horario_fin = 16;
$sugerencias = [];

// Sugerir hasta 3 horarios próximos
$fecha_dt = new DateTime($fecha);
$max_dias = 3; // máximo 3 días desde la fecha seleccionada

for($dia=0;$dia<$max_dias;$dia++){
    $d = clone $fecha_dt;
    $d->modify("+$dia day");
    $dow = (int)$d->format('w');
    if($dow==0 || $dow==6) continue; // saltar sábados y domingos

    for($h=$horario_inicio;$h<$horario_fin;$h++){
        if(count($sugerencias)>=3) break;
        $hora_str = sprintf('%02d:00',$h); // solo horas cerradas
        $inicio = $d->format('Y-m-d') . " $hora_str:00";
        $fin_dt = new DateTime($inicio);
        $fin_dt->modify("+$duracion minutes");
        $fin = $fin_dt->format('Y-m-d H:i:s');

        // Verificar especialista
        $stmt1 = $db->prepare("SELECT COUNT(*) FROM citas WHERE fk_id_especialista=? AND estado='programado' AND (fecha_y_hora_de_inicio < ? AND fecha_y_hora_de_fin > ?)");
        $stmt1->bind_param("iss",$esp,$fin,$inicio);
        $stmt1->execute();
        $stmt1->bind_result($count_esp);
        $stmt1->fetch();
        $stmt1->close();

        // Verificar paciente
        $stmt2 = $db->prepare("SELECT COUNT(*) FROM citas WHERE fk_id_paciente=? AND estado='programado' AND (fecha_y_hora_de_inicio < ? AND fecha_y_hora_de_fin > ?)");
        $stmt2->bind_param("iss",$pac,$fin,$inicio);
        $stmt2->execute();
        $stmt2->bind_result($count_pac);
        $stmt2->fetch();
        $stmt2->close();

        if($count_esp==0 && $count_pac==0) $sugerencias[] = $inicio;
    }
    if(count($sugerencias)>=3) break;
}

echo json_encode(array_slice($sugerencias,0,3));
?>