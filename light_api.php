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

// ── GET ── called by dashboard & ESP32 to read current state ──────────────────
if ($action === 'get') {
    // Auto-seed row if it doesn't exist yet
    $conn->query("INSERT IGNORE INTO light_control (id, state) VALUES (1, 0)");

    $result = $conn->query("SELECT state FROM light_control WHERE id = 1 LIMIT 1");

    if ($result && $row = $result->fetch_assoc()) {
        echo json_encode(["state" => (int)$row['state']]);
    } else {
        echo json_encode(["state" => 0]);
    }
}

// ── SET ── called by dashboard button ─────────────────────────────────────────
elseif ($action === 'set') {
    $raw   = file_get_contents("php://input");
    $input = json_decode($raw, true);

    // Accept state from JSON body or query string
    if (isset($input['state'])) {
        $state = (int)$input['state'];
    } elseif (isset($_GET['state'])) {
        $state = (int)$_GET['state'];
    } else {
        echo json_encode(["error" => "Missing state parameter"]);
        exit;
    }

    $state = $state ? 1 : 0; // sanitize

    // UPSERT — works whether the row exists or not
    $sql = "INSERT INTO light_control (id, state) VALUES (1, ?)
            ON DUPLICATE KEY UPDATE state = VALUES(state)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $state);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "state" => $state]);
    } else {
        http_response_code(500);
        echo json_encode(["error" => "Update failed: " . $stmt->error]);
    }

    $stmt->close();
}

else {
    echo json_encode(["error" => "Invalid action. Use ?action=get or ?action=set"]);
}

$conn->close();
?>