<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'includes/config.php';

$namaToko = getPengaturan('nama_toko', 'Berkah Laundry');
$warna    = getPengaturan('warna_tema', '#0ea5a0');
$user     = cekLogin() ? getUserLogin() : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($namaToko) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #f0f4f8; }
        .login-box { max-width: 350px; margin: 100px auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .login-box h2 { text-align: center; margin-bottom: 20px; color: <?= $warna ?>; }
        input { width: 100%; padding: 10px; margin: 8px 0; border: 1px solid #ddd; border-radius: 6px; }
        button { width: 100%; padding: 12px; background: <?= $warna ?>; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 16px; }
        .app { display: none; }
        .header { background: <?= $warna ?>; color: white; padding: 15px; text-align: center; }
        .container { padding: 20px; }
        .btn { display: inline-block; padding: 10px 20px; margin: 5px; background: <?= $warna ?>; color: white; text-decoration: none; border-radius: 6px; cursor: pointer; }
        .error { color: red; text-align: center; margin-top: 10px; }
    </style>
</head>
<body>

<!-- LOGIN SECTION -->
<div id="loginSection" class="login-box" <?= $user ? 'style="display:none"' : '' ?>>
    <h2><?= htmlspecialchars($namaToko) ?></h2>
    <input type="text" id="username" placeholder="Username">
    <input type="password" id="password" placeholder="Password">
    <button onclick="login()">Login</button>
    <div id="loginError" class="error"></div>
</div>

<!-- MAIN APP -->
<div id="mainApp" class="app" <?= !$user ? 'style="display:none"' : '' ?>>
    <div class="header">
        <h2><?= htmlspecialchars($namaToko) ?></h2>
        <p>Selamat datang, <?= htmlspecialchars($user['nama'] ?? 'User') ?></p>
    </div>
    <div class="container">
        <button class="btn" onclick="loadNota()">📋 Lihat Nota</button>
        <button class="btn" onclick="openNotaBaru()">➕ Nota Baru</button>
        <button class="btn" onclick="logout()">🚪 Logout</button>
        <div id="content" style="margin-top: 20px;">
            <p>Pilih menu di atas</p>
        </div>
    </div>
</div>

<script>
async function api(url, opts = {}) {
    try {
        const r = await fetch(url, opts);
        return await r.json();
    } catch(e) {
        return { success: false, message: 'Koneksi error' };
    }
}

async function login() {
    const username = document.getElementById('username').value.trim();
    const password = document.getElementById('password').value;
    
    if (!username || !password) {
        document.getElementById('loginError').textContent = 'Username dan password wajib diisi';
        return;
    }
    
    const r = await api('api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'login', username, password })
    });
    
    if (r.success) {
        location.reload();
    } else {
        document.getElementById('loginError').textContent = r.message;
    }
}

async function logout() {
    await api('api/auth.php?action=logout');
    location.reload();
}

async function loadNota() {
    const content = document.getElementById('content');
    content.innerHTML = '<p>Loading...</p>';
    
    const r = await api('api/nota.php?action=list&limit=10');
    
    if (!r.success || !r.data?.nota?.length) {
        content.innerHTML = '<p>Belum ada nota</p>';
        return;
    }
    
    let html = '<ul style="list-style:none">';
    r.data.nota.forEach(n => {
        html += `<li style="padding:10px;margin:5px 0;background:white;border-radius:6px">
                    <strong>${n.nomor_nota}</strong> - ${n.nama_pelanggan} - Rp ${Number(n.total).toLocaleString()}
                </li>`;
    });
    html += '</ul>';
    content.innerHTML = html;
}

function openNotaBaru() {
    document.getElementById('content').innerHTML = `
        <div style="background:white;padding:20px;border-radius:8px">
            <h3>Buat Nota Baru</h3>
            <input type="text" id="nama" placeholder="Nama Pelanggan" style="width:100%;padding:8px;margin:5px 0"><br>
            <input type="text" id="telepon" placeholder="Telepon" style="width:100%;padding:8px;margin:5px 0"><br>
            <button onclick="simpanNotaCepat()" class="btn">Simpan</button>
        </div>
    `;
}

async function simpanNotaCepat() {
    const nama = document.getElementById('nama').value;
    if (!nama) { alert('Nama wajib diisi'); return; }
    
    const r = await api('api/nota.php?action=buat', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            nama_pelanggan: nama,
            telepon: document.getElementById('telepon').value,
            items: [{ layanan_id: 1, nama_layanan: 'Cuci Kering', satuan: 'kg', qty: 1, harga: 5000 }],
            metode_bayar: 'tunai',
            status_bayar: 'lunas'
        })
    });
    
    if (r.success) {
        alert('Nota berhasil dibuat: ' + r.data.nomor_nota);
        loadNota();
    } else {
        alert('Gagal: ' + r.message);
    }
}
</script>

</body>
</html>