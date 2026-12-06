<?php
/**
 * api_lecturas.php
 * 
 * Endpoint receptor de datos del ESP32.
 * El ESP32 hace POST con JSON: {"temperatura": 22.5, "humedad": 78.0}
 * 
 * Respuesta exitosa: {"ok": true, "id_lectura": 123}
 * Respuesta error:   {"ok": false, "error": "..."}
 */

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Usa POST.']);
    exit;
}

require 'conexion.php';

$cuerpoCrudo = file_get_contents('php://input');
$datos = json_decode($cuerpoCrudo, true);

if (!is_array($datos)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'JSON inválido o vacío.']);
    exit;
}

define('TOKEN_ESPERADO', 'lombricontrol-2026-secreto');
$tokenRecibido = $datos['token'] ?? ($_SERVER['HTTP_X_API_TOKEN'] ?? '');
if ($tokenRecibido !== TOKEN_ESPERADO) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Token inválido.']);
    exit;
}

$temperatura = isset($datos['temperatura']) ? (float)$datos['temperatura'] : null;
$humedad     = isset($datos['humedad'])     ? (float)$datos['humedad']     : null;
$mac         = trim($datos['mac'] ?? '');

if ($temperatura === null || $humedad === null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Faltan temperatura o humedad.']);
    exit;
}

// Rangos físicos razonables para un DHT11
if ($temperatura < -10 || $temperatura > 60) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Temperatura fuera de rango (-10 a 60 °C).']);
    exit;
}
if ($humedad < 0 || $humedad > 100) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Humedad fuera de rango (0 a 100 %).']);
    exit;
}

if ($mac === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Falta mac del dispositivo.']);
    exit;
}

$stmt = $pdo->prepare('SELECT id_dispositivo FROM dispositivos_sensores WHERE mac_address = ? LIMIT 1');
$stmt->execute([$mac]);
$dispositivo = $stmt->fetch();

if (!$dispositivo) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => "Dispositivo con MAC $mac no registrado."]);
    exit;
}

$idDispositivo = (int)$dispositivo['id_dispositivo'];


try {
    $ins = $pdo->prepare('
        INSERT INTO lecturas_sensores (id_dispositivo, temperatura, humedad, nivel_lixiviado)
        VALUES (?, ?, ?, NULL)
    ');
    $ins->execute([$idDispositivo, $temperatura, $humedad]);
    $idLectura = (int)$pdo->lastInsertId();

    $pdo->prepare('UPDATE dispositivos_sensores SET estado_conexion = 1 WHERE id_dispositivo = ?')
        ->execute([$idDispositivo]);

    echo json_encode([
        'ok'         => true,
        'id_lectura' => $idLectura,
        'mensaje'    => 'Lectura guardada correctamente.'
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error al guardar: ' . $e->getMessage()]);
}