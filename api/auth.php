<?php
require_once '../includes/config.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents("php://input"), true);

$action = $input['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'login':
        $username = sanitize($input['username'] ?? $_POST['username'] ?? '');
        $password = $input['password'] ?? $_POST['password'] ?? '';

        if (empty($username) || empty($password)) {
            jsonResponse(false, 'Username dan password wajib diisi');
        }

        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND status = 'aktif'");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            jsonResponse(false, 'Username atau password salah');
        }

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user'] = [
            'id'    => $user['id'],
            'nama'  => $user['nama'],
            'role'  => $user['role'],
            'foto'  => $user['foto'],
        ];

        jsonResponse(true, 'Login berhasil', $_SESSION['user']);
        break;

    case 'logout':
        session_destroy();
        jsonResponse(true, 'Logout berhasil');
        break;

    case 'cek':
        if (cekLogin()) {
            jsonResponse(true, 'Sudah login', getUserLogin());
        } else {
            jsonResponse(false, 'Belum login');
        }
        break;

    default:
        jsonResponse(false, 'Action tidak dikenali');
}