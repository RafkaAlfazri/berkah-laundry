<?php
require_once '../includes/config.php';
header('Content-Type: application/json');

if (!cekLogin()) {
    jsonResponse(false, 'Unauthorized', null, 401);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$db = getDB();

switch ($action) {

    // ===================== LIST NOTA =====================
    case 'list':
        $status   = $_GET['status'] ?? '';
        $tanggal  = $_GET['tanggal'] ?? '';
        $cari     = $_GET['cari'] ?? '';
        $limit    = (int)($_GET['limit'] ?? 50);
        $offset   = (int)($_GET['offset'] ?? 0);
        
        $limit = min(100, max(1, $limit));
        $offset = max(0, $offset);

        $where = [];
        $params = [];
        
        if ($status && $status !== 'semua') {
            $where[] = 'n.status = ?';
            $params[] = $status;
        }
        if (!empty($tanggal)) {
            $where[] = 'DATE(n.tanggal_masuk) = ?';
            $params[] = $tanggal;
        }
        if ($cari) {
            $where[] = '(n.nomor_nota LIKE ? OR n.nama_pelanggan LIKE ? OR n.telepon_pelanggan LIKE ?)';
            $params[] = "%$cari%";
            $params[] = "%$cari%";
            $params[] = "%$cari%";
        }
        
        $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        
        $sql = "SELECT n.*, u.nama as kasir_nama 
                FROM nota n 
                LEFT JOIN users u ON n.kasir_id = u.id
                $whereStr
                ORDER BY n.tanggal_masuk DESC
                LIMIT $limit OFFSET $offset";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();
        
        $sqlCount = "SELECT COUNT(*) as total FROM nota n $whereStr";
        $stmtC = $db->prepare($sqlCount);
        $stmtC->execute($params);
        $total = $stmtC->fetch()['total'];
        
        jsonResponse(true, '', ['nota' => $data, 'total' => $total]);
        break;

    // ===================== DETAIL NOTA =====================
    case 'detail':
        $id = (int)($_GET['id'] ?? 0);
        $nomor = $_GET['nomor'] ?? '';
        
        if ($id) {
            $stmt = $db->prepare("SELECT n.*, u.nama as kasir_nama FROM nota n LEFT JOIN users u ON n.kasir_id = u.id WHERE n.id = ?");
            $stmt->execute([$id]);
        } else {
            $stmt = $db->prepare("SELECT n.*, u.nama as kasir_nama FROM nota n LEFT JOIN users u ON n.kasir_id = u.id WHERE n.nomor_nota = ?");
            $stmt->execute([$nomor]);
        }
        
        $nota = $stmt->fetch();
        if (!$nota) jsonResponse(false, 'Nota tidak ditemukan');
        
        $stmtD = $db->prepare("SELECT * FROM nota_detail WHERE nota_id = ?");
        $stmtD->execute([$nota['id']]);
        $nota['detail'] = $stmtD->fetchAll();
        
        jsonResponse(true, '', $nota);
        break;

    // ===================== BUAT NOTA =====================
    case 'buat':
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        
        $nama_pelanggan   = sanitize($input['nama_pelanggan'] ?? '');
        $telepon          = sanitize($input['telepon'] ?? '');
        $pelanggan_id     = (int)($input['pelanggan_id'] ?? 0) ?: null;
        $items            = $input['items'] ?? [];
        $diskon           = (float)($input['diskon'] ?? 0);
        $catatan          = sanitize($input['catatan'] ?? '');
        $metode_bayar     = sanitize($input['metode_bayar'] ?? 'tunai');
        $bayar            = (float)($input['bayar'] ?? 0);
        $status_bayar     = sanitize($input['status_bayar'] ?? 'lunas');
        $dp_bayar         = (float)($input['dp_bayar'] ?? 0);
        $klaim_gratis     = $input['klaim_gratis'] ?? false;
        
        if (empty($nama_pelanggan)) jsonResponse(false, 'Nama pelanggan wajib diisi');
        if (empty($items)) jsonResponse(false, 'Minimal 1 item layanan');
        
        if (!$pelanggan_id && $telepon) {
            $stmtCek = $db->prepare("SELECT id FROM pelanggan WHERE telepon = ?");
            $stmtCek->execute([$telepon]);
            $plg = $stmtCek->fetch();
            
            if ($plg) {
                $pelanggan_id = $plg['id'];
            } else {
                $kode = generateKodePelanggan();
                $stmtInsert = $db->prepare("INSERT INTO pelanggan (kode_pelanggan, nama, telepon) VALUES (?,?,?)");
                $stmtInsert->execute([$kode, $nama_pelanggan, $telepon]);
                $pelanggan_id = $db->lastInsertId();
            }
        }
        
        $subtotal = 0;
        foreach ($items as &$item) {
            $item['subtotal'] = (float)$item['qty'] * (float)$item['harga'];
            $subtotal += $item['subtotal'];
        }
        
        $totalSetelahDiskon = $subtotal - $diskon;
        $pajak_persen = (float)getPengaturan('pajak_persen', '0');
        $totalSetelahDiskon = max(0, $totalSetelahDiskon);
        $pajak = $totalSetelahDiskon * ($pajak_persen / 100);
        $total = $totalSetelahDiskon + $pajak;
        $kembalian = max(0, $bayar - $total);
        
        $prefix = getPengaturan('prefix_nota', 'BL');
        $nomor_nota = generateNomor($prefix);

        // ==================== LOGIKA ESTIMASI OTOMATIS ====================
        $layanan_ids = array_filter(array_column($items, 'layanan_id'));
        if (!empty($layanan_ids)) {
            $placeholders = implode(',', array_fill(0, count($layanan_ids), '?'));
            $stmtEst = $db->prepare("SELECT MAX(estimasi_jam) as max_jam FROM layanan WHERE id IN ($placeholders)");
            $stmtEst->execute($layanan_ids);
            $maxJam = (int)$stmtEst->fetchColumn();
        } else {
            $maxJam = 24;
        }
        $estimasi = date('Y-m-d H:i:s', strtotime("+$maxJam hours"));
        
        try {
            $db->beginTransaction();
            
            $stmt = $db->prepare("
                INSERT INTO nota 
                (nomor_nota, pelanggan_id, nama_pelanggan, telepon_pelanggan, kasir_id,
                 status, tanggal_estimasi, subtotal, diskon, pajak, total, 
                 bayar, kembalian, metode_bayar, status_bayar, dp_bayar, catatan)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            $stmt->execute([
                $nomor_nota, $pelanggan_id, $nama_pelanggan, $telepon,
                $_SESSION['user_id'], 'diterima', $estimasi,
                $subtotal, $diskon, $pajak, $total,
                $bayar, $kembalian, $metode_bayar, $status_bayar, $dp_bayar, $catatan
            ]);
            
            $nota_id = $db->lastInsertId();
            
            $stmtD = $db->prepare("
                INSERT INTO nota_detail (nota_id, layanan_id, nama_layanan, satuan, qty, harga, subtotal, catatan)
                VALUES (?,?,?,?,?,?,?,?)
            ");
            
            $adaKiloan = false;
            foreach ($items as $item) {
                if (strtolower(trim($item['satuan'] ?? 'kg')) === 'kg') {
                    $adaKiloan = true;
                }
                
                $stmtD->execute([
                    $nota_id,
                    $item['layanan_id'] ?? null,
                    sanitize($item['nama_layanan']),
                    sanitize($item['satuan'] ?? 'kg'),
                    (float)$item['qty'],
                    (float)$item['harga'],
                    (float)$item['subtotal'],
                    sanitize($item['catatan'] ?? ''),
                ]);
            }
            
            if ($status_bayar === 'lunas' && $bayar > 0) {
                $stmtK = $db->prepare("INSERT INTO kas_toko (jenis, kategori, nota_id, jumlah, keterangan, kasir_id) VALUES ('masuk','transaksi',?,?,?,?)");
                $stmtK->execute([$nota_id, $bayar, "Transaksi $nomor_nota", $_SESSION['user_id']]);
            } elseif ($status_bayar === 'dp' && $dp_bayar > 0) {
                $stmtK = $db->prepare("INSERT INTO kas_toko (jenis, kategori, nota_id, jumlah, keterangan, kasir_id) VALUES ('masuk','transaksi',?,?,?,?)");
                $stmtK->execute([$nota_id, $dp_bayar, "DP Transaksi $nomor_nota", $_SESSION['user_id']]);
            }
            
            if ($pelanggan_id) {
                $db->prepare("UPDATE pelanggan SET total_transaksi = total_transaksi + 1 WHERE id = ?")->execute([$pelanggan_id]);
                
                if ($adaKiloan) {
                    $stmtStmp = $db->prepare("SELECT total_stempel FROM pelanggan WHERE id = ?");
                    $stmtStmp->execute([$pelanggan_id]);
                    $currentStempel = (int)($stmtStmp->fetchColumn() ?: 0);
                    
                    if ($klaim_gratis && $currentStempel >= 10) {
                        $newStempel = max(0, $currentStempel - 10);
                        $db->prepare("UPDATE pelanggan SET total_stempel = ? WHERE id = ?")->execute([$newStempel, $pelanggan_id]);
                    } else {
                        $newStempel = $currentStempel + 1;
                        $db->prepare("UPDATE pelanggan SET total_stempel = ? WHERE id = ?")->execute([$newStempel, $pelanggan_id]);
                    }
                }
            }
            
            $qrData = APP_URL . '/index.php?tracking=' . $nomor_nota;
            $qrFile = 'qr_' . str_replace('/', '-', $nomor_nota) . '.png';
            $qrUrl = generateQRCode($qrData, $qrFile);
            $db->prepare("UPDATE nota SET qr_code = ? WHERE id = ?")->execute([$qrUrl, $nota_id]);
            
            $db->commit();
            logAktivitas('buat_nota', "Nota $nomor_nota");
            
            jsonResponse(true, 'Nota berhasil dibuat', [
                'nota_id'        => $nota_id,
                'nomor_nota'     => $nomor_nota,
                'nama_pelanggan' => $nama_pelanggan,
                'telepon'        => $telepon,
                'total'          => $total,
                'qr_code'        => $qrUrl,
            ]);
        } catch (Exception $e) {
            $db->rollBack();
            jsonResponse(false, 'Gagal membuat nota: ' . $e->getMessage());
        }
        break;

    // ===================== UPDATE STATUS =====================
    case 'update_status':
        $id     = (int)($_POST['id'] ?? 0);
        $status = sanitize($_POST['status'] ?? '');
        
        $validStatus = ['diterima','proses','selesai','diambil','batal'];
        if (!in_array($status, $validStatus)) jsonResponse(false, 'Status tidak valid');
        
        $extra = '';
        $params = [$status];
        
        if ($status === 'selesai') {
            $extra = ', tanggal_selesai = NOW()';
        } elseif ($status === 'diambil') {
            $extra = ', tanggal_diambil = NOW()';
            $metode_baru = sanitize($_POST['metode_baru'] ?? '');

            $nota = $db->prepare("SELECT status_bayar, total, bayar, metode_bayar FROM nota WHERE id = ?");
            $nota->execute([$id]);
            $n = $nota->fetch();
            
            if ($n) {
                $metode_final = !empty($metode_baru) ? $metode_baru : $n['metode_bayar'];
                if ($n['status_bayar'] !== 'lunas') {
                    $sisa = $n['total'] - $n['bayar'];
                    $db->prepare("UPDATE nota SET status_bayar='lunas', bayar=total, kembalian=0, metode_bayar=? WHERE id=?")->execute([$metode_final, $id]);
                    if ($sisa > 0) {
                        $db->prepare("INSERT INTO kas_toko (jenis, kategori, nota_id, jumlah, keterangan, kasir_id) VALUES ('masuk','transaksi',?,?,?,?)")
                          ->execute([$id, $sisa, "Pelunasan nota ID $id via " . strtoupper($metode_final), $_SESSION['user_id']]);
                    }
                } elseif (!empty($metode_baru)) {
                    $db->prepare("UPDATE nota SET metode_bayar=? WHERE id=?")->execute([$metode_baru, $id]);
                }
            }
        }
        
        $stmt = $db->prepare("UPDATE nota SET status = ? $extra WHERE id = ?");
        $params[] = $id;
        $stmt->execute($params);
        
        logAktivitas('update_status', "Nota ID $id -> $status");
        jsonResponse(true, 'Status diperbarui');
        break;

    case 'hapus':
        $id = (int)($_POST['id'] ?? 0);
        $db->prepare("DELETE FROM nota WHERE id = ?")->execute([$id]);
        jsonResponse(true, 'Nota dihapus');
        break;

    case 'statistik':
        $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
        $range   = $_GET['range'] ?? 'today';
        if (!in_array($range, ['today','week','month'])) $range = 'today';

        if ($range === 'week') {
            $whereTanggal = "DATE(tanggal_masuk) >= DATE_SUB(?, INTERVAL 6 DAY)";
            $paramsStat = [$tanggal];
        } elseif ($range === 'month') {
            $whereTanggal = "DATE_FORMAT(tanggal_masuk,'%Y-%m') = ?";
            $paramsStat = [date('Y-m', strtotime($tanggal))];
        } else {
            $whereTanggal = "DATE(tanggal_masuk) = ?";
            $paramsStat = [$tanggal];
        }

        $stmtH = $db->prepare("SELECT COUNT(*) as total_nota, COALESCE(SUM(total),0) as omzet FROM nota WHERE $whereTanggal AND status != 'batal'");
        $stmtH->execute($paramsStat);
        $hari = $stmtH->fetch();

        $stmtS = $db->prepare("SELECT status, COUNT(*) as total FROM nota WHERE $whereTanggal GROUP BY status");
        $stmtS->execute($paramsStat);
        $perStatus = $stmtS->fetchAll();

        $stmtK = $db->prepare("SELECT COALESCE(SUM(CASE WHEN jenis='masuk' THEN jumlah ELSE 0 END),0) as masuk, COALESCE(SUM(CASE WHEN jenis='keluar' THEN jumlah ELSE 0 END),0) as keluar FROM kas_toko WHERE DATE(tanggal) = ?");
        $stmtK->execute([$tanggal]);
        $kas = $stmtK->fetch();

        $totalPlg = $db->query("SELECT COUNT(*) as total FROM pelanggan")->fetch()['total'];

        jsonResponse(true, '', ['hari' => $hari, 'per_status' => $perStatus, 'kas' => $kas, 'total_pelanggan' => $totalPlg]);
        break;

    default:
        jsonResponse(false, 'Action tidak dikenali');
}