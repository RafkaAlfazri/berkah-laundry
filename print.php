<?php
require_once 'includes/config.php';

$nomor = $_GET['nomor'] ?? '';
$id    = (int)($_GET['id'] ?? 0);

if (!$nomor && !$id) {
    die('Parameter tidak valid');
}

$db = getDB();
if ($nomor) {
    $stmt = $db->prepare("SELECT n.*, u.nama as kasir_nama, p.telepon as telepon_pelanggan 
                          FROM nota n 
                          LEFT JOIN users u ON n.kasir_id = u.id 
                          LEFT JOIN pelanggan p ON n.pelanggan_id = p.id 
                          WHERE n.nomor_nota = ?");
    $stmt->execute([$nomor]);
} else {
    $stmt = $db->prepare("SELECT n.*, u.nama as kasir_nama, p.telepon as telepon_pelanggan 
                          FROM nota n 
                          LEFT JOIN users u ON n.kasir_id = u.id 
                          LEFT JOIN pelanggan p ON n.pelanggan_id = p.id 
                          WHERE n.id = ?");
    $stmt->execute([$id]);
}

$nota = $stmt->fetch();
if (!$nota) die('Nota tidak ditemukan');

$stmtD = $db->prepare("SELECT * FROM nota_detail WHERE nota_id = ?");
$stmtD->execute([$nota['id']]);
$detail = $stmtD->fetchAll();

if (empty($nota['telepon_pelanggan']) && !empty($nota['telepon'])) {
    $nota['telepon_pelanggan'] = $nota['telepon'];
}

$namaToko   = getPengaturan('nama_toko', 'Berkah Laundry');
$alamatToko = getPengaturan('alamat_toko');
$teleponToko = getPengaturan('telepon_toko');
$footer     = getPengaturan('footer_nota', 'Terima kasih!');
$warna      = getPengaturan('warna_tema', '#0ea5a0');
$appUrl     = defined('APP_URL') ? APP_URL : '';

$statusLabel = ['diterima' => 'DITERIMA', 'proses' => 'PROSES', 'selesai' => 'SELESAI', 'diambil' => 'DIAMBIL', 'batal' => 'BATAL'];
$metodeBayar = ['tunai' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'cod' => 'COD'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Nota <?= htmlspecialchars($nota['nomor_nota']) ?></title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Courier New', Courier, monospace; font-size: 12px; color: #000; background: #eee; padding: 20px; }
  .nota-wrapper { width: 80mm; background: white; padding: 4mm; margin: 0 auto; box-shadow: 0 2px 8px rgba(0,0,0,0.2); }
  .header { text-align: center; border-bottom: 1px dashed #000; padding-bottom: 6px; margin-bottom: 6px; }
  .header h1 { font-size: 16px; font-weight: bold; }
  .info-row { display: flex; justify-content: space-between; margin: 2px 0; font-size: 11px; }
  .divider { border-top: 1px dashed #000; margin: 6px 0; }
  .item-row { margin: 3px 0; font-size: 11px; }
  .item-sub { display: flex; justify-content: space-between; font-size: 10px; }
  .total-row { display: flex; justify-content: space-between; margin: 2px 0; font-size: 11px; }
  .total-row.grand { font-size: 14px; font-weight: bold; border-top: 1px solid #000; margin-top: 3px; padding-top: 3px; }
  .qr-section { text-align: center; margin: 10px 0; }
  .qr-section img { width: 40mm; }
  .syarat-ketentuan { margin-top: 10px; border-top: 1px dashed #000; padding-top: 5px; font-size: 8px; font-family: sans-serif; text-align: left; }
  @media print { .print-btn { display: none; } .nota-wrapper { box-shadow: none; } }
</style>
</head>
<body>
<button class="print-btn" onclick="window.print()" style="position:fixed; bottom:20px; right:20px; padding:12px; background:<?= $warna ?>; color:white; border:none; border-radius:8px; cursor:pointer;">🖨️ Cetak</button>

<div class="nota-wrapper">
  <div class="header">
    <h1><?= htmlspecialchars($namaToko) ?></h1>
    <?php if ($alamatToko): ?><p><?= htmlspecialchars($alamatToko) ?></p><?php endif; ?>
    <?php if ($teleponToko): ?><p>Telp: <?= htmlspecialchars($teleponToko) ?></p><?php endif; ?>
  </div>
  
  <div class="info-row"><span>Nomor</span><span style="font-weight:bold"><?= htmlspecialchars($nota['nomor_nota']) ?></span></div>
  <div class="info-row"><span>Tanggal</span><span><?= date('d/m/Y H:i', strtotime($nota['tanggal_masuk'])) ?></span></div>
  <div class="info-row"><span>Estimasi</span><span><?= $nota['tanggal_estimasi'] ? date('d/m/Y H:i', strtotime($nota['tanggal_estimasi'])) : '-' ?></span></div>
  
  <div class="divider"></div>
  <div class="info-row"><span>Pelanggan</span><span style="font-weight:bold"><?= htmlspecialchars($nota['nama_pelanggan']) ?></span></div>
  <div class="divider"></div>
  
  <?php foreach ($detail as $item): ?>
    <div class="item-row">
      <div style="font-weight:bold"><?= htmlspecialchars($item['nama_layanan']) ?></div>
      <div class="item-sub">
        <span><?= number_format($item['qty'], 1) ?> <?= htmlspecialchars($item['satuan']) ?> × <?= number_format($item['harga'],0,',','.') ?></span>
        <span><?= number_format($item['subtotal'],0,',','.') ?></span>
      </div>
    </div>
  <?php endforeach; ?>
  
  <div class="total-section" style="border-top:1px dashed #000; margin-top:5px; padding-top:5px;">
    <div class="total-row"><span>Subtotal</span><span><?= number_format($nota['subtotal'],0,',','.') ?></span></div>
    <?php if ($nota['diskon'] > 0): ?>
      <div class="total-row"><span>Diskon</span><span>- Rp <?= number_format($nota['diskon'],0,',','.') ?></span></div>
    <?php endif; ?>
    <div class="total-row grand"><span>TOTAL</span><span><?= number_format($nota['total'],0,',','.') ?></span></div>
    <div class="total-row"><span>Bayar (<?= $metodeBayar[$nota['metode_bayar']] ?? $nota['metode_bayar'] ?>)</span><span><?= number_format($nota['bayar'],0,',','.') ?></span></div>
  </div>

  <div class="qr-section">
    <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?= urlencode($appUrl . '/index.php?tracking=' . $nota['nomor_nota']) ?>" alt="QR">
  </div>

  <div class="syarat-ketentuan">
      <div style="text-align: center; font-weight: bold; margin-bottom: 3px;">SYARAT & KETENTUAN</div>
      <ol style="padding-left: 12px; margin: 0;">
          <li style="margin-bottom: 2px;">Kami tidak bertanggung jawab jika pakaian Anda: Tidak diambil >5 hari, Tidak dihitung diawal, Tidak disertai nota, Faktor bahan rapuh, Tidak bersih karena noda berat, Luntur karena info kurang.</li>
          <li style="margin-bottom: 2px;">Klaim maksimal 24 jam setelah diambil disertai bukti video.</li>
          <li style="margin-bottom: 2px;">Hilang/rusak diganti maksimal Rp 25.000/kg (kiloan) atau Rp 250.000/pcs (satuan).</li>
          <li style="margin-bottom: 2px;">Wajib LUNAS di awal dan tidak melayani hutang/DP.</li>
          <li style="margin-bottom: 2px;">Transaksi tanpa nota kertas/digital, dapat hadiah Rp 100.000.</li>
          <li style="margin-bottom: 2px;">Setiap konsumen dianggap setuju dengan ketentuan di atas.</li>
      </ol>
  </div>
  
  <div style="text-align:center; font-size:10px; margin-top:10px; border-top:1px dashed #000; padding-top:5px;">
    <?= htmlspecialchars($footer) ?>
  </div>
</div>
</body>
</html>s