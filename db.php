<?php
// api/db.php
$DB_HOST = 'localhost';
$DB_USER = 'root';      // default XAMPP
$DB_PASS = '';          // default XAMPP (kosong)
$DB_NAME = 'qr_dine';

$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($mysqli->connect_errno) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Gagal konek DB: ' . $mysqli->connect_error]);
    exit;
}

$mysqli->set_charset('utf8mb4');

function json_response($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function get_json_input() {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return $data ?: [];
}