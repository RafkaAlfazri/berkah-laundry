<?php
require_once '../includes/config.php';
header('Content-Type: application/json');

if (!cekLogin()) {
    jsonResponse(false, 'Unauthorized', null, 401);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    jsonResponse(false, 'Data tidak valid');
}

$nama = sanitize($input['nama'] ?? '');
$namaToko = sanitize($input['nama_toko'] ?? '');
$username = sanitize($input['username'] ?? '');
$password = $input['password'] ?? null;

$db = getDB();
$userId = $_SESSION['user_id'];

try {
    $db->beginTransaction();
    
    // Update user
    if ($password && !empty($password)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE users SET nama = ?, username = ?, password = ? WHERE id = ?");
        $stmt->execute([$nama, $username, $hashed, $userId]);
    } else {
        $stmt = $db->prepare("UPDATE users SET nama = ?, username = ? WHERE id = ?");
        $stmt->execute([$nama, $username, $userId]);
    }
    
    // Update pengaturan toko
    $stmt = $db->prepare("INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = ?");
    $stmt->execute(['nama_toko', $namaToko, $namaToko]);
    
    // Update session
    $_SESSION['user']['nama'] = $nama;
    $_SESSION['user']['username'] = $username;
    
    $db->commit();
    
    jsonResponse(true, 'Pengaturan berhasil disimpan');
    
} catch (Exception $e) {
    $db->rollBack();
    jsonResponse(false, 'Gagal menyimpan: ' . $e->getMessage());
}
?>