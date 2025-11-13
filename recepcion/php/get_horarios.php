<?php
// get_sugerencias.php
$db = new mysqli('localhost','ubr','admin','ubr');
$db->set_charset('utf8mb4');

$especialista_id = intval($_GET['especialista_id'] ?? 0);
$fecha = $_GET['fecha'] ?? '';

$sugerencias = [];

if($especialista_id && $fecha){
    // Hora de inicio y fin del día (8:00 a 17:00 por ejemplo)
    $inicio_jornada = new DateTime("$fecha 08:00:00");
    $fin_jornada = new DateTime("$fecha 17:00:00");
    $duracion_minutos = 60;

    // Obtener citas ocupadas del especialista ese día
    $stmt = $db->prepare("SELECT fecha_y_hora_de_inicio, fecha_y_hora_de_fin 
        FROM citas WHERE fk_id_especialista=? AND estado='programado' 
        AND DATE(fecha_y_hora_de_inicio)=?");
    $stmt->bind_param("is", $especialista_id, $fecha);
    $stmt->execute();
    $res = $stmt->get_result();
    $ocupadas = [];
    while($r = $res->fetch_assoc()){
        $ocupadas[] = [new DateTime($r['fecha_y_hora_de_inicio']), new DateTime($r['fecha_y_hora_de_fin'])];
    }
    $stmt->close();

    $hora_actual = new DateTime();
    $hora = clone $inicio_jornada;

    while($hora <= $fin_jornada && count($sugerencias)<3){
        $fin_hora = clone $hora;
        $fin_hora->modify("+$duracion_minutos minutes");
        if($hora < $hora_actual){ $hora->modify("+$duracion_minutos minutes"); continue; }

        $disponible = true;
        foreach($ocupadas as $c){
            if($hora < $c[1] && $fin_hora > $c[0]){
                $disponible = false;
                break;
            }
        }
        if($disponible){
            $sugerencias[] = $hora->format('H:i');
        }
        $hora->modify("+$duracion_minutos minutes");
    }
}

header('Content-Type: application/json');
echo json_encode($sugerencias);
