<?php
$host = getenv("DB_HOST") ?: "localhost";
$port = (int)(getenv("DB_PORT") ?: 3306);
$username = getenv("DB_USER") ?: "root";
$password = getenv("DB_PASS");
if ($password === false) {
    $password = "";
}
$database = getenv("DB_NAME") ?: "smart_food_nutrition";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn = mysqli_init();
if (!$conn) {
    http_response_code(500);
    exit("Database initialization failed.");
}

// Enable TLS/SSL if DB_SSL=true (required by some cloud MySQL providers like Aiven/TiDB)
if (strtolower((string)getenv("DB_SSL")) === "true") {
    $conn->ssl_set(null, null, null, null, null);
    $conn->real_connect($host, $username, $password, $database, $port, null, MYSQLI_CLIENT_SSL);
} else {
    $conn->real_connect($host, $username, $password, $database, $port);
}

$conn->set_charset("utf8mb4");
?>
