# Animasi Perpindahan Antarmenu Implementation Plan

> **For agentic workers:** Implementasi dikerjakan Codex CLI (`codex exec -m gpt-6.2-sol`), bukan subagen Claude (keputusan pemilik). Claude (supervisor) menjalankan verifikasi dan commit. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Penanda menu aktif meluncur, isi halaman bergeser sesuai arah menu, dan bilah progres muncul saat navigasi lambat.

**Architecture:** Memperluas cross-document View Transitions yang sudah ada (`resources/css/app.css` baris 1-11). Logika arah dan keputusan bilah progres berupa fungsi murni di modul baru `resources/js/nav-motion.js` (dites node), disambungkan ke DOM dari `resources/js/ui.js` lewat event `pageswap`/`pagereveal`, klik, dan `pageshow`.

**Tech Stack:** Laravel Blade, Vite, CSS View Transitions Level 2 (`view-transition-types`, `:active-view-transition-type()`), node:test.

**Spec:** `docs/superpowers/specs/2026-12-10-menu-transitions-design.md`

## Global Constraints

- Tanpa paket baru; tanpa SPA/pjax/fetch halaman.
- Hanya `transform` dan `opacity` yang dianimasikan.
- Isi halaman bergeser 24 px, sekitar 250 ms; fallback tanpa dukungan: fade 160 ms.
- Bilah progres tinggi 3 px, warna `#16806A`, `aria-hidden="true"`, muncul hanya jika halaman belum berganti dalam 200 ms, tidak untuk unduhan (`[data-download]`).
- `prefers-reduced-motion: reduce` mematikan semua gerak baru (aturan yang sudah ada di app.css baris 387-390 diperluas).
- Teks tanpa em dash; jangan ubah SPEC/TEST-PLAN/DESIGN; jangan commit (supervisor yang commit).

## Review Focus

1. Tombol Back/Forward browser dan restore dari bfcache: bilah progres tidak boleh tertinggal tampil; arah dipakai hanya bila navigasi berasal dari klik menu (tombol back = fade).
2. Unduh Excel (`[data-download]`): halaman tidak berganti, jadi bilah progres tidak boleh muncul.
3. Klik menu yang sedang aktif (indeks sama): fade biasa, bukan geser.
4. Klik dengan Ctrl/Cmd/Shift/tombol tengah (buka tab baru): tidak menyimpan indeks asal dan tidak memulai bilah progres.
5. Drawer HP: navigasi dari drawer tetap menggeser isi sesuai arah, dan sidebar yang tertutup tidak menimbulkan kilatan penanda.

---

### Task 1: Fungsi murni arah dan bilah progres

**Files:**
- Create: `resources/js/nav-motion.js`
- Test: `tests/js/nav-motion.test.js`
- Modify: `tests/Feature/LivenessTest.php` (atau feature test yang sudah menjalankan node) agar menjalankan juga `tests/js/nav-motion.test.js`

**Interfaces:**
- Produces:
  - `navDirection(fromIndex: number|null, toIndex: number|null): 'slide-down'|'slide-up'|'fade'`
  - `shouldShowProgress(event: {button:number, ctrlKey:boolean, metaKey:boolean, shiftKey:boolean, altKey:boolean, defaultPrevented:boolean}, target: {href?:string, origin?:string, pageOrigin:string, download:boolean, targetBlank:boolean, isDownloadSubmit:boolean}): boolean`
  - `NAV_FROM_KEY = 'nav-from'`, `PROGRESS_DELAY_MS = 200`

- [ ] **Step 1: Tulis test yang gagal** di `tests/js/nav-motion.test.js`:
  - `navDirection(1, 3) === 'slide-down'`; `navDirection(3, 1) === 'slide-up'`; `navDirection(2, 2) === 'fade'`; `navDirection(null, 2) === 'fade'`; `navDirection(2, null) === 'fade'`.
  - `shouldShowProgress` true untuk klik kiri biasa ke link same-origin; false untuk `ctrlKey`, `metaKey`, `shiftKey`, `button === 1`, `defaultPrevented`, link beda origin, `download`, `targetBlank`, dan `isDownloadSubmit`.
  - `PROGRESS_DELAY_MS === 200`.
- [ ] **Step 2: Jalankan** `node --test tests/js/nav-motion.test.js` → FAIL (modul belum ada).
- [ ] **Step 3: Implementasikan** ketiga ekspor di `resources/js/nav-motion.js` (ES module tanpa akses DOM).
- [ ] **Step 4: Jalankan** `node --test tests/js/nav-motion.test.js` → semua PASS; `php artisan test` → PASS (feature test node ikut menjalankan file baru).
- [ ] **Step 5: Supervisor commit** `Add pure nav motion helpers`.

### Task 2: Penanda menu meluncur dan isi bergeser sesuai arah

**Files:**
- Modify: `resources/css/app.css` (baris 1-11 transisi, 96-100 sidebar, 387-390 reduced motion)
- Modify: `resources/js/ui.js` (wiring di `initUi()`)
- Modify: `resources/views/layout.blade.php` (nav `aria-label="Menu utama"`)
- Test: `tests/Feature/PagesTest.php`

**Interfaces:**
- Consumes: `navDirection`, `NAV_FROM_KEY` dari Task 1.
- Produces: kelas/atribut yang dipakai Task 3 tidak ada; Task 3 independen kecuali sama-sama di `initUi()`.

- [ ] **Step 1: Tulis feature test yang gagal** `test_menu_transition_markup` di `PagesTest.php`: halaman `/rekap` sebagai admin memuat link menu aktif dengan `aria-current="page"` dan CSS build (atau `resources/css/app.css` dibaca langsung) memuat `view-transition-name: nav-active`, `:active-view-transition-type(slide-down)`, `:active-view-transition-type(slide-up)`, dan di dalam blok `prefers-reduced-motion` tidak ada animasi untuk `nav-active` dan `page-content`.
- [ ] **Step 2: Jalankan** `php artisan test --filter=test_menu_transition_markup` → FAIL.
- [ ] **Step 3: CSS.** Link menu aktif (`.sidebar a[aria-current="page"]`) mendapat `view-transition-name: nav-active` sehingga meluncur sebagai shared element (group nav-active memakai animasi posisi bawaan, durasi sekitar 250 ms; pengecualian dari aturan `::view-transition-group(*) { animation: none; }` yang ada). `page-content` lama/baru: di bawah `html:active-view-transition-type(slide-down)` keluar ke `translateY(-24px)` + fade, masuk dari `translateY(24px)`; `slide-up` kebalikannya; tanpa tipe tetap fade 160 ms yang ada. Fallback tanpa dukungan view transition: `@supports not (view-transition-name: a)` beri `main` animasi fade-in 160 ms. Reduced motion: semua ini `animation: none`.
- [ ] **Step 4: JS di `initUi()`.** Klik pada `nav[aria-label="Menu utama"] a` yang lolos `shouldShowProgress` menyimpan indeks link `aria-current` saat ini ke `sessionStorage[NAV_FROM_KEY]`. Listener `pagereveal` (window): jika `event.viewTransition` ada, baca dan hapus kunci itu, hitung indeks link aktif di halaman baru, lalu `event.viewTransition.types.add(navDirection(from, to))` kecuali hasilnya `'fade'`. Navigasi Back/Forward tidak melewati klik, jadi kunci tidak ada dan hasilnya fade. Bungkus akses `sessionStorage` dengan try/catch (mode privat).
- [ ] **Step 5: Jalankan** `php artisan test --filter=test_menu_transition_markup` → PASS, lalu `npm run build` → sukses.
- [ ] **Step 6: Supervisor commit** `Menu indicator glides; content slides by menu direction`.

### Task 3: Bilah progres navigasi lambat

**Files:**
- Modify: `resources/views/layout.blade.php` (elemen bilah)
- Modify: `resources/css/app.css`
- Modify: `resources/js/ui.js`
- Test: `tests/Feature/PagesTest.php`

**Interfaces:**
- Consumes: `shouldShowProgress`, `PROGRESS_DELAY_MS` dari Task 1.

- [ ] **Step 1: Tulis feature test yang gagal** `test_nav_progress_markup`: layout setelah login memuat `<div class="nav-progress" aria-hidden="true"` tepat satu kali; halaman login juga (form login lambat juga perlu umpan balik).
- [ ] **Step 2: Jalankan** `php artisan test --filter=test_nav_progress_markup` → FAIL.
- [ ] **Step 3: Markup + CSS.** Elemen di paling atas `<body>`, `position: fixed`, tinggi 3 px, `#16806A`, z-index di atas top bar, tidak menangkap pointer. Saat kelas `is-loading`: muncul (opacity) dan `transform: scaleX()` bergerak dari 0 ke sekitar 0.85 dengan easing lambat (tidak pernah penuh sampai halaman baru). Reduced motion: tampil diam sebagai garis penuh tanpa gerak (informasi tetap ada).
- [ ] **Step 4: JS.** Klik link yang lolos `shouldShowProgress`, dan `submit` form yang submitter-nya bukan `[data-download]`, memasang timer `PROGRESS_DELAY_MS` yang menambah `is-loading`. Hapus kelas dan batalkan timer pada `pageshow` (termasuk `event.persisted` dari bfcache) dan pada `pagehide`.
- [ ] **Step 5: Jalankan** `php artisan test --filter=test_nav_progress_markup` → PASS, lalu seluruh `php artisan test`, `php vendor/bin/phpunit -c phpunit.mysql.xml`, `node --test tests/js/liveness.test.js tests/js/nav-motion.test.js`, `npm run build` → semua lulus.
- [ ] **Step 6: Supervisor commit** `Add slow navigation progress bar`.

### Verifikasi akhir (supervisor, browser)

- [ ] Desktop: klik Rekap ke Pengaturan (turun) lalu Profil (naik); penanda meluncur, isi bergeser sesuai arah; tanpa kedip atau elemen dobel.
- [ ] Back browser: fade, tanpa bilah progres tertinggal.
- [ ] Unduh Excel: tidak ada bilah progres.
- [ ] HP 375 px lewat drawer: isi bergeser, tidak ada overflow.
- [ ] Emulasi reduced motion: tidak ada gerak.
