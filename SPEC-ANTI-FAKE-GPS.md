# Tambahan Spesifikasi: Deteksi Lokasi Palsu

Aplikasi web tidak bisa membaca penanda mock location Android. Deteksi dilakukan dengan skor risiko dari beberapa sinyal. Presensi berisiko tidak otomatis ditolak kecuali admin mengaktifkannya.

## Data dari browser

`POST /presensi` menerima tambahan:
- `samples`: array 1 sampai 10 objek `{lat, lng, accuracy, ts}`. Browser berusaha mengumpulkan 3 sampel (watchPosition ditambah getCurrentPosition berkala) selama paling lama 12 detik, lalu mengirim berapa pun yang terkumpul (minimal 1). Koordinat utama = sampel dengan akurasi terbaik.
- `client_timezone`: string dari `Intl.DateTimeFormat().resolvedOptions().timeZone`.

Validasi server: jumlah sampel 1 sampai 10, `ts` naik berurutan, rentang waktu sampel maksimal 30 detik, nilai lat/lng/accuracy valid.

## Sinyal dan bobot (disimpan per presensi)

| Kode | Kondisi | Poin |
|---|---|---|
| `IP_MISMATCH` | GPS di dalam radius kantor tapi IP bukan IP kantor aktif | 40 |
| `STATIC_SAMPLES` | Minimal 3 sampel dan semuanya identik sampai 6 desimal (tidak ada jitter sama sekali) | 30 |
| `FEW_SAMPLES` | Kurang dari 3 sampel | 15 |
| `REPEAT_COORD` | Koordinat utama sama persis (7 desimal) dengan presensi milik user yang sama di hari lain dalam 30 hari terakhir | 30 |
| `ROUND_ACCURACY` | Semua akurasi sampel bilangan bulat <= 5 m | 15 |
| `IMPOSSIBLE_TRAVEL` | Kecepatan dari presensi terakhir user (dalam 24 jam) > 150 km/jam dengan jarak > 2 km | 25 |
| `TIMEZONE_MISMATCH` | `client_timezone` bukan `Asia/Jakarta`, `Asia/Pontianak`, `Asia/Makassar`, atau `Asia/Jayapura` | 10 |

**Pengecualian IP kantor:** jika IP termasuk IP kantor aktif, sinyal `STATIC_SAMPLES`, `REPEAT_COORD`, dan `FEW_SAMPLES` tidak dihitung. Alasannya: IP kantor adalah bukti terkuat, sedangkan lokasi PC dari Wi-Fi memang statis dan sering hanya memberi 1 sampel.

Skor = jumlah poin, maksimal 100. Disimpan di kolom `*_risk_score` (int) dan `*_risk_flags` (json, daftar kode) di tabel `attendances`, untuk sisi `in` dan `out`.

## Setting admin baru

- `risk_flag_threshold` default `40`: skor >= ini ditandai di rekap.
- `risk_reject_threshold` default `0` (0 = tidak pernah menolak). Jika > 0 dan skor >= nilai ini, presensi ditolak dengan pesan umum ("Lokasi tidak dapat diverifikasi, hubungi admin") tanpa menyebut sinyal mana yang memicu, supaya tidak bisa diakali.
- Validasi: keduanya bilangan bulat 0 sampai 100; jika `risk_reject_threshold` > 0, nilainya harus >= `risk_flag_threshold`.

## Rekap

- Kolom Keterangan menampilkan "Lokasi perlu dicek (skor N)" jika skor >= `risk_flag_threshold`.
- Unduh lengkap menambah kolom skor dan daftar kode sinyal.
- Admin dapat memfilter rekap "hanya yang perlu dicek".
- Pegawai tidak melihat skor atau kode sinyal di rekapnya sendiri.

## Test wajib

Satu test per kode sinyal (memicu dan tidak memicu), test akumulasi skor, test penolakan saat `risk_reject_threshold` aktif, test validasi setting baru, test bahwa pegawai tidak melihat skor.
