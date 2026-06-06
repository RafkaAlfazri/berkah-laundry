<?php
// =====================================================
// BERKAH LAUNDRY - Konfigurasi Database (FIXED SAFE)
// =====================================================

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

/* =========================
   SAFE ENV LOADER
========================= */
$envPath = dirname(__DIR__) . '/.env';

if (file_exists($envPath)) {
    try {
        $dotenv = Dotenv::createImmutable(dirname(__DIR__));
        $dotenv->safeLoad();
    } catch (Exception $e) {
        // kalau dotenv gagal, lanjut manual fallback
        error_log("Dotenv error: " . $e->getMessage());
    }
}

/* =========================
   SAFE ENV ACCESS (FIX IMPORTANT)
   $_ENV DI DOCKER SERING KOSONG
========================= */
function env($key, $default = null) {
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') return $_ENV[$key];
    if (getenv($key) !== false) return getenv($key);
    return $default;
}

/* =========================
   DEFINE CONFIG
========================= */
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_NAME', env('DB_NAME', ''));
define('DB_PORT', env('DB_PORT', '3306'));

define('APP_NAME', env('APP_NAME', 'Berkah Laundry'));
define('APP_VERSION', env('APP_VERSION', '1.0.0'));
define('APP_URL', rtrim(env('APP_URL', 'http://localhost'), '/'));

define('QR_DIR', dirname(__DIR__) . '/qr/');
define('QR_URL', APP_URL . '/qr/');

/* =========================
   CORS (SAFE FOR LOCAL + DEPLOY)
========================= */
$allowedOrigin = APP_URL ?: '*';

header("Access-Control-Allow-Origin: $allowedOrigin");
header("Access-Control-Allow-Credentials: true");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    exit(0);
}

/* =========================
   TIMEZONE
========================= */
date_default_timezone_set('Asia/Jakarta');

/* =========================
   SESSION SAFE
========================= */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================
   QR DIR AUTO CREATE
========================= */
if (!is_dir(QR_DIR)) {
    mkdir(QR_DIR, 0755, true);
}

/* =========================
   DATABASE CONNECTION (UNCHANGED LOGIC)
========================= */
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
            die(json_encode([
                'success' => false,
                'message' => 'Koneksi database gagal: ' . $e->getMessage()
            ]));
        }
    }

    return $pdo;
}

/* =========================
   FUNCTIONS (UNCHANGED)
========================= */

function cekLogin(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function getUserLogin(): array {
    return $_SESSION['user'] ?? [];
}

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

function sanitize(string $str): string {
    return htmlspecialchars(strip_tags(trim($str)), ENT_QUOTES, 'UTF-8');
}

function rupiah(float $angka): string {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function generateNomor(string $prefix = 'BL'): string {
    $db = getDB();
    $tanggal = date('ymd');

    $stmt = $db->prepare("SELECT COUNT(*) as total FROM nota WHERE DATE(tanggal_masuk) = CURDATE()");
    $stmt->execute();

    $row = $stmt->fetch();
    $urut = str_pad(($row['total'] + 1), 4, '0', STR_PAD_LEFT);

    return "{$prefix}/{$tanggal}/{$urut}";
}

function generateKodePelanggan(): string {
    $db = getDB();

    $stmt = $db->query("SELECT COUNT(*) as total FROM pelanggan");
    $row = $stmt->fetch();

    return 'PLG' . str_pad(($row['total'] + 1), 4, '0', STR_PAD_LEFT);
}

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

function generateQRCode(string $data, string $filename): string {
    $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=" . urlencode($data);
    $savePath = QR_DIR . $filename;

    $context = stream_context_create(['http' => ['timeout' => 5]]);
    $img = @file_get_contents($qrUrl, false, $context);

    if ($img !== false) {
        file_put_contents($savePath, $img);
        return QR_URL . $filename;
    }

    return $qrUrl;
}

function logAktivitas(string $aksi, string $detail = ''): void {
    if (!cekLogin()) return;

    $db = getDB();

    $stmt = $db->prepare("
        INSERT INTO log_aktivitas (user_id, aksi, detail, ip_address)
        VALUES (?,?,?,?)
    ");

    $stmt->execute([
        $_SESSION['user_id'],
        $aksi,
        $detail,
        $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
}