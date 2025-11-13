<?php
$host = "localhost";
$db   = "ubr";
$user = "ubr";
$pass = "admin";

try {
    $conn = new PDO("mysql:host=$host;dbname=$db", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Obtener todas las tablas
    $tables = $conn->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $table) {
        echo "<h3>Tabla: $table</h3>";
        echo "<table border='1' cellpadding='5'><tr><th>Campo</th><th>Tipo</th><th>Nulo</th><th>Clave</th><th>Default</th><th>Extra</th></tr>";
        $columns = $conn->query("DESCRIBE $table")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            echo "<tr>
                    <td>{$col['Field']}</td>
                    <td>{$col['Type']}</td>
                    <td>{$col['Null']}</td>
                    <td>{$col['Key']}</td>
                    <td>{$col['Default']}</td>
                    <td>{$col['Extra']}</td>
                  </tr>";
        }
        echo "</table><br>";
    }

} catch(PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>