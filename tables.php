<?php
// api/tables.php
require __DIR__ . '/db.php';

/*
  Tabel tables:
  - id INT PK AI
  - number INT
  - token VARCHAR(100)
  - created_at DATETIME DEFAULT CURRENT_TIMESTAMP
*/

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $res = $mysqli->query("SELECT * FROM tables ORDER BY number ASC");
    if (!$res) {
        json_response(['error' => $mysqli->error], 500);
    }
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            'id'     => (int)$row['id'],
            'number' => (int)$row['number'],
            'token'  => $row['token'],
        ];
    }
    json_response($rows);
}

if ($method === 'POST') {
    $data   = get_json_input();
    $action = $data['action'] ?? '';

    // tambah meja 1 per 1
    if ($action === 'add_single') {
        $number = (int)($data['number'] ?? 0);
        if ($number <= 0) {
            json_response(['success' => false, 'error' => 'Nomor meja tidak valid'], 400);
        }

        $check = $mysqli->query("SELECT id FROM tables WHERE number = $number LIMIT 1");
        if ($check && $check->num_rows > 0) {
            json_response(['success' => false, 'error' => 'Nomor meja sudah ada'], 400);
        }

        $token = 'TBL' . $number . '_' . bin2hex(random_bytes(4));

        $sql = "
          INSERT INTO tables (number, token)
          VALUES ($number, '$token')
        ";
        if (!$mysqli->query($sql)) {
            json_response(['success' => false, 'error' => $mysqli->error], 500);
        }
        json_response(['success' => true, 'id' => (int)$mysqli->insert_id]);
    }

    // tambah banyak meja
    if ($action === 'add_bulk') {
        $count = (int)($data['count'] ?? 0);
        if ($count <= 0) {
            json_response(['success' => false, 'error' => 'Jumlah meja harus > 0'], 400);
        }

        $resMax = $mysqli->query("SELECT MAX(number) AS max_num FROM tables");
        $rowMax = $resMax ? $resMax->fetch_assoc() : null;
        $start  = (int)($rowMax['max_num'] ?? 0) + 1;

        for ($i = 0; $i < $count; $i++) {
            $num   = $start + $i;
            $token = 'TBL' . $num . '_' . bin2hex(random_bytes(4));
            $sql = "INSERT INTO tables (number, token) VALUES ($num, '$token')";
            $mysqli->query($sql);
        }
        json_response(['success' => true]);
    }

    // hapus 1 meja
    if ($action === 'delete') {
        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            json_response(['success' => false, 'error' => 'ID tidak valid'], 400);
        }
        $sql = "DELETE FROM tables WHERE id = $id";
        if (!$mysqli->query($sql)) {
            json_response(['success' => false, 'error' => $mysqli->error], 500);
        }
        json_response(['success' => true]);
    }

    // hapus semua meja
    if ($action === 'reset_all') {
        if (!$mysqli->query("DELETE FROM tables")) {
            json_response(['success' => false, 'error' => $mysqli->error], 500);
        }
        json_response(['success' => true]);
    }

    json_response(['success' => false, 'error' => 'Action tidak dikenal'], 400);
}

json_response(['error' => 'Method tidak diizinkan'], 405);
