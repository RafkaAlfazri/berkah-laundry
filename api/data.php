<?php
require_once '../includes/config.php';
header('Content-Type: application/json');

if (!cekLogin()) jsonResponse(false, 'Unauthorized', null, 401);

$user = getUserLogin();
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$action = $input['action'] ?? $_GET['action'] ?? '';
$modul  = $_GET['modul'] ?? 'pelanggan';
$db     = getDB();

// ===== CEK AKSES ADMIN =====
$adminOnly = ['pengaturan'];
if (in_array($modul, $adminOnly) && $user['role'] !== 'admin') {
    jsonResponse(false, 'Akses ditolak. Hanya admin yang bisa mengakses modul ini');
}

// ==================== PELANGGAN ====================
if ($modul === 'pelanggan') {
    switch ($action) {
        case 'list':
            $cari = $_GET['cari'] ?? '';
            $sql = "SELECT *, 
                    (SELECT COUNT(*) FROM nota WHERE pelanggan_id = pelanggan.id) as total_transaksi,
                    total_stempel 
                    FROM pelanggan";
            $params = [];
            if ($cari) {
                $sql .= " WHERE nama LIKE ? OR telepon LIKE ? OR kode_pelanggan LIKE ?";
                $params = ["%$cari%", "%$cari%", "%$cari%"];
            }
            $sql .= " ORDER BY nama ASC LIMIT 100";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            jsonResponse(true, '', $stmt->fetchAll());
            break;

        case 'simpan':
            $id = (int)($input['id'] ?? 0);
            $nama = sanitize($input['nama'] ?? '');
            $telepon = sanitize($input['telepon'] ?? '');
            $alamat = sanitize($input['alamat'] ?? '');
            $email = sanitize($input['email'] ?? '');
            $catatan = sanitize($input['catatan'] ?? '');
            
            if (empty($nama)) jsonResponse(false, 'Nama wajib diisi');
            
            if ($id) {
                $stmt = $db->prepare("UPDATE pelanggan SET nama=?,telepon=?,alamat=?,email=?,catatan=? WHERE id=?");
                $stmt->execute([$nama,$telepon,$alamat,$email,$catatan,$id]);
                jsonResponse(true, 'Data pelanggan diperbarui');
            } else {
                $kode = generateKodePelanggan();
                $stmt = $db->prepare("INSERT INTO pelanggan (kode_pelanggan,nama,telepon,alamat,email,catatan,total_stempel) VALUES (?,?,?,?,?,?,0)");
                $stmt->execute([$kode,$nama,$telepon,$alamat,$email,$catatan]);
                jsonResponse(true, 'Pelanggan ditambahkan', ['id' => $db->lastInsertId(), 'kode' => $kode]);
            }
            break;

        case 'hapus':
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) jsonResponse(false, 'ID tidak valid');
            $db->prepare("DELETE FROM pelanggan WHERE id=?")->execute([$id]);
            jsonResponse(true, 'Pelanggan dihapus');
            break;

        case 'riwayat':
            $id = (int)($_GET['id'] ?? 0);
            $stmt = $db->prepare("SELECT * FROM nota WHERE pelanggan_id=? ORDER BY tanggal_masuk DESC LIMIT 20");
            $stmt->execute([$id]);
            jsonResponse(true, '', $stmt->fetchAll());
            break;
    }
}

// ==================== LAYANAN ====================
if ($modul === 'layanan') {
    switch ($action) {
        case 'list':
            $stmt = $db->query("SELECT * FROM layanan WHERE status='aktif' ORDER BY kategori, nama_layanan");
            jsonResponse(true, '', $stmt->fetchAll());
            break;

        case 'semua':
            $stmt = $db->query("SELECT * FROM layanan ORDER BY kategori, nama_layanan");
            jsonResponse(true, '', $stmt->fetchAll());
            break;

        case 'simpan':
            $id = (int)($input['id'] ?? 0);
            $nama = sanitize($input['nama_layanan'] ?? '');
            $kategori = sanitize($input['kategori'] ?? 'cuci_kering');
            $harga = (float)($input['harga'] ?? 0);
            $satuan = sanitize($input['satuan'] ?? 'kg');
            $estimasi = (int)($input['estimasi_jam'] ?? 24);
            $deskripsi = sanitize($input['deskripsi'] ?? '');
            $status = sanitize($input['status'] ?? 'aktif');
            
            if (empty($nama) || $harga <= 0) jsonResponse(false, 'Nama dan harga wajib diisi');
            
            if ($id) {
                $stmt = $db->prepare("UPDATE layanan SET nama_layanan=?,kategori=?,harga=?,satuan=?,estimasi_jam=?,deskripsi=?,status=? WHERE id=?");
                $stmt->execute([$nama,$kategori,$harga,$satuan,$estimasi,$deskripsi,$status,$id]);
                jsonResponse(true, 'Layanan diperbarui');
            } else {
                $stmt = $db->prepare("INSERT INTO layanan (nama_layanan,kategori,harga,satuan,estimasi_jam,deskripsi) VALUES (?,?,?,?,?,?)");
                $stmt->execute([$nama,$kategori,$harga,$satuan,$estimasi,$deskripsi]);
                jsonResponse(true, 'Layanan ditambahkan', ['id' => $db->lastInsertId()]);
            }
            break;

        case 'hapus':
            $id = (int)($_POST['id'] ?? 0);
            $db->prepare("UPDATE layanan SET status='nonaktif' WHERE id=?")->execute([$id]);
            jsonResponse(true, 'Layanan dinonaktifkan');
            break;
    }
}

// ==================== KAS TOKO ====================
if ($modul === 'kas') {
    switch ($action) {
        case 'list':
            $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
            $stmt = $db->prepare("SELECT k.*, u.nama as kasir_nama FROM kas_toko k LEFT JOIN users u ON k.kasir_id=u.id WHERE DATE(k.tanggal)=? ORDER BY k.tanggal DESC");
            $stmt->execute([$tanggal]);
            $data = $stmt->fetchAll();
            
            $stmtS = $db->prepare("SELECT COALESCE(SUM(CASE WHEN jenis='masuk' THEN jumlah ELSE 0 END),0) as masuk, COALESCE(SUM(CASE WHEN jenis='keluar' THEN jumlah ELSE 0 END),0) as keluar FROM kas_toko WHERE DATE(tanggal)=?");
            $stmtS->execute([$tanggal]);
            $summary = $stmtS->fetch();
            
            jsonResponse(true, '', ['list' => $data, 'summary' => $summary]);
            break;

        case 'setor':
            $jenis = sanitize($input['typeFix'] ?? 'masuk');
            $jumlah = (float)($input['jumlah'] ?? 0);
            $keterangan = sanitize($input['keterangan'] ?? '');
            $kategori = sanitize($input['kategori'] ?? 'lainnya');
            $kasirId = $_SESSION['user_id'] ?? null;
            
            if ($jumlah <= 0) jsonResponse(false, 'Jumlah tidak valid');
            
            $stmt = $db->prepare("INSERT INTO kas_toko (jenis,kategori,jumlah,keterangan,kasir_id) VALUES (?,?,?,?,?)");
            $stmt->execute([$jenis,$kategori,$jumlah,$keterangan,$kasirId]);
            jsonResponse(true, 'Kas berhasil dicatat');
            break;
    }
}

// ==================== PENGELUARAN ====================
if ($modul === 'pengeluaran') {
    switch ($action) {
        case 'list':
            $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
            $stmt = $db->prepare("SELECT p.*, u.nama as kasir_nama FROM pengeluaran p LEFT JOIN users u ON p.kasir_id=u.id WHERE p.tanggal=? ORDER BY p.created_at DESC");
            $stmt->execute([$tanggal]);
            $data = $stmt->fetchAll();
            
            $stmtT = $db->prepare("SELECT COALESCE(SUM(jumlah),0) as total FROM pengeluaran WHERE tanggal=?");
            $stmtT->execute([$tanggal]);
            $total = $stmtT->fetch()['total'];
            
            jsonResponse(true, '', ['list' => $data, 'total' => $total]);
            break;

        case 'simpan':
            $id = (int)($input['id'] ?? 0);
            $nama = sanitize($input['nama'] ?? '');
            $jumlah = (float)($input['jumlah'] ?? 0);
            $kategori = sanitize($input['kategori'] ?? 'lainnya');
            $keterangan = sanitize($input['keterangan'] ?? '');
            $tanggal = sanitize($input['tanggal'] ?? date('Y-m-d'));
            $kasirId = $_SESSION['user_id'] ?? null;
            
            if (empty($nama) || $jumlah <= 0) jsonResponse(false, 'Nama dan jumlah wajib diisi');
            
            if ($id) {
                $stmt = $db->prepare("UPDATE pengeluaran SET nama=?,jumlah=?,kategori=?,keterangan=?,tanggal=? WHERE id=?");
                $stmt->execute([$nama,$jumlah,$kategori,$keterangan,$tanggal,$id]);
            } else {
                $stmt = $db->prepare("INSERT INTO pengeluaran (nama,jumlah,kategori,keterangan,tanggal,kasir_id) VALUES (?,?,?,?,?,?)");
                $stmt->execute([$nama,$jumlah,$kategori,$keterangan,$tanggal,$kasirId]);
                
                $stmtK = $db->prepare("INSERT INTO kas_toko (jenis,kategori,jumlah,keterangan,kasir_id) VALUES ('keluar','operasional',?,?,?)");
                $stmtK->execute([$jumlah,"Pengeluaran: $nama",$kasirId]);
            }
            jsonResponse(true, $id ? 'Pengeluaran diperbarui' : 'Pengeluaran dicatat');
            break;

        case 'hapus':
            $id = (int)($_POST['id'] ?? 0);
            $db->prepare("DELETE FROM pengeluaran WHERE id=?")->execute([$id]);
            jsonResponse(true, 'Pengeluaran dihapus');
            break;
    }
}

// ==================== PENGATURAN ====================
if ($modul === 'pengaturan') {
    switch ($action) {
        case 'get':
            $stmt = $db->query("SELECT kunci, nilai FROM pengaturan");
            $rows = $stmt->fetchAll();
            $data = [];
            foreach ($rows as $r) $data[$r['kunci']] = $r['nilai'];
            jsonResponse(true, '', $data);
            break;

        case 'simpan':
            unset($input['action'], $input['modul']);
            $stmt = $db->prepare("INSERT INTO pengaturan (kunci, nilai) VALUES (?,?) ON DUPLICATE KEY UPDATE nilai=?");
            foreach ($input as $k => $v) {
                $stmt->execute([sanitize($k), sanitize($v), sanitize($v)]);
            }
            jsonResponse(true, 'Pengaturan disimpan');
            break;
    }
}

// ==================== STATISTIK LAPORAN ====================
if ($modul === 'laporan') {
    $dari  = $_GET['dari'] ?? date('Y-m-01');
    $sampai = $_GET['sampai'] ?? date('Y-m-d');

    switch ($action) {
        case 'layanan_populer':
            $stmt = $db->prepare("
                SELECT nd.nama_layanan, COUNT(*) as frekuensi, SUM(nd.qty) as total_qty, SUM(nd.subtotal) as total_omzet
                FROM nota_detail nd
                JOIN nota n ON nd.nota_id = n.id
                WHERE DATE(n.tanggal_masuk) BETWEEN ? AND ? AND n.status != 'batal'
                GROUP BY nd.nama_layanan
                ORDER BY frekuensi DESC
                LIMIT 10
            ");
            $stmt->execute([$dari,$sampai]);
            jsonResponse(true, '', $stmt->fetchAll());
            break;
    }
}

jsonResponse(false, 'Action atau modul tidak dikenali');
?>