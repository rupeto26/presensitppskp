# Parallax Latar Login Implementation Plan

> Implementasi oleh Codex CLI; supervisor (Claude) memverifikasi dan commit.

**Goal:** Kesan 3D di latar login lewat parallax berlapis, sesuai DESIGN.md "Parallax 3D (v4.2)".
**Architecture:** Fungsi murni `parallaxOffset` di `resources/js/login-map.js`; wiring pointer/deviceorientation di modul yang sama; CSS di `app.css` (`.auth-backdrop`, `.auth-map`, lapisan titik cahaya, bayangan kartu via custom property).
**Spec:** DESIGN.md v4.2.

## Global Constraints
- Geser maks: cahaya 6 px, peta 16 px, bayangan kartu 6 px; kartu tidak bergeser.
- Lerp sekitar 0.08 per frame; rAF berhenti saat sudah diam.
- Tanpa dialog izin di iOS; reduced motion = tanpa parallax dan tanpa animasi masuk; tanpa paket; tanpa em dash.

## Review Focus
1. Sorotan tetap tepat di bawah pointer saat peta bergeser (koordinat dihitung dari bounding rect lapisan setelah transform).
2. Mengetik di kartu: tidak ada gerakan kartu, tidak ada jank.
3. Tidak ada horizontal scroll akibat lapisan bergeser (320 px dan 1440 px).
4. Penanda kantor tetap bisa diklik dan labelnya tidak terpotong saat lapisan bergeser.
5. rAF berhenti setelah diam (tidak memakan CPU terus-menerus).

### Task 1: Fungsi murni
- [ ] Test gagal di `tests/js/login-map.test.js`: `parallaxOffset({x: 0.5, y: 0.5}, 16)` = `{x: 0, y: 0}`; `parallaxOffset({x: 1, y: 0}, 16)` = `{x: -16, y: 16}` (berlawanan arah, rentang -1..1 dari pusat); nilai di luar 0..1 dibatasi; `orientationToPointer({gamma: 20, beta: 45})` menghasilkan x = 1 (gamma dibatasi ±20 dipetakan ke 0..1, beta relatif 45 derajat dipetakan sama), dan `orientationToPointer({gamma: null, beta: null})` = `{x: 0.5, y: 0.5}`.
- [ ] FAIL, implementasi `parallaxOffset(pos: {x:number, y:number}, max: number): {x:number, y:number}` dan `orientationToPointer(o: {gamma:number|null, beta:number|null}): {x:number, y:number}`, PASS.

### Task 2: Wiring dan CSS
- [ ] Test gagal di `PagesTest.php` `test_login_parallax_markup`: CSS build memuat custom property bayangan kartu (`--card-shadow-x`) dan aturan reduced motion untuk `.auth-map` dan lapisan cahaya tanpa animasi.
- [ ] Implementasi sesuai DESIGN v4.2 dan Review Focus.
- [ ] Semua test (PHP SQLite + MySQL, node tiga file), `npm run build` lulus.
- [ ] Supervisor: verifikasi browser (sorotan sejajar saat bergeser, kartu diam, tanpa overflow, rAF berhenti, reduced motion); commit.
