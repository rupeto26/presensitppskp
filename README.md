# Presensi Ditjen PSKP

Aplikasi presensi daring pegawai Direktorat Jenderal Penanganan Sengketa dan Konflik Pertanahan, Kementerian ATR/BPN.

## Fitur

- Login username dan password, wajib ganti password saat pertama masuk.
- Verifikasi wajah di browser (face-api) dengan liveness toleh kepala arah acak.
- Lokasi GPS dan IP kantor, radius kantor, WFO/WFH, skor risiko lokasi palsu.
- Aturan jam masuk, batas, dan pulang diatur admin.
- Rekap presensi dan unduh Excel.
- Foto presensi dihapus otomatis tiap bulan sesuai masa simpan.

## Teknologi

Laravel 13, PHP 8.3, MySQL 8, Vite, Leaflet, @vladmandic/face-api.

## Menjalankan lokal

```
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Spesifikasi: `SPEC.md`, `SPEC-ANTI-FAKE-GPS.md`, `DESIGN.md`, `TEST-PLAN.md`.

## Docker

Jalankan stack MariaDB di `D:\X\underground\portal-pskp\database` terlebih dahulu agar jaringan eksternal `portal-pskp-db` tersedia.
Dari folder utama repo, salin `.env` ke `.env.docker` (diabaikan Git). Atur `APP_URL=http://localhost:8300`, `DB_CONNECTION=mysql`, `DB_HOST=database`, `DB_PORT=3306` dan `LOG_CHANNEL=stderr`. Isi `DB_DATABASE` dan `DB_USERNAME` sesuai stack MariaDB (bawaan `presensi` untuk keduanya). Isi `DB_PASSWORD` dengan nilai `PRESENSI_DB_PASSWORD` dari `.env` stack tersebut.

```bash
docker compose build
docker compose run --rm --no-deps web php artisan migrate --force
docker compose up -d
```

Buka http://localhost:8300. Jangan jalankan `migrate:fresh`.
Layanan `web` memakai Apache dan PHP 8.3 untuk melayani `public/`. Layanan `queue` menjalankan `queue:work` dan `scheduler` menjalankan `schedule:work`. Storage disimpan di volume `app-storage`.
Image menyalin `vendor/` dan `public/build/` dari repo tanpa menjalankan Composer atau npm. Jalankan `docker compose build` setelah mengubah kode atau aset.

## Produksi

- Unggah folder `public/build` hasil `npm run build` (server hosting tidak menjalankan npm).
- Cron cPanel setiap menit: `php /home/<user>/<app>/artisan schedule:run`.
- Buat `APP_KEY` baru di server, jangan memakai kunci lokal.
