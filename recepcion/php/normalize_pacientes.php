<?php
$host = 'localhost';
$user = 'ubr';
$pass = 'admin';
$db   = 'ubr';

try {
    $conn = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $conn->query("SELECT id_paciente, nombre, apellido FROM pacientes");
    $pacientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $modificados = 0;

    foreach ($pacientes as $p) {
        $id = $p['id_paciente'];

        // Normalizar en PHP
        $nombre = mb_convert_case(mb_strtolower($p['nombre'], 'UTF-8'), MB_CASE_TITLE, "UTF-8");
        $apellido = mb_convert_case(mb_strtolower($p['apellido'], 'UTF-8'), MB_CASE_TITLE, "UTF-8");

        $upd = $conn->prepare("UPDATE pacientes SET nombre = :nombre, apellido = :apellido WHERE id_paciente = :id");
        $upd->execute([
            ':nombre' => $nombre,
            ':apellido' => $apellido,
            ':id' => $id
        ]);

        $modificados++;
    }

    echo "Proceso completado. Registros modificados: $modificados\n";

} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}
?>