<?php
// test_password_verify.php  (solo para debug)
require 'conexion.php'; // usa tu conexion PDO

$usuario = 'recepcion'; // usuario a probar

$stmt = $conn->prepare("SELECT * FROM usuarios WHERE usuario = :u LIMIT 1");
$stmt->execute([':u' => $usuario]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

header('Content-Type: text/plain; charset=utf-8');

if (!$user) {
    echo "Usuario NO encontrado: {$usuario}\n";
    exit;
}

echo "Fila encontrada:\n";
print_r($user);

// Buscar campo de hash
$hash = $user['password_hash'] ?? ($user['password'] ?? null);

// Mostrar longitud y primeros/ultimos caracteres para ver si está truncado
if ($hash) {
    echo "\nCampo de hash detectado. Longitud: " . strlen($hash) . "\n";
    echo "Hash (primer 30 chars): " . substr($hash,0,30) . "\n";
    echo "Hash (últimos 10 chars): " . substr($hash, -10) . "\n\n";
} else {
    echo "\nNo se detectó campo password_hash ni password en la fila.\n\n";
}

// Probar password_verify contra 'recepcion123' (ejemplo)
$prueba = 'recepcion123';
if ($hash) {
    $ok = password_verify($prueba, $hash) ? 'SI' : 'NO';
    echo "password_verify('{$prueba}', hash) => {$ok}\n";
} else {
    // comparar texto plano (si el campo existiera y fuera texto)
    $plain = $user['password'] ?? '';
    echo "Comparación en texto plano: " . ($plain === $prueba ? 'SI (coincide en texto plano)' : 'NO') . "\n";
}
