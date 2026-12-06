<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $temperatura = $_POST['temperatura'] ?? null;
    $humedad = $_POST['humedad'] ?? null;

    if ($temperatura !== null && $humedad !== null) {
        $stmt = $conn->prepare("INSERT INTO lecturas_sensores (temperatura, humedad, fecha_hora) VALUES (:temp, :hum, NOW())");
        $stmt->bindParam(':temp', $temperatura);
        $stmt->bindParam(':hum', $humedad);
        
        if ($stmt->execute()) {
            echo "Datos guardados correctamente";
        } else {
            echo "Error al guardar";
        }
    } else {
        echo "Datos incompletos";
    }
}
?>