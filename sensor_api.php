<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit(0);
}

$conn = new mysqli("localhost", "root", "", "esp32_db");

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["error" => "DB connection failed: " . $conn->connect_error]);
    exit;
}

$action = $_GET['action'] ?? '';

// ── PUSH ── called by ESP32 every 10 s ───────────────────────────────────────
if ($action === 'push') {
    $temp = null;
    $hum  = null;

    $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');

    if (strpos($contentType, 'application/json') !== false) {
        $input = json_decode(file_get_contents("php://input"), true);
        $temp  = $input['temperature'] ?? $input['temp'] ?? null;
        $hum   = $input['humidity']    ?? $input['hum']  ?? null;
    } else {
        // form-encoded — what the ESP32 HTTPClient sends
        $temp = $_POST['temperature'] ?? $_POST['temp'] ?? null;
        $hum  = $_POST['humidity']    ?? $_POST['hum']  ?? null;
    }

    // Validate
    if ($temp === null || $hum === null) {
        http_response_code(400);
        echo json_encode(["error" => "Missing temperature or humidity"]);
        exit;
    }

    $temp = (float)$temp;
    $hum  = (float)$hum;

    // Basic sanity check (DHT11 range)
    if ($temp < -10 || $temp > 80 || $hum < 0 || $hum > 100) {
        http_response_code(400);
        echo json_encode(["error" => "Values out of sensor range", "temp" => $temp, "hum" => $hum]);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO sensor_readings (temperature, humidity) VALUES (?, ?)");
    $stmt->bind_param("dd", $temp, $hum);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "temperature" => $temp, "humidity" => $hum]);
    } else {
        http_response_code(500);
        echo json_encode(["error" => "Insert failed: " . $stmt->error]);
    }

    $stmt->close();
}

// ── LATEST ── called by dashboard every 3 s ───────────────────────────────────
elseif ($action === 'latest') {
    $result = $conn->query(
        "SELECT temperature, humidity, created_at
         FROM sensor_readings
         ORDER BY id DESC
         LIMIT 1"
    );

    if ($result && $row = $result->fetch_assoc()) {
        echo json_encode([
            "temperature" => (float)$row['temperature'],
            "humidity"    => (float)$row['humidity'],
            "created_at"  => $row['created_at']
        ]);
    } else {
        // No data yet — return null so dashboard enters demo mode
        echo json_encode(["temperature" => null, "humidity" => null]);
    }
}

// ── HISTORY ── optional: last N readings for chart ───────────────────────────
elseif ($action === 'history') {
    $limit  = min(100, max(1, (int)($_GET['limit'] ?? 40)));
    $result = $conn->query(
        "SELECT temperature, humidity, created_at
         FROM sensor_readings
         ORDER BY id DESC
         LIMIT $limit"
    );

    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = [
                "temperature" => (float)$row['temperature'],
                "humidity"    => (float)$row['humidity'],
                "created_at"  => $row['created_at']
            ];
        }
    }

    echo json_encode(array_reverse($rows));
}

else {
    echo json_encode(["error" => "Invalid action. Use ?action=push|latest|history"]);
}

$conn->close();
?>