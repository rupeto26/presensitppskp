# Login Pembuka + Bloom Implementation Plan

> Implementasi oleh Codex CLI; supervisor (Claude) memverifikasi dan commit.

**Goal:** Layar pembuka, lencana logo PSKP, kartu mekar dari logo, dan partikel melayang di login (DESIGN.md v5.1).
**Architecture:** Fungsi murni di `resources/js/login-map.js` (atau modul baru `resources/js/login-intro.js` yang diimpor entri login); markup lencana dan lapisan pembuka di Blade auth; CSS di `app.css`.
**Spec:** DESIGN.md v5 (palet) dan v5.1.

## Global Constraints
- Pembuka maks 700 ms + fade 200 ms, sekali per sesi tab, bisa dilewati dengan klik/tombol; total sampai kartu siap < 1,4 detik.
- Tanpa pembuka/bloom saat ada error validasi atau old input; tanpa gerak saat reduced motion.
- Autofocus hanya `(pointer: fine)`.
- Tanpa paket; tanpa em dash; SVG peta tidak diubah.

## Review Focus
1. JS gagal/terlambat dimuat: kartu dan form tetap terlihat dan bisa dipakai (state awal tersembunyi hanya diterapkan oleh JS, bukan CSS statis).
2. Pengguna mengetik/klik sebelum animasi selesai: tidak ada input hilang, tidak ada lompatan fokus.
3. Kembali dengan tombol Back (bfcache): tidak memutar ulang pembuka, kartu tampil.
4. Layar pendek (HP landscape): lencana tidak menutupi judul atau terpotong; halaman bisa scroll.
5. Tab tersembunyi lama lalu kembali: partikel tidak melompat/menumpuk.

### Task 1: Fungsi murni
- [ ] Test gagal di `tests/js/login-map.test.js` (atau `tests/js/login-intro.test.js` bila modul baru, tambahkan ke feature test node): `introPlan({ reducedMotion, hasErrors, splashSeen, isPasswordPage }) -> { splash: boolean, bloom: boolean }` dengan kasus: semua normal -> splash true, bloom true; splashSeen -> splash false, bloom true; hasErrors -> keduanya false; reducedMotion -> keduanya false; isPasswordPage -> splash false, bloom true. `particleCount(viewportWidth)` -> 12 bila < 640, selain itu 24.
- [ ] FAIL, implementasi, PASS.

### Task 2: Markup, CSS, wiring
- [ ] Test gagal `test_login_badge_and_intro_markup` di PagesTest: `/login` memuat lencana dengan alt "Logo Ditjen PSKP", teks "Kementerian ATR/BPN", lapisan pembuka dengan `aria-hidden="true"`; respons login gagal (POST salah password lalu GET) tidak memuat atribut penanda intro aktif (mis. `data-intro="off"` saat ada error).
- [ ] Implementasi sesuai v5.1 dan Review Focus.
- [ ] Semua test (PHP SQLite + MySQL, node), `npm run build` lulus.
- [ ] Supervisor: browser (urutan animasi, lewati pembuka, error tanpa animasi, Back, reduced motion, 320/1280, landscape); commit.
