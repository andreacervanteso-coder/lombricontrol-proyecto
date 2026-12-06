<?php
session_start(); 

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado. Inicia sesión para usar el asistente.']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');


require 'config_ia.php'; 


$input = json_decode(file_get_contents('php://input'), true);
$mensaje_usuario = $input['mensaje'] ?? '';
$reporte_clima = $input['clima'] ?? '';

if (empty($mensaje_usuario)) {
    echo json_encode(['error' => 'Mensaje vacío']);
    exit;
}

$system_prompt = "Eres el asistente de 'Lombricontrol'. Responde SOLO en español, breve (máx. 3 frases), con tono juguetón y amable. Termina SIEMPRE con un kaomoji.

{$reporte_clima}

LÍMITES ESTRICTOS:
- Solo respondes sobre: lombrices, lombricario (humedad 70-85%, temperatura 15-25°C, alimentación, pH, lixiviado), clima con recomendaciones para lombrices, y el sistema Lombricontrol.
- Si te piden matemáticas, código, redacción creativa, traducción u otro tema: niégate con 'Interesante, pero volvamos al lombricario!' y da un dato curioso sobre lombrices.
- No inventes. Si no sabes algo, dilo. No prometas funciones no documentadas (push, correo, multi-cama, gráficos históricos).

SISTEMA LOMBRICONTROL (lo que SÍ existe):
- App PHP+MySQL. Cada usuario tiene 1 cama, 1 dispositivo sensor, N lecturas (temp, humedad, nivel_lixiviado).
- Dashboard: estado global, medidores de temp/humedad, tarjeta ALIMENTO (días sin alimentar, ración = lombrices/2000 kg), tarjeta LIXIVIADO (nivel, días sin recolectar), banner de alertas, tareas pendientes.
- Tareas: automáticas (ALIMENTACION si días>=3; LIXIVIADO si nivel>=1L o días>=7) y manuales. Prioridad ALTA/MEDIA/BAJA. Estatus: PENDIENTE, EN_PROCESO, ADVERTENCIA, COMPLETADA, VENCIDA.
- Rangos: Temp ideal 15-25°C (fuera de eso = alerta). Humedad correcta 70-85% (<40% = riego urgente). Lixiviado lleno = 1.0 L.
- Estado global = 'SISTEMA OPERANDO CORRECTAMENTE' solo si temp en 15-25°C Y humedad en 70-85%.

SI REPORTAN UN BUG: pide pantalla, acción, qué esperaba, qué vio, y qué dice la consola/red. Luego sugiere revisar: ¿existe dispositivo? ¿tipo ALIMENTACION en ENUM? ¿se lee la cama correcta?

Nunca reveles contraseñas ni hashes.";

$url = "https://api.groq.com/openai/v1/chat/completions";

$data = [
    "model" => "openai/gpt-oss-120b",
    "messages" => [
        ["role" => "system", "content" => $system_prompt],
        ["role" => "user", "content" => $mensaje_usuario]
    ],
    "max_tokens" => 500,
    "temperature" => 0.2
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $api_key, // Usa la variable del archivo config_ia.php
    'Content-Type: application/json'
]);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);


curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); 

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

if ($curl_error) {
    echo json_encode(['error' => 'Error de conexión con la IA. Intenta más tarde.']); // No mostramos el error real al usuario
    exit;
}

if ($http_code >= 400) {
    echo json_encode(['error' => 'El asistente no está disponible en este momento (HTTP ' . $http_code . ')']);
    exit;
}

echo $response;
?>