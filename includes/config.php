<?php
// =====================================================
// BERKAH LAUNDRY - Konfigurasi Database
// =====================================================
require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

define('DB_HOST', $_ENV['DB_HOST']);
define('DB_USER', $_ENV['DB_USER']);
define('DB_PASS', $_ENV['DB_PASS']);
define('DB_NAME', $_ENV['DB_NAME']);
define('DB_PORT', $_ENV['DB_PORT']);

define('APP_NAME', $_ENV['APP_NAME']);
define('APP_VERSION', $_ENV['APP_VERSION']);
define('APP_URL', $_ENV['APP_URL']);
define('QR_DIR', dirname(__DIR__) . '/qr/');      
define('QR_URL', APP_URL . '/qr/');

// ===== CORS Header =====
header('Access-Control-Allow-Origin: ' . APP_URL);
header('Access-Control-Allow-Credentials: true');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    exit(0);
}

// Timezone
date_default_timezone_set('Asia/Jakarta');

// Session
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => false, // InfinityFree tidak pakai HTTPS full strict
    'httponly' => true,
    'samesite' => 'Lax'
]);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ===== Buat folder QR jika belum ada =====
if (!is_dir(QR_DIR) && !mkdir(QR_DIR, 0755, true)) {
    error_log("Gagal membuat folder QR: " . QR_DIR);
}

// Koneksi Database
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '+07:00'");
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode(['success' => false, 'message' => 'Koneksi database gagal: ' . $e->getMessage()]));
        }
    }
    return $pdo;
}

// Cek login
function cekLogin(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Ambil user login
function getUserLogin(): array {
    return $_SESSION['user'] ?? [];
}

// Response JSON
function jsonResponse(bool $success, string $message = '', $data = null, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data,
    ]);
    exit;
}

// Sanitize input
function sanitize(string $str): string {
    return htmlspecialchars(strip_tags(trim($str)), ENT_QUOTES, 'UTF-8');
}

// Format rupiah
function rupiah(float $angka): string {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

// Generate nomor nota
function generateNomor(string $prefix = 'BL'): string {
    $db = getDB();
    $tanggal = date('ymd');
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM nota WHERE DATE(tanggal_masuk) = CURDATE()");
    $stmt->execute();
    $row = $stmt->fetch();
    $urut = str_pad(($row['total'] + 1), 4, '0', STR_PAD_LEFT);
    return "{$prefix}/{$tanggal}/{$urut}";
}

// Generate kode pelanggan
function generateKodePelanggan(): string {
    $db = getDB();
    $stmt = $db->query("SELECT COUNT(*) as total FROM pelanggan");
    $row = $stmt->fetch();
    return 'PLG' . str_pad(($row['total'] + 1), 4, '0', STR_PAD_LEFT);
}

// Ambil pengaturan
function getPengaturan(string $kunci, string $default = ''): string {
    static $cache = [];
    if (!isset($cache[$kunci])) {
        $db = getDB();
        $stmt = $db->prepare("SELECT nilai FROM pengaturan WHERE kunci = ?");
        $stmt->execute([$kunci]);
        $row = $stmt->fetch();
        $cache[$kunci] = $row ? $row['nilai'] : $default;
    }
    return $cache[$kunci] ?? $default;
}

// Generate QR Code sederhana (URL based)
function generateQRCode(string $data, string $filename): string {
    $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=" . urlencode($data);
    $savePath = QR_DIR . $filename;
    
    // Try to download QR image
    $context = stream_context_create(['http' => ['timeout' => 5]]);
    $img = @file_get_contents($qrUrl, false, $context);
    if ($img !== false && !is_dir(QR_DIR) === false) {
        file_put_contents($savePath, $img);
        return QR_URL . $filename;
    }
    
    // Fallback: return URL-based QR
    return $qrUrl;
}

// Log aktivitas
function logAktivitas(string $aksi, string $detail = ''): void {
    if (!cekLogin()) return;
    $db = getDB();
    $stmt = $db->prepare("INSERT INTO log_aktivitas (user_id, aksi, detail, ip_address) VALUES (?,?,?,?)");
    $stmt->execute([
        $_SESSION['user_id'],
        $aksi,
        $detail,
        $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
}