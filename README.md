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

## Produksi

- Unggah folder `public/build` hasil `npm run build` (server hosting tidak menjalankan npm).
- Cron cPanel setiap menit: `php /home/<user>/<app>/artisan schedule:run`.
- Buat `APP_KEY` baru di server, jangan memakai kunci lokal.
