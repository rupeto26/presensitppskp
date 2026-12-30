# Rencana Test: Pengaturan Dinamis Admin

Setiap baris di bawah wajib punya minimal satu feature test. Nama test menyebut ID-nya (contoh `test_S03_...`).

## A. Setting jam dan ambang (`settings`)

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| S01 | Admin ubah `jam_masuk` ke `07:30` | Tersimpan; presensi masuk 07:45 langsung dihitung terlambat 15 menit tanpa restart atau clear cache manual |
| S02 | Admin ubah `jam_pulang` ke `16:00` | Presensi keluar 16:30 tidak lagi pulang cepat |
| S03 | Admin ubah `jam_batas_masuk_keluar` ke `10:00` | Presensi 10:30 masuk sisi Keluar |
| S04 | Format jam salah (`8:15`, `25:00`, `08:60`, `abc`, kosong) | Ditolak 422 dengan pesan Bahasa Indonesia, nilai lama tidak berubah |
| S05 | Urutan tidak masuk akal: `jam_masuk >= jam_batas_masuk_keluar` atau `jam_batas_masuk_keluar >= jam_pulang` | Ditolak, nilai lama tidak berubah |
| S06 | `face_threshold` di luar 0.30 sampai 0.70, atau bukan angka | Ditolak |
| S07 | `max_gps_accuracy_m` atau `max_gps_accuracy_office_m` di luar 10 sampai 1000, atau bukan bilangan bulat | Ditolak. Kedua batas menerima bilangan bulat dalam rentang tersebut. |
| S08 | `wfh_allowed` diubah ke 0 | Presensi di luar radius langsung ditolak; diubah ke 1 lagi, diterima |
| S09 | Simpan sebagian field gagal validasi | Tidak ada field yang tersimpan (atomik, transaksi) |
| S10 | Cache setting | Setelah update, `SettingService` mengembalikan nilai baru pada request berikutnya (cache di-flush saat simpan) |
| S11 | Setting diubah setelah ada presensi | `late_minutes` dan `early_leave_minutes` yang sudah tersimpan TIDAK berubah (dihitung saat presensi). Keputusan ini dicatat di laporan |
| S12 | Key setting tak dikenal dikirim di request | Diabaikan, tidak membuat baris baru di tabel |

## B. Kantor dan IP

| ID | Skenario | Hasil |
|---|---|---|
| K01 | Tambah kantor valid | Tersimpan, langsung dipakai di presensi berikutnya |
| K02 | Latitude di luar -90..90, longitude di luar -180..180, radius <= 0 atau > 5000, nama kosong | Ditolak |
| K03 | Kantor dinonaktifkan | Tidak dipakai lagi untuk hitung jarak; presensi lama yang merujuknya tetap tampil di rekap dengan nama kantornya |
| K04 | Hapus kantor yang sudah dipakai presensi | Ditolak dengan pesan (sarankan nonaktifkan), atau soft-delete; data rekap lama tidak rusak |
| K05 | Ubah radius kantor | Presensi berikutnya pakai radius baru |
| K06 | Tidak ada kantor aktif sama sekali | Presensi tetap jalan sebagai WFH (jika diizinkan) atau ditolak dengan pesan jelas; tidak error 500 |
| I01 | CIDR valid: `1.2.3.4`, `1.2.3.4/32`, `10.0.0.0/8`, `2001:db8::/32`, `::1/128` | Diterima; IP tunggal tanpa prefix dinormalisasi jadi /32 atau /128 |
| I02 | CIDR tidak valid: `1.2.3`, `1.2.3.4/33`, `2001:db8::/129`, `abc`, kosong | Ditolak |
| I03 | CIDR duplikat di kantor yang sama | Ditolak |
| I04 | IP kantor dihapus | Presensi berikutnya dari IP itu dicatat "IP Luar" |
| I05 | IP cocok tapi kantornya nonaktif | Dicatat "IP Luar" |

## C. Pegawai, unit, tipe pegawai

| ID | Skenario | Hasil |
|---|---|---|
| P01 | Tambah pegawai | Password `12345678` (hash), `must_change_password = true`, bisa login lalu dipaksa ganti |
| P02 | Username atau NIK duplikat (termasuk saat edit pegawai lain) | Ditolak; edit pegawai sendiri tanpa ganti username tidak dianggap duplikat |
| P03 | Reset password | Password kembali `12345678`, `must_change_password = true`, sesi lama pegawai itu tidak bisa dipakai lagi |
| P04 | Nonaktifkan pegawai | Tidak bisa login; jika sedang login, request berikutnya dikeluarkan |
| P05 | Admin menonaktifkan, menurunkan role, atau menghapus dirinya sendiri | Ditolak |
| P06 | Menurunkan atau menonaktifkan admin aktif terakhir | Ditolak |
| P07 | Hapus unit atau tipe pegawai yang masih dipakai pegawai | Ditolak dengan pesan |
| P08 | Nama unit atau tipe pegawai duplikat atau kosong | Ditolak |
| P09 | Descriptor wajah: bukan array, panjang bukan 128, berisi non-angka, NaN atau Infinity | Ditolak |
| P10 | Ganti foto referensi | Descriptor lama diganti; presensi berikutnya dibandingkan dengan descriptor baru |
| P11 | Pegawai belum punya descriptor | Presensi ditolak dengan pesan "foto referensi belum didaftarkan" |

## D. Otorisasi

| ID | Skenario | Hasil |
|---|---|---|
| O01 | Pegawai mengakses SETIAP route `/admin/*` (GET dan POST/PUT/DELETE) | 403, tidak ada data berubah. Test diulang otomatis untuk semua route admin yang terdaftar |
| O02 | Tamu mengakses route terproteksi | Redirect ke login |
| O03 | Pegawai memanipulasi filter rekap (`user_id` pegawai lain, `unit_id` lain) | Tetap hanya data miliknya |
| O04 | Pegawai membuka snapshot pegawai lain | 403 |
| O05 | Pegawai dengan `must_change_password` mengakses `/presensi` atau `/rekap` | Diarahkan ke ganti password |
| O06 | Semua form admin memakai CSRF | Request tanpa token ditolak 419 (tes satu sampel dengan middleware aktif) |

## E. Uji integrasi di MySQL (bukan hanya sqlite)

- `php artisan migrate:fresh --seed` sukses di MySQL.
- Jalankan ulang test suite dengan `DB_CONNECTION=mysql` ke database `presensi_test` agar perbedaan sqlite vs MySQL (tipe decimal, json, unik) ikut teruji.

## R. Retensi foto (ditambahkan 2026-12-10)
- R01: `photo_retention_months` menolak 0, 25, non-angka; menerima 1 dan 24; tersimpan atomik bersama setting lain.
- R02: prune dengan default 1 pada 2027-01-01 (Carbon::setTestNow): foto 2026-11-30 dihapus (file hilang, path null, photos_pruned_at terisi), foto 2026-12-01 dan 2027-01-01 tetap.
- R03: `--dry-run` tidak menghapus file maupun mengubah database.
- R04: file yang sudah hilang dari disk tidak membuat error; path tetap di-set null.
- R05: foto referensi wajah pegawai tidak tersentuh.
- R06: data presensi selain foto (waktu, lokasi, skor) tidak berubah setelah prune.
- R07: jadwal terdaftar: `schedule:list` memuat presensi:prune-photos bulanan tanggal 1 pukul 01:00.
- R08: rekap menampilkan "Foto dihapus (retensi)" dan route foto memberi 404 untuk presensi yang fotonya sudah dihapus; non-admin tetap 403.

## A. Admin bukan peserta presensi (ditambahkan 2026-12-10)
- A01: admin login diarahkan ke rekap; pegawai ke presensi; setelah ganti password wajib juga sesuai peran.
- A02: GET halaman presensi dan POST /presensi oleh admin = 403; tidak ada baris attendance terbuat.
- A03: menu sidebar admin tidak memuat "Presensi Daring"; menu pegawai memuatnya.
- A04: filter Pegawai di rekap tidak memuat akun admin tanpa data presensi.
- A05: pegawai yang dipromosikan menjadi admin tidak bisa presensi lagi, data presensi lamanya tetap tampil di rekap.
