# Animasi perpindahan antarmenu (desain singkat)

Tanggal: 2026-12-10. Disetujui pemilik di percakapan.

## Maksud
Pemilik ingin perpindahan antarmenu terasa lebih hidup ("keren") tanpa mengubah desain sekarang (DESIGN.md v2 + v3). Redesain gaya mockup kartu terang dibatalkan pemilik.

## Tujuan
1. Penanda menu aktif di sidebar meluncur dari menu lama ke menu baru.
2. Isi halaman bergeser sesuai arah: menu tujuan di bawah menu asal = isi lama keluar ke atas, isi baru masuk dari bawah (sekitar 24 px); ke atas = terbalik. Sekitar 250 ms.
3. Bilah progres tipis di atas layar, hanya muncul bila navigasi lebih lama dari 200 ms.

## Bukan tujuan
- Mengubah warna, tata letak, atau komponen.
- Library animasi baru, SPA, atau fetch halaman lewat JS.

## Anti-tujuan (gagal walau jalan)
- Navigasi terasa lebih lambat, terutama untuk admin yang sering pindah menu.
- Efek mencolok (3D, flip, tirai) atau gerak tanpa fungsi (antislop).
- Animasi tetap jalan saat prefers-reduced-motion: reduce.
- Konten berkedip, dobel, atau layout bergeser setelah animasi.

## Batasan
- Cross-document View Transitions (`@view-transition { navigation: auto; }`) yang sudah ada dari fase 4a. Penanda menu aktif diberi `view-transition-name` bersama agar meluncur sebagai shared element.
- Arah ditentukan dari urutan menu: sebelum navigasi simpan indeks menu asal (sessionStorage pada klik/`pageswap`), halaman baru membaca dan memasang kelas/`view-transition-types` (`types: slide-down | slide-up`) di `pagereveal`. Navigasi bukan dari menu (tombol, form, back) memakai cross-fade biasa.
- Browser tanpa dukungan (Firefox): isi halaman masuk dengan fade 160 ms via CSS saja.
- HP (< 1024 px, sidebar berupa drawer): penanda tidak meluncur (drawer tertutup); hanya geser isi.
- Bilah progres: muncul jika `pageswap`/`beforeunload` belum diikuti halaman baru dalam 200 ms; warna aksen hijau `#16806A`, tinggi 3 px, `role` tidak perlu (dekoratif, aria-hidden), tidak muncul untuk unduhan file.
- Semua gerak hanya transform/opacity; mati total saat reduced motion.

## Pendekatan
- **Dipilih: tiga efek di atas dengan View Transitions bawaan.** Paling halus, tanpa paket, terdegradasi aman.
- Ditolak: efek 3D/flip/tirai (mencolok, memperlambat kerja harian); SPA/pjax (mengubah arsitektur, risiko bug form dan CSRF).

## Keputusan builder (Claude)
- Durasi persis, easing, dan cara deteksi lambat diserahkan ke implementasi asalkan dalam batas di atas.
- Test: feature test memeriksa markup (`view-transition-name` penanda, data indeks menu, elemen bilah progres, aturan reduced-motion); logika arah dibuat fungsi murni JS dan dites dengan node --test.
