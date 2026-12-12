# Arah Desain: Presensi (versi 2)

Arah dari pemilik aplikasi: **ikuti antarmuka halaman web referensi** (screenshot "Presensi Daring" dan "Rekap Presensi" yang dikirim di awal). Arah versi 1 (pola Instagram) DIBATALKAN seluruhnya: tidak ada navigasi bawah, cincin status, atau feed kartu.

Reading this as: aplikasi presensi kantor internal bergaya panel admin pemerintahan yang sudah dikenal pegawai, dipakai di desktop dan HP. Dial: ENERGY 1 / RHYTHM 1 / MOTION 2 (dinaikkan 2026-12-10 atas permintaan pemilik; gerak hanya untuk umpan balik dan orientasi, lihat bagian "Gerak dan responsif"). Keseragaman di sini disengaja: pegawai sudah terbiasa dengan pola halaman referensi.

## Kerangka halaman (semua peran)

- **Sidebar kiri** biru tua `#2A3F54`, teks putih, berisi menu. Di desktop terbuka; tombol hamburger di bilah atas melipatnya. Di HP (< 768 px) tersembunyi dan muncul sebagai laci dari kiri saat hamburger ditekan (bisa ditutup Escape dan klik di luar).
- **Bilah atas** abu muda `#EDEDED`: hamburger di kiri; di kanan nama pengguna dengan menu tarik (Profil, Ganti kata sandi, Keluar). Lonceng notifikasi di screenshot TIDAK dibuat karena belum ada fitur notifikasi (R-24, R-26).
- **Isi** latar `#F7F7F7`. Judul halaman besar abu-biru `#5A6B7D` (versi gelap dari `#73879C` referensi agar lulus AA), diikuti garis pemisah tipis.
- **Kaki halaman** bilah biru tua `#2A3F54` tipis.
- Menu pegawai: Presensi Daring, Rekap Presensi (miliknya sendiri), Profil. Menu admin menambah: Pegawai & admin, Unit kerja, Tipe pegawai, Kantor, IP kantor, Pengaturan.
- Halaman awal setelah login: pegawai ke Presensi Daring, admin ke Rekap Presensi.

## Halaman Presensi Daring (tiru screenshot 1 sampai 3)

- Panel isi berlatar **hitam** `#000000`, teks `#AAB8C6`, judul "Presensi Daring" dan garis pemisah putih tipis.
- **Tiga kolom** di desktop (sama lebar kira-kira 1 : 1.5 : 1.3), bertumpuk di HP dengan urutan: kamera, lokasi, foto referensi.
  1. Kiri: label "Referensi Foto Anda :" dan foto referensi pegawai berbingkai putih tipis. Jika belum ada: kotak abu dengan teks "Wajah referensi belum didaftarkan. Hubungi admin." dan proses tidak dimulai.
  2. Tengah: instruksi besar di atas video ("Hadapkan wajah ke kamera.", "Tolehkan kepala ke kiri" atau "Tolehkan kepala ke kanan", "Hadapkan kembali ke depan"). Panah menunjukkan arah toleh pada pratinjau kamera yang dicerminkan dan berbingkai putih. Setelah sukses, video diganti blok teks persis pola referensi: "Presensi Berhasil," / "Nama : ..." / "Unit : ..." / "Waktu : dd/mm/yyyy hh:mm:ss" / "Posisi : WFO (Radius 45 m)" / "Lokasi Presensi : ...".
  3. Kanan: "Anda melakukan presensi dari lokasi ini : (akurasi 106 m)", "dengan jarak 45 m, pada dd/mm/yyyy hh:mm:ss", "[nama kantor]", lalu peta Leaflet dengan penanda dan popup "Posisi Anda!" serta lingkaran radius kantor biru. Label "IP: Kantor/Luar" baru tampil setelah server menjawab (IP tidak bisa diketahui benar oleh browser).
- **Proses berjalan otomatis** saat halaman dibuka. Verifikasi wajah meminta pegawai menoleh ke arah acak lalu kembali menghadap depan tanpa batas waktu. Instruksi tetap meminta arah yang sama jika pegawai salah menoleh. Jika wajah hilang dari kamera, tantangan dilanjutkan saat wajah terlihat kembali. Kamera mati setelah tab tersembunyi selama dua menit. Saat kembali, pegawai bisa menekan "Ulangi". Sampel GPS dan peta diproses secara independen. Presensi dikirim setelah wajah dan lokasi siap. Tombol "Ulangi" juga muncul jika gagal dan memakai kembali sampel lokasi yang berumur kurang dari 30 detik.
- **Dialog presensi ulang** (screenshot 2): kotak putih di tengah dengan ikon info lingkaran abu, teks "Anda telah melakukan Presensi Masuk pukul 06:24:29. WFO dengan jarak 182 m dari ATR/BPN... Apakah anda mau melakukan presensi kembali? Anda akan Presensi WFO pada 06:32:49 dengan jarak 45 m dari ... IP: Kantor", tombol "Batal" abu dan "Simpan Presensi" hijau. Fokus masuk ke dialog, Escape = Batal.

## Halaman Rekap Presensi (tiru screenshot 4)

- Latar terang. Form filter berbaris label kiri dan isian kanan: Unit Kerja, Tipe Pegawai, Pegawai, Periode (satu isian rentang tanggal dengan ikon kalender di kiri, format "10 Des 2026 - 10 Des 2026"). Pegawai biasa hanya melihat baris Periode.
- Tombol berjajar: "Cari" hijau dengan ikon kaca pembesar, "Unduh" biru dengan ikon berkas Excel, "Unduh Lengkap" biru (admin saja). Admin juga mendapat kotak centang "Hanya yang perlu dicek".
- Tabel berbingkai dengan header dua tingkat: #, NIK, Nama Pegawai, Nama Unit Kerja, Periode, **Masuk** (Waktu, Lokasi, Jarak, IP, Catatan), **Keluar** (Waktu, Lokasi, Jarak, IP, Catatan), Jam Kerja, Keterangan. Kolom Keterangan memuat terlambat, pulang cepat, dan untuk admin "Lokasi perlu dicek (skor N)" plus tautan "Lihat foto".
- Paginasi kanan bawah: "Sebelumnya", nomor halaman, "Berikutnya".
- Di HP tabel menggulir horizontal di dalam wadahnya.

## Halaman admin lain

Pola sama dengan Rekap: judul + garis, form berlabel kiri, tombol hijau untuk simpan/cari, biru untuk unduh, merah garis untuk hapus, tabel berbingkai untuk daftar data. Dialog konfirmasi bergaya sama dengan dialog presensi ulang.

## Warna (semua sudah diuji kontras WCAG AA)

| Peran | Warna | Kontras |
|---|---|---|
| Sidebar, kaki | `#2A3F54` dengan teks putih | 10.84 |
| Teks isi dan judul | `#5A6B7D` di atas `#F7F7F7` | 5.11 |
| Teks di panel presensi hitam | `#AAB8C6` di atas `#000000` | 10.38 |
| Tombol hijau (Cari, Simpan, Simpan Presensi) | `#16806A` teks putih | 4.85 |
| Tombol biru (Unduh) | `#337AB7` teks putih | 4.56 |
| Tombol abu (Batal) | `#C4C4C4` teks `#1C1917` | wajib dicek ulang saat implementasi |

Tidak ada tema gelap dan tidak ada toggle tema: tampilan tetap mengikuti halaman referensi yang dipakai kantor (alasan R-21: konsistensi dengan sistem yang sudah dipakai pegawai). Hapus toggle tema dari versi 1.

## Tipografi

Font sistem (`"Helvetica Neue", Roboto, Arial, "Segoe UI", sans-serif`), ukuran dasar 14 px di desktop dan 16 px di HP, seperti panel admin referensi. Angka waktu memakai `tabular-nums`.

## Yang tidak diubah dari versi sebelumnya

Semua perilaku dan aturan aksesibilitas tetap: label field, fokus terlihat, keyboard, tap target 44 px di HP, state kosong/memuat/error, tidak ada overflow di 375 px, prefers-reduced-motion, teks tanpa em dash, ikon SVG inline buatan sendiri.

## Logo instansi (ditambahkan 2026-12-10, aset dari pemilik)
- Dua logo resmi dari pemilik: (1) Ditjen PSKP `public/images/logo-pskp-*.{webp,png}`, (2) Kementerian ATR/BPN `public/images/logo-atrbpn-*.{webp,png}`. Ukuran 64, 128, 256 px, latar transparan. Urutan selalu PSKP lalu ATR/BPN, sesuai urutan dari pemilik. Jangan diwarnai ulang, dipotong, atau diberi efek.
- Teks lingkar logo ATR/BPN berwarna hitam, jadi logo hanya ditempatkan di latar terang (top bar `#EDEDED`, halaman login putih), tidak di sidebar `#2A3F54`.
- **Top bar** (semua halaman setelah login): setelah tombol hamburger, dua logo tinggi 36 px berjarak 8 px, lalu nama aplikasi "Presensi Ditjen PSKP" warna `#5A6B7D`. Di HP (< 640 px) nama aplikasi disembunyikan, logo tetap 32 px.
- **Halaman login**: dua logo tinggi 72 px di atas judul, lalu judul "Presensi Ditjen PSKP" dan subjudul "Kementerian Agraria dan Tata Ruang/Badan Pertanahan Nasional".
- Pakai `<picture>` WebP dengan fallback PNG, `width`/`height` eksplisit, srcset 1x/2x. Alt: "Logo Ditjen PSKP" dan "Logo Kementerian ATR/BPN".
- Favicon `public/favicon.ico` (16/32/48) dan `public/apple-touch-icon.png` (180) dari logo PSKP, sudah dibuat supervisor. Pasang `<link rel="icon">` dan `<link rel="apple-touch-icon">` di semua layout.

## Gerak dan responsif (v3, 2026-12-10, permintaan pemilik: UI/UX lebih baik, animasi, semua perangkat)

Prinsip: setiap animasi menjawab "apa yang baru terjadi" atau "ke mana saya harus melihat". Tidak ada fade-up untuk setiap elemen, tidak ada animasi saat scroll, tidak ada efek melayang/berdenyut tanpa arti. Hanya `transform` dan `opacity`. Durasi 120 sampai 240 ms, `cubic-bezier(.2,.8,.2,1)` untuk masuk, 120 ms ease-in untuk keluar. Semua gerak mati total saat `prefers-reduced-motion: reduce` (state akhir langsung tampil, informasi tidak hilang). Tanpa paket baru; JS ringan di `resources/js`.

### Gerak global
- G1 Pindah halaman: cross-document View Transitions. Penanda menu aktif meluncur ke menu baru (shared element), isi halaman bergeser 24 px sesuai arah urutan menu (sekitar 250 ms), bilah progres 3 px hanya jika navigasi > 200 ms. Detail: docs/superpowers/specs/2026-12-10-menu-transitions-design.md. Browser tanpa dukungan: fade 160 ms saja.
- G2 Drawer HP: sidebar geser dari kiri (translateX) 200 ms, backdrop gelap fade. Fokus dan Escape tetap seperti sekarang.
- G3 Tombol submit: saat form dikirim, tombol dinonaktifkan, label diganti spinner kecil + teks ("Menyimpan...", "Mencari...", "Mengunduh..." untuk unduhan dikembalikan setelah 3 detik). Mencegah klik ganda. Tekan: scale .98.
- G4 Pesan flash: sukses masuk dari atas (translateY -8px ke 0) dan hilang sendiri setelah 5 detik dengan tombol tutup; error tidak hilang sendiri. Region `role="status"` / `role="alert"`.
- G5 Dialog (presensi ulang, foto): backdrop fade, kotak scale .96 ke 1, 180 ms.
- G6 `<details>` "Tambah akun", "Edit akun" diganti tombol yang jelas (ikon plus + teks) dan panel yang membuka dengan tinggi teranimasi (grid-template-rows 0fr ke 1fr), `aria-expanded`.

### Halaman Presensi Daring
- P1 Panduan wajah: oval tipis putih di atas video sebagai tempat wajah. Saat mencari wajah: garis putus-putus berputar pelan. Wajah terdeteksi: oval menjadi garis penuh hijau `#16806A` lebih terang yang lolos kontras di atas video (pakai `#3DDC97` dengan bayangan gelap tipis). Tidak menutupi wajah.
- P2 Tantangan toleh: panah SVG besar di sisi arah toleh bergerak menyorong 6 px ke arah itu, berulang 3 kali lalu diam. Bilah progres tipis di bawah video terisi sesuai seberapa jauh kepala sudah menoleh terhadap ambang (nilai nyata dari liveness, bukan pura-pura). Setelah tahap lulus: centang kecil.
- P3 Lokasi: tiga titik progres terisi dengan scale-in. Penanda peta jatuh pelan (translateY) saat pertama muncul; lingkaran radius kantor digambar sekali.
- P4 Berhasil: video menyusut lalu diganti lingkaran centang yang garisnya tergambar (stroke-dashoffset, 500 ms), kemudian blok teks "Presensi Berhasil," muncul. Satu-satunya momen "perayaan" di aplikasi.
- P5 Gagal: kotak pesan bergetar kecil sekali (translateX ±4 px, 300 ms). Tidak berulang.

### Responsif semua perangkat
- R1 Titik patah: < 640 HP, 640 sampai 1023 tablet, >= 1024 desktop, >= 1600 layar lebar (konten maksimal 1440 px di tengah, tabel boleh penuh).
- R2 Tabel di HP (< 768): Rekap dan Pegawai berubah menjadi kartu per baris (label kecil di kiri, nilai di kanan). Rekap kartu: nama + NIK di atas, blok Masuk dan Keluar berdampingan, keterangan di bawah. Tabel tetap tabel di tablet dan desktop, dengan header lengket (sticky) saat scroll.
- R3 Tidak ada kata yang dipotong per huruf ("Administrato r"): pakai `overflow-wrap: anywhere` hanya untuk NIK/username, nama dan peran tidak dipecah; kolom peran punya lebar minimum.
- R4 Presensi di HP: urutan kamera, lokasi, foto referensi (sudah); video penuh lebar dengan rasio 3:4; tombol Ulangi menempel di bawah layar (sticky) saat muncul. HP landscape: dua kolom (kamera | lokasi).
- R5 Filter Rekap di HP: dirangkum menjadi satu baris "Filter (3 aktif)" yang membuka panel; tombol Cari dan Unduh selebar penuh, berdampingan.
- R6 Safe area: `env(safe-area-inset-*)` untuk top bar dan tombol sticky; `100dvh` bukan `100vh`. Tap target 44 px. Font input minimal 16 px di HP (cegah zoom iOS).
- R7 Kontras tetap minimal 4.5:1 untuk semua teks baru, termasuk di atas video dan peta.

## Halaman login dan ganti password wajib (v4, 2026-12-10, referensi pemilik: halaman login SSO berlatar peta)
Hanya suasana dan palet yang diambil dari referensi; logo, nama, dan teks tetap milik Presensi Ditjen PSKP (tidak memakai nama/logo instansi lain). Satu halaman langsung berisi form (tanpa langkah sambutan).
- Latar layar penuh: gradasi `linear-gradient(160deg, #3B9BE0 0%, #7DB8F0 100%)`, `min-height: 100dvh`.
- Peta Indonesia titik-titik `public/images/peta-indonesia-titik.svg` (dibuat supervisor dari Natural Earth 1:50m, domain publik; titik putih) di belakang kartu: **selebar layar penuh, 104vw tanpa batas maksimum (revisi pemilik "full 1 layar"; 4 persen lebih supaya tepi tidak terlihat saat parallax 16 px)**, di tengah, `opacity: .35`, `aria-hidden`, `pointer-events: none`. Di HP (< 640 px) tetap tampil, lebar 160vw terpusat dan terpotong (overflow hidden pada wadah latar, bukan body).
- Titik cahaya: 6 sampai 8 lingkaran putih kecil (4 sampai 10 px) transparan, posisi tetap. Boleh bergerak naik turun sangat pelan (8 sampai 14 detik, translateY maksimal 12 px), mati saat reduced motion. Ini satu-satunya gerak dekoratif di aplikasi; tujuannya suasana halaman pertama.
- Judul di atas kartu: "PRESENSI DITJEN PSKP", huruf kapital berjarak (letter-spacing .2em), warna `#0B2540` (kontras >= 5.14 di gradasi), ukuran clamp(1.4rem, 4vw, 2.2rem).
- Kartu: putih, lebar maksimal 26rem, padding 2.5rem 3rem (HP 1.5rem), garis atas 4 px `#0066CC`, bayangan lembut satu lapis, sudut 4 px.
  - Dua logo (PSKP, ATR/BPN) tinggi 64 px, lalu kalimat "Login menggunakan akun Presensi Anda" warna `#374151`.
  - Label di atas field warna `#374151`; field latar `#EAF2FD`, garis bawah 1 px `#9DB6D3`, tanpa garis sisi; fokus: garis bawah 2 px `#0066CC` + focus ring yang sudah ada. Placeholder (jika ada) `#4B5563`.
  - Tombol "Masuk" lebar penuh, `#0066CC`, teks putih (5.57:1), hover `#0057B0`; status kirim pakai busyButton yang sudah ada ("Memeriksa...").
  - Pesan error login di dalam kartu di atas field, gaya error yang ada.
- Halaman ganti password wajib memakai kerangka sama; judul kartu "Ganti kata sandi", tombol "Simpan kata sandi".
- Tidak ada footer teks di atas gradasi kecuali kontras >= 4.5:1.
- Halaman setelah login tidak berubah.
- **Interaksi peta (v4.1, pilihan pemilik A + B):**
  - A. Sorotan: titik peta dalam radius sekitar 90 px dari kursor membesar (sampai sekitar 2x) dan menjadi opak penuh, meluruh halus menurut jarak; mengikuti `pointermove` di area latar (mouse, pen, dan sentuh-geser). Saat pointer keluar atau berhenti sekitar 1,5 detik, sorotan meredup. Dirender di `<canvas>` dari koordinat titik SVG (dibaca dari `peta-indonesia-titik.svg` saat runtime, satu kali), satu redraw per `requestAnimationFrame` hanya saat ada perubahan; `<img>` SVG tetap sebagai tampilan dasar bila JS gagal atau canvas tidak didukung. Kartu login dan kolom isian tidak menerima atau terganggu oleh efek ini (pointer di atas kartu = tidak ada sorotan).
  - B. Penanda kantor: titik berdenyut di koordinat Kementerian ATR/BPN (-6.2380, 106.7988), yaitu pada viewBox peta x = 122.0, y = 126.4 (rumus: x = (lon - 94.6) * 10, y = (6.4 - lat) * 10). Warna `#FFD54A` dengan cincin putih. Berupa `<button type="button">` dengan `aria-label="Kementerian ATR/BPN, Jakarta"`; hover, fokus keyboard, atau ketuk menampilkan label kecil "Kementerian ATR/BPN, Jakarta" (latar `#0B2540`, teks putih). Escape atau klik di luar menutup label. Denyut 2 detik, mati saat reduced motion (penanda tetap tampil).
  - Reduced motion: sorotan tidak dirender (canvas tidak dipasang), hanya SVG statis + penanda tanpa denyut.
  - Kinerja: tanpa paket; skrip login dimuat hanya di halaman login dan ganti password; target di bawah 4 ms per frame di laptop kantor.
- **Parallax 3D (v4.2, permintaan pemilik):** latar login terasa berlapis kedalaman.
  - Lapisan dan geser maksimal (berlawanan arah pointer, relatif terhadap pusat layar): titik cahaya (paling jauh) 6 px; peta + canvas sorotan + penanda kantor (satu lapisan `.auth-map`, bergerak bersama supaya sorotan dan penanda tetap tepat di titiknya) 16 px; kartu login TIDAK bergeser (kolom isian harus diam saat mengetik), hanya bayangannya bergeser sampai 6 px ke arah berlawanan pointer untuk kesan melayang.
  - Pergerakan dihaluskan (lerp sekitar 0.08 per frame, rAF hanya saat belum diam), kembali ke tengah saat pointer keluar jendela.
  - HP Android: pakai `deviceorientation` (gamma/beta, dibatasi ±20 derajat) bila tersedia tanpa izin. iOS yang meminta izin: tidak meminta izin, tidak ada parallax (tidak boleh memunculkan dialog izin saat login).
  - Masuk halaman: sekali saja, peta muncul dari `scale(1.04)` + opacity 0 ke normal dalam 600 ms; titik cahaya menyusul 150 ms kemudian.
  - Hanya `transform`; `will-change: transform` hanya pada dua lapisan bergerak. Reduced motion: tidak ada parallax, tidak ada animasi masuk.
  - Sorotan (v4.1) harus tetap jatuh tepat di titik bawah pointer walau lapisan peta bergeser.

## Palet logo Ditjen PSKP (v5, 2026-12-10, keputusan pemilik: seluruh aplikasi)
Menggantikan semua warna biru/hijau/hitam di bagian sebelumnya (sidebar `#2A3F54`, tombol hijau/biru, panel hitam, latar login biru v4). Warna diambil dari piksel logo PSKP. Semua pasangan dicek kontras (antislop).

| Token | Warna | Pakai untuk | Kontras |
|---|---|---|---|
| `--nav` arang | `#332C2B` | sidebar, kaki halaman, panel presensi (pengganti hitam) | teks `#E9E2DA` 10.65, putih 13.67, emas 9.24 |
| `--nav-text` | `#E9E2DA` | teks menu dan panel di atas arang | 10.65 |
| `--primary` merah | `#C8102E`, hover `#A50E26` | tombol utama (Masuk, Simpan, Cari, Simpan Presensi, Unduh) | teks putih 5.88 |
| `--link` | `#A50E26` | tautan teks di latar terang | 7.8 di putih |
| `--accent` emas | `#FDD000` | indikator menu aktif (pengganti), garis atas kartu, penanda kantor | teks arang 9.24; JANGAN untuk teks di latar terang |
| `--bg` | `#FAF7F2` | latar halaman | – |
| `--bar` | `#F1ECE6` | bilah atas (tetap terang, logo ATR/BPN butuh latar terang) | teks `#5C524F` 6.44 |
| `--text` | `#5C524F` | teks isi | 7.08 di `--bg` |
| `--ink` | `#1C1917` | judul | – |
| `--line` | `#E3DCD3` | garis, border | – |
| `--green` status | `#116B59` | HANYA status berhasil/hadir | > 5.5 |
| `--danger` | teks `#8F1D1D` di latar `#FDECEC` + ikon + kata | pesan error dan aksi hapus | 7.79 |
| `--focus` | `#A50E26` di latar terang, `#FDD000` di latar arang | focus ring 2 px | – |

- Tombol utama merah dan pesan error sama-sama berunsur merah, jadi error SELALU berupa kotak `#FDECEC` dengan ikon dan teks, tidak pernah hanya warna. Tombol hapus berupa tombol garis (outline) `#8F1D1D`, bukan blok merah, dan tetap dengan konfirmasi yang ada.
- Panel Presensi Daring: latar `#332C2B` (bukan hitam), teks `#E9E2DA`, garis pemisah `rgba(255,255,255,.18)`. Oval wajah P1 tetap putih / `#3DDC97` di atas video (di atas video, bukan di atas panel).
- Peta Leaflet (map.js): lingkaran radius kantor `#C8102E`, titik lokasi pengguna tetap biru standar Leaflet (konvensi "Anda di sini").
- **Login (menggantikan palet v4, struktur dan interaksi v4.1/v4.2 tetap):** latar `linear-gradient(160deg, #332C2B 0%, #4A3A35 100%)`; titik peta dan titik cahaya berwarna emas `#FDD000` (peta opacity sekitar .30); sorotan emas; judul "PRESENSI DITJEN PSKP" `#FBF3DC` (9.73 di `#4A3A35`); kartu putih dengan garis atas 4 px `#FDD000`; field latar `#FAF7F2`, garis bawah `#B9AEA6`, fokus garis bawah 2 px `#A50E26`; tombol Masuk `#C8102E`; penanda kantor merah `#E62129` bercincin putih (beda dari titik emas); label penanda `#332C2B` teks putih.
- `theme-color` meta dan favicon tidak berubah selain meta `theme-color` menjadi `#332C2B`.

## Login: layar pembuka + bloom dari logo (v5.1, pilihan pemilik "Form langsung + bloom", referensi video pemilik)
Satu halaman, form tetap langsung bisa diisi. Gerak hanya `transform`, `opacity`, `clip-path`. Semua mati saat reduced motion (tampilan akhir langsung).
- **Lencana logo:** lingkaran putih diameter 112 px (HP 88 px) berisi logo Ditjen PSKP, cincin 3 px `#FDD000`, bayangan lembut; menempel di tengah tepi atas kartu (setengah di luar kartu). Di dalam kartu, di bawah judul: logo ATR/BPN 40 px + teks kecil "Kementerian ATR/BPN" `#5C524F`. Jadi kedua logo tetap tampil, PSKP sebagai lencana.
- **Layar pembuka:** hanya GET `/login` tanpa error, sekali per sesi tab (`sessionStorage` key `presensi-splash`). Lapisan penuh warna gradasi login; lencana logo di tengah + "Presensi Ditjen PSKP" `#FBF3DC` + garis progres emas 120 px yang terisi. Total maksimal 700 ms, lalu memudar 200 ms. Input tetap bisa difokus di belakangnya? Tidak: lapisan menerima klik untuk langsung dilewati (klik/tombol apa saja = lewati). Tidak ada di halaman ganti password.
- **Bloom:** setelah pembuka (atau langsung bila tidak ada pembuka): lencana muncul di tengah layar `scale(.6)` ke `1` 260 ms, lalu bergerak ke posisinya di tepi atas kartu (FLIP, 320 ms) sementara kartu terbuka dari pusat lencana dengan `clip-path: circle()` 0 ke penuh (420 ms, `cubic-bezier(.2,.8,.2,1)`). Isi kartu memudar masuk sekaligus 160 ms setelah klip mulai (bukan bertahap per elemen). Total pembuka + bloom di bawah 1,4 detik.
- Setelah bloom: fokus otomatis ke field nama pengguna HANYA bila `(pointer: fine)` (desktop; di HP tidak membuka keyboard sendiri).
- Halaman dirender ulang dengan error (password salah) atau `old()` input: tanpa pembuka dan tanpa bloom, kartu langsung tampil, fokus ke pesan error.
- **Partikel melayang:** 24 titik emas `#FDD000` (2 sampai 4 px, opacity .25 sampai .6) di lapisan cahaya (ikut parallax v4.2), naik pelan 14 sampai 26 detik per lintasan dengan sedikit goyang horizontal, di canvas yang sama atau canvas lapisan cahaya; berhenti saat tab tersembunyi (`visibilitychange`); di HP 12 titik. Tidak ada garis penghubung antartitik.
- Kinerja: tetap tanpa paket; skrip hanya di halaman login/ganti password.
- **Revisi v5 (temuan supervisor):** di satu baris hanya satu tombol merah. Di Rekap: "Cari" merah; "Unduh" dan "Unduh Lengkap" tombol sekunder (latar putih, garis 1 px `#332C2B`, teks `#332C2B`, hover latar `#F1ECE6`). Pola ini berlaku untuk semua halaman dengan lebih dari satu tombol aksi.

## Halaman dalam v6 (2026-12-10, mockup pemilik "Presensi Daring" + palet v5; disetujui pemilik)
Menggantikan tata letak bagian "Halaman Presensi Daring (tiru screenshot 1 sampai 3)", kerangka sidebar/bilah atas, dan panel arang hitam. Palet tetap v5; aturan gerak v3/menu transisi tetap.

**Kerangka (semua halaman setelah login)**
- Bilah atas tinggi 80 px (HP 64 px), latar `#FFFFFF` dengan garis bawah `#E3DCD3`: hamburger, dua logo 40 px (HP 32 px), lalu dua baris: "Presensi Ditjen PSKP" 18 px tebal `#1C1917` dan "Direktorat Jenderal Penanganan Sengketa dan Konflik Pertanahan" 13 px `#5C524F` (subjudul disembunyikan < 900 px). Kanan: ikon orang dalam lingkaran 40 px latar `#F1ECE6`, nama pengguna, chevron (menu Profil, Ganti kata sandi, Keluar yang sudah ada). TIDAK ada lonceng notifikasi (fitur belum ada).
- Sidebar arang `#332C2B` lebar 256 px. Setiap menu: ikon garis 22 px + label 16 px, tinggi 52 px, sudut 10 px, jarak tepi 16 px. Menu aktif: latar `#4A3E3A`, ikon dan teks `#FDD000`, tebal. Hover: latar `rgba(255,255,255,.06)`. Indikator meluncur v4b tetap berlaku pada blok aktif.
- Hiasan sidebar bawah: peta Indonesia titik-titik yang sama (`peta-indonesia-titik.svg`), emas opacity .14, lebar sidebar, `aria-hidden`, hanya bila tinggi layar >= 720 px. Bukan gambar gedung.
- Latar isi `#FAF7F2`, padding 32 px (HP 16 px).
- **Judul halaman** (komponen sama di semua halaman): kotak ikon 56 px (HP 44 px) sudut 12 px latar `#C8102E` ikon putih, lalu judul 28 px tebal `#1C1917` dan keterangan 16 px `#5C524F` satu baris. Ikon per halaman: Presensi Daring = pindai wajah (bingkai sudut + wajah), Rekap = kalender, Profil = orang, admin = ikon sesuai menu.
- **Kartu**: latar putih, sudut 16 px, garis 1 px `#ECE6DE`, bayangan sangat lembut satu lapis. Judul bagian di kartu: ikon garis 22 px `#332C2B` + teks 17 px tebal.
- Ikon menu baru ditambahkan ke `partials/icon.blade.php` (SVG garis 1.75 px, gaya seragam, bukan pustaka ikon): face-scan, calendar (ada), user, users, building, map-pin, target, shield/settings, network (IP), list. Teks dan label tidak berubah kecuali disebut di sini.

**Presensi Daring**
- Judul: "Presensi Daring", keterangan "Lakukan presensi dengan wajah dan lokasi Anda".
- Satu kartu besar, 3 kolom desktop (>= 1100 px) dengan rasio sekitar 1 : 2 : 1.6, pemisah garis tipis vertikal antar kolom ketiga:
  1. **Referensi Foto Anda** (ikon kamera + ikon info dengan tooltip "Foto ini dipakai untuk mencocokkan wajah Anda"): foto sudut 12 px, rasio asli. Kosong: kotak `#F1ECE6` dengan teks lama.
  2. **Instruksi kamera**: judul bagian = teks status kamera yang ada (`data-camera-status`, mis. "Arahkan kepala ke kiri") 20 px tebal; di kanan chip langkah "n dari 3" (latar `#F1ECE6`, teks `#332C2B`, sudut penuh) mencerminkan tahap: 1 wajah terdeteksi, 2 menoleh, 3 kembali/menyimpan (Codex memetakan dari state attendance.js yang ada; tanpa mengubah logika liveness). Video sudut 12 px; panduan wajah: oval lama DIGANTI empat bingkai sudut putih (L) di sekitar area wajah, 3 px, menjadi `#3DDC97` saat wajah terdeteksi. Panah toleh tetap. Progres toleh: bar 10 px sudut penuh, isi hijau `#16806A`, jalur `#ECE6DE`, di bawah video.
  3. **Informasi Lokasi** (ikon pin): baris "Lokasi Anda saat ini (akurasi N m)" dengan titik-titik progres sampel yang ada; kotak sorot sudut 10 px latar `#F1ECE6` ikon gedung + "Berjarak N m dari <kantor>" teks `#332C2B` tebal (di luar radius: latar `#FDECEC` teks `#8F1D1D` dengan teks yang ada); peta sudut 12 px tinggi mengisi kolom (min 280 px).
- **Baris ringkasan** di bawah ketiga kolom dalam kartu yang sama, dipisah garis atas: tiga sel (ikon dalam lingkaran 44 px latar `#F1ECE6` + label 13 px `#5C524F` + nilai 18 px tebal): Akurasi Lokasi, Lokasi Presensi (nama kantor), Jarak; sel keempat kotak info latar `#F1ECE6` ikon info + "Ikuti instruksi gerakan kepala sesuai petunjuk hingga proses presensi selesai." Nilai "-" sebelum lokasi didapat. Setelah presensi tersimpan, sel memakai nilai tersimpan.
- Hasil berhasil: kotak hasil yang ada tampil di kolom kamera menggantikan video (animasi centang v3 tetap), latar `#E9F5F1` garis `#16806A`.
- Dialog konflik dan semua `data-*` hook JS tetap; hanya markup pembungkus dan kelas yang berubah. Semua test perilaku yang ada harus tetap lulus.
- HP (< 768 px): urutan kamera, lokasi (peta 220 px), referensi (foto maks 160 px tinggi, di samping teks), ringkasan 2x2. Tablet (768 sampai 1099 px): kamera penuh lebar di atas, referensi dan lokasi berdampingan di bawah.

**Rekap, Profil, Beranda, admin**
- Judul halaman komponen di atas, isi di kartu. Rekap: filter dalam satu kartu (grid 3 kolom desktop, tombol Cari merah + Unduh/Unduh Lengkap sekunder di baris akhir), tabel dalam kartu kedua dengan kepala tabel latar `#F7F3EE`, baris zebra sangat halus, badge status tetap. Kartu HP rekap tetap, diberi gaya kartu v6.
- Profil/Beranda: kartu identitas (avatar + nama + unit) dan kartu ringkasan waktu dengan gaya sel ringkasan Presensi.
- Admin (pegawai, unit, tipe, kantor, IP kantor, setting): judul berikon, form tambah dalam kartu, tabel dalam kartu, gaya sama dengan Rekap.
- Kaki halaman lama (bilah tipis) dihapus.

**Tidak berubah:** semua teks fungsional, alur, validasi, route, izin, perilaku liveness/lokasi, animasi menu transisi, login.

## Teks Presensi Daring (v6.1, permintaan pemilik: "rapihin, jangan banyak teks ga guna")
Prinsip: setiap informasi tampil SATU kali di halaman. Tanpa spasi sebelum titik dua, tanpa koma menggantung, "Anda" kapital. Menggantikan teks di bagian lama (screenshot 1-3) dan v6.
- **Kolom referensi:** judul "Foto Referensi". Ikon info, tooltip, dan keterangan HP "Foto ini dipakai..." dihapus.
- **Kotak hasil (kolom kamera, mengisi tinggi kolom, isi terpusat vertikal):** ikon centang (animasi v3 tetap), judul "Presensi masuk tercatat" atau "Presensi pulang tercatat" (dari `side` in/out; tanpa koma), jam besar 32 px tebal format `HH.mm` (zona Asia/Jakarta), di bawahnya tanggal panjang "Kamis, 10 Desember 2026", lalu satu baris `<mode> · <nama kantor>` (mis. "WFO · Kementerian ATR/BPN"; WFH: "WFH"). Nama, Unit, "Posisi : ... (Radius N m)", dan "Lokasi Presensi : ..." DIHAPUS (sudah ada di ringkasan atau tidak perlu).
- **Kolom Informasi Lokasi:** saat mengambil sampel hanya "Mengambil lokasi" + titik progres (tanpa "(n dari 3 titik)" dan tanpa "..."). Setelah ada lokasi: hanya kotak jarak "47 m dari Kementerian ATR/BPN" (di luar radius: "350 m dari Kementerian ATR/BPN, di luar radius") lalu peta. Paragraf "Lokasi Anda saat ini : (akurasi ...)" dan "Anda melakukan presensi dari lokasi ini : ... dengan jarak ..., pada ..., [kantor], IP: ..." DIHAPUS; setelah tersimpan kotak jarak memakai nilai tersimpan. Placeholder error tetap "Lokasi belum tersedia."
- **Popup peta:** "Posisi Anda" (tanpa tanda seru).
- **Baris ringkasan:** Akurasi Lokasi, Lokasi Presensi, Jarak, dan sel keempat **Jaringan** (ikon jaringan) bernilai "Kantor" atau "Luar kantor" setelah tersimpan, "-" sebelumnya. Kotak petunjuk "Ikuti instruksi gerakan kepala..." DIHAPUS (instruksi sudah tampil besar di atas kamera). HP: 2x2.
- **Dialog presensi ulang:** teks yang ada dipertahankan isinya tetapi dirapikan: tanpa spasi sebelum titik dua, "Anda" kapital.

## Halaman admin v7 (2026-12-10, permintaan pemilik: "ui-nya diperbaiki, efek JS dan CSS juga, backend tanpa bug")
Masalah v6 di halaman admin: form edit, wajah, dan tombol aksi menumpuk di dalam sel tabel sehingga tiap baris setinggi 150 px. Tombol "Edit akun" memakai ikon plus. Kartu pencarian dan tombol "Tambah akun" terpisah dan kosong. Status ditulis sebagai teks polos. Berlaku untuk Pegawai & admin, Unit kerja, Tipe pegawai, Kantor, IP kantor, dan Pengaturan. Palet v5, kerangka v6, dan semua teks fungsional tetap.

**Pola daftar (Pegawai dan katalog)**
- **Bilah alat** satu kartu, satu baris: kolom cari dengan ikon kaca pembesar di dalam input (lebar fleksibel, maks 480 px) + tombol "Cari" sekunder; di kanan jumlah data 14 px `#5C524F` ("3 akun", "1 kantor") lalu tombol utama merah "Tambah akun" / "Tambah <item>" berikon plus. Katalog tidak punya pencarian, jadi bilah alat hanya jumlah + tombol tambah. "Hapus pencarian" tampil sebagai tautan kecil di samping jumlah saat ada pencarian. HP: cari selebar penuh di baris pertama, jumlah dan tombol tambah di baris kedua.
- **Tabel** dalam satu kartu tanpa padding luar; kepala tabel latar `#F7F3EE` 13 px tebal `#5C524F`; baris tinggi 64 px, isi terpusat vertikal, garis bawah `#ECE6DE`, hover latar `#FBF8F4`. Kolom Tindakan rata kanan dan sempit.
- **Pegawai, kolom:** Pegawai (avatar bulat 40 px + nama 15 px tebal `#1C1917` + nama pengguna 13 px `#5C524F` di bawahnya), Unit kerja (nama unit atau "-"), Peran (lencana), Status (lencana), Tindakan. Kolom "Nama pengguna" terpisah dihapus karena sudah di bawah nama.
- **Lencana** tinggi 24 px, sudut 6 px, 12.5 px tebal, titik 6 px di depan: Aktif = latar `#E9F5F1` teks `#116B59`; Nonaktif = latar `#F1ECE6` teks `#5C524F`; Administrator = latar `#332C2B` teks `#FDD000` tanpa titik; Pegawai = latar `#F1ECE6` teks `#332C2B` tanpa titik; "Wajah terdaftar" = latar `#E9F5F1` teks `#116B59`; "Belum ada wajah" = latar `#FDECEC` teks `#8F1D1D`. Lencana status bertumpuk dengan jarak 4 px bila dua.
- **Tindakan:** tombol ikon 36 px (sudut 8 px, garis `#E3DCD3`, ikon 18 px `#332C2B`, hover latar `#F1ECE6`) dengan `aria-label` dan tooltip CSS: Ubah (pensil), Wajah referensi (kamera, hanya pegawai), lalu tombol "Lainnya" (tiga titik) yang membuka menu kecil berisi "Reset kata sandi" dan "Hapus akun" (teks `#8F1D1D`). Katalog: Ubah (pensil) dan Hapus (tong sampah, ikon `#8F1D1D`). Hapus dan reset tetap memakai dialog konfirmasi yang ada. Akun sendiri tidak punya "Hapus akun".
- **Menu "Lainnya":** Popover API (`popover` + `popovertarget`), kartu putih sudut 10 px, bayangan lembut, lebar 200 px, rata kanan di bawah tombol. Item 40 px berikon. Tutup dengan Esc, klik luar, atau setelah memilih.
- **Laci (drawer) form:** tambah, ubah, dan wajah referensi dibuka di `<dialog class="drawer">` dari kanan, lebar 480 px (HP: lembar bawah selebar penuh, tinggi maks 90vh, sudut atas 16 px). Isi: kepala (judul 20 px tebal, mis. "Tambah akun", "Ubah akun Budi Santoso", "Wajah referensi", tombol tutup X), badan bergulir dengan form grid 1 kolom (label di atas input, input tinggi 44 px), kaki lengket berisi "Batal" sekunder + tombol simpan merah. Satu dialog per form (ubah: satu per baris). Form ubah dan wajah TIDAK lagi berada di dalam sel tabel.
- **Wajah referensi di laci:** foto referensi sekarang (bila ada) 160 px di atas, lalu input berkas, pratinjau, status, dan tombol simpan. Hook `data-face-form`, `.face-preview`, `[role=status]` dan perilaku JS deteksi wajah tetap.
- **Kosong:** baris kosong menjadi blok tengah dengan ikon garis 40 px `#B5AAA0`, teks yang sudah ada, dan (saat pencarian) tautan "Hapus pencarian".
- **HP (< 640 px):** baris menjadi kartu (hook `data-mobile-card` tetap): avatar + nama + nama pengguna di atas, lencana dalam satu baris, tombol ikon di kanan atas kartu.

**Pengaturan**
- Satu kartu dengan baris pengaturan dua kolom (desktop): kiri label 15 px tebal + keterangan 13 px `#5C524F` (maks 440 px); kanan input lebar 220 px lalu tautan-tombol kecil "Pulihkan bawaan" (ikon putar balik, teks `#A50E26`, tanpa kotak). Baris dipisah garis `#ECE6DE`, padding 20 px. Kaki kartu lengket di bawah layar berisi "Simpan pengaturan" merah, rata kanan. HP: satu kolom.

**Kantor dan IP kantor**
- Kantor: kolom Nama, Status (lencana Aktif/Nonaktif), Radius rata kanan "200 m" angka tabular. IP kantor: kolom Label, CIDR monospace 14 px. Kartu "IP Anda saat ini" menjadi strip info satu baris (ikon jaringan, latar `#F1ECE6`) di atas bilah alat.

**Gerak (hormati `prefers-reduced-motion`: semua jadi instan)**
- Laci: masuk geser dari kanan 24 px + pudar 220 ms `cubic-bezier(.2,.8,.2,1)`, latar belakang `rgba(28,25,23,.45)` pudar 180 ms; keluar 160 ms. HP: lembar naik dari bawah. Gulir halaman dikunci selama laci terbuka. Fokus ke input pertama saat dibuka, kembali ke tombol pemicu saat ditutup. Tutup dengan Esc, klik latar, X, atau Batal.
- Popover menu: pudar + skala .96 ke 1 dari pojok kanan atas, 120 ms.
- Setelah simpan/tambah berhasil, baris yang berubah disorot: latar `#FFF6CC` memudar ke transparan dalam 1.6 s (server mengirim id lewat session flash `highlight`; JS menggulir baris itu ke tengah bila di luar layar). Satu kali, bukan animasi berulang.
- Tooltip tombol ikon: muncul setelah 300 ms hover atau saat fokus keyboard, pudar 100 ms.
- Tidak ada animasi masuk berurutan (stagger) pada baris tabel.

**Perilaku form**
- Bila validasi gagal, laci form yang dikirim terbuka lagi otomatis dengan isian lama (`old()`) dan pesan error di bawah field masing-masing. Form diberi input tersembunyi `_form` ("create", "edit-<id>", "face-<id>") agar laci yang tepat terbuka dan isian lama tidak bocor ke form baris lain.
- Setelah simpan, kembali ke halaman daftar dengan pencarian dan nomor halaman yang sama.

## Admin v7.1: gangguan Wi-Fi dan lokasi WFH (2026-12-11, lihat SPEC "Aturan lokasi v2")
Mengikuti pola v7 (bilah alat, lencana, tombol ikon, laci, sorot baris). Tidak ada pola baru.
- **Kantor:** kolom baru "Wi-Fi": lencana "Normal" (latar `#E9F5F1` teks `#116B59`) atau "Gangguan s.d. 23.59" (latar `#FDECEC` teks `#8F1D1D`). Tombol ikon baru "Gangguan Wi-Fi" (ikon wifi-off) membuka laci: status sekarang, isian "Alasan" (wajib), tombol merah "Aktifkan mode gangguan"; bila aktif: siapa, kapan, alasan, dan tombol sekunder "Akhiri gangguan" (dialog konfirmasi `data-confirm`). Di bawahnya "Riwayat" 10 log terakhir (tanggal jam, admin, Mulai/Selesai, alasan) 13 px.
- **Pegawai:** tombol ikon baru "Lokasi WFH" (ikon rumah, hanya peran pegawai) di antara kamera dan "Lainnya"; lencana kecil angka jumlah lokasi aktif di pojok ikon bila > 0. Laci "Lokasi WFH <nama>": daftar lokasi (nama tebal, koordinat 13 px monospace, radius, lencana Aktif/Nonaktif, tombol ikon ubah dan hapus) lalu form tambah (Nama, peta klik pilih koordinat seperti form Kantor, Lintang, Bujur, Radius m bawaan 100, Aktif). Ubah lokasi membuka form yang sama terisi di laci yang sama. Kosong: "Belum ada lokasi WFH." Maksimal 5: tombol tambah diganti teks "Maksimal 5 lokasi."
- **Pengaturan:** label dan keterangan `wfh_allowed` baru (lihat SPEC).
- **Rekap:** "WFH · <nama lokasi>" dan catatan gangguan Wi-Fi memakai gaya teks catatan yang ada.
- Ikon baru di `partials/icon`: `home`, `wifi-off` (garis 1.75 px seragam).

## Laci Lokasi WFH v7.2 (2026-12-11, menggantikan bagian "Pegawai" laci WFH di v7.1)
Masalah v7.1: lima isian bertumpuk penuh lebar, peta kecil di bawah dan menampilkan seluruh Indonesia, lintang/bujur diketik manual, pilihan "Aktif" muncul saat menambah.
- **Lebar:** laci ini memakai kelas `drawer-wide` = `min(760px, 100%)`. Laci lain tetap 480 px.
- **Urutan isi:** (1) daftar lokasi tersimpan, (2) form tambah/ubah. Footer laci lengket berisi tombol form yang sedang tampil.
- **Daftar:** tiap lokasi satu kartu (latar `--surface`, garis `--card-line`, radius 10 px): ikon rumah, nama tebal, baris kecil "Radius 100 m · -6.2xxxxx, 106.8xxxxx" (koordinat 5 desimal), lencana Aktif/Nonaktif, tombol ikon ubah dan hapus. Kosong: ikon rumah abu 32 px + "Belum ada lokasi WFH. Tambahkan titik rumah pegawai di bawah."
- **Form:**
  - Baris 1 (grid 2 kolom, 1 kolom di < 560 px): "Nama lokasi" (placeholder "Rumah") dengan chip cepat di bawahnya: Rumah, Kos, Rumah orang tua (klik mengisi nama); "Radius" chip 50 / 100 / 200 / 300 m (terpilih = latar charcoal teks putih) + isian angka kecil 20-1000.
  - Baris 2: isian "Tempel koordinat atau tautan Google Maps" (placeholder "-6.2088, 106.8456"). Menerima "lat, lng", "lat lng", dan tautan yang memuat `@lat,lng`, `q=lat,lng`, `ll=lat,lng`, atau `!3dlat!4dlng`. Valid: peta pindah ke titik itu (zoom 17) dan teks bantuan "Titik diambil dari teks yang ditempel."; tidak valid: pesan merah "Format tidak dikenali. Contoh: -6.2088, 106.8456". Tanpa layanan geocoding luar.
  - Peta: tinggi 340 px (260 px di < 560 px), radius 12 px. Pusat awal: titik lokasi yang diubah; kalau tambah baru: lokasi pertama pegawai itu, kalau tidak ada: kantor aktif pertama, zoom 15 (bukan seluruh Indonesia). Klik peta memindah penanda; penanda bisa diseret; lingkaran radius ikut berubah langsung saat chip/isian radius berubah. Kursor crosshair di atas peta.
  - Di bawah peta: "Titik: -6.20880, 106.84560" (tabular, 13 px) atau, bila kosong, "Belum ada titik. Klik peta atau tempel koordinat." Lintang dan bujur jadi `input type=hidden` (nama field tetap `latitude`, `longitude`); error validasi lintang/bujur tampil di bawah peta.
  - "Aktif" hanya muncul saat mengubah, sebagai sakelar (checkbox bergaya switch) "Lokasi aktif"; tambah baru selalu aktif (`is_active=1` hidden).
- **Footer:** tambah: "Simpan lokasi" (merah). Ubah: "Batal" (sekunder) + "Simpan perubahan". Maksimal 5: form tambah diganti teks "Maksimal 5 lokasi. Hapus salah satu untuk menambah."
- Fungsi parse koordinat ditaruh di modul JS murni (`resources/js/coordinates.js`) dan diuji node.

## Masa berlaku di laci Lokasi WFH (v7.3, lihat SPEC "Masa berlaku lokasi WFH")
- Form tambah/ubah, setelah baris Nama/Radius: label "Masa berlaku", dua isian tanggal berdampingan "Mulai" dan "Sampai" (1 kolom di < 560 px), lalu chip cepat: "Hari ini saja" (mulai = sampai = hari ini), "1 minggu" (hari ini s.d. +6 hari), "1 bulan" (hari ini s.d. +1 bulan -1 hari), "Tanpa batas" (sampai dikosongkan). Chip yang cocok dengan isian saat ini aria-pressed. Bawaan tambah: mulai hari ini, sampai kosong. Teks bantuan di bawah: "Di luar tanggal ini pegawai tidak bisa presensi dari lokasi ini."
- Kartu lokasi: baris kecil tambahan, dan lencana status menggantikan Aktif/Nonaktif:
  - nonaktif: "Nonaktif" (abu)
  - belum mulai: "Mulai 20 Des" (emas, latar #FFF6CC teks #6B5200)
  - berlaku dengan batas: "s.d. 31 Des" (hijau seperti Aktif)
  - berlaku tanpa batas: "Aktif" (hijau)
  - sudah lewat: "Berakhir" (abu)
  Baris kecil: "Radius 300 m · 15 Des 2026 – 31 Des 2026" atau "Radius 300 m · Mulai 15 Des 2026, tanpa batas". Tanggal bahasa Indonesia.
- Lencana angka di tombol rumah daftar pegawai menghitung lokasi yang berlaku hari ini.

## Tabel Rekap Presensi v8 (2026-12-12, menggantikan aturan tabel Rekap lama, "tiru screenshot 4", dan kartu HP rekap)
Masalah: 17 kolom sempit, teks bertabrakan, geser samping, data identitas berulang di tiap baris pegawai, dan hal penting (terlambat, lupa keluar) tersembunyi di kolom terakhir. Prinsip: satu baris = satu hari kerja, terbaca sekilas, tanpa geser samping pada lebar >= 768 px. Unduhan Excel TIDAK berubah.

**Kolom (desktop dan tablet)**
1. **Tanggal:** angka tanggal besar (22 px, 700, tabular) dengan "Des 2026" dan nama hari ("Jumat") 13 px di sampingnya.
2. **Pegawai** (hanya admin): nama tebal; baris kedua NIK 13 px; baris ketiga unit 13 px, maksimal 2 baris, teks penuh di `title`.
3. **Masuk:** jam besar "09.59" (18 px, 700, tabular) + lencana mode di kanannya. Baris kedua 13 px: "Kementerian ATR/BPN · 35 m" atau "<nama lokasi WFH> · 8,2 km dari kantor" (>= 1000 m memakai km satu desimal, koma). Baris ketiga hanya bila ada hal tak biasa: catatan lokasi, atau "IP luar" untuk WFO tanpa catatan. IP kantor yang normal tidak ditulis di layar.
4. **Keluar:** sama. Kosong: "Belum presensi" bila tanggalnya hari ini (WIB), selain itu "Tidak presensi".
5. **Jam kerja:** "8 j 12 m" (tabular). Bila belum lengkap: "-".
6. **Status:** lencana bertumpuk/berbaris: "Tepat waktu" hanya bila ada jam masuk, tidak terlambat, tidak pulang cepat, dan tidak kurang presensi keluar; "Terlambat 1 j 44 m" (di bawah 60: "Terlambat 12 m"); "Pulang cepat 20 m"; "Tidak presensi keluar" (hanya tanggal lampau; hari ini memakai "Masih bekerja"); admin: "Perlu dicek · skor 55" dengan sisi masuk/keluar. Di bawahnya tautan foto admin ("Foto masuk", "Foto keluar", tetap `data-snapshot`) atau "Foto dihapus (retensi)".

**Gaya**
- Tanpa garis vertikal dan tanpa kotak bingkai; hanya garis horizontal 1 px `--card-line`, kepala tabel lengket 13 px tebal latar `#F7F3EE` (bukan huruf kapital semua), isi padding 14 px 12 px, rata atas. Hover baris latar `#FBF8F4`. Tanpa garis warna di sisi baris.
- Lencana: pakai keluarga `admin-badge` yang ada. WFO `#E9F5F1`/`#116B59`; WFH `#FFF6CC`/`#6B5200`; Terlambat dan Pulang cepat `#FFF1DC`/`#7A4300`; Tidak presensi keluar dan Perlu dicek `#FDECEC`/`#8F1D1D`; Tepat waktu hijau; Masih bekerja abu. Teks selalu ada, warna bukan satu-satunya penanda. Kontras AA.
- Jam memakai `<time datetime>` lengkap dengan detik, dan detik tersedia di `title`.
- Pegawai biasa: identitas (nama, NIK samar, unit) tampil SEKALI sebagai baris judul kartu hasil, bukan kolom. Admin: judul kartu "Daftar presensi". Di kanan judul: "<n> presensi".
- Kosong: ikon kalender 40 px, "Tidak ada presensi pada periode ini.", teks bantu "Ubah periode atau filter di atas."
- Paginasi disembunyikan bila hanya satu halaman.

**HP (< 768 px):** daftar satu kartu per hari: baris atas tanggal + jam kerja; admin menambah nama + NIK; dua blok Masuk | Keluar berdampingan (jam besar, lencana mode, lokasi dan jarak); baris bawah lencana status dan tautan foto. Tanpa tabel label-nilai dan tanpa kotak di dalam kotak; pemisah garis tipis saja.

## Pemilih periode Rekap v8.1 (2026-12-12, menggantikan dua isian tanggal yang terbuka di bawah tombol)
- **Tombol periode:** ikon kalender, "1 Des – 12 Des 2026", lalu jumlah hari "12 hari" 13 px dan chevron yang berputar 180 derajat saat terbuka (180 ms). Saat terbuka garis tombol `#C8102E`.
- **Panel melayang** tepat di bawah tombol (tidak mendorong isi halaman), latar putih, radius 14 px, bayangan lembut, di atas kartu tabel. Desktop: kolom kiri pilihan cepat, kanan dua bulan berdampingan. Kontainer sempit: satu bulan, pilihan cepat jadi baris chip di atas. HP (< 768 px): lembar dari bawah (dialog modal) satu bulan, sel minimal 44 px.
- **Pilihan cepat:** Hari ini, 7 hari terakhir, Bulan ini, Bulan lalu, 30 hari terakhir. Yang cocok dengan rentang sekarang ditandai (latar charcoal teks putih, aria-pressed).
- **Kalender:** minggu mulai Senin, nama hari dan bulan Indonesia. Klik pertama = awal, klik kedua = akhir (otomatis ditukar bila terbalik). Saat memilih akhir, rentang sementara mengikuti kursor atau fokus. Ujung rentang lingkaran `#C8102E` teks putih; tengah pita menyambung `#FBE9EC`; hari ini bergaris emas `#FDD000`; hari Minggu teks `#8F1D1D`. Maksimal 93 hari: tanggal di luar jangkauan redup dan tidak bisa dipilih, dengan teks "Maksimal 93 hari."
- **Kaki panel:** ringkasan langsung "1 Des – 12 Des 2026 · 12 hari", tombol "Batal" dan "Terapkan" (merah). "Terapkan" langsung memuat hasil dengan filter lain tetap. Batal, Esc, atau klik di luar mengembalikan nilai semula.
- **Gerak:** panel muncul dari tombol (opacity + scale .97 + geser 6 px, 180 ms, `--enter`), menutup 120 ms. Ganti bulan: kalender bergeser 24 px sesuai arah + memudar, 200 ms. Pita rentang melebar dari ujung awal (160 ms); ujung terpilih membesar dari .8 ke 1 (140 ms). Angka jumlah hari berganti dengan geser kecil. Setelah hasil dimuat, baris rekap muncul berurutan (opacity + 6 px, 180 ms, jeda 25 ms, hanya 10 baris pertama). `prefers-reduced-motion`: tanpa gerak.
- **Aksesibilitas:** pola grid kalender WAI-ARIA: panah, Home/End, PageUp/PageDown, Enter/Spasi, Esc; fokus kembali ke tombol; perubahan rentang diumumkan `aria-live`. Tanpa JavaScript, dua isian tanggal bawaan tetap tampil dan berfungsi.

## Saringan antislop untuk Rekap v8 dan v8.1 (2026-12-12, mode During, dial tetap ENERGY 1 / RHYTHM 1 / MOTION 2)
Membaca ini sebagai: layar kerja rekap kehadiran untuk pegawai dan admin kementerian, bahasa visual panel resmi PSKP. Keputusan layar: "hari mana yang bermasalah?" Titik fokus: lencana pengecualian.
- **Dihapus karena hanya hiasan (R-19):** baris rekap muncul berurutan dan angka jumlah hari bergeser. Gantinya status memuat yang jujur: setelah "Terapkan", tombol berisi "Memuat..." dan tabel diredupkan sampai halaman baru tampil (R-27).
- **Lencana hanya untuk pengecualian (R-09):** WFO dan "Tepat waktu" menjadi teks biasa 13 px `#5C524F`. Lencana tersisa: WFH, Terlambat, Pulang cepat, Tidak presensi keluar, Perlu dicek. "Masih bekerja" teks biasa. Dengan begitu hari bermasalah langsung terlihat.
- **Sudut (R-11):** pilihan cepat bersudut 8 px, bukan pil. Lingkaran hanya untuk ujung rentang tanggal.
- **Bayangan (R-12):** hanya panel periode, karena memang melayang di atas isi.
- **Alasan gerak (R-31):** panel tumbuh dari tombol = menunjukkan asalnya; kalender bergeser = arah waktu; pita melebar = rentang yang sedang dipilih; chevron = keadaan buka/tutup.
- **Motif:** tanggal merah untuk hari Minggu dan lingkaran merah PSKP, seperti kalender dinding kantor.
- Teks kosong menyebut sebab dan tindakan: "Belum ada presensi pada 1 Des – 12 Des 2026. Pilih periode lain atau longgarkan filter."

## Saringan unslop untuk Rekap (2026-12-12, mode polish)
Hasil audit layar 1280 px: tidak ada gradien, glow, emoji, atau kata promosi. Merek PSKP, palet, font, dan susunan tetap. Arah:
- **Produk:** rekap jam masuk dan keluar pegawai Ditjen PSKP, untuk menemukan hari yang bermasalah.
- **Karakter:** resmi, teliti, hangat.
- **Dunia:** buku absen dan kalender dinding kantor.
- **Momen:** kalender periode. Satu-satunya tempat di layar ini yang kaya warna dan gerak.
- **Ciri khas:** angka tanggal hari Minggu merah `#8F1D1D`, di kalender dan juga di kolom Tanggal tabel.

Temuan dan perbaikan (hanya lingkup /rekap, gaya bersama halaman lain tidak berubah):
1. Jarak di luar kisi 4 px (11,2 / 9,1 / 7,7 / 6,3 / 5,6 / 3 px pada filter, tombol, lencana): pakai 4, 8, 12, 16, 24; kelipatan 2 boleh di dalam lencana.
2. Sudut tidak sefamili (kontrol 4 px di kartu 16 px): kontrol filter, tombol, dan tombol periode 8 px; lencana 6 px; panel 14 px; isi panel 8 px.
3. Terlalu banyak ukuran teks (9): pakai 13, 14, 16, 18, 22, 28 saja. Lencana 13 px, judul kartu 18 px.
4. Terlalu banyak tebal: tebal hanya untuk angka tanggal, jam, nama pegawai, judul, dan lencana pengecualian. Label filter dan kepala tabel bobot 600 warna `#5C524F` boleh tetap.
5. Titik tengah menggantung di ujung baris ("Contoh ·"): jarak berada di barisnya sendiri di bawah nama lokasi, tanpa titik tengah.
6. Semua tombol di baris filter setinggi 44 px; isian sejajar dalam satu baris dasar.
7. Gerak hanya `transform` dan `opacity` (pita rentang memakai `scaleX` dari ujung awal, bukan `width`), satu kurva `--enter`, tanpa `transition: all`. Tombol ditekan: scale .98.
8. Label dan teks pendek tanpa titik di akhir: "Maksimal 93 hari".
Tidak dipakai dari unslop karena bertentangan dengan arah yang sudah ada: ikon lucide (aplikasi punya set ikon sendiri) dan penggantian font.

## Halaman Profil v9 (2026-12-12, antislop During + unslop; dial ENERGY 1 / RHYTHM 1 / MOTION 1)
Membaca ini sebagai: kartu pegawai digital untuk pegawai kementerian, bahasa visual panel resmi PSKP. Keputusan layar: "apakah data saya siap untuk presensi, dan di mana saya boleh presensi?"
- **Dunia:** kartu identitas kantor. **Titik fokus:** foto pegawai. **Ciri khas:** foto potret 3:4 seperti pas foto, bukan lingkaran kecil.
- **Lebar:** isi maksimal 880 px, rata kiri dengan judul halaman, supaya data pendek tidak terentang.
- **Kartu pegawai** (satu kartu): kiri foto 160 x 212 px sudut 12 px, `object-fit: cover`, titik fokus 50% 30%, garis `#E3DCD3`; tanpa foto: inisial 48 px di latar `#F1ECE6`. `alt` "Foto wajah referensi". Di bawah foto: status wajah 13 px, ikon centang hijau `#116B59` atau ikon peringatan `#8F1D1D` + teks (bukan warna saja). Kanan: nama 22 px tebal, baris "Tipe pegawai, Unit kerja" 14 px, lalu daftar data dua kolom label/isi: label 13 px biasa `#5C524F` lebar 140 px, isi 16 px `#1C1917`; baris dipisah garis tipis. Isi lebih menonjol daripada label.
- **Data kosong:** "Belum diisi" `#5C524F`. Bila ada yang kosong, satu kalimat di bawah daftar menyebut datanya: "NIK dan unit kerja belum diisi. Hubungi admin untuk melengkapinya." Tidak tampil bila lengkap. Untuk admin kalimatnya: "... Lengkapi lewat menu Pegawai & admin." dengan tautan.
- **Lokasi presensi** (kartu kedua, hanya pegawai): judul 18 px; tiap lokasi satu baris: kiri "Kantor" atau "WFH" 13 px lebar 80 px, kanan nama 16 px dan syarat/masa berlaku 13 px. "Berlaku sekarang" teks biasa; yang belum mulai memakai lencana "Mulai 14 Des 2026" `#FFF6CC`/`#6B5200`.
- **Keamanan akun** (baris terakhir, bukan kartu penuh): "Kata sandi" + tombol sekunder "Ganti kata sandi" ke `password.edit`.
- Jarak kisi 4 px: dalam kartu 24, antar kelompok 24, antar baris 12. Sudut kartu 16, tombol 8. Ukuran teks hanya 13, 14, 16, 18, 22, 28.
- **HP (< 640 px):** foto 120 x 160 px di atas, nama di bawahnya, label di atas isi. Tanpa geser samping.
- Tanpa animasi baru. Hover dan fokus memakai gaya yang ada.

## Presensi Daring v9 (2026-12-12, antislop During + unslop; dial ENERGY 1 / RHYTHM 1 / MOTION 2; menggantikan susunan tiga kolom dan baris ringkasan)
Membaca ini sebagai: layar tugas harian satu menit untuk pegawai. Keputusan layar: "apa yang harus saya lakukan sekarang?" **Titik fokus:** kamera dan perintahnya. **Ciri khas:** pas foto referensi di sudut kamera, seperti petugas mencocokkan wajah dengan kartu.
- **Muat satu layar tanpa gulir** pada desktop >= 1024 px lebar dan >= 640 px tinggi viewport (uji 1366x768 jendela 1366x625 sampai 650, 1536x790, 1920x950, 2560x1300). Kartu mengisi `100dvh` dikurangi bilah atas, judul, dan padding lewat flex/grid (`min-height: 0`), BUKAN angka piksel tetap per layar dan bukan `zoom`/`transform: scale`. Tinggi < 640 px: ukuran minimal dipakai dan halaman bergulir biasa; tidak ada isi yang terpotong. Judul halaman boleh lebih rapat di halaman ini (ikon 44 px, jarak 16 px) bila tinggi < 760 px.
- **Dua kolom:** kamera `minmax(0, 1.7fr)`, lokasi `minmax(280px, 1fr)`, jarak 24 px, garis pemisah tipis. Isi maksimal 1440 px.
- **Kamera:** perintah 22 px tebal + "2 dari 3" teks 14 px; video `object-fit: contain` di bingkai arang yang mengisi sisa tinggi, rasio asli, wajah tidak terpotong; panduan wajah, panah, dan batang toleh tetap menempel pada gambar video, bukan pada bingkai kosong. Batang toleh tidak menggeser tata letak (ruang dicadangkan).
- **Foto referensi:** 3:4, tinggi 22% bingkai (min 88 px, maks 160 px), kiri bawah, garis putih 2 px, sudut 8 px, label "Foto referensi" untuk pembaca layar. Bila menimpa wajah atau panah pada bingkai sempit, pindah ke area kosong di samping video. Di HP: 64 x 84 px.
- **Panel lokasi:** judul "Lokasi" 18 px; kotak jarak (sekali saja); peta mengisi sisa tinggi (min 180 px); di bawahnya daftar dua baris label/isi 13/16 px: Jaringan ("Wi-Fi kantor" / "Bukan Wi-Fi kantor" / "Wi-Fi kantor sedang gangguan"), Akurasi ("12 m"). Di lokasi WFH atau di luar radius, Jaringan tetap tampil netral, bukan peringatan.
- **Jarak:** < 1000 m "47 m"; >= 1000 m kilometer koma satu desimal, tanpa desimal bila nol atau >= 10 km ("1,2 km", "27 km"). Berlaku di kotak jarak, pesan, dan dialog presensi ulang.
- **Keadaan berhenti (di luar / salah jaringan):** bingkai kamera berisi ikon pin atau jaringan 40 px, pesan 18 px, dan satu tombol merah, teks terang di arang. Foto referensi disembunyikan. Peta tetap tampil menunjukkan posisi dan kantor. Saat menunggu sampel pertama: "Memeriksa lokasi".
- **Hasil berhasil, galat, dan dialog konflik** memakai gaya yang ada dan juga muat satu layar.
- **HP dan tablet (< 1024 px):** satu kolom: perintah, kamera, lokasi. Bergulir wajar; perintah dan kamera terlihat utuh tanpa gulir di 375x667. Tanpa geser samping.
- Penanda peta posisi memakai merah PSKP `#C8102E`, bukan penanda biru bawaan Leaflet; lingkaran kantor arang `#332C2B`; WFH tetap emas putus-putus.
- Gerak: yang ada saja; keadaan berhenti muncul dengan opacity 180 ms. `prefers-reduced-motion` tanpa gerak.
