<?php
header('Content-Type: application/json; charset=utf-8');
include __DIR__ . '/conexion.php';

// Solo POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'message'=>'Paciente no registrado: Método no permitido']);
    exit;
}

// Recoger datos
$expediente_in = trim($_POST['expediente'] ?? '');
$fecha_de_nacimiento = trim($_POST['fecha_de_nacimiento'] ?? null);
$nombre = trim($_POST['nombre'] ?? '');
$apellido = trim($_POST['apellido'] ?? '');
$sexo = trim($_POST['sexo'] ?? '');
$telefono = trim($_POST['telefono'] ?? '');
$localidad = trim($_POST['localidad'] ?? '');
$direccion = trim($_POST['direccion'] ?? '');

// Validar campos obligatorios
$missing = [];
if (!$expediente_in) $missing[]='expediente';
if (!$nombre) $missing[]='nombre';
if (!$apellido) $missing[]='apellido';
if (!$sexo) $missing[]='sexo';
if (!$localidad) $missing[]='localidad';

if ($missing) {
    echo json_encode(['success'=>false, 'message'=>'Paciente no registrado: faltan campos '.implode(', ',$missing)]);
    exit;
}

try {
    $conn->beginTransaction();

    // Verificar si expediente ya existe
    $stmtCheck = $conn->prepare("SELECT id_paciente FROM pacientes WHERE expediente = :exp LIMIT 1 FOR UPDATE");
    $stmtCheck->execute([':exp'=>$expediente_in]);
    $rowCheck = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    // Función para calcular siguiente disponible
    $calcNext = function() use ($conn) {
        $year = date('Y');
        $stmt = $conn->prepare("SELECT expediente FROM pacientes WHERE expediente LIKE :like_year");
        $stmt->execute([':like_year'=>'%/'.$year]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $maxNum = 0;
        foreach ($rows as $exp) {
            $exp = trim($exp);
            if (preg_match('/^(\d+)\/'.$year.'$/',$exp,$m)) {
                $num=intval($m[1]);
                if ($num>$maxNum) $maxNum=$num;
            }
        }
        return ($maxNum+1).'/'.$year;
    };

    $expediente_assigned = $expediente_in;
    if ($rowCheck) {
        $expediente_assigned = $calcNext();
    } else {
        // doble verificación
        $stmtDouble=$conn->prepare("SELECT COUNT(*) FROM pacientes WHERE expediente=:exp");
        $stmtDouble->execute([':exp'=>$expediente_assigned]);
        if ((int)$stmtDouble->fetchColumn()>0) {
            $expediente_assigned=$calcNext();
        }
    }

    // Insertar
    $stmtIns = $conn->prepare("INSERT INTO pacientes
        (expediente, fecha_de_nacimiento, nombre, apellido, sexo, telefono, localidad, direccion)
        VALUES (:exp, :fdn, :nom, :ape, :sexo, :tel, :loc, :dir)");

    $stmtIns->execute([
        ':exp'=>$expediente_assigned,
        ':fdn'=>$fecha_de_nacimiento?:null,
        ':nom'=>$nombre,
        ':ape'=>$apellido,
        ':sexo'=>$sexo,
        ':tel'=>$telefono?:null,
        ':loc'=>$localidad,
        ':dir'=>$direccion?:null
    ]);

    $conn->commit();

    echo json_encode(['success'=>true, 'message'=>'Paciente registrado correctamente', 'expediente_assigned'=>$expediente_assigned]);

} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    echo json_encode(['success'=>false,'message'=>'Paciente no registrado: '.$e->getMessage()]);
}