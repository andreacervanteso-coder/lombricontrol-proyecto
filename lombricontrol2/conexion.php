<?php
// Datos de conexión para InfinityFree (Producción)
$host = "sql306.infinityfree.com"; // El hostname de tu captura
$port = 3306;
$dbname = "if0_43555163_lombricario"; // El nombre completo de tu BD (cámbialo si le pusiste otro nombre)
$username = "if0_43555163"; // Tu usuario de la captura
$password = "TU_CONTRASEÑA_AQUI"; // La contraseña que pusiste al crear el hosting (¡no la compartas!)
$charset = "utf8mb4";

$dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    // En producción, es mejor no mostrar el error exacto al usuario por seguridad
    die("Error de conexión a la base de datos.");
}
?>