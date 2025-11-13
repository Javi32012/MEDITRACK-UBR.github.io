<?php
header('Content-Type: application/json; charset=utf-8');
include __DIR__ . '/conexion.php';

try {
    $year = date('Y');

    $sql = "SELECT expediente FROM pacientes WHERE expediente LIKE :like_year";
    $stmt = $conn->prepare($sql);
    $stmt->execute([':like_year' => '%/' . $year]);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $maxNum = 0;
    foreach ($rows as $exp) {
        $exp = trim($exp);
        if (preg_match('/^(\d+)\s*\/\s*' . preg_quote($year, '/') . '$/u', $exp, $m)) {
            $num = intval($m[1]);
            if ($num > $maxNum) $maxNum = $num;
        }
    }

    $next = $maxNum + 1;
    $next_expediente = $next . '/' . $year;

    echo json_encode(['success'=>true, 'expediente'=>$next_expediente]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success'=>false, 'message'=>'Error al calcular siguiente expediente', 'error'=>$e->getMessage()]);
}
