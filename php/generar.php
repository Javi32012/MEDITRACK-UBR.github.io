<?php
require 'conexion.php'; // tu PDO $conn
// INICIALIZAR: proteger este script (no dejarlo público)
$id = 3; // id del usuario a resetear
$nueva = 'admin1    ';

// validar requisitos de contraseña aquí

$hash = password_hash($nueva, PASSWORD_DEFAULT);

$stmt = $conn->prepare("UPDATE especialistas SET password_hash = :h WHERE id_usuario = :id");
$stmt->execute([':h'=>$hash, ':id'=>$id]);

echo "Contraseña actualizada para usuario $id\n";
