# Spesifikasi Aplikasi Presensi

Aplikasi presensi kehadiran pegawai (programmer dan jenis pekerja lain) dengan verifikasi wajah, lokasi GPS, dan IP. Target deploy: **Rumahweb shared hosting cPanel** (PHP 8.3, MySQL, tanpa Python, tanpa Node di server, tanpa queue worker permanen).

## Stack

- Laravel 13, PHP 8.3, MySQL 8 (lokal: Laragon, database `presensi`, user `root` tanpa password).
- Timezone `Asia/Jakarta` (sudah diset di `config/app.php` lewat `APP_TIMEZONE`). Locale `id`.
- Blade untuk view. Aset frontend dibangun lokal (Vite) lalu folder `public/build` ikut di-upload; server tidak menjalankan npm.
- Excel: `phpoffice/phpspreadsheet` (sudah terpasang). Jangan tambah paket composer/npm lain tanpa alasan tertulis di laporan.
- Deteksi wajah: library JS di browser (fase UI). Server hanya membandingkan vektor wajah.

## Peran

- `admin`: kelola semua data, lihat semua rekap.
- `pegawai`: presensi, ganti password, lihat rekap miliknya sendiri.

## Data (migrasi)

- `units` (unit kerja): id, name, timestamps.
- `employee_types` (jabatan/tipe pegawai, mis. PNS, PPPK, Programmer, Kontrak): id, name, timestamps. Dikelola admin, jangan di-hardcode.
- `users` (ubah tabel bawaan): tambah `username` (unik, dipakai login), `nik` (nullable, unik, tepat 16 digit, disimpan sebagai string), `unit_id`, `employee_type_id` (nullable FK), `role` (`admin|pegawai`), `must_change_password` (bool, default true), `is_active` (bool), `reference_photo_path` (nullable), `face_descriptor` (json nullable, 128 float). `email` jadi nullable.
- `offices` (lokasi kantor): id, name, latitude (decimal 10,7), longitude (decimal 10,7), radius_m (int), is_active, timestamps.
- `office_ips`: id, office_id, cidr (string, contoh `103.10.20.30/32` atau `103.10.20.0/24`, IPv4 dan IPv6), label, timestamps.
- `attendances`: id, user_id, date (date), unik (user_id, date). Untuk tiap sisi `in_` dan `out_`: `*_at` (datetime), `*_latitude`, `*_longitude`, `*_accuracy_m`, `*_distance_m`, `*_office_id` (FK nullable, kantor terdekat), `*_ip`, `*_ip_is_office` (bool), `*_mode` (`WFO|WFH`), `*_photo_path`, `*_face_distance` (float), `*_note` (text nullable). Plus `late_minutes` (int nullable), `early_leave_minutes` (int nullable), timestamps.
- `settings`: key (primary), value. Default via seeder:
  - `jam_masuk` = `08:15` (setelah ini presensi masuk dihitung terlambat)
  - `jam_pulang` = `17:00` (sebelum ini presensi keluar dihitung pulang cepat)
  - `jam_batas_masuk_keluar` = `12:00` (presensi sebelum jam ini = Masuk, sesudahnya = Keluar)
  - `face_threshold` = `0.5` (jarak euclidean maksimum agar wajah dianggap cocok)
  - `max_gps_accuracy_m` = `150` (batas akurasi GPS umum dalam meter)
  - `max_gps_accuracy_office_m` = `500` (batas akurasi GPS dalam meter untuk Wi-Fi kantor)
  - `wfh_allowed` = `1` (jika 0, presensi di luar radius ditolak)

## Aturan login

- Login pakai `username` + password. Password default akun baru dan hasil reset adalah `12345678` (disimpan hash, cast `hashed`).
- `must_change_password = true` memaksa pegawai ke halaman ganti password sebelum bisa memakai fitur lain (middleware). Password baru minimal 8 karakter, tidak boleh `12345678`, wajib konfirmasi.
- Throttle: 5 kali gagal per username+IP, kunci 60 detik (RateLimiter).
- Akun `is_active = false` tidak bisa login.
- Admin bisa reset password pegawai ke `12345678` (set `must_change_password = true`).
- Seeder membuat 1 admin: username `admin`, password `12345678`, must_change_password true.

## Aturan presensi

Endpoint `POST /presensi` menerima: latitude, longitude, accuracy, face_descriptor (array 128 float), snapshot (gambar JPEG base64 atau file, maks 500 KB), dan flag konfirmasi `confirm_overwrite`.

1. IP diambil **di server** dari `$request->ip()`. Jangan percaya header `X-Forwarded-For` kecuali TrustProxies dikonfigurasi eksplisit lewat env `TRUSTED_PROXIES` (default kosong). IP dicocokkan ke semua `office_ips.cidr` (dukung IPv4 dan IPv6).
2. Hitung jarak haversine (meter, dibulatkan) ke setiap kantor aktif, ambil yang terdekat.
3. Tolak jika akurasi GPS sampel terbaik melebihi batas. Jika sampel ada di dalam radius kantor aktif terdekat dan IP permintaan cocok dengan daftar IP kantor itu, pakai nilai terbesar dari `max_gps_accuracy_m` dan `max_gps_accuracy_office_m`. Untuk kondisi lain, termasuk WFH dan gangguan Wi-Fi tanpa IP kantor, pakai `max_gps_accuracy_m`.
4. Mode: `WFO` jika jarak <= radius kantor terdekat. Selain itu `WFH` (ditolak bila `wfh_allowed = 0`). Jika GPS di dalam radius tapi IP bukan kantor, atau IP kantor tapi GPS di luar radius, presensi tetap disimpan dengan catatan otomatis di `*_note` (contoh: "GPS di area kantor, IP bukan jaringan kantor").
5. Wajah: tolak jika user belum punya `face_descriptor` referensi. Hitung jarak euclidean descriptor masuk vs referensi; tolak jika > `face_threshold`. Simpan jaraknya.
6. Sisi presensi: jam sekarang < `jam_batas_masuk_keluar` maka sisi `in`, selain itu `out`.
7. Jika sisi itu sudah terisi hari ini dan `confirm_overwrite` tidak true, jangan simpan: balas status 409 JSON berisi data presensi lama (jam, mode, jarak, kantor) dan data yang akan disimpan, supaya UI bisa menampilkan dialog "Anda telah melakukan Presensi Masuk pukul ... Apakah anda mau melakukan presensi kembali?". Dengan `confirm_overwrite = true`, timpa.
8. `late_minutes` = selisih menit jika `in_at` > `jam_masuk`, `early_leave_minutes` = selisih menit jika `out_at` < `jam_pulang`. Hitung ulang saat ditimpa.
9. Snapshot disimpan di `storage/app/private/attendance/{Y}/{m}/...` (bukan public). Admin melihatnya lewat route yang dicek otorisasinya.
10. Jam kerja di rekap = `out_at - in_at` (format HH:MM:SS), `00:00:00` jika salah satu kosong.

Endpoint `GET /presensi/status` mengembalikan data presensi hari ini milik user dan data lokasi kantor aktif (untuk peta), tanpa membocorkan daftar CIDR IP.

## Pendaftaran wajah

Admin mengunggah foto referensi pegawai. Descriptor dibuat di browser admin dari foto itu lalu dikirim ke `POST /admin/pegawai/{id}/wajah` (validasi: tepat 128 angka float). Fase backend cukup menyiapkan endpoint dan validasinya.

## Rekap

`GET /rekap` dengan filter unit, tipe pegawai, pegawai, periode (tanggal awal-akhir, maks 93 hari). Pegawai biasa hanya melihat datanya sendiri (filter dipaksa di server). Kolom seperti screenshot: NIK, nama, unit, tanggal, Masuk (waktu, lokasi, jarak, IP Kantor/Luar, catatan), Keluar (sama), jam kerja, keterangan (Terlambat X menit, Pulang cepat X menit, Tidak presensi keluar).

`GET /rekap/unduh` membuat .xlsx dengan kolom yang sama. `GET /rekap/unduh-lengkap` menambah koordinat, akurasi, IP mentah, jarak wajah.

## Kualitas

- Semua logika inti di service class yang bisa dites (`app/Services`): GeoService (haversine), IpMatcher (CIDR v4/v6), FaceMatcher (euclidean), AttendanceService (alur di atas), SettingService (cache setting).
- Feature test (PHPUnit, database sqlite in-memory di phpunit.xml boleh) untuk: login + throttle + paksa ganti password, cocok CIDR, haversine, alur presensi masuk/keluar/konfirmasi timpa/terlambat/pulang cepat, tolak wajah tidak cocok, tolak akurasi buruk, otorisasi rekap pegawai vs admin.
- Komentar kode hanya untuk menjelaskan alasan yang tidak terlihat dari kode. Tidak ada em dash di teks.
- Semua teks yang dilihat pengguna dalam Bahasa Indonesia.

## Retensi foto presensi (ditambahkan 2026-12-10)

Foto presensi (snapshot `in_photo_path` / `out_photo_path`) disimpan di disk privat, bukan di database; database hanya menyimpan path. Foto dihapus otomatis tiap bulan:

- Setting admin baru `photo_retention_months` (bilangan bulat 1 sampai 24, default **1**), label "Simpan foto presensi (bulan)". Divalidasi atomik bersama setting lain.
- Perintah `php artisan presensi:prune-photos` menghapus file foto presensi yang tanggal presensinya (`attendances.date`) sebelum tanggal 1 bulan (bulan berjalan dikurangi `photo_retention_months`). Contoh default 1, dijalankan 1 Januari 2027: foto sebelum 1 Desember 2026 dihapus, foto Desember 2026 dan Januari 2027 tetap ada.
- Setelah file dihapus, kolom path di-set null dan kolom baru `photos_pruned_at` (datetime nullable) diisi. Data presensi lain (waktu, lokasi, skor risiko, jarak wajah) TIDAK dihapus.
- File yang sudah tidak ada di disk tetap membuat path di-set null tanpa error. Folder bulan yang kosong ikut dihapus.
- Opsi `--dry-run` hanya melaporkan jumlah foto dan ukuran yang akan dihapus.
- Jadwal: `routes/console.php` menjadwalkan perintah ini setiap tanggal 1 pukul 01:00 Asia/Jakarta (`monthlyOn(1, '01:00')`), dengan `withoutOverlapping()`. Di Rumahweb dijalankan lewat cron cPanel `* * * * * php /home/<user>/<app>/artisan schedule:run`.
- Setiap run dicatat ke log Laravel: jumlah foto dihapus, ukuran, batas tanggal.
- Rekap admin: jika foto sudah dihapus, tautan "Lihat foto" diganti teks "Foto dihapus (retensi)". Route foto mengembalikan 404 untuk path null.
- Foto referensi wajah pegawai (`reference_photo_path`) TIDAK pernah dihapus oleh perintah ini.
- Halaman Pengaturan menampilkan keterangan di bawah field: "Foto presensi lebih lama dari batas ini dihapus otomatis tiap tanggal 1. Unduh rekap dulu jika perlu arsip."

## Peran admin tidak melakukan presensi (keputusan pemilik 2026-12-10)

Admin adalah pengelola, bukan pegawai yang presensi.
- Menu "Presensi Daring" tidak tampil untuk `role=admin`. Setelah login (dan setelah ganti password wajib), admin diarahkan ke Rekap Presensi; pegawai tetap ke Presensi Daring.
- Route halaman presensi dan `POST /presensi` mengembalikan 403 untuk admin (server, bukan hanya menu).
- Admin tidak muncul sebagai pilihan di filter "Pegawai" pada rekap dan tidak ikut di unduhan Excel kecuali punya data presensi lama (data lama tetap ditampilkan, tidak dihapus).
- Form pegawai: saat role diubah menjadi admin, bagian "Daftarkan wajah referensi" tidak ditampilkan untuk admin; wajah referensi yang sudah ada tidak dihapus.
- Beranda/landing (`/`) mengarah sesuai peran.

## Aturan lokasi v2: WFO wajib IP kantor, mode gangguan Wi-Fi, lokasi WFH per pegawai (2026-12-11, keputusan pemilik)

Menggantikan aturan lama "di luar radius = WFH bila `wfh_allowed`" dan "IP luar di radius = WFO bertanda".

**Penentuan hasil presensi (server, di dalam transaksi `AttendanceService::record`, urutan tetap):**
1. Cari kantor aktif terdekat. `inRadius` = jarak <= radius kantor itu. `officeIp` = IP klien cocok dengan salah satu CIDR milik **kantor terdekat itu** (bukan kantor lain).
2. `inRadius` dan `officeIp` → **WFO** biasa.
3. `inRadius`, bukan `officeIp`, dan kantor itu sedang **gangguan Wi-Fi** (`wifi_outage_until` > sekarang) → **WFO** dengan `<side>_wifi_outage = true`, catatan "IP luar, mode gangguan Wi-Fi".
4. Selain itu, bila `wfh_allowed` = 1 dan koordinat berada di dalam radius salah satu **lokasi WFH aktif milik pegawai itu sendiri** (lokasi terdekat yang memenuhi) → **WFH**, simpan `<side>_wfh_location_id`.
5. Selain itu **ditolak** (422, tanpa menyimpan apa pun, tanpa foto tersimpan):
   - bila `inRadius` tapi bukan `officeIp` (tanpa gangguan): "Sambungkan ke Wi-Fi kantor untuk presensi WFO."
   - selain itu: "Anda berada di luar radius kantor dan lokasi WFH yang terdaftar."
- Skor risiko lokasi tetap dihitung untuk semua hasil yang diterima; `risk_reject_threshold` tetap menolak skor tinggi (juga selama gangguan Wi-Fi). Bobot `IP_MISMATCH` (40) kini hanya mungkin terjadi pada kasus 3.
- **Bawaan `risk_reject_threshold` berubah dari 0 ke 55** (`SettingService::DEFAULTS`). Validasi kombinasi lama tetap (0 atau >= ambang tandai).
- Pengaturan `wfh_allowed` berlabel "Izinkan presensi di lokasi WFH", keterangan "Jika tidak diizinkan, presensi hanya sah di kantor." Nilai 0 mematikan langkah 4 untuk semua pegawai tanpa menghapus data lokasi.
- Konflik presensi ulang (409 + `confirm_overwrite` + `confirm_target`) tetap; penentuan hasil di atas dihitung ulang saat konfirmasi.

**Mode gangguan Wi-Fi (per kantor)**
- Kolom baru di `offices`: `wifi_outage_until` (datetime null), `wifi_outage_reason` (string 255 null), `wifi_outage_by` (FK users null, nullOnDelete).
- Tabel baru `office_wifi_outage_logs`: `id`, `office_id` (FK cascade), `user_id` (FK users null, nullOnDelete), `action` enum `start|end`, `reason` (string 255 null), `created_at`.
- Admin menyalakan dengan alasan wajib (3 sampai 255 karakter): `wifi_outage_until` = hari ini 23:59:59 Asia/Jakarta. Mematikan: `wifi_outage_until` = null. Setiap nyala/mati menulis log. Mati otomatis karena waktu tidak menulis log (tidak ada cron).
- Kantor nonaktif tidak bisa dinyalakan gangguannya.
- Rekap: presensi dengan `<side>_wifi_outage` menampilkan catatan "IP luar, mode gangguan Wi-Fi"; unduhan lengkap punya kolom "Gangguan Wi-Fi Masuk/Keluar" (Ya/Tidak).

**Lokasi WFH per pegawai**
- Tabel baru `wfh_locations`: `id`, `user_id` (FK users cascadeOnDelete), `name` (string 100), `latitude` decimal(10,7), `longitude` decimal(10,7), `radius_m` unsigned int (20 sampai 1000, bawaan 100), `is_active` bool default true, timestamps. Satu pegawai maksimal 5 lokasi.
- Kolom baru di `attendances`: `<side>_wfh_location_id` (FK wfh_locations null, nullOnDelete), `<side>_wifi_outage` (bool default false).
- Hanya untuk akun peran `pegawai`. Admin mengelola lewat panel Pegawai; pegawai tidak bisa mengubahnya.
- Rekap dan unduhan: mode WFH menampilkan "WFH · <nama lokasi>" (nama lokasi saat ini; bila lokasi sudah dihapus: "WFH").

**Halaman Presensi Daring (pegawai)**
- Data lokasi untuk peta dan kotak jarak: kantor aktif (seperti sekarang) + lokasi WFH aktif milik pegawai bila `wfh_allowed` = 1. Peta menggambar lingkaran lokasi WFH (warna emas `#B8860B`, garis putus-putus) selain lingkaran kantor.
- Kotak jarak (hanya informasi, server tetap penentu): di dalam radius kantor "47 m dari <kantor>"; di dalam lokasi WFH "Di lokasi WFH: <nama>"; di luar keduanya "<jarak> m dari <kantor>, di luar radius" (latar merah v6.1).
- Pesan 422 dari server tampil apa adanya di status kamera/lokasi dan tombol ulangi tersedia.

## Masa berlaku lokasi WFH (2026-12-11, keputusan pemilik)
- Kolom baru `wfh_locations`: `valid_from` (date, wajib), `valid_until` (date, null = tanpa batas). Migrasi baru: baris lama diisi `valid_from` = tanggal migrasi dijalankan (Asia/Jakarta), `valid_until` = null.
- Lokasi berlaku pada tanggal D (tanggal presensi, Asia/Jakarta) bila `is_active` dan `valid_from <= D` dan (`valid_until` null atau `D <= valid_until`). Langkah 4 "Aturan lokasi v2" hanya memakai lokasi yang berlaku; data peta/kotak jarak Presensi Daring juga hanya lokasi yang berlaku hari ini.
- Validasi admin: `valid_from` wajib date (Y-m-d); `valid_until` nullable date, `after_or_equal:valid_from`. Pesan: "Tanggal berakhir tidak boleh sebelum tanggal mulai." Tanggal mulai boleh di masa lalu atau depan.
- Batas maksimal 5 lokasi tetap menghitung semua lokasi (termasuk yang sudah berakhir).

## Tampilan Rekap v8 (2026-12-12)
- Hanya tampilan halaman `/rekap` yang berubah (lihat DESIGN "Tabel Rekap Presensi v8"): jam tampil HH.MM, jam kerja "8 j 12 m", identitas pegawai tampil sekali. Detik tetap ada di `title`/`datetime`. Isi, kolom, dan format unduhan Excel tidak berubah. Filter, otorisasi, NIK samar, dan paginasi data tidak berubah.

## Halaman Profil v9 (2026-12-12, disetujui pemilik)
Hanya tampilan data milik akun yang sedang masuk. Tidak ada data yang bisa diubah di sini (perubahan tetap lewat admin demi akuntabilitas). NIK pegawai tetap disamarkan (`maskedNik()`), admin melihat NIK penuh miliknya.
- **Status wajah** (hanya peran pegawai): "Wajah terdaftar" bila `reference_photo_path` DAN `face_descriptor` terisi (syarat yang sama dengan halaman presensi), selain itu "Wajah belum terdaftar".
- **Lokasi presensi** (hanya peran pegawai):
  - Kantor aktif, urut nama: nama dan syarat "Dalam radius <n> m dengan Wi-Fi kantor". Bila gangguan Wi-Fi aktif: "Dalam radius <n> m, Wi-Fi kantor sedang gangguan" (alasan dan nama admin tidak ditampilkan).
  - Lokasi WFH milik sendiri memakai `validityStatus()` tanggal Asia/Jakarta: `open` dan `limited` tampil "Berlaku sekarang" + rentang; `upcoming` tampil "Mulai <tanggal>"; `expired` dan `inactive` tidak ditampilkan. Tanpa batas: "Sejak <tanggal>, tanpa batas akhir".
  - `wfh_allowed` = 0: semua lokasi WFH diganti satu baris "Presensi WFH sedang tidak diizinkan".
  - Tidak ada lokasi WFH berlaku atau mendatang: "Belum ada lokasi WFH. Presensi hanya di kantor."
  - Koordinat, alamat IP, dan data pegawai lain tidak boleh ada di HTML.

## Alur Presensi Daring v9: lokasi dulu, lalu wajah (2026-12-12, disetujui pemilik)
Aturan server (`AttendanceService::record`, pencocokan wajah, skor risiko, pesan 422) TIDAK berubah dan tetap penentu akhir. Pemeriksaan di browser hanya mencegah langkah yang pasti ditolak.
1. Model wajah dimuat dan lokasi diambil bersamaan. Kamera baru dinyalakan setelah sampel lokasi pertama dinilai dan tidak "pasti ditolak".
2. Penilaian (fungsi murni, diuji node), memakai sampel terbaik, `d` = jarak, `a` = akurasi:
   - **Di luar:** untuk SEMUA kantor aktif dan SEMUA lokasi WFH berlaku, `d - a > radius`. Kamera tidak dinyalakan. Pesan: "Anda <jarak> dari <kantor terdekat>. Presensi hanya bisa di kantor atau lokasi WFH Anda." Tanpa lokasi WFH berlaku: "... Presensi hanya bisa di kantor." Tanpa kantor aktif: "Anda di luar lokasi presensi yang terdaftar."
   - **Salah jaringan:** pasti di dalam kantor terdekat (`d + a <= radius`), IP bukan milik kantor itu, kantor itu tidak sedang gangguan Wi-Fi, dan tidak mungkin berada di lokasi WFH mana pun. Pesan: "Sambungkan ke Wi-Fi kantor untuk presensi WFO."
   - **Lanjut:** selain itu (termasuk tepi radius yang meragukan). Server yang memutuskan.
3. Penilaian diulang setiap sampel baru. Bila sampel yang lebih akurat mengubah hasil dari "di luar" menjadi "lanjut" selama pengambilan sampel, kamera menyala sendiri. Bila berubah menjadi pasti ditolak saat wajah sedang diverifikasi, verifikasi dihentikan dan kamera dimatikan.
4. Tombol: "Periksa lokasi lagi" (mengambil sampel baru) untuk Di luar; "Periksa lagi" (memuat ulang halaman, supaya IP dibaca ulang) untuk Salah jaringan. Kamera selalu mati saat berhenti.
5. Data halaman menambah dua boolean per kantor: `ip_is_office` (IP permintaan cocok CIDR kantor itu, fungsi pencocokan yang sama dengan server) dan `wifi_outage`. Daftar CIDR, alamat IP, alasan, dan nama admin tidak boleh ada di HTML.

### Tambahan Tampilan Rekap v8 (2026-12-12): presensi masuk yang hilang
- Ada keluar tanpa masuk: sel Masuk menulis "Tidak presensi", dan Status memuat lencana "Tidak presensi masuk" (keluarga yang sama dengan "Tidak presensi keluar"), berlaku juga untuk hari ini. Hari seperti ini tidak pernah "Tepat waktu".
- NIK atau unit kerja yang kosong tidak ditampilkan sama sekali (tanpa "-"), di tabel dan kartu. Excel tidak berubah.

## Rekap: hari tidak hadir dan hari libur (2026-12-12, disetujui pemilik)

### Hari kerja
- Hari kerja = Senin sampai Jumat yang bukan hari libur. Sabtu dan Minggu tidak pernah dianggap tidak hadir. Belum ada izin, sakit, cuti, atau dinas luar.
- Batas jam masuk/keluar (`jam_batas_masuk_keluar`) TIDAK berubah. Presensi setelah batas tetap Keluar; itu aturan pemilik, bukan bug.

### Hari libur (tanggal merah dan cuti bersama)
- Tabel baru `holidays`: `date` (unik), `name`, `type` (`libur_nasional` | `cuti_bersama`), `source` (`skb` | `sync` | `admin`), timestamps.
- Migrasi baru memuat daftar resmi SKB 3 Menteri 2026 dan 2027 (source `skb`). Daftar lengkapnya ada di bawah. Data harus ada setelah `migrate` di produksi tanpa seeder terpisah.
- Perintah `presensi:sync-holidays` mengambil https://raw.githubusercontent.com/guangrei/APIHariLibur_V2/main/calendar.json (kunci `YYYY-MM-DD`, `holiday: true`, `summary[]`, `description[]`; abaikan kunci `info`). Nama dari `summary[0]`; tipe `cuti_bersama` bila nama atau deskripsi mengandung "cuti bersama", selain itu `libur_nasional`. Hanya tahun berjalan dan sesudahnya. Hanya MENAMBAH tanggal yang belum ada; tidak pernah mengubah atau menghapus baris `skb` atau `admin`. Gagal jaringan atau JSON rusak: log peringatan, keluar tanpa error fatal, data lama utuh. Timeout 15 detik. Dijadwalkan bulanan (tanggal 2, 01:30 Asia/Jakarta, withoutOverlapping) di routes/console.php.
- Admin: menu katalog baru "Hari Libur" (`/admin/hari-libur`) dengan pola katalog yang sudah ada: daftar per tahun (pemilih tahun, bawaan tahun berjalan), tambah (tanggal, nama, tipe; source `admin`), ubah, hapus. Tombol "Ambil dari kalender nasional" menjalankan sinkronisasi dan melaporkan jumlah tanggal baru. Bila tahun yang dipilih belum punya data sama sekali, tampilkan pemberitahuan bahwa data tahun itu belum tersedia beserta tombol tersebut.

### Baris "Tidak hadir" di Rekap
- Untuk setiap pegawai yang relevan dan setiap hari kerja dalam periode yang tidak punya baris presensi sama sekali, Rekap menampilkan baris "Tidak hadir".
- Pegawai relevan: role `pegawai`, `is_active` true, dan tanggal >= tanggal `created_at` akun (Asia/Jakarta). Filter unit, tipe pegawai, dan pegawai berlaku. Pegawai melihat hanya dirinya sendiri.
- Hanya tanggal SEBELUM hari ini (Asia/Jakarta). Hari ini dan tanggal mendatang tidak pernah "Tidak hadir".
- Filter "Hanya yang perlu dicek" menyembunyikan baris Tidak hadir.
- Urutan sama dengan baris biasa: admin per tanggal naik lalu nama pegawai; pegawai per tanggal turun. Paginasi 50 per halaman berlaku atas gabungan baris presensi dan Tidak hadir.
- Tampilan (tabel desktop dan kartu HP): sel Masuk dan Keluar menulis "Tidak hadir" dengan gaya teks redup yang sama dengan "Tidak presensi"; Jam kerja kosong ("-" seperti hari tanpa durasi); Status memuat lencana "Tidak hadir" (keluarga lencana `badge-missing`). Tanpa foto, tanpa skor.
- Hitungan di kepala hasil: "{n} presensi" diganti "{n} presensi · {m} tidak hadir" bila m > 0.
- Excel (biasa dan lengkap): baris Tidak hadir ikut, berurutan sama; kolom identitas dan tanggal terisi, semua kolom presensi kosong, Jam kerja kosong, Keterangan "Tidak hadir".
- Kinerja: periode maksimal 93 hari. Hitung tanggal kerja dan himpunan (user_id, date) yang sudah punya presensi dengan satu query, lalu gabungkan di PHP. Jangan query per pegawai per hari.

### Daftar resmi (sumber setneg.go.id, SKB 3 Menteri)
2026 libur_nasional: 01-01 Tahun Baru 2026 Masehi; 01-16 Isra Mikraj Nabi Muhammad SAW; 02-17 Tahun Baru Imlek 2577 Kongzili; 03-19 Hari Suci Nyepi Tahun Baru Saka 1948; 03-21 dan 03-22 Idulfitri 1447 H; 04-03 Wafat Yesus Kristus; 04-05 Kebangkitan Yesus Kristus (Paskah); 05-01 Hari Buruh Internasional; 05-14 Kenaikan Yesus Kristus; 05-27 Iduladha 1447 H; 05-31 Hari Raya Waisak 2570 BE; 06-01 Hari Lahir Pancasila; 06-16 1 Muharam Tahun Baru Islam 1448 H; 08-17 Proklamasi Kemerdekaan; 08-25 Maulid Nabi Muhammad SAW; 12-25 Kelahiran Yesus Kristus.
2026 cuti_bersama: 02-16 Tahun Baru Imlek 2577 Kongzili; 03-18 Hari Suci Nyepi; 03-20, 03-23, 03-24 Idulfitri 1447 H; 05-15 Kenaikan Yesus Kristus; 05-28 Iduladha 1447 H; 12-24 Kelahiran Yesus Kristus.
2027 libur_nasional: 01-01 Tahun Baru 2027 Masehi; 01-05 Isra Mikraj Nabi Muhammad SAW; 02-06 Tahun Baru Imlek 2578 Kongzili; 03-08 Hari Suci Nyepi Tahun Baru Saka 1949; 03-10 dan 03-11 Idulfitri 1448 H; 03-26 Wafat Yesus Kristus; 03-28 Kebangkitan Yesus Kristus (Paskah); 05-01 Hari Buruh Internasional; 05-06 Kenaikan Yesus Kristus; 05-17 Iduladha 1448 H; 05-20 Hari Raya Waisak 2571 BE; 06-01 Hari Lahir Pancasila; 06-06 1 Muharam Tahun Baru Islam 1449 H; 08-15 Maulid Nabi Muhammad SAW; 08-17 Proklamasi Kemerdekaan; 12-25 Kelahiran Yesus Kristus; 12-26 Isra Mikraj Nabi Muhammad SAW.
2027 cuti_bersama: 02-05 Tahun Baru Imlek 2578 Kongzili; 03-09, 03-12, 03-15 Idulfitri 1448 H; 03-25 Wafat Yesus Kristus; 05-18 Iduladha 1448 H; 05-19 Waisak 2571 BE; 12-24 Kelahiran Yesus Kristus.
