<?php
// api/settings.php
// Versi ini menyimpan pengaturan UI & admin ke DATABASE MySQL (XAMPP).

require_once __DIR__ . '/db.php'; // gunakan $mysqli dari db.php

// ================== Helper JSON ==================
function send_json($data, int $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function get_json_body() {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

// ================== Default UI ==================
function default_customer_ui() {
    return [
        'cafe_name'        => 'Cafe Cihuy',
        'navbar_color'     => '#ffffff',
        'bg_color'         => '#f5f5f8',
        'bg_image_url'     => '',
        'logo_url'         => '',
        'banner_enabled'   => false,
        'banner_url'       => '',
        'footer_instagram' => '',
        'footer_tiktok'    => '',
        'footer_facebook'  => '',
    ];
}

function default_kasir_ui() {
    return [
        'cafe_name'    => 'Cafe Cihuy',
        'navbar_color' => '#ff7b54',
    ];
}

// ================== Setup tabel (kalau belum ada) ==================
function ensure_tables_exist(mysqli $mysqli) {
    // ui_settings pakai LONGTEXT supaya muat gambar base64
    $sqlUi = "CREATE TABLE IF NOT EXISTS ui_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section VARCHAR(20) NOT NULL UNIQUE,
        data LONGTEXT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
          ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $mysqli->query($sqlUi);

    // admins
    $sqlAdmin = "CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        is_super TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $mysqli->query($sqlAdmin);

    // buat super admin default kalau belum ada
    $res = $mysqli->query("SELECT COUNT(*) AS c FROM admins");
    if ($res) {
        $row = $res->fetch_assoc();
        if (intval($row['c']) === 0) {
            $stmt = $mysqli->prepare(
                "INSERT INTO admins (username, password, is_super) VALUES ('admin', 'admin123', 1)"
            );
            if ($stmt) {
                $stmt->execute();
                $stmt->close();
            }
        }
    }
}

ensure_tables_exist($mysqli);

// ================== UI Settings DB ==================
function load_ui_from_db(mysqli $mysqli) {
    $customer = default_customer_ui();
    $kasir    = default_kasir_ui();

    $sql = "SELECT section, data FROM ui_settings";
    if ($res = $mysqli->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $section = $row['section'];
            $cfg = json_decode($row['data'], true);
            if (!is_array($cfg)) $cfg = [];
            if ($section === 'customer') {
                $customer = array_merge($customer, $cfg);
            } elseif ($section === 'kasir') {
                $kasir = array_merge($kasir, $cfg);
            }
        }
        $res->close();
    }

    return [
        'customer' => $customer,
        'kasir'    => $kasir,
    ];
}

function save_ui_to_db(mysqli $mysqli, string $section, array $ui) {
    if ($section !== 'customer' && $section !== 'kasir') {
        return ['ok' => false, 'error' => 'Section tidak valid'];
    }
    $json = json_encode($ui);
    if ($json === false) $json = '{}';

    $stmt = $mysqli->prepare(
        "INSERT INTO ui_settings (section, data)
         VALUES (?, ?)
         ON DUPLICATE KEY UPDATE data = VALUES(data)"
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Prepare gagal: ' . $mysqli->error];
    }
    $stmt->bind_param('ss', $section, $json);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $stmt->close();

    if (!$ok) {
        return ['ok' => false, 'error' => 'Execute gagal: ' . $err];
    }
    return ['ok' => true];
}

// ================== Admin DB ==================
function get_admin_by_username(mysqli $mysqli, string $username) {
    $stmt = $mysqli->prepare(
        "SELECT id, username, password, is_super FROM admins WHERE username = ? LIMIT 1"
    );
    if (!$stmt) return null;
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function list_admins(mysqli $mysqli) {
    $rows = [];
    $sql = "SELECT id, username, is_super, created_at FROM admins ORDER BY id ASC";
    if ($res = $mysqli->query($sql)) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [
                'id'         => intval($r['id']),
                'username'   => $r['username'],
                'is_super'   => boolval($r['is_super']),
                'created_at' => $r['created_at'],
            ];
        }
        $res->close();
    }
    return $rows;
}

function add_admin_db(mysqli $mysqli, string $superUsername, string $superPassword, string $newUsername, string $newPassword) {
    $super = get_admin_by_username($mysqli, $superUsername);
    if (!$super || !$super['is_super']) {
        return ['success' => false, 'error' => 'Super admin tidak valid.'];
    }
    // password plaintext sederhana, sama seperti versi sebelumnya
    if ($super['password'] !== $superPassword) {
        return ['success' => false, 'error' => 'Password super admin salah.'];
    }

    if ($newUsername === '' || $newPassword === '') {
        return ['success' => false, 'error' => 'Username & password baru wajib diisi.'];
    }

    $exists = get_admin_by_username($mysqli, $newUsername);
    if ($exists) {
        return ['success' => false, 'error' => 'Username sudah digunakan.'];
    }

    $stmt = $mysqli->prepare(
        "INSERT INTO admins (username, password, is_super) VALUES (?, ?, 0)"
    );
    if (!$stmt) {
        return ['success' => false, 'error' => 'Gagal prepare query.'];
    }
    $stmt->bind_param('ss', $newUsername, $newPassword);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $stmt->close();

    if (!$ok) {
        return ['success' => false, 'error' => 'Gagal menambah admin baru: ' . $err];
    }
    return ['success' => true];
}

// ================== ROUTER ==================
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $mode = $_GET['mode'] ?? '';

    if ($mode === 'get_ui') {
        $cfg = load_ui_from_db($mysqli);
        send_json($cfg);
    }

    if ($mode === 'get_admins') {
        $admins = list_admins($mysqli);
        send_json($admins);
    }

    send_json(['error' => 'Mode tidak dikenal'], 400);
}

if ($method === 'POST') {
    $data = get_json_body();
    $action = $data['action'] ?? '';

    // ---------- LOGIN ----------
    if ($action === 'login') {
        $u = trim($data['username'] ?? '');
        $p = trim($data['password'] ?? '');

        if ($u === '' || $p === '') {
            send_json([
                'success' => false,
                'error'   => 'Username & password wajib.'
            ], 400);
        }

        $adm = get_admin_by_username($mysqli, $u);
        if (!$adm || $adm['password'] !== $p) {
            send_json([
                'success' => false,
                'error'   => 'Username / password salah.'
            ], 401);
        }

        send_json([
            'success'  => true,
            'username' => $adm['username'],
            'is_super' => (bool)$adm['is_super'],
        ]);
    }

    // ---------- ADD ADMIN ----------
    if ($action === 'add_admin') {
        $superUser = trim($data['super_username'] ?? '');
        $superPass = trim($data['super_password'] ?? '');
        $newUser   = trim($data['new_username'] ?? '');
        $newPass   = trim($data['new_password'] ?? '');

        $res = add_admin_db($mysqli, $superUser, $superPass, $newUser, $newPass);
        if (!$res['success']) {
            send_json($res, 400);
        }
        send_json(['success' => true]);
    }

    // ---------- SAVE UI CUSTOMER/KASIR ----------
    if ($action === 'save_ui') {
        $section = $data['section'] ?? '';
        $ui      = $data['ui'] ?? [];

        if (!is_array($ui)) {
            send_json(['success' => false, 'error' => 'Data UI tidak valid.'], 400);
        }

        $res = save_ui_to_db($mysqli, $section, $ui);
        if (!$res['ok']) {
            // kirim error detail supaya kelihatan di kasir
            send_json([
                'success' => false,
                'error'   => 'Gagal menyimpan pengaturan UI: ' . ($res['error'] ?? '')
            ], 500);
        }

        send_json(['success' => true]);
    }

    send_json(['error' => 'Action tidak dikenal'], 400);
}

// method lain
send_json(['error' => 'Method tidak diizinkan'], 405);
