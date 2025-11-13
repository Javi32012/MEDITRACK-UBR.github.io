<?php
// debug_db.php
ini_set('display_errors',1);
error_reporting(E_ALL);

require __DIR__ . '/conexion.php'; // ajusta ruta si es necesario

try {
    if (!isset($conn)) throw new Exception('No $conn presente. Revisa conexion.php');
    if (!($conn instanceof PDO)) throw new Exception('$conn no es PDO; conexion.php debe crear $conn como PDO.');

    $stmt = $conn->query("SELECT NOW() as now");
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "DB OK - NOW(): " . htmlspecialchars($r['now']);
} catch (Exception $e) {
    echo "ERROR DEBUG_DB: " . htmlspecialchars($e->getMessage());
    // También escribir en log
    error_log("DEBUG_DB ERROR: " . $e->getMessage());
}
