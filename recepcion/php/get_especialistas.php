<?php
$db = new mysqli('localhost','ubr','admin','ubr');
$db->set_charset('utf8mb4');
$especialidad_id=intval($_GET['especialidad_id']??0);
$esp=[];

if($especialidad_id>0){
    $stmt=$db->prepare("SELECT id_usuario,nombre,apellido FROM especialistas WHERE fk_id_especialidad=? AND is_active=1 ORDER BY nombre,apellido");
    $stmt->bind_param("i",$especialidad_id);
    $stmt->execute();
    $res=$stmt->get_result();
    while($r=$res->fetch_assoc()) $esp[]=$r;
    $stmt->close();
}
header('Content-Type: application/json');
echo json_encode($esp);