// ==================== STATE ====================
const S = {
  page: 'dashboard',
  notaFilter: 'semua',
  cart: [],
  currentLayanan: null,
  layananList: [],
  tanggal: new Date().toISOString().split('T')[0],
  statRange: 'today',
  clientStempel: 0, // Menyimpan jumlah stempel pelanggan aktif
  klaimGratis: false, // Menyimpan status apakah reward sedang digunakan
  html5QrcodeScanner: null // Menyimpan instansi hardware kamera live
};

// ==================== UTILS ====================
const $ = id => document.getElementById(id);
const fmt = n => 'Rp ' + Number(n||0).toLocaleString('id-ID');
const fmtShort = n => {
  n = Number(n||0);
  if (n >= 1000000) return 'Rp ' + (n/1000000).toFixed(1).replace('.0','') + 'jt';
  if (n >= 1000) return 'Rp ' + (n/1000).toFixed(0) + 'K';
  return 'Rp ' + n;
};

function debounce(fn, ms) {
  let t;
  return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
}

function toast(msg, type='') {
  const el = $('toast');
  if(!el) return;
  el.textContent = msg;
  el.className = 'show ' + type;
  clearTimeout(el._t);
  el._t = setTimeout(() => el.className = '', 2500);
}

async function api(url, opts = {}) {
  try {
    const headers = opts.headers || {};
    if (opts.body instanceof URLSearchParams) {
      headers['Content-Type'] = 'application/x-www-form-urlencoded';
    } else if (opts.body && typeof opts.body === 'object') {
      headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }
    const r = await fetch(url, { ...opts, headers });
    return await r.json();
  } catch (e) {
    return { success: false, message: 'Koneksi error' };
  }
}

async function apiPost(url, data) {
  return api(url, { method: 'POST', body: JSON.stringify(data) });
}

// Helper deteksi tema gelap & konfigurasi komponen visual SweetAlert2
const isDark = () => document.body.classList.contains('dark-mode');
const swalColors = () => ({
  background: isDark() ? '#1e293b' : '#ffffff',
  color: isDark() ? '#f1f5f9' : '#1e293b',
  confirmButtonColor: isDark() ? '#0ea5a0' : '#007bff',
  cancelButtonColor: '#64748b'
});

// Helper kustomisasi objek UI SweetAlert2 premium agar menyatu dengan CSS kustom
const premiumSwalClass = () => ({
  popup: 'premium-swal',
  title: 'premium-title',
  htmlContainer: 'premium-text',
  confirmButton: 'premium-confirm-btn',
  cancelButton: 'premium-cancel-btn'
});

// ==================== AUTH ====================
if ($('btn-login')) {
  $('btn-login').addEventListener('click', async () => {
    const username = $('l-username').value.trim();
    const password = $('l-password').value;
    if (!username || !password) return toast('Username dan password wajib diisi', 'error');
    
    $('btn-login').textContent = '⏳ Masuk...';
    const r = await apiPost('api/auth.php', { action:'login', username, password });
    
    if (r.success) {
      $('login-screen').style.display = 'none';
      $('app').style.display = 'flex';
      initApp(r.data);
      toast('Selamat datang, ' + r.data.nama + '!', 'success');
    } else {
      toast(r.message, 'error');
      $('btn-login').textContent = '🔐 Masuk';
    }
  });
}

if ($('l-username') && $('l-password')) {
  [$('l-username'), $('l-password')].forEach(el => {
    el.addEventListener('keydown', e => { if (e.key === 'Enter') $('btn-login').click(); });
  });
}

async function doLogout() {
  await api('api/auth.php?action=logout');
  $('login-screen').style.display = 'flex';
  $('app').style.display = 'none';
  if ($('l-password')) $('l-password').value = '';
}

// ==================== INIT ====================
function initApp(user) {
  if ($('nota-tanggal')) $('nota-tanggal').value = S.tanggal;
  const sbUser = $('sb-user-name');
  if (user && sbUser) sbUser.textContent = user.nama;
  if (user && $('header-sub')) $('header-sub').textContent = user.nama + ' • ' + user.role;
  
  initSidebar();
  loadStats();
  loadDashboardNota();
  loadLayananList();
  
  setInterval(loadStats, 30000);
}

// Mengatur visibilitas sidebar berdasarkan resolusi layar lebar
function initSidebar() {
  const sidebar = $('sidebar');
  const bottomNav = $('bottom-nav');
  if (!sidebar || !bottomNav) return;
  
  if (window.innerWidth >= 1024) {
    sidebar.style.display = 'flex';
    bottomNav.style.display = 'none';
  } else {
    sidebar.style.display = 'none';
    bottomNav.style.display = 'flex';
  }
}

window.addEventListener('resize', initSidebar);

window.addEventListener('DOMContentLoaded', () => {
  if (typeof PHP_SESSION !== 'undefined' && PHP_SESSION.user) {
    initApp(PHP_SESSION.user);
  }
  
  if (localStorage.getItem('darkMode') === 'true') {
    document.body.classList.add('dark-mode');
  }
});

// ==================== DARK MODE ====================
function toggleDarkMode() {
    document.body.classList.toggle('dark-mode');
    localStorage.setItem('darkMode', document.body.classList.contains('dark-mode'));
}

// ==================== ESCAPE KEY CLOSE MODAL ====================
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        if ($('modal-scan').classList.contains('show')) {
            tutupModalScanKamera();
        } else {
            document.querySelectorAll('.modal-overlay.show').forEach(modal => {
                closeModal(modal.id);
            });
        }
    }
});

// ==================== NAVIGATION ====================
function switchPage(page) {
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.nav-item, .sidebar-nav-item').forEach(b => b.classList.remove('active'));
  
  const pageEl = $('page-' + page);
  if (pageEl) pageEl.classList.add('active');
  
  document.querySelectorAll(`[data-page="${page}"]`).forEach(b => b.classList.add('active'));
  
  S.page = page;
  const titles = { dashboard:'Dashboard', nota:'Nota & Transaksi', pelanggan:'Data Pelanggan', kas:'Kas Toko', pengeluaran:'Pengeluaran', layanan:'Harga & Layanan', statistik:'Data Statistik' };
  if ($('header-sub')) $('header-sub').textContent = titles[page] || page;
  
  if (page === 'nota') loadNota();
  else if (page === 'pelanggan') loadPelanggan();
  else if (page === 'kas') loadKas();
  else if (page === 'pengeluaran') loadPengeluaran();
  else if (page === 'layanan') loadLayananAdmin();
  else if (page === 'statistik') loadStatistik();
  
  if ($('content')) $('content').scrollTop = 0;
}

// ==================== MODAL ========================
function openModal(id) {
  const modal = $(id);
  if (modal) {
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
  }
}

function closeModal(id) {
  const modal = $(id);
  if (modal) {
    modal.classList.remove('show');
    document.body.style.overflow = '';
  }
}

document.querySelectorAll('.modal-overlay').forEach(overlay => {
  overlay.addEventListener('click', e => {
    if (e.target === overlay) {
       if (overlay.id === 'modal-scan') {
           tutupModalScanKamera();
       } else {
           closeModal(overlay.id);
       }
    }
  });
});

// ==================== STATS ====================
async function loadStats() {
  const r = await api(`api/nota.php?action=statistik&tanggal=${S.tanggal}`);
  if (!r.success) return;
  const d = r.data;
  
  if($('st-nota')) $('st-nota').textContent = d.hari?.total_nota || 0;
  if($('st-kas')) $('st-kas').textContent = fmtShort(d.kas?.masuk - d.kas?.keluar || 0);
  if($('st-plg')) $('st-plg').textContent = d.total_pelanggan || 0;
  
  const proses = (d.per_status || []).find(s => s.status === 'proses');
  if($('st-proses')) $('st-proses').textContent = proses?.total || 0;
  
  const diterima = (d.per_status || []).find(s => s.status === 'diterima');
  const badge = $('badge-nota');
  if (badge) {
    const cnt = diterima?.total || 0;
    badge.textContent = cnt;
    badge.style.display = cnt > 0 ? 'flex' : 'none';
  }
}

// ==================== DASHBOARD NOTA ====================
async function loadDashboardNota() {
  const r = await api(`api/nota.php?action=list&tanggal=${S.tanggal}&limit=5`);
  const el = $('dashboard-nota');
  if (!el) return;
  
  if (!r.success || !r.data?.nota?.length) {
    el.innerHTML = `<div class="empty-state"><div class="es-icon">🧺</div><h3>Belum ada nota hari ini</h3><p>Buat nota pertama hari ini</p></div>`;
    return;
  }
  el.innerHTML = r.data.nota.map(renderNotaItem).join('');
}

// ==================== NOTA LIST ====================
function setFilter(f) {
  S.notaFilter = f;
  document.querySelectorAll('.filter-tab').forEach(t => t.classList.toggle('active', t.dataset.filter === f));
  loadNota();
}

async function loadNota() {
  const el = $('nota-list');
  if (!el) return;
  el.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  const cari = $('nota-search')?.value || '';
  const r = await api(`api/nota.php?action=list&status=${S.notaFilter}&tanggal=${S.tanggal}&cari=${encodeURIComponent(cari)}&limit=50`);
  
  if (!r.success || !r.data?.nota?.length) {
    el.innerHTML = `<div class="empty-state"><div class="es-icon">📭</div><h3>Tidak ada nota</h3><p>Belum ada nota dengan filter ini</p></div>`;
    return;
  }
  el.innerHTML = r.data.nota.map(renderNotaItem).join('');
}

function renderNotaItem(n) {
  const badges = { diterima:'badge-diterima', proses:'badge-proses', selesai:'badge-selesai', diambil:'badge-diambil', batal:'badge-batal' };
  const labels = { diterima:'📥 Diterima', proses:'⚙️ Proses', selesai:'✅ Selesai', diambil:'🏠 Diambil', batal:'❌ Batal' };
  const tgl = new Date(n.tanggal_masuk).toLocaleString('id-ID', { day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit' });
  
  return `<div class="nota-item status-${n.status}" onclick="openDetailNota(${n.id})">
    <div class="nota-item-inner">
      <div class="nota-top">
        <span class="nota-nomor">${n.nomor_nota}</span>
        <span class="nota-badge ${badges[n.status]||''}">${labels[n.status]||n.status}</span>
      </div>
      <div class="nota-customer">👤 ${escHtml(n.nama_pelanggan)}</div>
      <div class="nota-meta">
        <span>📅 ${tgl}</span>
        ${n.telepon_pelanggan ? `<span>📱 ${escHtml(n.telepon_pelanggan)}</span>` : ''}
        <span>${n.status_bayar === 'lunas' ? '✅' : n.status_bayar === 'dp' ? '🕐' : '❌'} ${n.status_bayar}</span>
      </div>
      <div class="nota-total">${fmt(n.total)}</div>
    </div>
  </div>`;
}

// ==================== DETAIL NOTA ====================
async function openDetailNota(id) {
  openModal('modal-detail-nota');
  $('detail-nota-title').textContent = 'Detail Nota';
  $('detail-nota-body').innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  $('detail-nota-footer').innerHTML = '';
  
  const r = await api(`api/nota.php?action=detail&id=${id}`);
  if (!r.success) {
    $('detail-nota-body').innerHTML = '<p style="color:var(--danger)">Gagal memuat data</p>';
    return;
  }
  
  const n = r.data;
  $('detail-nota-title').textContent = n.nomor_nota;
  
  const steps = ['diterima','proses','selesai','diambil'];
  const stepIcons = ['📥','⚙️','✅','🏠'];
  const stepIdx = steps.indexOf(n.status);
  
  const statusColors = { diterima:'#1d4ed8', proses:'#b45309', selesai:'#15803d', diambil:'#475569', batal:'#b91c1c' };
  const statusLabels = { diterima:'Diterima', proses:'Proses', selesai:'Selesai', diambil:'Diambil', batal:'Batal' };

  // Menampilkan komponen isi ringkasan nota beserta kondisional jam riil dari database
  $('detail-nota-body').innerHTML = `
    <div style="text-align:center;margin-bottom:16px">
      <div style="font-size:32px;font-weight:800;color:var(--primary)">${fmt(n.total)}</div>
      <div style="font-size:12px;color:${statusColors[n.status]||'#000'};font-weight:700;margin-top:4px;background:${statusColors[n.status]||'#000'}20;display:inline-block;padding:4px 12px;border-radius:99px">${statusLabels[n.status]||n.status}</div>
    </div>
    
    ${n.status !== 'batal' && n.status !== 'diambil' ? `
    <div class="status-track" style="margin-bottom:16px">
      ${steps.map((s,i) => `
        <div class="track-step ${i < stepIdx ? 'done' : i === stepIdx ? 'current' : ''}">
          <div class="track-dot">${i < stepIdx ? '✓' : stepIcons[i]}</div>
          <div class="track-lbl">${s.charAt(0).toUpperCase()+s.slice(1)}</div>
        </div>`).join('')}
    </div>` : ''}
    
    <div class="card" style="margin-bottom:10px">
      <div class="card-body">
        <div class="summary-row"><span style="color:var(--text-secondary)">Pelanggan</span><span style="font-weight:600">${escHtml(n.nama_pelanggan)}</span></div>
        ${n.telepon_pelanggan ? `<div class="summary-row"><span style="color:var(--text-secondary)">Telepon</span><span>${escHtml(n.telepon_pelanggan)}</span></div>` : ''}
        <div class="summary-row"><span style="color:var(--text-secondary)">Kasir</span><span>${escHtml(n.kasir_nama||'-')}</span></div>
        <div class="summary-row"><span style="color:var(--text-secondary)">Masuk</span><span>${new Date(n.tanggal_masuk).toLocaleString('id-ID')}</span></div>
        ${n.tanggal_estimasi ? `<div class="summary-row"><span style="color:var(--text-secondary)">Estimasi</span><span>${new Date(n.tanggal_estimasi).toLocaleString('id-ID')}</span></div>` : ''}
        
        ${n.tanggal_selesai ? `
        <div class="summary-row">
          <span style="color:var(--text-secondary)">Selesai Riil</span>
          <span style="color:var(--success); font-weight:700;">✅ ${new Date(n.tanggal_selesai).toLocaleString('id-ID')}</span>
        </div>` : ''}

        ${n.tanggal_diambil ? `
        <div class="summary-row">
          <span style="color:var(--text-secondary)">Diambil Riil</span>
          <span style="color:var(--primary); font-weight:700;">🏠 ${new Date(n.tanggal_diambil).toLocaleString('id-ID')}</span>
        </div>` : ''}

        <div class="summary-row"><span style="color:var(--text-secondary)">Awal Bayar</span><span>${n.metode_bayar.toUpperCase()} (${n.status_bayar})</span></div>
        ${n.catatan ? `<div class="summary-row"><span style="color:var(--text-secondary)">Catatan</span><span>${escHtml(n.catatan)}</span></div>` : ''}
      </div>
    </div>
    
    <div class="card" style="margin-bottom:10px">
      <div class="card-header"><h3>🛁 Layanan</h3></div>
      <div class="card-body">
        ${n.detail.map(d => `
          <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--border)">
            <div>
              <div style="font-weight:600">${escHtml(d.nama_layanan)}</div>
              <div style="font-size:12px;color:var(--text-secondary)">${Number(d.qty)} ${d.satuan} × ${fmt(d.harga)}</div>
              ${d.catatan ? `<div style="font-size:11px;color:var(--primary);font-style:italic">${escHtml(d.catatan)}</div>` : ''}
            </div>
            <div style="font-weight:700">${fmt(d.subtotal)}</div>
          </div>`).join('')}
        <div class="summary-row" style="margin-top:8px"><span>Subtotal</span><span>${fmt(n.subtotal)}</span></div>
        ${n.diskon > 0 ? `<div class="summary-row"><span>Diskon</span><span style="color:var(--danger)">- ${fmt(n.diskon)}</span></div>` : ''}
        ${n.pajak > 0 ? `<div class="summary-row"><span>Pajak</span><span>${fmt(n.pajak)}</span></div>` : ''}
        <div class="summary-row total"><span>TOTAL</span><span>${fmt(n.total)}</span></div>
        <div class="summary-row"><span>Sudah Dibayar</span><span>${fmt(n.bayar)}</span></div>
        ${n.status_bayar === 'dp' ? `<div class="summary-row"><span style="color:var(--warning)">Sisa Bayar</span><span style="color:var(--warning);font-weight:700">${fmt(n.total - n.dp_bayar)}</span></div>` : ''}
      </div>
    </div>
    
    <div style="text-align:center;margin-bottom:12px">
      <img id="qr-img-${n.id}" src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=${encodeURIComponent(window.location.origin + '/index.php?tracking=' + n.nomor_nota)}" style="width:160px;height:160px;border-radius:12px;border:2px solid var(--border);cursor:pointer" onclick="downloadQR(this)">
      <p style="font-size:11px;color:var(--text-secondary);margin-top:6px">QR Code untuk tracking pelanggan</p>
    </div>
  `;
  
  const nextStatus = { diterima:'proses', proses:'selesai', selesai:'diambil' };
  const nextLabel  = { diterima:'▶️ Mulai Proses', proses:'✅ Tandai Selesai', selesai:'🏠 Diambil' };
  
  let footerHtml = `<button class="btn btn-outline" onclick="window.open('print.php?id=${n.id}','_blank')" style="flex:1">🖨️ Cetak</button>`;

  // Menyusun draf teks struk belanja kasir premium untuk WhatsApp publik
  if (n.telepon_pelanggan) {
    let nomor = n.telepon_pelanggan.replace(/\D/g, '').replace(/^0/, '62');
    
    let listLayananText = n.detail.map(d => {
      return `• ${d.nama_layanan}\n   ${Number(d.qty)} ${d.satuan} x ${fmt(d.harga)} = ${fmt(d.subtotal)}`;
    }).join('\n');

    let sisaBayarText = '';
    if (n.status_bayar === 'dp') {
      sisaBayarText = `\nSisa Bayar : ${fmt(n.total - n.dp_bayar)}`;
    }

    let pesanStruk = `*${SETTING_DATA.nama_toko.toUpperCase()}*\n`;
    pesanStruk += `------------------------------------------\n`;
    pesanStruk += `No. Nota   : ${n.nomor_nota}\n`;
    pesanStruk += `Pelanggan  : ${n.nama_pelanggan}\n`;
    pesanStruk += `Tanggal    : ${new Date(n.tanggal_masuk).toLocaleDateString('id-ID')}\n`;
    pesanStruk += `Status     : ${n.status.toUpperCase()} (${n.status_bayar.toUpperCase()})\n`;
    pesanStruk += `------------------------------------------\n`;
    pesanStruk += `*LAYANAN DETAIL:*\n${listLayananText}\n`;
    pesanStruk += `------------------------------------------\n`;
    pesanStruk += `Subtotal   : ${fmt(n.subtotal)}\n`;
    if (n.diskon > 0) pesanStruk += `Diskon     : -${fmt(n.diskon)}\n`;
    pesanStruk += `*TOTAL      : ${fmt(n.total)}*\n`;
    pesanStruk += `Dibayar    : ${fmt(n.bayar || n.dp_bayar)}\n`;
    pesanStruk += sisaBayarText ? sisaBayarText + `\n` : ``;
    pesanStruk += `------------------------------------------\n`;
    pesanStruk += `📱 *Pantau Status Pakaian Anda:* \n${window.location.origin}/index.php?tracking=${n.nomor_nota}\n\n`;
    pesanStruk += `_Terima kasih telah mempercayakan pakaian Anda kepada kami!_`;

    let urlWa = `https://wa.me/${nomor}?text=${encodeURIComponent(pesanStruk)}`;
    footerHtml += `<button class="btn btn-success" onclick="window.open('${urlWa}','_blank')", style="flex:1">💬 WhatsApp</button>`;
  }
  
  if (nextStatus[n.status]) {
    if (nextStatus[n.status] === 'diambil' && n.status_bayar !== 'lunas') {
      footerHtml += `
        <div style="display:flex; flex-direction:column; gap:6px; flex:2;">
          <div id="update-metode-detail-box" style="display:none; padding:10px; background:var(--bg); border-radius:var(--radius-sm); border:1px solid var(--border); text-align:center; font-size:13px; margin-bottom:4px;"></div>
          <select class="fselect" id="update-metode-ambil" onchange="toggleMetodeAmbilDetail()" style="padding:8px; font-size:12px;">
            <option value="tunai">💵 Pelunasan Tunai</option>
            <option value="transfer">🏦 Pelunasan Transfer BSI</option>
            <option value="qris">📱 Pelunasan QRIS</option>
          </select>
          <button class="btn btn-primary" onclick="prosesAmbilPelunasan(${n.id})">🏠 Selesaikan & Ambil</button>
        </div>`;
    } else {
      footerHtml += `<button class="btn btn-primary" onclick="updateStatus(${n.id},'${nextStatus[n.status]}')" style="flex:2">${nextLabel[n.status]}</button>`;
    }
  }
  if (n.status !== 'batal' && n.status !== 'diambil') {
    footerHtml += `<button class="btn btn-danger btn-icon" onclick="updateStatus(${n.id},'batal')" title="Batal">🚫</button>`;
  }
  $('detail-nota-footer').innerHTML = footerHtml;
}

// PREMIUM DESIGN: Fungsi pelunasan nota via SweetAlert2 kustom
async function prosesAmbilPelunasan(id) {
  const metodeBaru = $('update-metode-ambil').value;
  const cfg = swalColors();
  
  const result = await Swal.fire({
    title: 'Pelunasan Transaksi',
    text: `Selesaikan pesanan dan tandai pelunasan sisa bayar pelanggan via ${metodeBaru.toUpperCase()}?`,
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'Ya, Ambil & Lunasi!',
    cancelButtonText: 'Batal',
    customClass: premiumSwalClass(),
    buttonsStyling: false,
    background: cfg.background,
    color: cfg.color
  });
  
  if (!result.isConfirmed) return;
  
  const r = await api('api/nota.php', {
    method: 'POST',
    body: new URLSearchParams({ 
      action: 'update_status', 
      id: id, 
      status: 'diambil',
      metode_baru: metodeBaru 
    })
  });
  
  if (r.success) {
    Swal.fire({
      icon: 'success',
      title: 'Pakaian Diambil!',
      text: 'Nota laundry berhasil dilunasi and status diubah menjadi diambil.',
      timer: 1800,
      showConfirmButton: false,
      customClass: premiumSwalClass(),
      background: cfg.background,
      color: cfg.color
    });
    closeModal('modal-detail-nota');
    loadNota();
    loadStats();
    loadDashboardNota();
  } else {
    toast(r.message || 'Gagal memproses pelunasan', 'error');
  }
}

// Fungsi interaktif render barcode/rekening dinamis khusus di modal detail pelunasan
function toggleMetodeAmbilDetail() {
  const metode = $('update-metode-ambil').value;
  const box = $('update-metode-detail-box');
  if (!box) return;

  if (metode === 'tunai') {
    box.style.display = 'none';
    box.innerHTML = '';
    return;
  }

  box.style.display = 'block';

  if (metode === 'qris') {
    const urlGambarQrisToko = "assets/img/qris-toko.png"; 
    box.innerHTML = `
      <div style="font-weight:700; font-size:11px; margin-bottom:4px; color:var(--text);">📱 SCAN QRIS SEKARANG</div>
      <img src="${urlGambarQrisToko}" style="width:140px; height:140px; object-fit: contain !important; border-radius:6px; border:1px solid #cbd5e1; background:white; padding:2px;" alt="QRIS">
    `;
  } else if (metode === 'transfer') {
    const nomorRekeningBsi = "7338892947"; 
    const atasNamaRekening = "ARI DONI OR LILY PRATIWI";
    box.innerHTML = `
      <div style="font-weight:700; font-size:11px; color:var(--text);">🏦 TRANSFER BANK BSI</div>
      <div style="font-size:14px; font-weight:800; color:var(--primary); margin:2px 0;">${nomorRekeningBsi}</div>
      <div style="font-size:11px; font-weight:600; color:var(--text-secondary);">An. ${atasNamaRekening}</div>
    `;
  }
}

function downloadQR(imgElement) {
  const link = document.createElement('a');
  link.download = 'qr_nota.png';
  link.href = imgElement.src;
  link.click();
  toast('QR Code downloaded!', 'success');
}

// PREMIUM DESIGN: Logika transisi alur status produksi bertahap via SweetAlert2 kustom
async function updateStatus(id, status) {
  const statusLabels = { proses: 'Mulai Proses Produksi', selesai: 'Tandai Selesai Cuci', diambil: 'Baju Diambil', batal: 'Batalkan Nota Transaksi' };
  const labelText = statusLabels[status] || status;
  const cfg = swalColors();

  const result = await Swal.fire({
    title: 'Konfirmasi Alur Status',
    text: `Apakah Anda yakin ingin memproses perubahan nota ini ke tahap "${labelText}"?`,
    icon: status === 'batal' ? 'warning' : 'info',
    showCancelButton: true,
    confirmButtonText: 'Ya, Lanjutkan!',
    cancelButtonText: 'Batal',
    customClass: premiumSwalClass(),
    buttonsStyling: false,
    background: cfg.background,
    color: cfg.color
  });

  if (!result.isConfirmed) return;

  const r = await api('api/nota.php', {
    method: 'POST',
    body: new URLSearchParams({ action:'update_status', id, status })
  });
  
  if (r.success) {
    Swal.fire({
      icon: 'success',
      title: 'Status Diperbarui',
      text: `Nota berhasil dialihkan ke status ${status.toUpperCase()}.`,
      timer: 1500,
      showConfirmButton: false,
      customClass: premiumSwalClass(),
      background: cfg.background,
      color: cfg.color
    });
    closeModal('modal-detail-nota');
    loadNota();
    loadStats();
    loadDashboardNota();
  } else {
    toast(r.message || 'Gagal mengubah status', 'error');
  }
}

// ==================== NOTA BARU ====================
function openFormNotaBaru() {
  S.cart = [];
  renderCart();
  $('nb-nama').value = '';
  $('nb-telepon').value = '';
  $('nb-catatan').value = '';
  $('nb-pelanggan-id').value = '';
  $('nb-diskon').value = 0;
  $('nb-bayar').value = '';
  $('nb-kembalian').value = '';
  $('nb-status-bayar').value = 'lunas';
  $('nb-metode').value = 'tunai';
  S.clientStempel = 0;
  S.klaimGratis = false;
  
  if ($('nb-metode-detail-box')) {
    $('nb-metode-detail-box').style.display = 'none';
    $('nb-metode-detail-box').innerHTML = '';
  }
  
  const oldBox = $('stempel-box-layout');
  if (oldBox) oldBox.remove();
  
  openModal('modal-nota-baru');
}

let _plgTimeout;
async function searchPelangganAutocomplete(q) {
  if (!q || q.length < 2) { 
    if ($('plg-suggestions')) $('plg-suggestions').style.display = 'none'; 
    return; 
  }
  
  clearTimeout(_plgTimeout);
  _plgTimeout = setTimeout(async () => {
    const r = await api(`api/data.php?modul=pelanggan&action=list&cari=${encodeURIComponent(q)}`);
    if (!r.success || !r.data?.length) { 
      if ($('plg-suggestions')) $('plg-suggestions').style.display = 'none'; 
      return; 
    }
    
    const sug = $('plg-suggestions');
    if (sug) {
      sug.innerHTML = r.data.map(p => {
        const safeNama = escJs(p.nama);
        const safeTelepon = escJs(p.telepon || '');
        return `
          <div onclick="selectPelanggan(${p.id}, '${safeNama}', '${safeTelepon}', ${p.total_stempel || 0})"
            style="padding:10px 14px;cursor:pointer;border-bottom:1px solid var(--border);font-size:14px"
            onmouseover="this.style.background='var(--bg)'" onmouseout="this.style.background='white'">
            <div style="font-weight:600">${escHtml(p.nama)}</div>
            <div style="font-size:12px;color:var(--text-secondary)">${p.kode_pelanggan} ${p.telepon ? '• ' + p.telepon : ''}</div>
          </div>`;
      }).join('');
      sug.style.display = 'block';
    }
  }, 300);
}

function selectPelanggan(id, nama, telepon, totalStempel = 0) {
  $('nb-nama').value = nama;
  $('nb-pelanggan-id').value = id;
  if (telepon) $('nb-telepon').value = telepon;
  $('plg-suggestions').style.display = 'none';
  
  S.clientStempel = parseInt(totalStempel) || 0;
  S.klaimGratis = false;
  
  renderStempelIndicator();
}

// ==================== MENAMPILKAN INDIKATOR BULATAN STEMPEL DIGITAL ====================
function renderStempelIndicator() {
  const oldBox = $('stempel-box-layout');
  if (oldBox) oldBox.remove();

  if (S.clientStempel === 0 && !$('nb-pelanggan-id').value) return;

  const div = document.createElement('div');
  div.id = 'stempel-box-layout';
  div.className = 'stempel-box-layout';
  
  let bulatanHtml = '';
  for (let i = 1; i <= 10; i++) {
    let kelasStempel = i <= S.clientStempel ? 'stempel-bubble active' : 'stempel-bubble empty';
    bulatanHtml += `<span class="${kelasStempel}">${i <= S.clientStempel ? '✓' : i}</span>`;
  }

  let tombolKlaimHtml = '';
  if (S.clientStempel >= 10) {
    tombolKlaimHtml = `
      <div style="margin-top: 10px; display: flex; align-items: center; justify-content: space-between;">
        <span class="reward-shining">🎁 Reward Siap Diklaim! (Gratis Kiloan Max 5kg)</span>
        <button type="button" class="btn btn-sm btn-warning" id="btn-klaim-stempel" onclick="klaimRewardGratis()" style="padding: 6px 12px; font-size: 11px;">Gunakan Gratis</button>
      </div>`;
  }

  div.innerHTML = `
    <div style="font-size:12px; font-weight:700; margin-bottom: 8px; color: var(--primary-dark)">🎯 Loyalty Card Stamp (${S.clientStempel}/10)</div>
    <div class="stempel-grid">${bulatanHtml}</div>
    ${tombolKlaimHtml}
  `;

  $('nb-nama').parentNode.appendChild(div);
}

// ==================== LOGIKA KALKULASI REWARD DISKON GRATIS 5KG ====================
function klaimRewardGratis() {
  const itemKiloan = S.cart.find(item => item.satuan === 'kg');
  if (!itemKiloan) {
    const cfg = swalColors();
    Swal.fire({
      icon: 'warning',
      title: 'Keranjang Kosong',
      text: 'Gagal mengklaim! Keranjang belanja wajib diisi minimal 1 jenis layanan kiloan (kg) terlebih dahulu.',
      customClass: premiumSwalClass(),
      buttonsStyling: false,
      background: cfg.background,
      color: cfg.color
    });
    return;
  }

  S.klaimGratis = !S.klaimGratis;
  const btn = $('btn-klaim-stempel');
  
  if (S.klaimGratis) {
    btn.textContent = '❌ Batalkan Klaim';
    btn.className = 'btn btn-sm btn-danger';
    
    const hargaPerKg = itemKiloan.harga;
    const jumlahKgDiNota = itemKiloan.qty;
    const kgYangDigratiskan = Math.min(5, jumlahKgDiNota); 
    const totalPotonganGratis = kgYangDigratiskan * hargaPerKg;

    $('nb-diskon').value = totalPotonganGratis;
    toast('Diskon reward loyalty card otomatis terpasang!', 'success');
  } else {
    btn.textContent = 'Gunakan Gratis';
    btn.className = 'btn btn-sm btn-warning';
    $('nb-diskon').value = 0;
  }
  
  hitungTotal();
}

// ==================== INTERAKSI INTERAKTIF SCAN QRIS / TRANSFER BSI ====================
function toggleMetodeBayarDetail() {
  const metode = $('nb-metode').value;
  const box = $('nb-metode-detail-box');
  if (!box) return;

  if (metode === 'tunai') {
    box.style.display = 'none';
    box.innerHTML = '';
    return;
  }

  box.style.display = 'block';

  if (metode === 'qris') {
    const urlGambarQrisToko = "assets/img/qris-toko.png"; 
    box.innerHTML = `
      <div style="font-weight:700; font-size:12px; color:var(--text); margin-bottom:6px;">📱 SCAN QRIS BERKAH LAUNDRY</div>
      <img src="${urlGambarQrisToko}" style="width:180px; height:180px; max-width:100%; max-height:100%; object-fit: contain !important; border-radius:8px; border:2px solid #cbd5e1; background:white; padding:4px;" alt="QRIS Toko">
      <div style="font-size:11px; color:var(--text-secondary); margin-top:4px;">Pastikan nominal bayar sesuai dengan total transaksi</div>
    `;
  } else if (metode === 'transfer') {
    const nomorRekeningBsi = "7338892947"; 
    const atasNamaRekening = "ARI DONI OR LILY PRATIWI";
    box.innerHTML = `
      <div style="font-weight:700; font-size:12px; color:var(--text); margin-bottom:4px;">🏦 TRANSFER BANK BSI</div>
      <div style="font-size:16px; font-weight:800; color:var(--primary); letter-spacing:0.5px; margin:4px 0;">${nomorRekeningBsi}</div>
      <div style="font-size:12px; font-weight:600; color:var(--text);">An. ${atasNamaRekening}</div>
      <div style="font-size:11px; color:var(--text-secondary); margin-top:4px;">Mohon kirimkan bukti transfer ke kasir setelah berhasil</div>
    `;
  }
}

document.addEventListener('click', e => {
  if ($('nb-nama') && !e.target.closest('#nb-nama') && !e.target.closest('#plg-suggestions')) {
    $('plg-suggestions').style.display = 'none';
  }
});

async function openLayananPicker() {
  openModal('modal-layanan-picker');
  renderLayananPicker(S.layananList);
}

async function loadLayananList() {
  const r = await api('api/data.php?modul=layanan&action=list');
  if (r.success) S.layananList = r.data;
}

function renderLayananPicker(list) {
  const grid = $('layanan-picker-grid');
  if(!grid) return;
  if (!list.length) { grid.innerHTML = '<p style="text-align:center;color:var(--text-secondary)">Tidak ada layanan</p>'; return; }
  grid.innerHTML = list.map(l => `
    <div class="layanan-card" onclick="selectLayanan(${JSON.stringify(l).replace(/"/g,'&quot;')})">
      <div class="lname">${escHtml(l.nama_layanan)}</div>
      <div class="lprice">${fmt(l.harga)}</div>
      <div class="lmeta">per ${l.satuan} • Est. ${l.estimasi_jam}jam</div>
    </div>`).join('');
}

function filterLayananPicker(q) {
  const f = S.layananList.filter(l => l.nama_layanan.toLowerCase().includes(q.toLowerCase()));
  renderLayananPicker(f);
}

function selectLayanan(layanan) {
  S.currentLayanan = layanan;
  closeModal('modal-layanan-picker');
  
  $('qty-modal-title').textContent = 'Jumlah ' + layanan.satuan;
  $('qty-layanan-name').textContent = layanan.nama_layanan;
  $('qty-input').value = '1';
  $('qty-input').step = layanan.satuan === 'kg' ? '0.5' : '1';
  $('qty-satuan').textContent = layanan.satuan;
  $('qty-harga').textContent = fmt(layanan.harga) + '/' + layanan.satuan;
  $('qty-catatan').value = '';
  updateQtySubtotal();
  openModal('modal-qty');
}

function changeQtyModal(delta) {
  const inp = $('qty-input');
  const val = parseFloat(inp.value) + delta;
  if (val > 0) { inp.value = val; updateQtySubtotal(); }
}

if ($('qty-input')) {
  $('qty-input').addEventListener('input', updateQtySubtotal);
}

function updateQtySubtotal() {
  if (!S.currentLayanan) return;
  const qty = parseFloat($('qty-input').value) || 0;
  const sub = qty * parseFloat(S.currentLayanan.harga);
  $('qty-subtotal').textContent = fmt(sub);
}

function addToCart() {
  const l = S.currentLayanan;
  const qty = parseFloat($('qty-input').value) || 0;
  if (qty <= 0) { toast('Jumlah harus > 0', 'error'); return; }
  
  S.cart.push({
    layanan_id: l.id,
    nama_layanan: l.nama_layanan,
    satuan: l.satuan,
    harga: parseFloat(l.harga),
    qty: qty,
    subtotal: qty * parseFloat(l.harga),
    catatan: $('qty-catatan').value,
  });
  
  closeModal('modal-qty');
  renderCart();
  toast(l.nama_layanan + ' ditambahkan', 'success');
}

function renderCart() {
  const el = $('cart-items');
  const empty = $('cart-empty');
  if(!el) return;
  
  if (!S.cart.length) {
    empty.style.display = '';
    $('nb-summary').style.display = 'none';
    el.querySelectorAll('.cart-item').forEach(e => e.remove());
    return;
  }
  
  empty.style.display = 'none';
  $('nb-summary').style.display = 'block';
  el.querySelectorAll('.cart-item').forEach(e => e.remove());
  
  S.cart.forEach((item, idx) => {
    const div = document.createElement('div');
    div.className = 'cart-item';
    div.innerHTML = `
      <div class="cart-item-info">
        <div class="cart-item-name">${escHtml(item.nama_layanan)}</div>
        <div class="cart-item-sub">${item.qty} ${item.satuan} × ${fmt(item.harga)} = <strong>${fmt(item.subtotal)}</strong></div>
        ${item.catatan ? `<div style="font-size:11px;color:var(--primary);font-style:italic">${escHtml(item.catatan)}</div>` : ''}
      </div>
      <div class="cart-item-actions">
        <button class="cart-remove" onclick="removeCart(${idx})">🗑️</button>
      </div>`;
    el.insertBefore(div, empty);
  });
  
  if (S.klaimGratis) {
    S.klaimGratis = false;
    $('nb-diskon').value = 0;
    renderStempelIndicator();
  }
  
  hitungTotal();
}

// Menghapus item dari keranjang belanja
function removeCart(idx) {
  S.cart.splice(idx, 1);
  renderCart();
}

let totalNota = 0;
function hitungTotal() {
  const sub = S.cart.reduce((a, b) => a + b.subtotal, 0);
  const diskon = parseFloat($('nb-diskon').value) || 0;
  totalNota = sub - diskon;
  $('nb-subtotal').textContent = fmt(sub);
  $('nb-total').textContent = fmt(totalNota);
  hitungKembalian();
}

function hitungKembalian() {
  const bayar = parseFloat($('nb-bayar').value) || 0;
  const kembalian = Math.max(0, bayar - totalNota);
  $('nb-kembalian').value = kembalian > 0 ? fmt(kembalian) : 'Rp 0';
}

function toggleDp() {
  const status = $('nb-status-bayar').value;
  $('nb-bayar-row').style.display = status === 'lunas' ? '' : 'none';
  $('nb-dp-row').style.display = status === 'dp' ? '' : 'none';
}

async function simpanNota() {
  const nama = $('nb-nama').value.trim();
  if (!nama) { toast('Nama pelanggan wajib diisi', 'error'); return; }
  if (!S.cart.length) { toast('Tambahkan minimal 1 layanan', 'error'); return; }
  
  const statusBayar = $('nb-status-bayar').value;
  const data = {
    nama_pelanggan: nama,
    telepon: $('nb-telepon').value,
    pelanggan_id: $('nb-pelanggan-id').value || 0,
    items: S.cart,
    diskon: parseFloat($('nb-diskon').value) || 0,
    catatan: $('nb-catatan').value,
    metode_bayar: $('nb-metode').value,
    status_bayar: statusBayar,
    bayar: statusBayar === 'lunas' ? (parseFloat($('nb-bayar').value) || totalNota) : 0,
    dp_bayar: statusBayar === 'dp' ? (parseFloat($('nb-dp').value) || 0) : 0,
    klaim_gratis: S.klaimGratis
  };
  
  const r = await apiPost('api/nota.php?action=buat', data);
  
  if (r.success) {
    const nota = r.data;
    toast('Nota ' + nota.nomor_nota + ' berhasil dibuat!', 'success');
    closeModal('modal-nota-baru');
    S.cart = [];
    loadStats();
    loadDashboardNota();
    if (S.page === 'nota') loadNota();
    
    window.open(`print.php?id=${nota.nota_id}`, '_blank');
    
    const tlp = nota.telepon || $('nb-telepon').value;
    if (tlp) {
      let nomor = tlp.replace(/^0/, '62');
      let pesan = `An. *${nota.nama_pelanggan || nama}* No Nota: *${nota.nomor_nota}* Total: ${fmt(nota.total)}\nCek status: ${window.location.origin}/index.php?tracking=${nota.nomor_nota}`;
      let url = `https://wa.me/${nomor}?text=${encodeURIComponent(pesan)}`;
      setTimeout(() => { window.open(url, '_blank'); }, 800);
    }
  } else {
    toast(r.message || 'Gagal membuat nota', 'error');
  }
}

// ==================== PELANGGAN ====================
async function loadPelanggan() {
  const el = $('plg-list');
  if(!el) return;
  el.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  const cari = $('plg-search')?.value || '';
  const r = await api(`api/data.php?modul=pelanggan&action=list&cari=${encodeURIComponent(cari)}`);
  
  if (!r.success || !r.data?.length) {
    el.innerHTML = '<div class="empty-state"><div class="es-icon">👥</div><h3>Belum ada pelanggan</h3></div>';
    return;
  }
  
  el.innerHTML = r.data.map(p => `
    <div class="plg-item" onclick="openDetailPelanggan(${p.id})">
      <div class="plg-avatar">${p.nama.charAt(0).toUpperCase()}</div>
      <div class="plg-info">
        <div class="plg-name">${escHtml(p.nama)}</div>
        <div class="plg-meta">${p.kode_pelanggan} ${p.telepon ? '• ' + p.telepon : ''} ${p.total_transaksi > 0 ? ` • ${p.total_transaksi}x transaksi` : ''}</div>
        <div class="plg-meta" style="color: var(--primary); font-weight: 600;">🎫 Total Stamp: ${p.total_stempel || 0}/10</div>
        ${p.alamat ? `<div class="plg-meta">📍 ${escHtml(p.alamat)}</div>` : ''}
      </div>
      <button class="btn btn-sm btn-outline" onclick="event.stopPropagation();openFormPelanggan(${JSON.stringify(p).replace(/"/g,'&quot;')})">Edit</button>
    </div>`).join('');
}

// ✅ SELESAI DIUBAH: Mengoreksi tumpang tindih nama fungsi duplikat kata Form
function openFormPelanggan(p=null) {
  $('form-plg-title').textContent = p ? 'Edit Pelanggan' : 'Tambah Pelanggan';
  $('fp-id').value = p?.id || '';
  $('fp-nama').value = p?.nama || '';
  $('fp-telepon').value = p?.telepon || '';
  $('fp-alamat').value = p?.alamat || '';
  $('fp-email').value = p?.email || '';
  $('fp-catatan').value = p?.catatan || '';
  openModal('modal-form-pelanggan');
}

async function openDetailPelanggan(id) {
  openModal('modal-detail-nota');
  $('detail-nota-title').textContent = 'Detail Pelanggan';
  $('detail-nota-body').innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  $('detail-nota-footer').innerHTML = '';
  
  const r = await api(`api/data.php?modul=pelanggan&action=riwayat&id=${id}`);
  $('detail-nota-body').innerHTML = r.success && r.data?.length
    ? `<h4 style="margin-bottom:12px;color:var(--text-secondary)">Riwayat Transaksi (${r.data.length})</h4>` + r.data.map(renderNotaItem).join('')
    : '<div class="empty-state"><div class="es-icon">📭</div><h3>Belum ada transaksi</h3></div>';
}

async function simpanPelanggan() {
  const data = {
    id: $('fp-id').value,
    nama: $('fp-nama').value.trim(),
    telepon: $('fp-telepon').value,
    alamat: $('fp-alamat').value,
    email: $('fp-email').value,
    catatan: $('fp-catatan').value,
  };
  if (!data.nama) { toast('Nama wajib diisi', 'error'); return; }
  
  const r = await apiPost('api/data.php?modul=pelanggan&action=simpan', data);
  if (r.success) {
    toast(r.message, 'success');
    closeModal('modal-form-pelanggan');
    loadPelanggan();
    loadLayananList();
  } else {
    toast(r.message || 'Gagal', 'error');
  }
}

// ==================== KAS ====================
async function loadKas() {
  const el = $('kas-list');
  if(!el) return;
  el.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  const r = await api(`api/data.php?modul=kas&action=list&tanggal=${S.tanggal}`);
  if (!r.success) return;
  const d = r.data;
  
  $('kas-masuk').textContent = fmtShort(d.summary?.masuk||0);
  $('kas-keluar').textContent = fmtShort(d.summary?.keluar||0);
  
  if (!d.list?.length) {
    el.innerHTML = '<div class="empty-state"><div class="es-icon">💰</div><h3>Belum ada transaksi kas</h3></div>';
    return;
  }
  el.innerHTML = `<div class="card"><div class="card-body">` +
    d.list.map(k => `
      <div class="kas-item">
        <div class="kas-dot ${k.jenis}"></div>
        <div class="kas-item-info">
          <div class="kas-item-desc">${escHtml(k.keterangan||k.kategori)}</div>
          <div class="kas-item-time">${new Date(k.tanggal).toLocaleString('id-ID', {hour:'2-digit',minute:'2-digit'})} • ${k.kasir_nama||'-'}</div>
        </div>
        <div class="kas-item-amount ${k.jenis}">${k.jenis==='masuk'?'+':'-'} ${fmt(k.jumlah)}</div>
      </div>`).join('') + `</div></div>`;
}

function openKasForm(jenis) {
  $('kf-jenis').value = jenis;
  $('kas-form-title').textContent = jenis === 'masuk' ? '💵 Setor Kas Masuk' : '💸 Catat Kas Keluar';
  $('kf-jumlah').value = '';
  $('kf-keterangan').value = '';
  openModal('modal-kas-form');
}

async function simpanKas() {
  const data = {
    typeFix: $('kf-jenis').value,
    jumlah: $('kf-jumlah').value,
    kategori: $('kf-kategori').value,
    keterangan: $('kf-keterangan').value,
  };
  if (!data.jumlah) { toast('Jumlah wajib diisi', 'error'); return; }
  
  const r = await apiPost('api/data.php?modul=kas&action=setor', data);
  if (r.success) {
    toast(r.message, 'success');
    closeModal('modal-kas-form');
    loadKas();
    loadStats();
  } else {
    toast(r.message || 'Gagal', 'error');
  }
}

// ==================== PENGELUARAN ====================
async function loadPengeluaran() {
  const el = $('pgl-list');
  if(!el) return;
  el.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  const r = await api(`api/pengeluaran.php?action=list&tanggal=${S.tanggal}`);
  if (!r.success) return;
  
  $('pgl-total').textContent = `Total pengeluaran hari ini: ${fmt(r.data.total)}`;
  if (!r.data.list?.length) {
    el.innerHTML = '<div class="empty-state"><div class="es-icon">📤</div><h3>Belum ada pengeluaran</h3></div>';
    return;
  }
  el.innerHTML = r.data.list.map(p => `
    <div class="card" style="margin-bottom:8px">
      <div class="card-body" style="padding:12px 14px">
        <div style="display:flex;justify-content:space-between;align-items:center">
          <div>
            <div style="font-weight:600">${escHtml(p.nama)}</div>
            <div style="font-size:12px;color:var(--text-secondary)">${p.kategori} ${p.keterangan ? '• '+p.keterangan : ''}</div>
          </div>
          <div>
            <div style="font-weight:700;color:var(--danger)">${fmt(p.jumlah)}</div>
            <button class="btn btn-sm btn-danger" style="margin-top:4px" onclick="hapusPengeluaran(${p.id})">Hapus</button>
          </div>
        </div>
      </div>
    </div>`).join('');
}

function openFormPengeluaran(p=null) {
  $('pf-id').value = p?.id || '';
  $('pf-nama').value = p?.nama || '';
  $('pf-jumlah').value = p?.jumlah || '';
  $('pf-kategori').value = p?.kategori || 'operasional';
  $('pf-keterangan').value = p?.keterangan || '';
  $('pf-tanggal').value = p?.tanggal || S.tanggal;
  openModal('modal-pengeluaran-form');
}

async function simpanPengeluaran() {
  const data = {
    id: $('pf-id').value,
    nama: $('pf-nama').value.trim(),
    jumlah: $('pf-jumlah').value,
    kategori: $('pf-kategori').value,
    keterangan: $('pf-keterangan').value,
    tanggal: $('pf-tanggal').value,
  };
  if (!data.nama || !data.jumlah) { toast('Nama dan jumlah wajib diisi', 'error'); return; }
  
  const r = await apiPost('api/data.php?modul=pengeluaran&action=simpan', data);
  if (r.success) {
    toast(r.message, 'success');
    closeModal('modal-pengeluaran-form');
    loadPengeluaran();
  } else {
    toast(r.message || 'Gagal', 'error');
  }
}

// PREMIUM DESIGN: Fungsi hapus pengeluaran operasional via SweetAlert2 kustom
async function hapusPengeluaran(id) {
  const cfg = swalColors();
  const result = await Swal.fire({
    title: 'Hapus Log Pengeluaran?',
    text: 'Data anggaran pengeluaran toko yang dihapus tidak dapat dipulihkan!',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Ya, Hapus!',
    cancelButtonText: 'Batal',
    customClass: premiumSwalClass(),
    buttonsStyling: false,
    background: cfg.background,
    color: cfg.color
  });

  if (!result.isConfirmed) return;

  const r = await api('api/data.php?modul=pengeluaran&action=hapus', { 
    method:'POST', 
    body: new URLSearchParams({id}) 
  });
  
  if (r.success) { 
    toast('Data pengeluaran berhasil dihapus', 'success'); 
    loadPengeluaran(); 
  }
}

// ==================== LAYANAN ADMIN ====================
async function loadLayananAdmin() {
  const el = $('layanan-admin-list');
  if(!el) return;
  el.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  const r = await api('api/data.php?modul=layanan&action=semua');
  if (!r.success || !r.data?.length) {
    el.innerHTML = '<div class="empty-state"><div class="es-icon">🛁</div><h3>Belum ada layanan</h3></div>';
    return;
  }
  el.innerHTML = r.data.map(l => `
    <div class="card" style="margin-bottom:8px">
      <div class="card-body" style="padding:12px 14px">
        <div style="display:flex;gap:10px;align-items:center">
          <div style="flex:1">
            <div style="font-weight:700;font-size:15px">${escHtml(l.nama_layanan)}</div>
            <div style="font-size:12px;color:var(--text-secondary)">${l.kategori.replace('_',' ')} • per ${l.satuan}</div>
            <div style="font-size:14px;color:var(--primary);font-weight:700;margin-top:4px">${fmt(l.harga)}</div>
          </div>
          <div style="display:flex;gap:6px">
            <span style="font-size:11px;padding:3px 8px;border-radius:99px;background:${l.status==='aktif'?'#dcfce7':'#fee2e2'};color:${l.status==='aktif'?'#15803d':'#b91c1c'};font-weight:600">${l.status}</span>
          </div>
        </div>
        <div style="display:flex;gap:6px;margin-top:10px">
          <button class="btn btn-sm btn-outline" style="flex:1" onclick="openFormLayanan(${JSON.stringify(l).replace(/"/g,'&quot;')})">✏️ Edit</button>
          <button class="btn btn-sm btn-danger" onclick="hapusLayanan(${l.id})">🗑️</button>
        </div>
      </div>
    </div>`).join('');
}

function openFormLayanan(l = null) {
  $('lf-id').value = l?.id || '';
  $('lf-form-title').textContent = l ? 'Edit Layanan' : 'Tambah Layanan';
  $('lf-nama').value = l?.nama_layanan || '';
  $('lf-kategori').value = l?.kategori || 'kiloan'; 
  $('lf-satuan').value = l?.satuan || 'kg';
  $('lf-harga').value = parseFloat(l?.harga) || ''; 
  $('lf-estimasi').value = l?.estimasi_jam || 24;
  $('lf-deskripsi').value = l?.deskripsi || '';
  openModal('modal-layanan-form');
}

async function simpanLayanan() {
  let hargaRaw = $('lf-harga').value;
  let hargaBersih = parseFloat(hargaRaw.replace(',', '.')); 

  const data = {
    id: $('lf-id').value,
    nama_layanan: $('lf-nama').value.trim(),
    kategori: $('lf-kategori').value, 
    satuan: $('lf-satuan').value,
    harga: hargaBersih, 
    estimasi_jam: $('lf-estimasi').value,
    deskripsi: $('lf-deskripsi').value,
    status: 'aktif',
  };

  if (!data.nama_layanan || isNaN(data.harga)) { 
      toast('Nama dan harga harus diisi dengan benar', 'error'); 
      return; 
  }
  
  const r = await apiPost('api/data.php?modul=layanan&action=simpan', data);
  if (r.success) {
    toast(r.message, 'success');
    closeModal('modal-layanan-form');
    loadLayananAdmin();
    loadLayananList();
  } else {
    toast(r.message || 'Gagal', 'error');
  }
}

// PREMIUM DESIGN: Fungsi nonaktifkan layanan via SweetAlert2 kustom
async function hapusLayanan(id) {
  const cfg = swalColors();
  const result = await Swal.fire({
    title: 'Nonaktifkan Layanan?',
    text: 'Layanan ini tidak akan muncul lagi di picker kasir saat membuat nota baru.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Ya, Nonaktifkan!',
    cancelButtonText: 'Batal',
    customClass: premiumSwalClass(),
    buttonsStyling: false,
    background: cfg.background,
    color: cfg.color
  });

  if (!result.isConfirmed) return;

  const r = await api('api/data.php?modul=layanan&action=hapus', { 
    method:'POST', 
    body: new URLSearchParams({id}) 
  });
  
  if (r.success) { 
    toast('Layanan berhasil dinonaktifkan', 'success'); 
    loadLayananAdmin(); 
    loadLayananList(); 
  }
}

// ==================== STATISTIK ====================
async function loadStatistik() {
  const range = S.statRange || 'today';
  const r = await api(`api/nota.php?action=statistik&tanggal=${S.tanggal}&range=${range}`);
  if (!r.success) return;
  const d = r.data;

  $('ss-nota').textContent = d.hari?.total_nota || 0;
  $('ss-omzet').textContent = fmtShort(d.hari?.omzet || 0);
  $('ss-plg').textContent = d.total_pelanggan || 0;
  $('ss-kas').textContent = fmtShort(d.kas?.masuk || 0);
  
  const statusLabel = { diterima:'📥 Diterima', proses:'⚙️ Proses', selesai:'✅ Selesai', diambil:'🏠 Diambil', batal:'❌ Batal' };
  const statusEl = $('stat-status-list');
  if (statusEl) {
    if (d.per_status?.length) {
      const total = d.per_status.reduce((a,b) => a + parseInt(b.total), 0);
      statusEl.innerHTML = d.per_status.map(s => `
        <div style="margin-bottom:12px">
          <div style="display:flex;justify-content:space-between;margin-bottom:4px">
            <span style="font-size:13px">${statusLabel[s.status]||s.status}</span>
            <span style="font-weight:700">${s.total}</span>
          </div>
          <div class="progress-bar"><div class="progress-fill" style="width:${(s.total/total*100).toFixed(0)}%"></div></div>
        </div>`).join('');
    } else {
      statusEl.innerHTML = '<p style="text-align:center;color:var(--text-secondary);padding:16px">Belum ada data</p>';
    }
  }
  
  const dari = S.tanggal.slice(0,7) + '-01';
  const lr = await api(`api/data.php?modul=laporan&action=layanan_populer&dari=${dari}&sampai=${S.tanggal}`);
  const layEl = $('stat-layanan-list');
  if (layEl) {
    if (lr.success && lr.data?.length) {
      layEl.innerHTML = lr.data.map((l,i) => `
        <div style="display:flex;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid var(--border)">
          <div style="width:24px;height:24px;border-radius:50%;background:var(--primary);color:white;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0">${i+1}</div>
          <div style="flex:1">
            <div style="font-weight:600;font-size:13px">${escHtml(l.nama_layanan)}</div>
            <div style="font-size:11px;color:var(--text-secondary)">${l.frekuensi}x • ${Number(l.total_qty).toFixed(1)} total</div>
          </div>
          <div style="font-weight:700;color:var(--primary);font-size:14px">${fmtShort(l.total_omzet)}</div>
        </div>`).join('');
    } else {
      layEl.innerHTML = '<p style="text-align:center;color:var(--text-secondary);padding:16px">Belum ada data bulan ini</p>';
    }
  }
}

function setStatDate(period) {
  S.statRange = period;
  document.querySelectorAll('.date-chip').forEach((c,i) => 
    c.classList.toggle('active', ['today','week','month'][i] === period)
  );
  loadStatistik();
}

// ==================== SCAN / CARI ====================
// Inisialisasi streaming modul lensa video kamera live 
function openModalScanKamera() {
  openModal('modal-scan');
  
  S.html5QrcodeScanner = new Html5Qrcode("reader");
  
  const qrCodeSuccessCallback = (decodedText, decodedResult) => {
    tutupModalScanKamera();
    
    let nomorNota = decodedText;
    if (decodedText.includes('tracking=')) {
      const urlParams = new URLSearchParams(decodedText.split('?')[1]);
      nomorNota = urlParams.get('tracking');
    }
    
    $('scan-nomor').value = nomorNota;
    openDetailNotaByNomor(nomorNota);
  };

  const config = { fps: 10, qrbox: { width: 250, height: 250 } };

  S.html5QrcodeScanner.start(
    { facingMode: "environment" }, 
    config, 
    qrCodeSuccessCallback
  ).catch(err => {
    console.log("Gagal akses hardware kamera: ", err);
    toast("Akses izin kamera ditolak", "error");
  });
}

// Pemutusan hubungan sensor lensa kamera saat modal tertutup
function tutupModalScanKamera() {
  if (S.html5QrcodeScanner && S.html5QrcodeScanner.isScanning) {
    S.html5QrcodeScanner.stop().then(() => {
      S.html5QrcodeScanner.clear();
      closeModal('modal-scan');
    }).catch(err => {
      closeModal('modal-scan');
    });
  } else {
    closeModal('modal-scan');
  }
}

function cariNota() {
  const nomor = $('scan-nomor').value.trim();
  if (!nomor) { toast('Masukkan nomor nota', 'error'); return; }
  tutupModalScanKamera(); // Tutup kamera jika admin memilih opsi ketik manual
  openDetailNotaByNomor(nomor);
}

async function openDetailNotaByNomor(nomor) {
  openModal('modal-detail-nota');
  $('detail-nota-title').textContent = 'Detail Nota';
  $('detail-nota-body').innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  $('detail-nota-footer').innerHTML = '';
  
  const r = await api(`api/nota.php?action=detail&nomor=${encodeURIComponent(nomor)}`);
  if (!r.success) {
    $('detail-nota-body').innerHTML = `<div class="empty-state"><div class="es-icon">❌</div><h3>Nota Tidak Ditemukan</h3><p>${r.message}</p></div>`;
    return;
  }
  await openDetailNota(r.data.id);
}

// ==================== HELPERS ====================
function changeTanggal(val) {
  S.tanggal = val;
  loadNota();
  loadStats();
  loadDashboardNota();
}

// Fungsi konversi sanitasi teks string HTML aman 
function escHtml(s) {
  return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function escJs(s) {
  return String(s||'').replace(/'/g,"\\'").replace(/\n/g,'\\n');
}

// ==================== PENGATURAN ====================
async function simpanPengaturan() {
    const namaLengkap = document.getElementById('setting-nama')?.value.trim();
    const namaToko = document.getElementById('setting-nama-toko')?.value.trim();
    const username = document.getElementById('setting-username')?.value.trim();
    const password = document.getElementById('setting-password')?.value;
    const passwordConfirm = document.getElementById('setting-password-confirm')?.value;
    
    if (!namaLengkap) { toast('Nama lengkap wajib diisi', 'error'); return; }
    if (!namaToko) { toast('Nama aplikasi wajib diisi', 'error'); return; }
    if (!username) { toast('Username wajib diisi', 'error'); return; }
    
    if (password && password !== passwordConfirm) {
        toast('Konfirmasi password tidak cocok', 'error');
        return;
    }
    
    const data = {
        nama: namaLengkap,
        nama_toko: namaToko,
        username: username,
        password: password || null
    };
    
    const r = await apiPost('api/setting.php', data);
    
    if (r.success) {
        toast('Pengaturan berhasil disimpan', 'success');
        document.getElementById('header-title').textContent = namaToko;
        document.title = namaToko;
        
        setTimeout(() => {
            location.reload();
        }, 1500);
    } else {
        toast(r.message || 'Gagal menyimpan pengaturan', 'error');
    }
}

// Expose semua fungsi ke window global
window.switchPage = switchPage;
window.setFilter = setFilter;
window.changeTanggal = changeTanggal;
window.openModal = openModal;
window.closeModal = closeModal;
window.openFormNotaBaru = openFormNotaBaru;
window.searchPelangganAutocomplete = searchPelangganAutocomplete;
window.selectPelanggan = selectPelanggan;
window.openLayananPicker = openLayananPicker;
window.filterLayananPicker = filterLayananPicker;
window.selectLayanan = selectLayanan;
window.changeQtyModal = changeQtyModal;
window.addToCart = addToCart;
window.removeCart = removeCart;
window.hitungTotal = hitungTotal;
window.hitungKembalian = hitungKembalian;
window.toggleDp = toggleDp;
window.simpanNota = simpanNota;
window.openFormPelanggan = openFormPelanggan; // Terbuka selaras dengan trigger onclick HTML
window.openDetailPelanggan = openDetailPelanggan;
window.simpanPelanggan = simpanPelanggan;
window.openKasForm = openKasForm;
window.simpanKas = simpanKas;
window.openFormPengeluaran = openFormPengeluaran;
window.simpanPengeluaran = simpanPengeluaran;
window.hapusPengeluaran = hapusPengeluaran;
window.openFormLayanan = openFormLayanan;
window.simpanLayanan = simpanLayanan;
window.hapusLayanan = hapusLayanan;
window.setStatDate = setStatDate;
window.cariNota = cariNota;
window.doLogout = doLogout;
window.debounce = debounce;
window.loadNota = loadNota;
window.loadPelanggan = loadPelanggan;
window.openDetailNota = openDetailNota;
window.updateStatus = updateStatus;
window.downloadQR = downloadQR;
window.toggleDarkMode = toggleDarkMode;
window.simpanPengaturan = simpanPengaturan;
window.klaimRewardGratis = klaimRewardGratis;
window.toggleMetodeBayarDetail = toggleMetodeBayarDetail;
window.prosesAmbilPelunasan = prosesAmbilPelunasan;
window.toggleMetodeAmbilDetail = toggleMetodeAmbilDetail;
window.openModalScanKamera = openModalScanKamera;
window.tutupModalScanKamera = tutupModalScanKamera;