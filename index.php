<?php
require_once './includes/config.php';

// Tracking publik (tanpa login)
$tracking = $_GET['tracking'] ?? '';
if ($tracking && !cekLogin()) {
    $db = getDB();
    $stmt = $db->prepare("SELECT n.*, u.nama as kasir_nama FROM nota n LEFT JOIN users u ON n.kasir_id=u.id WHERE n.nomor_nota=?");
    $stmt->execute([$tracking]);
    $trackNota = $stmt->fetch();
    if ($trackNota) {
        $stmtD = $db->prepare("SELECT * FROM nota_detail WHERE nota_id=?");
        $stmtD->execute([$trackNota['id']]);
        $trackDetail = $stmtD->fetchAll();
    }
}

$namaToko = getPengaturan('nama_toko', 'Berkah Laundry');
$warna    = getPengaturan('warna_tema', '#007bff');
$user     = cekLogin() ? getUserLogin() : null;

// Ambil data user untuk form pengaturan
$userNama = $user['nama'] ?? '';
$userUsername = $user['username'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= htmlspecialchars($namaToko) ?></title>
    <link rel="icon" href="assets/logo.png">
    <meta name="theme-color" content="<?= $warna ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars($namaToko) ?>">
    <link rel="manifest" href="manifest.json">
    
    <style>
        :root {
            --primary: <?= $warna ?>;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            overflow: hidden;
            height: 100vh;
        }
        
        #app {
            display: flex;
            flex-direction: column;
            height: 100vh;
            overflow: hidden;
        }
        
        #main {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            position: relative;
        }
        
        #content {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
            padding-bottom: 70px;
        }
        
        #bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: white;
            border-top: 2px solid var(--border);
            display: flex;
            justify-content: space-around;
            padding: 8px 12px;
            z-index: 100;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.05);
        }
        
        #header {
            position: sticky;
            top: 0;
            z-index: 99;
            background: white;
            border-bottom: 1px solid var(--border);
        }
        
        #stats-bar {
            position: sticky;
            top: 70px;
            z-index: 98;
            background: var(--bg);
        }
        
        .page {
            min-height: calc(100vh - 200px);
        }
        
        /* Scrollbar styling */
        #content::-webkit-scrollbar {
            width: 6px;
        }
        
        #content::-webkit-scrollbar-track {
            background: var(--bg);
        }
        
        #content::-webkit-scrollbar-thumb {
            background: var(--primary);
            border-radius: 3px;
        }
    </style>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
</head>
<body>

<?php if (isset($trackNota) && $trackNota): ?>
<div style="min-height:100vh;background:var(--bg);overflow-y:auto">
  <div class="tracking-header">
    <h1>📦 <?= htmlspecialchars($namaToko) ?></h1>
    <p>Status Pelacakan Pesanan</p>
  </div>
  <div style="padding:20px;max-width:480px;margin:0 auto;padding-bottom:80px">
    <div class="card">
      <div class="card-header">
        <span style="font-size:20px">🧾</span>
        <h3><?= htmlspecialchars($trackNota['nomor_nota']) ?></h3>
        <span class="nota-badge badge-<?= $trackNota['status'] ?>"><?= strtoupper($trackNota['status']) ?></span>
      </div>
      <div class="card-body">
        <div style="margin-bottom:12px">
          <div class="summary-row"><span>Pelanggan</span><span style="font-weight:600"><?= htmlspecialchars($trackNota['nama_pelanggan']) ?></span></div>
          <div class="summary-row"><span>Masuk</span><span><?= date('d M Y H:i', strtotime($trackNota['tanggal_masuk'])) ?></span></div>
          <?php if ($trackNota['tanggal_estimasi']): ?>
          <div class="summary-row"><span>Estimasi</span><span><?= date('d M Y H:i', strtotime($trackNota['tanggal_estimasi'])) ?></span></div>
          <?php endif; ?>
          <?php if ($trackNota['tanggal_selesai']): ?>
          <div class="summary-row"><span>Selesai</span><span style="color:var(--success);font-weight:600"><?= date('d M Y H:i', strtotime($trackNota['tanggal_selesai'])) ?></span></div>
          <?php endif; ?>
        </div>

        <?php
        $steps = ['diterima','proses','selesai','diambil'];
        $statusOrder = array_search($trackNota['status'], $steps);
        $stepLabels = ['📥 Diterima','⚙️ Proses','✅ Selesai','🏠 Diambil'];
        ?>
        <div class="status-track">
          <?php foreach ($steps as $i => $step): ?>
          <div class="track-step <?= $i < $statusOrder ? 'done' : ($i == $statusOrder ? 'current' : '') ?>">
            <div class="track-dot"><?= $i < $statusOrder ? '✓' : ($i == $statusOrder ? '●' : ($i+1)) ?></div>
            <div class="track-lbl"><?= explode(' ',$stepLabels[$i])[1] ?></div>
          </div>
          <?php endforeach; ?>
        </div>

        <div style="margin-top:16px;border-top:1px solid var(--border);padding-top:12px">
          <div style="font-weight:600;font-size:13px;margin-bottom:8px">Detail Layanan:</div>
          <?php foreach ($trackDetail as $d): ?>
          <div class="summary-row">
            <span><?= htmlspecialchars($d['nama_layanan']) ?> (<?= number_format($d['qty'],1) ?> <?= $d['satuan'] ?>)</span>
            <span>Rp <?= number_format($d['subtotal'],0,',','.') ?></span>
          </div>
          <?php endforeach; ?>
          <div class="summary-row total"><span>TOTAL</span><span>Rp <?= number_format($trackNota['total'],0,',','.') ?></span></div>
        </div>
      </div>
    </div>

    <div style="text-align:center;margin-top:16px">
      <a href="<?= APP_URL ?>" style="color:var(--primary);font-size:13px;font-weight:600;text-decoration:none">🏠 Kembali ke Beranda</a>
    </div>
  </div>
</div>
<?php else: ?>
<div id="login-screen" <?= $user ? 'style="display:none"' : '' ?>>
  <div class="login-card">
    <div class="login-logo">
      <div class="icon">
        <img src="assets/logo.png" alt="Logo" style="width:40px;height:40px;">
      </div>
      <h1><?= htmlspecialchars($namaToko) ?></h1>
      <p>Sistem Kasir Laundry</p>
    </div>
    <div class="fgroup">
      <label class="flabel">Username</label>
      <input type="text" class="finput" id="l-username" placeholder="Masukkan username" autocomplete="username">
    </div>
    <div class="fgroup">
      <label class="flabel">Password</label>
      <input type="password" class="finput" id="l-password" placeholder="Masukkan password" autocomplete="current-password">
    </div>
    <button class="btn-login" id="btn-login">🔐 Masuk</button>
  </div>
</div>

<div id="app" <?= !$user ? 'style="display:none"' : '' ?>>
  <div id="sidebar" style="display:none">
    <div class="sidebar-brand">
      <h2><?= htmlspecialchars($namaToko) ?></h2>
      <p id="sb-user-name">Loading...</p>
    </div>
    <button class="sidebar-nav-item active" data-page="dashboard" onclick="switchPage('dashboard')">
      <span class="sns-icon">🏠</span> Dashboard
    </button>
    <button class="sidebar-nav-item" data-page="nota" onclick="switchPage('nota')">
      <span class="sns-icon">🧾</span> Nota
    </button>
    <button class="sidebar-nav-item" data-page="pelanggan" onclick="switchPage('pelanggan')">
      <span class="sns-icon">👥</span> Pelanggan
    </button>
    <button class="sidebar-nav-item" data-page="kas" onclick="switchPage('kas')">
      <span class="sns-icon">💰</span> Kas Toko
    </button>
    <button class="sidebar-nav-item" data-page="pengeluaran" onclick="switchPage('pengeluaran')">
      <span class="sns-icon">📤</span> Pengeluaran
    </button>
    <button class="sidebar-nav-item" data-page="layanan" onclick="switchPage('layanan')">
      <span class="sns-icon">🛁</span> Layanan
    </button>
    <button class="sidebar-nav-item" data-page="statistik" onclick="switchPage('statistik')">
      <span class="sns-icon">📊</span> Statistik
    </button>
    <div style="flex:1"></div>
    <button class="sidebar-nav-item" onclick="doLogout()">
      <span class="sns-icon">🚪</span> Logout
    </button>
  </div>

  <div id="main">
    <div id="header">
      <div class="header-logo">
        <img src="assets/logo.png" style="width:28px;height:28px;">
      </div>
      <div class="header-title">
        <h2 id="header-title"><?= htmlspecialchars($namaToko) ?></h2>
        <span id="header-sub">Dashboard</span>
      </div>
      <div class="header-actions">
        <button class="header-btn" onclick="openFormNotaBaru()" title="Nota Baru">➕</button>
        <button class="header-btn" onclick="openModalScanKamera()" ontouchstart="openModalScanKamera()" title="Scan QR">📷</button>
        <button class="header-btn" onclick="openModal('modal-pengaturan')" title="Pengaturan">⚙️</button>
        <button class="header-btn" onclick="doLogout()" title="Logout">🚪</button>
      </div>
    </div>

    <div id="stats-bar">
      <div class="stat-card"><div class="stat-val" id="st-nota">-</div><div class="stat-lbl">Nota Hari Ini</div></div>
      <div class="stat-card"><div class="stat-val" id="st-kas">-</div><div class="stat-lbl">Kas Toko</div></div>
      <div class="stat-card"><div class="stat-val" id="st-plg">-</div><div class="stat-lbl">Pelanggan</div></div>
      <div class="stat-card"><div class="stat-val" id="st-proses">-</div><div class="stat-lbl">Sedang Proses</div></div>
    </div>

    <div id="content">
      <div id="page-dashboard" class="page active">
        <div class="quick-actions">
          <button class="qa-btn primary" onclick="openFormNotaBaru()">
            <div class="qa-icon">🧾</div><span>Nota Baru</span>
          </button>
          <button class="qa-btn orange" onclick="switchPage('nota')">
            <div class="qa-icon">📋</div><span>Produksi</span>
          </button>
          <button class="qa-btn green" onclick="switchPage('nota');setFilter('selesai')">
            <div class="qa-icon">✅</div><span>Ambil</span>
          </button>
          <button class="qa-btn" style="background: var(--bg);" onclick="switchPage('pengeluaran')">
            <div class="qa-icon" style="background: linear-gradient(135deg, #ef4444, #b91c1c); color: white;">📤</div><span>Pengeluaran</span>
          </button>
          <button class="qa-btn" style="background: var(--bg);" onclick="switchPage('layanan')">
            <div class="qa-icon" style="background: linear-gradient(135deg, #0ea5a0, #0a8a86); color: white;">🛁</div><span>Layanan</span>
          </button>
          <button class="qa-btn" style="background: var(--bg);" onclick="switchPage('kas')">
            <div class="qa-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706); color: white;">💰</div><span>Kas Toko</span>
          </button>
        </div>

        <div style="padding:0 16px 16px">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
            <h3 style="font-size:15px;font-weight:700">📋 Nota Hari Ini</h3>
            <button class="btn btn-sm btn-outline" onclick="switchPage('nota')">Lihat Semua</button>
          </div>
          <div id="dashboard-nota">
            <div class="loading"><div class="spinner"></div></div>
          </div>
        </div>
      </div>

      <div id="page-nota" class="page">
        <input type="date" id="nota-tanggal" class="finput" style="margin-bottom:10px" onchange="changeTanggal(this.value)">
        <div class="search-wrap">
          <span class="search-icon">🔍</span>
          <input type="text" class="search-input" id="nota-search" placeholder="Cari nomor nota / pelanggan..." oninput="debounce(loadNota, 400)()">
        </div>
        <div class="filter-tabs" id="nota-filter-tabs">
          <div class="filter-tab active" data-filter="semua" onclick="setFilter('semua')">Semua</div>
          <div class="filter-tab" data-filter="diterima" onclick="setFilter('diterima')">Diterima</div>
          <div class="filter-tab" data-filter="proses" onclick="setFilter('proses')">Proses</div>
          <div class="filter-tab" data-filter="selesai" onclick="setFilter('selesai')">Selesai</div>
          <div class="filter-tab" data-filter="diambil" onclick="setFilter('diambil')">Diambil</div>
          <div class="filter-tab" data-filter="batal" onclick="setFilter('batal')">Batal</div>
        </div>
        <div id="nota-list"><div class="loading"><div class="spinner"></div></div></div>
      </div>

      <div id="page-pelanggan" class="page">
        <div class="search-wrap">
          <span class="search-icon">🔍</span>
          <input type="text" class="search-input" id="plg-search" placeholder="Cari pelanggan..." oninput="debounce(loadPelanggan, 400)()">
        </div>
        <button class="btn btn-primary btn-full" style="margin-bottom:12px" onclick="openFormPelanggan()">➕ Tambah Pelanggan</button>
        <div id="plg-list"><div class="loading"><div class="spinner"></div></div></div>
      </div>

      <div id="page-kas" class="page">
        <div class="kas-summary">
          <div class="kas-card masuk">
            <div class="kc-val" id="kas-masuk">Rp 0</div>
            <div class="kc-lbl">💚 Pemasukan</div>
          </div>
          <div class="kas-card keluar">
            <div class="kc-val" id="kas-keluar">Rp 0</div>
            <div class="kc-lbl">❤️ Pengeluaran</div>
          </div>
        </div>
        <div style="display:flex;gap:8px;margin-bottom:12px">
          <button class="btn btn-success" style="flex:1" onclick="openKasForm('masuk')">💵 Setor Kas Masuk</button>
          <button class="btn btn-danger" style="flex:1" onclick="openKasForm('keluar')">💸 Catat Keluar</button>
        </div>
        <div id="kas-list"><div class="loading"><div class="spinner"></div></div></div>
      </div>

      <div id="page-pengeluaran" class="page">
        <button class="btn btn-primary btn-full" style="margin-bottom:12px" onclick="openFormPengeluaran()">➕ Catat Pengeluaran</button>
        <div id="pgl-total" style="text-align:center;font-size:13px;color:var(--text-secondary);margin-bottom:12px"></div>
        <div id="pgl-list"><div class="loading"><div class="spinner"></div></div></div>
      </div>

      <div id="page-layanan" class="page">
        <button class="btn btn-primary btn-full" style="margin-bottom:12px" onclick="openFormLayanan()">➕ Tambah Layanan</button>
        <div id="layanan-admin-list"><div class="loading"><div class="spinner"></div></div></div>
      </div>

      <div id="page-statistik" class="page">
        <div class="date-strip">
          <div class="date-chip active" onclick="setStatDate('today')">Hari Ini</div>
          <div class="date-chip" onclick="setStatDate('week')">7 Hari</div>
          <div class="date-chip" onclick="setStatDate('month')">Bulan Ini</div>
        </div>
        <div class="stat-grid">
          <div class="stat-box"><div class="sb-val" id="ss-nota">-</div><div class="sb-lbl">Total Nota</div></div>
          <div class="stat-box"><div class="sb-val" id="ss-omzet">-</div><div class="sb-lbl">Omzet</div></div>
          <div class="stat-box"><div class="sb-val" id="ss-plg">-</div><div class="sb-lbl">Total Pelanggan</div></div>
          <div class="stat-box"><div class="sb-val" id="ss-kas">-</div><div class="sb-lbl">Kas Masuk</div></div>
        </div>
        <div class="card">
          <div class="card-header"><h3>📊 Status Nota</h3></div>
          <div class="card-body" id="stat-status-list"></div>
        </div>
        <div class="card">
          <div class="card-header"><h3>🏆 Layanan Populer</h3></div>
          <div class="card-body" id="stat-layanan-list"></div>
        </div>
      </div>
    </div>

    <div id="bottom-nav">
      <button class="nav-item active" data-page="dashboard" onclick="switchPage('dashboard')">
        <span class="nav-icon">🏠</span><span class="nav-lbl">Dashboard</span>
      </button>
      <button class="nav-item" data-page="nota" onclick="switchPage('nota')">
        <span class="nav-icon">🧾</span><span class="nav-lbl">Nota</span>
        <span class="nav-badge" id="badge-nota" style="display:none">0</span>
      </button>
      <button class="nav-item" data-page="pelanggan" onclick="switchPage('pelanggan')">
        <span class="nav-icon">👥</span><span class="nav-lbl">Pelanggan</span>
      </button>
      <button class="nav-item" data-page="kas" onclick="switchPage('kas')">
        <span class="nav-icon">💰</span><span class="nav-lbl">Kas</span>
      </button>
      <button class="nav-item" data-page="statistik" onclick="switchPage('statistik')">
        <span class="nav-icon">📊</span><span class="nav-lbl">Statistik</span>
      </button>
    </div>
  </div>
</div>

<div id="modal-nota-baru" class="modal-overlay">
  <div class="modal">
    <div class="modal-header">
      <span style="font-size:22px">🧾</span>
      <h3>Nota Baru</h3>
      <button class="modal-close" onclick="closeModal('modal-nota-baru')">✕</button>
    </div>
    <div class="modal-body">
      <div class="fgroup">
        <label class="flabel">Nama Pelanggan *</label>
        <div style="position:relative">
          <input type="text" class="finput" id="nb-nama" placeholder="Ketik nama atau cari pelanggan..." autocomplete="off" oninput="searchPelangganAutocomplete(this.value)">
          <div id="plg-suggestions" style="display:none;position:absolute;top:100%;left:0;right:0;background:white;border:2px solid var(--border);border-top:none;border-radius:0 0 8px 8px;z-index:200;max-height:180px;overflow-y:auto"></div>
        </div>
        <input type="hidden" id="nb-pelanggan-id">
      </div>
      <div class="frow">
        <div class="fgroup">
          <label class="flabel">Telepon</label>
          <input type="tel" class="finput" id="nb-telepon" placeholder="08xx...">
        </div>
        <div class="fgroup">
          <label class="flabel">Catatan</label>
          <input type="text" class="finput" id="nb-catatan" placeholder="Opsional">
        </div>
      </div>
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;margin-top:4px">
        <label class="flabel" style="margin:0">Layanan</label>
        <button class="btn btn-sm btn-primary" onclick="openLayananPicker()">+ Tambah</button>
      </div>
      <div id="cart-items">
        <div class="empty-state" style="padding:24px" id="cart-empty">
          <div class="es-icon">🛁</div>
          <p>Belum ada layanan ditambahkan</p>
        </div>
      </div>
      <div class="summary-box" id="nb-summary" style="display:none">
        <div class="summary-row"><span>Subtotal</span><span id="nb-subtotal">Rp 0</span></div>
        <div class="summary-row">
          <span>Diskon</span>
          <span><input type="number" id="nb-diskon" style="width:90px;padding:3px 8px;border:1.5px solid var(--border);border-radius:6px;text-align:right" value="0" min="0" oninput="hitungTotal()"> </span>
        </div>
        <div class="summary-row total"><span>TOTAL</span><span id="nb-total">Rp 0</span></div>
      </div>
      <div style="margin-top:16px">
        <div class="frow">
          <div class="fgroup">
            <label class="flabel">Metode Bayar</label>
            <select class="fselect" id="nb-metode" onchange="toggleMetodeBayarDetail()">
              <option value="tunai">💵 Tunai</option>
              <option value="transfer">🏦 Transfer Bank BSI</option>
              <option value="qris">📱 QRIS (Scan Barcode)</option>
            </select>
          </div>
          <div class="fgroup">
            <label class="flabel">Status Bayar</label>
            <select class="fselect" id="nb-status-bayar" onchange="toggleDp()">
              <option value="lunas">✅ Lunas</option>
              <option value="dp">🕐 DP</option>
              <option value="belum">❌ Belum Bayar</option>
            </select>
          </div>
        </div>
        
        <div id="nb-metode-detail-box" style="display:none; margin-top:12px; padding:12px; background:var(--bg); border-radius:var(--radius-sm); border:1px solid var(--border); text-align:center;"></div>

        <div class="frow" id="nb-bayar-row">
          <div class="fgroup">
            <label class="flabel">Jumlah Bayar</label>
            <input type="number" class="finput" id="nb-bayar" placeholder="0" oninput="hitungKembalian()">
          </div>
          <div class="fgroup">
            <label class="flabel">Kembalian</label>
            <input type="text" class="finput" id="nb-kembalian" readonly style="background:var(--bg)">
          </div>
        </div>
        <div class="fgroup" id="nb-dp-row" style="display:none">
          <label class="flabel">Jumlah DP</label>
          <input type="number" class="finput" id="nb-dp" placeholder="0">
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-nota-baru')" style="flex:1">Batal</button>
      <button class="btn btn-primary" onclick="simpanNota()" style="flex:2">🧾 Buat Nota</button>
    </div>
  </div>
</div>

<div id="modal-layanan-picker" class="modal-overlay">
  <div class="modal">
    <div class="modal-header">
      <span>🛁</span>
      <h3>Pilih Layanan</h3>
      <button class="modal-close" onclick="closeModal('modal-layanan-picker')">✕</button>
    </div>
    <div class="modal-body">
      <div class="search-wrap" style="margin-bottom:12px">
        <span class="search-icon">🔍</span>
        <input type="text" class="search-input" placeholder="Cari layanan..." oninput="filterLayananPicker(this.value)">
      </div>
      <div class="layanan-grid" id="layanan-picker-grid">
        <div class="loading"><div class="spinner"></div></div>
      </div>
    </div>
  </div>
</div>

<div id="modal-qty" class="modal-overlay center">
  <div class="modal" style="max-width:320px">
    <div class="modal-header">
      <h3 id="qty-modal-title">Jumlah</h3>
      <button class="modal-close" onclick="closeModal('modal-qty')">✕</button>
    </div>
    <div class="modal-body" style="text-align:center">
      <div style="margin-bottom:16px;color:var(--text-secondary);font-size:14px" id="qty-layanan-name"></div>
      <div style="display:flex;align-items:center;justify-content:center;gap:20px;margin-bottom:16px">
        <button class="qty-btn" style="width:44px;height:44px;font-size:22px" onclick="changeQtyModal(-0.5)">−</button>
        <div>
          <input type="number" id="qty-input" style="width:80px;font-size:28px;font-weight:800;text-align:center;border:2px solid var(--border);border-radius:10px;padding:8px;color:var(--primary)" value="1" min="0.5" step="0.5">
          <div style="font-size:12px;color:var(--text-secondary);margin-top:4px" id="qty-satuan">kg</div>
        </div>
        <button class="qty-btn" style="width:44px;height:44px;font-size:22px" onclick="changeQtyModal(0.5)">+</button>
      </div>
      <div style="font-size:14px;color:var(--text-secondary)">Harga: <span id="qty-harga" style="font-weight:700;color:var(--primary)"></span></div>
      <div style="font-size:16px;font-weight:700;color:var(--primary);margin-top:8px">Subtotal: <span id="qty-subtotal"></span></div>
      <input type="text" class="finput" id="qty-catatan" placeholder="Catatan item (opsional)" style="margin-top:12px">
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-qty')" style="flex:1">Batal</button>
      <button class="btn btn-primary" onclick="addToCart()" style="flex:2">Tambah ke Nota</button>
    </div>
  </div>
</div>

<div id="modal-detail-nota" class="modal-overlay">
  <div class="modal">
    <div class="modal-header">
      <span>📋</span>
      <h3 id="detail-nota-title">Detail Nota</h3>
      <button class="modal-close" onclick="closeModal('modal-detail-nota')">✕</button>
    </div>
    <div class="modal-body" id="detail-nota-body">
      <div class="loading"><div class="spinner"></div></div>
    </div>
    <div class="modal-footer" id="detail-nota-footer"></div>
  </div>
</div>

<div id="modal-form-pelanggan" class="modal-overlay">
  <div class="modal">
    <div class="modal-header">
      <span>👤</span>
      <h3 id="form-plg-title">Tambah Pelanggan</h3>
      <button class="modal-close" onclick="closeModal('modal-form-pelanggan')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="fp-id">
      <div class="fgroup"><label class="flabel">Nama *</label><input class="finput" id="fp-nama" placeholder="Nama lengkap"></div>
      <div class="fgroup"><label class="flabel">Telepon</label><input type="tel" class="finput" id="fp-telepon" placeholder="08xx..."></div>
      <div class="fgroup"><label class="flabel">Alamat</label><textarea class="ftextarea" id="fp-alamat" placeholder="Alamat lengkap"></textarea></div>
      <div class="fgroup"><label class="flabel">Email</label><input type="email" class="finput" id="fp-email" placeholder="email@contoh.com"></div>
      <div class="fgroup"><label class="flabel">Catatan</label><textarea class="ftextarea" id="fp-catatan" placeholder="Catatan pelanggan"></textarea></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-form-pelanggan')" style="flex:1">Batal</button>
      <button class="btn btn-primary" onclick="simpanPelanggan()" style="flex:2">💾 Simpan</button>
    </div>
  </div>
</div>

<div id="modal-kas-form" class="modal-overlay center">
  <div class="modal">
    <div class="modal-header">
      <h3 id="kas-form-title">Setor Kas</h3>
      <button class="modal-close" onclick="closeModal('modal-kas-form')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="kf-jenis">
      <div class="fgroup"><label class="flabel">Kategori</label>
        <select class="fselect" id="kf-kategori">
          <option value="modal">Modal/Setoran</option>
          <option value="transaksi">Transaksi</option>
          <option value="lainnya">Lainnya</option>
        </select>
      </div>
      <div class="fgroup"><label class="flabel">Jumlah *</label><input type="number" class="finput" id="kf-jumlah" placeholder="Nominal"></div>
      <div class="fgroup"><label class="flabel">Keterangan</label><input class="finput" id="kf-keterangan" placeholder="Keterangan..."></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-kas-form')" style="flex:1">Batal</button>
      <button class="btn btn-primary" onclick="simpanKas()" style="flex:2">💾 Simpan</button>
    </div>
  </div>
</div>

<div id="modal-pengeluaran-form" class="modal-overlay center">
  <div class="modal">
    <div class="modal-header">
      <h3 id="pgl-form-title">Catat Pengeluaran</h3>
      <button class="modal-close" onclick="closeModal('modal-pengeluaran-form')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="pf-id">
      <div class="fgroup"><label class="flabel">Nama Pengeluaran *</label><input class="finput" id="pf-nama" placeholder="Nama pengeluaran"></div>
      <div class="frow">
        <div class="fgroup"><label class="flabel">Kategori</label>
          <select class="fselect" id="pf-kategori">
            <option value="operasional">Operasional</option>
            <option value="gaji">Gaji</option>
            <option value="bahan">Bahan/Sabun</option>
            <option value="perawatan">Perawatan</option>
            <option value="lainnya">Lainnya</option>
          </select>
        </div>
        <div class="fgroup"><label class="flabel">Tanggal</label><input type="date" class="finput" id="pf-tanggal"></div>
      </div>
      <div class="fgroup"><label class="flabel">Jumlah *</label><input type="number" class="finput" id="pf-jumlah" placeholder="0"></div>
      <div class="fgroup"><label class="flabel">Keterangan</label><textarea class="ftextarea" id="pf-keterangan" placeholder="Detail..."></textarea></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-pengeluaran-form')" style="flex:1">Batal</button>
      <button class="btn btn-primary" onclick="simpanPengeluaran()" style="flex:2">💾 Simpan</button>
    </div>
  </div>
</div>

<div id="modal-layanan-form" class="modal-overlay center">
  <div class="modal">
    <div class="modal-header">
      <h3 id="lf-form-title">Tambah Layanan</h3>
      <button class="modal-close" onclick="closeModal('modal-layanan-form')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="lf-id">
      <div class="fgroup"><label class="flabel">Nama Layanan *</label><input class="finput" id="lf-nama" placeholder="Nama layanan"></div>
      <div class="frow">
        <div class="fgroup"><label class="flabel">Kategori</label>
          <select class="fselect" id="lf-kategori">
            <option value="kiloan">Kiloan</option>
            <option value="satuan">Satuan</option>
          </select>
        </div>
        <div class="fgroup"><label class="flabel">Satuan</label>
          <select class="fselect" id="lf-satuan">
            <option value="kg">Kilogram (kg)</option>
            <option value="pcs">Pieces (pcs)</option>
            <option value="item">Item</option>
          </select>
        </div>
      </div>
      <div class="frow">
        <div class="fgroup"><label class="flabel">Harga *</label><input type="number" class="finput" id="lf-harga" placeholder="0"></div>
        <div class="fgroup"><label class="flabel">Estimasi (jam)</label><input type="number" class="finput" id="lf-estimasi" value="24"></div>
      </div>
      <div class="fgroup"><label class="flabel">Deskripsi</label><textarea class="ftextarea" id="lf-deskripsi" placeholder="Deskripsi layanan..."></textarea></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-layanan-form')" style="flex:1">Batal</button>
      <button class="btn btn-primary" onclick="simpanLayanan()" style="flex:2">💾 Simpan</button>
    </div>
  </div>
</div>

<div id="modal-scan" class="modal-overlay center">
  <div class="modal" style="max-width:420px">
    <div class="modal-header">
      <h3>📷 Scan QR / Barcode Nota</h3>
      <button class="modal-close" onclick="tutupModalScanKamera()">✕</button>
    </div>
    <div class="modal-body" style="text-align:center;">
      
      <div id="reader" style="width: 100%; max-width: 380px; margin: 0 auto; border-radius: 12px; overflow: hidden; background: #000;"></div>
      
      <div class="fgroup" style="margin-top: 16px;">
        <label class="flabel">Atau Masukkan Manual</label>
        <input class="finput" id="scan-nomor" placeholder="Masukkan nomor nota..." style="font-size:16px; text-align:center; font-weight:700">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="tutupModalScanKamera()" style="flex:1">Tutup</button>
      <button class="btn btn-primary" onclick="cariNota()" style="flex:1">🔍 Cari</button>
    </div>
  </div>
</div>

<div id="modal-pengaturan" class="modal-overlay center">
    <div class="modal" style="max-width: 450px;">
        <div class="modal-header">
            <h3>⚙️ Pengaturan Akun</h3>
            <button class="modal-close" onclick="closeModal('modal-pengaturan')">✕</button>
        </div>
        <div class="modal-body">
            <div class="fgroup">
                <label class="flabel">👤 Nama Lengkap</label>
                <input type="text" class="finput" id="setting-nama" placeholder="Nama lengkap" value="<?= htmlspecialchars($userNama) ?>">
            </div>
            
            <div class="fgroup">
                <label class="flabel">🏪 Nama Aplikasi</label>
                <input type="text" class="finput" id="setting-nama-toko" placeholder="Nama toko" value="<?= htmlspecialchars($namaToko) ?>">
            </div>
            
            <div class="fgroup">
                <label class="flabel">🔑 Username</label>
                <input type="text" class="finput" id="setting-username" placeholder="Username" value="<?= htmlspecialchars($userUsername) ?>">
            </div>
            
            <div class="fgroup">
                <label class="flabel">🔒 Password Baru</label>
                <input type="password" class="finput" id="setting-password" placeholder="Kosongkan jika tidak diubah">
                <small style="color: var(--text-secondary); font-size: 10px;">Kosongkan jika tidak ingin mengubah password</small>
            </div>
            
            <div class="fgroup">
                <label class="flabel">🔒 Konfirmasi Password</label>
                <input type="password" class="finput" id="setting-password-confirm" placeholder="Ketik ulang password baru">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="closeModal('modal-pengaturan')" style="flex:1">Batal</button>
            <button class="btn btn-primary" onclick="simpanPengaturan()" style="flex:2">💾 Simpan Perubahan</button>
        </div>
    </div>
</div>

<div id="toast"></div>

<script>
    const PHP_SESSION = {
        user: <?= $user ? json_encode($user) : 'null' ?>
    };
    
    // Data untuk form pengaturan
    const SETTING_DATA = {
        nama_toko: '<?= htmlspecialchars($namaToko) ?>'
    };
</script>
    
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://unpkg.com/html5-qrcode"></script>
<script src="assets/js/app.js"></script>
    
<?php endif; ?>
</body>
</html>