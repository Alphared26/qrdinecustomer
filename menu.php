<?php
// api/menu.php
require __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // ?include_inactive=1 -> semua menu, kalau tidak hanya aktif
    $includeInactive = isset($_GET['include_inactive']) && $_GET['include_inactive'] == '1';
    if ($includeInactive) {
        $res = $mysqli->query("SELECT * FROM menus ORDER BY category ASC, name ASC");
    } else {
        $res = $mysqli->query("SELECT * FROM menus WHERE is_active = 1 ORDER BY category ASC, name ASC");
    }

    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $row['price'] = (int)$row['price'];
        $row['is_active'] = (int)$row['is_active'];
        $rows[] = $row;
    }
    json_response($rows);
}

if ($method === 'POST') {
    $data = get_json_input();
    $action = $data['action'] ?? '';

    if ($action === 'create') {
        $name        = $mysqli->real_escape_string($data['name'] ?? '');
        $description = $mysqli->real_escape_string($data['description'] ?? '');
        $category    = $mysqli->real_escape_string($data['category'] ?? 'Lainnya');
        $price       = (int)($data['price'] ?? 0);
        $image       = $mysqli->real_escape_string($data['image_url'] ?? '');
        $isActive    = !empty($data['is_active']) ? 1 : 0;

        if (!$name || $price <= 0) {
            json_response(['error' => 'Nama dan harga wajib'], 400);
        }

        $sql = "INSERT INTO menus (name, description, category, price, image_url, is_active)
                VALUES ('$name', '$description', '$category', $price, '$image', $isActive)";
        if (!$mysqli->query($sql)) {
            json_response(['error' => $mysqli->error], 500);
        }
        json_response(['success' => true, 'id' => $mysqli->insert_id]);
    }

    if ($action === 'update') {
        $id = (int)($data['id'] ?? 0);
        if (!$id) json_response(['error' => 'ID wajib'], 400);

        $name        = $mysqli->real_escape_string($data['name'] ?? '');
        $description = $mysqli->real_escape_string($data['description'] ?? '');
        $category    = $mysqli->real_escape_string($data['category'] ?? 'Lainnya');
        $price       = (int)($data['price'] ?? 0);
        $image       = $mysqli->real_escape_string($data['image_url'] ?? '');
        $isActive    = !empty($data['is_active']) ? 1 : 0;

        $sql = "UPDATE menus SET
                    name='$name',
                    description='$description',
                    category='$category',
                    price=$price,
                    image_url='$image',
                    is_active=$isActive
                WHERE id=$id";
        if (!$mysqli->query($sql)) {
            json_response(['error' => $mysqli->error], 500);
        }
        json_response(['success' => true]);
    }

    if ($action === 'delete') {
        $id = (int)($data['id'] ?? 0);
        if (!$id) json_response(['error' => 'ID wajib'], 400);
        $mysqli->query("DELETE FROM menus WHERE id=$id");
        json_response(['success' => true]);
    }

    json_response(['error' => 'Action tidak dikenal'], 400);
}

json_response(['error' => 'Method tidak diizinkan'], 405);
