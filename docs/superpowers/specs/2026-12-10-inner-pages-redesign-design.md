# Redesain halaman dalam (desain)

Tanggal: 2026-12-10. Disetujui pemilik di percakapan.

## Maksud
Halaman login baru (palet logo PSKP, peta titik, lencana, bloom) jauh lebih rapi daripada halaman setelah login, yang masih meniru tata letak aplikasi lama (tiga kolom sama berat di panel arang, instruksi kecil, sidebar teks). Pemilik mengirim mockup Presensi Daring (bilah atas putih berlogo, sidebar berikon, judul berikon, satu kartu besar dengan referensi / kamera / lokasi, baris ringkasan) dan meminta tampilan itu dengan palet yang sudah diterapkan.

## Tujuan
- Seluruh halaman setelah login memakai kerangka dan komponen DESIGN.md "Halaman dalam v6".
- Presensi Daring memberi urutan jelas: instruksi kamera paling menonjol, langkah "n dari 3", lokasi ringkas dengan jarak di kotak sorot, ringkasan angka di bawah.

## Bukan tujuan
- Mengubah alur, logika liveness/lokasi, route, izin, atau teks fungsional.
- Fitur notifikasi (lonceng di mockup tidak dibuat).
- Mengubah login.

## Anti-tujuan
- Elemen yang tampak bisa diklik tapi tidak berfungsi.
- Teks di bawah kontras 4.5:1; emas sebagai teks di latar terang.
- Overflow horizontal di HP; peta atau kamera terpotong di tablet.
- Test perilaku yang ada rusak karena hook `data-*` berubah.

## Pendekatan
- Dipilih: ikuti mockup pemilik dengan palet v5 (arang/merah/emas/putih hangat). Penyimpangan disetujui: tanpa lonceng; hiasan sidebar = peta titik emas (bukan gambar gedung, tidak perlu aset baru dan mengikat dengan login); ikon judul = pindai wajah (bukan sidik jari).
- Ditolak: mempertahankan tata letak lama dan hanya memoles warna (pemilik menilai tidak setara login); tema gelap penuh seperti login (kamera dan tabel lebih sulit dibaca, dan berat untuk pemakaian harian).

## Diputuskan pemilik
Tata letak mockup, palet yang sudah diterapkan, tiga penyimpangan di atas.

## Diserahkan ke builder
Struktur Blade/partial, nama kelas, pemetaan state attendance.js ke chip "n dari 3" (tanpa mengubah logika), detail tabel admin selama mengikuti komponen v6.

## Detail visual
DESIGN.md bagian "Halaman dalam v6".

## Keputusan supervisor (dari cek peninjau; bukan keputusan pemilik)
1. **Chip "n dari 3":** boleh menambah kait tampilan kecil (presentasi saja) di `attendance-ui.js`/`attendance.js`, logika liveness tidak berubah. Pemetaan: model siap dan mencari/menunggu wajah, atau fase `recalibrate` = 1; fase `turn` = 2; fase `return`, `verified`, dan menyimpan = 3. Chip disembunyikan saat memuat model, saat error, dan setelah berhasil. Judul instruksi tetap memakai teks `data-camera-status` di semua keadaan.
2. **Ringkasan dan kotak sorot:** boleh menambah target `data-*` baru dan beberapa baris di `attendance.js` untuk mengisinya dari nilai yang sudah dihitung (akurasi, nama kantor terdekat, jarak, di dalam/luar radius). Kotak sorot adalah node baru; kalimat lama `data-preview-distance` boleh dipindah ke dalamnya. Status luar radius diekspos sebagai `data-state="outside"` pada kotak. Sebelum ada lokasi semua nilai "-"; setelah tersimpan memakai nilai tersimpan.
3. Tombol `data-retry` (Ulangi) berada di kolom kamera, di bawah kotak hasil/video.
4. **Tanpa foto referensi:** kartu hanya berisi kolom referensi kosong (lebar penuh, teks lama), tanpa kamera, lokasi, dan ringkasan. Pembungkus `#attendance` boleh diperlebar ke seluruh kartu termasuk ringkasan.
5. Ikon menu dipilih builder dari set yang disebut; daftar menu = menu yang ada sekarang (tidak menambah menu Beranda).
6. CSS/markup lama (panel arang, kaki halaman, grid lama) dihapus. Judul halaman lewat `@section('title')` + `@section('page-icon')` + `@section('page-description')`. Keterangan (supervisor): Rekap "Riwayat presensi pegawai per periode"; Profil "Data akun dan identitas Anda"; Beranda "Ringkasan presensi hari ini"; Pegawai & admin "Kelola akun dan wajah referensi pegawai"; Unit kerja "Kelola daftar unit kerja"; Tipe pegawai "Kelola daftar tipe pegawai"; Kantor "Kelola lokasi dan radius kantor"; IP kantor "Kelola alamat IP jaringan kantor"; Pengaturan "Atur ketentuan presensi". Halaman lain tanpa keterangan bila tidak disebut.
7. **Responsif:** perilaku sidebar sekarang tetap (laci di < 768 px, bisa dilipat di desktop). Tata letak kartu Presensi memakai container query pada kartu: 3 kolom bila lebar isi kartu >= 1000 px, tata letak tablet bila 640 sampai 999 px, HP bila < 640 px. Jadi sidebar terbuka di layar 1280 px otomatis memakai tata letak tablet bila sempit; kamera dan peta tidak pernah terpotong.
8. Kontrak hook adalah test di `tests/` (PHP dan `tests/js`); semuanya harus lulus. `npm run build` wajib dijalankan.
9. Bilah atas memakai `brand-logos` yang ada pada 40 px; menu akun tetap berperilaku sama.
