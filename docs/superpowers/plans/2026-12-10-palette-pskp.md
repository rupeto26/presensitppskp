# Palet Logo PSKP Implementation Plan

> Implementasi oleh Codex CLI; supervisor (Claude) memverifikasi dan commit.

**Goal:** Seluruh aplikasi memakai palet logo Ditjen PSKP (DESIGN.md "Palet logo Ditjen PSKP (v5)").
**Architecture:** Ubah token `:root` di `resources/css/app.css`, ganti semua warna keras di CSS/Blade/JS ke token; tambah token baru (`--primary`, `--primary-hover`, `--link`, `--accent`, `--nav-text`, `--danger-bg`). Tidak ada perubahan struktur/fungsi.
**Spec:** DESIGN.md v5 (menang atas warna di bagian sebelumnya bila bertentangan).

## Global Constraints
- Nilai warna persis dari tabel v5. Tidak boleh ada sisa `#2a3f54`, `#337ab7`, `#0066cc`, `#3b9be0`, `#7db8f0`, `#0b2540`, `#eaf2fd`, `#9db6d3`, `#000000` sebagai latar panel di `resources/`.
- Emas tidak pernah jadi warna teks di latar terang.
- Tanpa paket baru, tanpa em dash; SVG peta tidak diubah (warna titik diatur lewat CSS filter/opacity atau canvas; bila SVG putih, gunakan canvas/`mask`/`filter` agar tampil emas).

## Review Focus
1. Pesan error login dan validasi form tetap jelas dibedakan dari tombol merah (kotak + ikon + teks).
2. Fokus keyboard terlihat di sidebar arang (emas) dan di latar terang (merah tua).
3. Rekap tabel dan kartu HP: baris, badge status, tombol Unduh/Filter tetap terbaca.
4. Panel presensi: teks status lokasi/kamera tetap terbaca di arang; oval wajah tetap terlihat.
5. Login: penanda kantor merah tetap terlihat di antara titik emas; sorotan emas tidak membuat teks judul sulit dibaca.

### Task 1: Token dan penerapan
**Files:** `resources/css/app.css`, `resources/views/**` (warna inline bila ada, meta theme-color), `resources/js/map.js`, `resources/js/login-map.js` (warna canvas sorotan), Test `tests/Feature/PagesTest.php`.
- [ ] Test gagal `test_palette_uses_pskp_logo_colors`: CSS build (file `public/build/assets/app-*.css` via manifest) memuat `#332c2b`, `#c8102e`, `#fdd000`, `#faf7f2` (case-insensitive) dan TIDAK memuat `#2a3f54`, `#337ab7`, `#0066cc`, `#3b9be0`; layout memuat `<meta name="theme-color" content="#332C2B">`.
- [ ] FAIL, implementasi sesuai v5 dan Review Focus, PASS.
- [ ] Semua test (PHP SQLite + MySQL, node tiga file), `npm run build` lulus.
- [ ] Supervisor: browser login, presensi, rekap, pegawai, profil di 375/1280; kontras; commit.
