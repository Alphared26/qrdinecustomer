<?php
// api/orders.php
require __DIR__ . '/db.php';

/*
  Tabel: orders
  - id INT PK AI
  - table_token VARCHAR(100) NULL
  - table_number INT NULL
  - order_code VARCHAR(50)
  - status VARCHAR(20)  -- pending_bayar, diproses, matang, disajikan, batal
  - paid TINYINT(1) DEFAULT 0
  - subtotal INT
  - tax INT
  - total INT
  - created_at DATETIME DEFAULT CURRENT_TIMESTAMP

  Tabel: order_items
  - id INT PK AI
  - order_id INT
  - menu_id INT
  - name VARCHAR(255)
  - price INT
  - qty INT
*/

$method = $_SERVER['REQUEST_METHOD'];

/**
 * Helper: ambil detail order + items
 */
function get_order_with_items($row)
{
    global $mysqli;

    $orderId = (int)$row['id'];
    $itemsRes = $mysqli->query("SELECT * FROM order_items WHERE order_id = $orderId");
    $items = [];
    while ($it = $itemsRes->fetch_assoc()) {
        $it['price'] = (int)$it['price'];
        $it['qty']   = (int)$it['qty'];
        $items[] = $it;
    }

    return [
        'id'           => (int)$row['id'],
        'table_token'  => $row['table_token'],
        'table_number' => $row['table_number'] !== null ? (int)$row['table_number'] : null,
        'order_code'   => $row['order_code'],
        'status'       => $row['status'],
        'paid'         => (int)$row['paid'] === 1,
        'subtotal'     => (int)$row['subtotal'],
        'tax'          => (int)$row['tax'],
        'total'        => (int)$row['total'],
        'created_at'   => $row['created_at'],
        'items'        => $items,
    ];
}

/**
 * ========== GET ==========
 */
if ($method === 'GET') {
    $mode = $_GET['mode'] ?? 'list_all';

    // 1) LIST SEMUA ORDER (untuk kasir)
    if ($mode === 'list_all') {
        $res = $mysqli->query("SELECT * FROM orders ORDER BY id DESC");
        $orders = [];
        while ($row = $res->fetch_assoc()) {
            $orders[] = get_order_with_items($row);
        }
        json_response($orders);
    }

    // 2) ORDER AKTIF BERDASARKAN TOKEN (untuk customer status saat ini)
    if ($mode === 'by_token') {
        $token = $mysqli->real_escape_string($_GET['token'] ?? '');
        if (!$token) {
            json_response(null);
        }

        // AUTO RESET: kalau status = 'disajikan' dan sudah > 1 menit, dianggap tidak aktif
        $sql = "
            SELECT *
            FROM orders
            WHERE table_token = '$token'
              AND (
                    status <> 'disajikan'
                    OR created_at >= (NOW() - INTERVAL 1 MINUTE)
                  )
            ORDER BY id DESC
            LIMIT 1
        ";
        $res = $mysqli->query($sql);
        if (!$res || $res->num_rows === 0) {
            json_response(null);
        }
        $row   = $res->fetch_assoc();
        $order = get_order_with_items($row);
        json_response($order);
    }

    // 3) DETAIL BERDASARKAN ID (untuk payment.html)
    if ($mode === 'detail') {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) {
            json_response(null);
        }
        $res = $mysqli->query("SELECT * FROM orders WHERE id = $id LIMIT 1");
        if (!$res || $res->num_rows === 0) {
            json_response(null);
        }
        $row   = $res->fetch_assoc();
        $order = get_order_with_items($row);
        json_response($order);
    }

    // 4) RIWAYAT BERDASARKAN TOKEN (untuk customer history, max 10 menit)
    if ($mode === 'history_by_token') {
        $token = $mysqli->real_escape_string($_GET['token'] ?? '');
        if (!$token) {
            json_response([]);
        }

        // Hanya pesanan yang:
        // - sudah dibayar
        // - tidak batal
        // - maksimal 10 menit terakhir
        $sql = "
            SELECT *
            FROM orders
            WHERE table_token = '$token'
              AND paid = 1
              AND status <> 'batal'
              AND created_at >= (NOW() - INTERVAL 10 MINUTE)
            ORDER BY id DESC
        ";
        $res = $mysqli->query($sql);
        if (!$res) {
            json_response(['error' => $mysqli->error], 500);
        }

        $orders = [];
        while ($row = $res->fetch_assoc()) {
            $orders[] = get_order_with_items($row);
        }
        json_response($orders);
    }

    json_response(['error' => 'Mode tidak dikenal'], 400);
}

/**
 * ========== POST ==========
 */
if ($method === 'POST') {
    $data   = get_json_input();
    $action = $data['action'] ?? '';
    $allowedStatuses = ['pending_bayar', 'diproses', 'matang', 'disajikan', 'batal'];

    /**
     * CREATE ORDER BARU
     */
    if ($action === 'create') {
        $token  = $mysqli->real_escape_string($data['token'] ?? '');
        $number = isset($data['table_number']) ? (int)$data['table_number'] : null;
        $items  = $data['items'] ?? [];

        if (!$token || !is_array($items) || count($items) === 0) {
            json_response(['error' => 'Token dan items wajib diisi'], 400);
        }

        $subtotal = 0;
        foreach ($items as $it) {
            $price = (int)($it['price'] ?? 0);
            $qty   = (int)($it['qty'] ?? 0);
            if ($price <= 0 || $qty <= 0) continue;
            $subtotal += $price * $qty;
        }
        if ($subtotal <= 0) {
            json_response(['error' => 'Subtotal tidak valid'], 400);
        }

        $tax   = (int)round($subtotal * 0.10); // pajak 10%
        $total = $subtotal + $tax;

        $orderCode      = 'OD' . date('YmdHis') . rand(100, 999);
        $tableNumberSql = $number !== null ? (string)$number : 'NULL';

        $sql = "
            INSERT INTO orders (table_token, table_number, order_code, status, paid, subtotal, tax, total)
            VALUES (
                '$token',
                $tableNumberSql,
                '$orderCode',
                'pending_bayar',
                0,
                $subtotal,
                $tax,
                $total
            )
        ";
        if (!$mysqli->query($sql)) {
            json_response(['error' => $mysqli->error], 500);
        }
        $orderId = (int)$mysqli->insert_id;

        // insert items
        foreach ($items as $it) {
            $menuId = (int)($it['menu_id'] ?? 0);
            $name   = $mysqli->real_escape_string($it['name'] ?? '');
            $price  = (int)($it['price'] ?? 0);
            $qty    = (int)($it['qty'] ?? 0);
            if ($name === '' || $price <= 0 || $qty <= 0) continue;

            $sqlItem = "
                INSERT INTO order_items (order_id, menu_id, name, price, qty)
                VALUES ($orderId, $menuId, '$name', $price, $qty)
            ";
            $mysqli->query($sqlItem);
        }

        json_response([
            'success'    => true,
            'order_id'   => $orderId,
            'order_code' => $orderCode,
            'subtotal'   => $subtotal,
            'tax'        => $tax,
            'total'      => $total,
        ]);
    }

    /**
     * TANDAI SUDAH DIBAYAR
     */
    if ($action === 'mark_paid') {
        $orderId = (int)($data['order_id'] ?? 0);
        if (!$orderId) {
            json_response(['error' => 'order_id wajib'], 400);
        }

        $sql = "UPDATE orders SET paid = 1 WHERE id = $orderId";
        if (!$mysqli->query($sql)) {
            json_response(['error' => $mysqli->error], 500);
        }
        json_response(['success' => true]);
    }

    /**
     * UBAH STATUS SATU ORDER
     */
    if ($action === 'set_status') {
        $orderId = (int)($data['order_id'] ?? 0);
        $status  = $mysqli->real_escape_string($data['status'] ?? '');

        if (!$orderId || !$status) {
            json_response(['error' => 'order_id dan status wajib'], 400);
        }

        if (!in_array($status, $allowedStatuses, true)) {
            json_response(['error' => 'Status tidak valid'], 400);
        }

        $sql = "UPDATE orders SET status = '$status' WHERE id = $orderId";
        if (!$mysqli->query($sql)) {
            json_response(['error' => $mysqli->error], 500);
        }
        json_response(['success' => true]);
    }

    /**
     * UBAH STATUS BANYAK ORDER SEKALIGUS
     * { "action":"bulk_set_status", "ids":[1,2,3], "status":"batal" }
     */
    if ($action === 'bulk_set_status') {
        $ids    = $data['ids'] ?? [];
        $status = $mysqli->real_escape_string($data['status'] ?? '');

        if (!is_array($ids) || count($ids) === 0) {
            json_response(['success' => false, 'error' => 'List ID kosong'], 400);
        }
        if (!in_array($status, $allowedStatuses, true)) {
            json_response(['success' => false, 'error' => 'Status tidak valid'], 400);
        }

        $safeIds = array_map('intval', $ids);
        $in      = implode(',', $safeIds);

        $sql = "UPDATE orders SET status = '$status' WHERE id IN ($in)";
        if (!$mysqli->query($sql)) {
            json_response(['success' => false, 'error' => $mysqli->error], 500);
        }
        json_response(['success' => true, 'affected' => $mysqli->affected_rows]);
    }

    /**
     * RESET SEMUA PESANAN
     */
    if ($action === 'reset_all') {
        $mysqli->query("DELETE FROM order_items");
        $mysqli->query("DELETE FROM orders");
        json_response(['success' => true]);
    }

    json_response(['error' => 'Action tidak dikenal'], 400);
}

json_response(['error' => 'Method tidak diizinkan'], 405);
