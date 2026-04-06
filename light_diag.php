<?php
// light_diag.php — put this in htdocs/esp32/ alongside light_api.php
// Open in browser: http://192.168.70.103/esp32/light_diag.php
header("Content-Type: text/plain");

$conn = new mysqli("localhost", "root", "", "esp32_db");

if ($conn->connect_error) {
    echo "DB CONNECTION FAILED: " . $conn->connect_error;
    exit;
}

echo "=== TABLE: light_control ===\n";
$r = $conn->query("SELECT * FROM light_control");
if (!$r || $r->num_rows === 0) {
    echo "NO ROWS FOUND — table is empty! Run init_db.sql first.\n";
} else {
    while ($row = $r->fetch_assoc()) {
        echo "id=" . $row['id'] . "  state=" . $row['state'] . "\n";
    }
}

echo "\n=== TABLE: sensor_readings (last 3) ===\n";
$r2 = $conn->query("SELECT * FROM sensor_readings ORDER BY id DESC LIMIT 3");
if (!$r2 || $r2->num_rows === 0) {
    echo "NO ROWS — ESP32 hasn't pushed data yet\n";
} else {
    while ($row = $r2->fetch_assoc()) {
        echo "id=" . $row['id'] . "  temp=" . $row['temperature'] . "  hum=" . $row['humidity'] . "  at=" . $row['created_at'] . "\n";
    }
}

echo "\n=== COLUMNS: light_control ===\n";
$r3 = $conn->query("DESCRIBE light_control");
while ($row = $r3->fetch_assoc()) {
    echo $row['Field'] . " | " . $row['Type'] . " | Key=" . $row['Key'] . " | Default=" . $row['Default'] . "\n";
}

$conn->close();
?>