# Redesain Halaman Dalam Implementation Plan

> Implementasi oleh Codex CLI (fase 6a: Task 1-2, fase 6b: Task 3); supervisor (Claude) memverifikasi dan commit. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Semua halaman setelah login memakai kerangka dan komponen "Halaman dalam v6", dengan Presensi Daring mengikuti mockup pemilik.
**Architecture:** Kerangka di `layout.blade.php` (bilah atas, sidebar berikon, komponen judul halaman lewat `@section('page-icon')`/`@section('page-description')`), gaya di `resources/css/app.css`; Presensi direstrukturisasi di `presensi.blade.php` dengan kait tampilan baru yang diisi `attendance.js`; fungsi murni langkah di modul baru tanpa DOM.
**Tech Stack:** Laravel 13 Blade, Vite, JS ES modules, PHPUnit, node:test.
**Spec:** `docs/superpowers/specs/2026-12-10-inner-pages-redesign-design.md` (termasuk "Keputusan supervisor") dan DESIGN.md "Halaman dalam v6" + palet v5.

## Global Constraints
- Warna hanya dari palet v5/v6; teks kontras >= 4.5:1; emas tidak pernah jadi teks di latar terang.
- Tanpa lonceng notifikasi; hiasan sidebar = `peta-indonesia-titik.svg` emas opacity .14, hanya bila tinggi layar >= 720 px.
- Semua hook `data-*` yang dipakai test/JS tetap ada; logika liveness, lokasi, route, izin, dan teks fungsional tidak berubah.
- Container query pada kartu Presensi: 3 kolom bila lebar isi kartu >= 1000 px; tablet 640 sampai 999 px; HP < 640 px.
- Tanpa paket baru, tanpa em dash, tanpa pustaka ikon (SVG garis 1.75 px di `partials/icon.blade.php`).

## Review Focus
1. Pegawai tanpa foto referensi: kartu hanya kolom referensi kosong lebar penuh; tidak ada kamera/lokasi/ringkasan; tidak ada error JS.
2. Lokasi di luar radius kantor: kotak sorot `data-state="outside"` merah muda dengan teks yang ada; ringkasan tetap menampilkan jarak.
3. Layar 1280 px dengan sidebar terbuka: kartu memakai tata letak tablet, kamera dan peta tidak terpotong, tanpa scroll horizontal.
4. Presensi ulang (dialog konflik) dan hasil tersimpan: ringkasan berganti ke nilai tersimpan, chip langkah tersembunyi, tombol Ulangi di kolom kamera.
5. Admin di halaman Rekap dan halaman admin di HP 375 px: filter, tabel/kartu, dan tombol tetap terbaca tanpa overflow.

---

### Task 1: Kerangka (bilah atas, sidebar, judul halaman, kartu)
**Files:** Modify `resources/views/layout.blade.php`, `resources/views/partials/icon.blade.php`, `resources/views/partials/admin-nav.blade.php` (bila menu ada di sana), `resources/css/app.css`, semua view yang memakai `@section('title')` (tambah `page-icon` dan `page-description` sesuai Keputusan supervisor 6); Test `tests/Feature/PagesTest.php`.
**Produces:** `@section('page-icon')` (nama ikon di `partials.icon`) dan `@section('page-description')`; kelas `.page-header`, `.card`, `.card-title` untuk Task 2-3.
- [ ] Test gagal `test_inner_shell_v6`: sebagai pegawai GET `/presensi` memuat "Direktorat Jenderal Penanganan Sengketa dan Konflik Pertanahan", elemen `.page-header` berisi "Presensi Daring" dan "Lakukan presensi dengan wajah dan lokasi Anda", gambar `peta-indonesia-titik.svg` di sidebar dengan `alt=""`; TIDAK memuat `page-footer` dan tidak memuat kata "Notifikasi"; sebagai admin GET `/rekap` memuat "Riwayat presensi pegawai per periode".
- [ ] Jalankan `php artisan test --filter=test_inner_shell_v6` -> FAIL.
- [ ] Implementasi sesuai DESIGN v6 "Kerangka".
- [ ] Test PASS; `php artisan test` seluruhnya lulus (perbarui asersi test lama hanya bila asersinya tentang markup kerangka lama yang memang dihapus spec, dan sebutkan di laporan).

### Task 2: Presensi Daring
**Files:** Create `resources/js/attendance-steps.js`, `tests/js/attendance-steps.test.js`; Modify `resources/views/presensi.blade.php`, `resources/js/attendance.js`, `resources/js/attendance-ui.js`, `resources/css/app.css`, `tests/Feature/LivenessTest.php` (jalankan file test node baru), `tests/Feature/PagesTest.php`.
**Interfaces:**
- Produces: `cameraStep({ modelReady: boolean, phase: 'turn'|'return'|'verified'|'recalibrate'|null, error: boolean, saved: boolean }) -> 1|2|3|null`.
- Kait DOM baru: `data-step-chip` (teks "n dari 3", `hidden` bila null), `data-distance-box` (+ `data-state="outside"` bila di luar radius), `data-summary-accuracy`, `data-summary-office`, `data-summary-distance` (teks "-" awal).
- [ ] Test gagal di `tests/js/attendance-steps.test.js`: `cameraStep({modelReady:false,...})` = null; `{modelReady:true, phase:null}` = 1; `phase:'recalibrate'` = 1; `phase:'turn'` = 2; `phase:'return'` = 3; `phase:'verified'` = 3; `error:true` = null; `saved:true` = null.
- [ ] Test gagal `test_presensi_v6_markup` di PagesTest: pegawai berfoto referensi -> memuat kelima kait baru, "Referensi Foto Anda", "Informasi Lokasi", "Akurasi Lokasi", "Lokasi Presensi", "Jarak", "Ikuti instruksi gerakan kepala sesuai petunjuk hingga proses presensi selesai."; pegawai tanpa foto referensi -> memuat "Wajah referensi belum didaftarkan. Hubungi admin." dan TIDAK memuat `data-summary-accuracy`.
- [ ] Jalankan `node --test tests/js/attendance-steps.test.js` dan `php artisan test --filter=test_presensi_v6_markup` -> FAIL.
- [ ] Implementasi sesuai DESIGN v6 "Presensi Daring" dan Keputusan supervisor 1-4 (bingkai sudut menggantikan oval; chip dari `cameraStep`; ringkasan diisi dari nilai yang sudah dihitung; Ulangi di kolom kamera).
- [ ] Semua test lulus: `php artisan test`, `php vendor/bin/phpunit -c phpunit.mysql.xml`, `node --test` untuk setiap file di `tests/js`; `npm run build` lulus.

### Task 3: Rekap, Profil, Beranda, admin (fase 6b)
**Files:** Modify `resources/views/rekap.blade.php`, `profil.blade.php`, `beranda.blade.php`, `admin/*.blade.php`, partial terkait, `resources/css/app.css`; Test `tests/Feature/PagesTest.php`.
- [ ] Test gagal `test_inner_pages_use_cards_v6`: `/rekap` (admin) memuat dua `.card` (filter, tabel) dan judul berikon; `/profil` memuat `.card` dan "Data akun dan identitas Anda"; `/admin/pegawai` memuat "Kelola akun dan wajah referensi pegawai" dan `.card`; `/admin/kantor` memuat "Kelola lokasi dan radius kantor".
- [ ] FAIL, implementasi sesuai DESIGN v6 "Rekap, Profil, Beranda, admin", PASS.
- [ ] Semua test dan build lulus seperti Task 2.
- [ ] Supervisor: verifikasi browser 375/768/1280/1440 semua halaman, kontras; commit.
