# Delivery Gate antislop: Presensi (2026-12-10)

Mode: DURING (pilihan pemilik). Arah desain: DESIGN.md versi 2, mengikuti halaman referensi pemilik. Dial ENERGY 1 / RHYTHM 1 / MOTION 1.
Diperiksa supervisor (Claude) di browser lokal (desktop dan 375 px) dan lewat kode. Build Vite sukses, 80/80 test lulus di SQLite dan MySQL.

**Status keseluruhan: BELUM PASS.** Satu item terbuka: R-35 untuk alur kamera, kedipan, dan GPS di perangkat nyata (browser pane memblokir kamera). Item ini menunggu uji pemilik di Chrome.

## Blok 1: Hard Gate

| Aturan | Status | Bukti |
|---|---|---|
| R-02 em dash | PASS | grep "—" di resources/views, resources/js, lang: 0 hasil |
| R-03 mobile | PASS | 375 px: scrollWidth 375 di rekap, pegawai, beranda; 0 kontrol < 44 px di halaman pegawai; laci menu di HP |
| R-17 angka tanpa sumber | PASS | Tidak ada statistik; semua angka berasal dari data presensi |
| R-18 testimoni | PASS | Tidak ada |
| R-23 aset | PASS | Tanpa logo, nama "Presensi" berupa teks; avatar berupa inisial |
| R-24 navigasi | PASS | Semua menu mengarah ke route yang ada (10 halaman diuji status 200); lonceng notifikasi referensi tidak dibuat karena fiturnya tidak ada |
| R-25 kontras | PASS | Diuji alat kontras: #5A6B7D/#F7F7F7 5.11, /#FFF 5.48, /#EDEDED 4.68; #AAB8C6/#000 10.38; putih/#16806A 4.85; putih/#337AB7 4.56; #1C1917/#C4C4C4 10.03; #A92020/#FFF 7.21; putih/#2A3F54 10.84 |
| R-26 kontrol mati | PASS | Login, ganti sandi, simpan setting, tambah pegawai, hapus (dialog), laci menu diklik dan berfungsi |
| R-27 state | PASS | Kosong ("Tidak ada presensi pada periode ini"), error validasi, izin kamera/lokasi ditolak, wajah belum terdaftar |
| R-28 FAQ | PASS | Tidak ada |
| R-32 keyboard | PASS | Fokus terlihat (outline 2.4 px); dialog: fokus ke Batal, Escape menutup, fokus kembali; laci menu: Escape menutup, fokus kembali ke tombol |
| R-33 patch script | PASS | Tidak ada skrip patch; semua di sumber |
| R-34 tema | PASS | Satu tema tetap (tidak ada toggle), alasan di DESIGN.md |
| R-35 dijalankan dan diklik | **TERBUKA** | Semua halaman dan kontrol admin diklik; alur kamera/kedipan/GPS belum di perangkat nyata. Bug kamera F1 (monkeyPatch) ditemukan lewat uji pemilik dan sudah diperbaiki |
| R-36 klaim palsu | PASS | Tidak ada |
| R-37 arah desain | PASS | DESIGN.md v2 dari referensi pemilik |
| R-38 konten palsu | PASS | Data kantor dan IP dari pemilik; tidak ada data contoh pegawai |
| R-39 semantik | PASS | html lang="id", title unik, 1 h1 per halaman, label field, tombol ikon punya nama, cursor pointer/not-allowed, prefers-reduced-motion, viewport tanpa pemblokiran zoom |
| R-40 performa | PASS | Semua img punya width (0 tanpa dimensi); tidak ada script pihak ketiga di head; model wajah dimuat saat dibutuhkan. Angka Web Vitals tidak diukur |

## Blok 2: Purpose-Gate

Semua PASS. Tidak ada gradien, glow, glassmorphism, pola latar, badge kapsul, atau animasi dekoratif. Ikon SVG inline buatan sendiri dipakai hanya pada tombol yang maknanya jelas (cari, unduh, kalender, hamburger, info). Bayangan hanya pada dialog. R-30 (meniru produk lain) dikecualikan karena diminta eksplisit oleh pemilik.

## Blok 3: Liveliness

PASS. Dial dideklarasikan dan dipatuhi (keseragaman disengaja mengikuti sistem kantor yang sudah dikenal pegawai). Titik fokus per layar: video kamera di Presensi Daring, tombol Cari dan tabel di Rekap. Aksen: hijau #16806A untuk aksi utama saja. Motif identitas: panel presensi hitam tiga kolom dari referensi.

## Blok 4: Craftsmanship

PASS. Halaman bawaan Laravel (welcome.blade.php, teks Inggris "Let's get started") dihapus karena tidak dipakai. CTA spesifik ("Simpan Presensi", "Unduh Rekap Excel"). Tidak ada buzzword.
