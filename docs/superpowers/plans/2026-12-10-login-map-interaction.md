# Interaksi Peta Login Implementation Plan

> Implementasi oleh Codex CLI; supervisor (Claude) memverifikasi dan commit.

**Goal:** Sorotan titik mengikuti pointer dan penanda kantor berlabel di latar login.
**Architecture:** Modul `resources/js/login-map.js` (entri Vite baru, hanya dimuat di layout auth) berisi fungsi murni yang dites node dan wiring DOM. Penanda kantor adalah markup Blade di `partials/auth-backdrop.blade.php`.
**Spec:** DESIGN.md bagian v4 "Interaksi peta (v4.1)".

## Global Constraints
- Koordinat penanda: viewBox x = 122.0, y = 126.4; rumus `x = (lon - 94.6) * 10`, `y = (6.4 - lat) * 10`.
- Radius sorotan sekitar 90 px layar; skala maksimal 2x; redup setelah sekitar 1,5 detik diam.
- Reduced motion: canvas tidak dipasang; penanda tanpa denyut.
- Tanpa paket baru; tanpa em dash; SVG peta tidak diubah.

## Review Focus
1. Pointer di atas kartu login: tidak ada sorotan, tidak ada lag saat mengetik.
2. Resize jendela / rotasi HP: canvas mengikuti ukuran baru, titik tetap sejajar dengan SVG.
3. Layar retina (devicePixelRatio 2): canvas tajam, tidak buram.
4. Keyboard: Tab mencapai penanda kantor setelah form? Urutan: field, tombol Masuk, lalu penanda; Escape menutup label.
5. SVG gagal dimuat: halaman tetap berfungsi, tanpa error console yang berulang.

### Task 1: Fungsi murni
**Files:** Create `resources/js/login-map.js` (ekspor murni di bagian atas), `tests/js/login-map.test.js`; tambahkan file test ke feature test yang menjalankan node.
**Produces:** `geoToMap(lat: number, lon: number): {x:number, y:number}`; `parseDots(svgText: string): Array<{x:number, y:number}>`; `spotlight(distancePx: number, radiusPx: number): {scale:number, alpha:number}` (1 dan dasar di luar radius, 2 dan 1 tepat di pointer, menurun halus).
- [ ] Test gagal: `geoToMap(-6.2380, 106.7988)` mendekati `{x: 122.0, y: 126.4}` (toleransi 0.05); `parseDots('<svg><circle cx="1.5" cy="2" r="1"/><circle cx="3" cy="4.5" r="1"/></svg>')` = dua titik dengan nilai itu; `spotlight(0, 90).scale === 2`, `spotlight(90, 90).scale === 1`, `spotlight(200, 90)` = skala 1, `spotlight(45, 90).scale` di antara 1 dan 2.
- [ ] Jalankan `node --test tests/js/login-map.test.js` -> FAIL; implementasi; -> PASS.

### Task 2: Canvas sorotan dan penanda kantor
**Files:** Modify `resources/views/partials/auth-backdrop.blade.php`, `resources/views/auth/login.blade.php`, `resources/views/auth/password.blade.php` (memuat entri `login-map.js` via @vite), `vite.config.js` (tambah entri), `resources/css/app.css`; Test `tests/Feature/PagesTest.php`.
- [ ] Test gagal `test_login_map_interaction_markup`: `/login` memuat button `aria-label="Kementerian ATR/BPN, Jakarta"` dan skrip entri login-map; halaman setelah login (rekap) TIDAK memuat skrip login-map.
- [ ] Implementasi sesuai DESIGN.md v4.1 dan Review Focus.
- [ ] Semua test (`php artisan test`, MySQL, node semua file di tests/js), `npm run build` lulus.
- [ ] Supervisor: cek browser (pointer di latar vs di kartu, retina, resize, keyboard ke penanda, reduced motion); commit.
