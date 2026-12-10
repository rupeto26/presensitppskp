# Login berlatar peta (desain singkat)

Tanggal: 2026-12-10. Disetujui pemilik di percakapan (arah, palet, dan unduhan data peta).

- Maksud: pemilik ingin halaman login bersuasana seperti referensi (latar biru dengan peta Indonesia titik-titik, kartu putih bergaris biru, tombol biru), dengan identitas Presensi sendiri.
- Tujuan: halaman login dan ganti password wajib sesuai DESIGN.md bagian "Halaman login dan ganti password wajib (v4)".
- Bukan tujuan: alur dua langkah, SSO, perubahan halaman setelah login.
- Anti-tujuan: tampil seperti situs instansi lain (nama/logo lain); teks tak terbaca di atas gradasi; overflow di HP; gerak saat reduced motion.
- Pendekatan dipilih: satu halaman form; peta sebagai SVG statis lokal. Ditolak: alur dua langkah (menambah satu klik setiap pagi tanpa manfaat karena tidak ada SSO); gambar raster peta (lebih berat dan buram di layar padat).
- Keputusan builder: struktur Blade dan nama kelas CSS.
