# Rencana Implementasi — Fitur Peminjaman Barang (`loans`)

Total tepat **5 langkah**, dan **1 langkah = 1 commit**.

---

## Langkah 1: Spesifikasi & rencana
- **Tujuan**: Menetapkan kontrak produk, skema data, API, dan rencana kerja sebelum menulis kode apa pun.
- **File yang disentuh**:
  - `PRD.md`
  - `erd.md`
  - `openapi.yaml`
  - `plan.md`
  - `AGENTS.md` (opsional)
- **Cara mengecek selesai / gagal (mandiri)**:
  - **Selesai**: Semua dokumen ada di root repo, `git status` hanya menampilkan file dokumentasi (tanpa perubahan kode), `PRD.md` memiliki tepat 4 bagian wajib & acceptance criteria terukur, `erd.md` berisi Mermaid `erDiagram` + pemisahan aturan DB vs aplikasi, `openapi.yaml` valid sebagai OpenAPI 3.0.3 untuk `/loans` dan `/loans/{loan}/return`, dan `plan.md` berisi tepat 5 langkah.
  - **Gagal**: Ada file kode yang ikut berubah, ada nama tabel/kolom yang tidak cocok dengan migrasi di `backend/database/migrations/`, atau aturan bisnis di `PRD.md`, `erd.md`, dan `openapi.yaml` saling bertentangan.
- **Usulan pesan commit**: `docs: tambahkan spesifikasi PRD, ERD, OpenAPI, dan rencana fitur peminjaman barang`

## Langkah 2: Skema data
- **Tujuan**: Menambahkan tabel `loans` beserta foreign key, unsigned integer, index pendukung, dan model Eloquent dengan relasinya sesuai `erd.md`.
- **File yang disentuh**:
  - `backend/database/migrations/<timestamp>_create_loans_table.php` (baru)
  - `backend/app/Models/Loan.php` (baru)
  - `backend/app/Models/User.php` (tambah relasi `loans()`)
  - `backend/app/Models/Item.php` (tambah relasi `loans()`)
- **Cara mengecek selesai / gagal (mandiri)**:
  - **Selesai**: Uji migrasi dan rollback menggunakan file SQLite sementara yang eksplisit (jangan pakai `migrate:fresh --env=testing` karena `phpunit.xml` tidak dibaca oleh Artisan CLI dan berisiko menghapus DB MySQL dev bila `backend/.env.testing` belum ada):
    `docker compose exec -e DB_CONNECTION=sqlite -e DB_DATABASE=/tmp/check_loans.sqlite backend sh -c "touch /tmp/check_loans.sqlite && php artisan migrate && php artisan migrate:rollback --step=1 && rm -f /tmp/check_loans.sqlite"`
    (`.env.testing` hanya boleh dipakai jika file tersebut benar-benar sudah ada dan mengarah ke SQLite.) Pastikan skema tabel `loans` memiliki `user_id` (FK `users.id` restrict), `item_id` (FK `items.id` restrict), `quantity` (unsigned int), `returned_at` (nullable timestamp), dan dua index sesuai `erd.md`.
  - **Gagal**: Migrasi/rollback gagal, foreign key atau index tidak terbentuk, atau `Item`/`User`/`Loan` tidak memiliki relasi `hasMany`/`belongsTo`.
- **Usulan pesan commit**: `feat(db): tambahkan migrasi dan model Loan beserta relasi User dan Item`

## Langkah 3: Tes dulu (TDD — harus FAIL / merah)
- **Tujuan**: Menulis Feature Test berdasarkan acceptance criteria aturan bisnis sebelum implementasi controller/route agar benar-benar memverifikasi perilaku yang diinginkan.
- **File yang disentuh**:
  - `backend/tests/Feature/LoanApiTest.php` (baru)
- **Cara mengecek selesai / gagal (mandiri)**:
  - **Selesai**: Pastikan `backend/phpunit.xml` memakai `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:`. Jalankan `php artisan test --filter=LoanApiTest` dari folder `backend/` (atau `docker compose exec backend php artisan test --filter=LoanApiTest` jika PHP tidak terpasang di host lokal). Test **wajib gagal (merah)** karena route `/api/loans` dan `/api/loans/{loan}/return` belum ada (biasanya `404`), bukan karena error sintaks PHP.
  - **Gagal**: Test langsung hijau, test gagal karena syntax/autoload error, atau test dijalankan terhadap database MySQL dev.
- **Usulan pesan commit**: `test(loans): tambahkan feature test aturan bisnis peminjaman barang (TDD red)`

## Langkah 4: Implementasi backend
- **Tujuan**: Mengimplementasikan route, validasi, controller, dan aturan bisnis (`422` batas 2 pinjaman aktif, `409` duplikat aktif, `422` stok kurang, transaksi DB dengan `lockForUpdate()` pada baris `users` dan `items`, pengembalian `200`/`403`/`404`/`409`) agar Feature Test Langkah 3 lulus **tanpa mengubah file tes**. Gunakan `Loan::with('item:id,name,quantity,location')` agar objek `item` pada response sesuai persis dengan skema `LoanItemSummary` di `openapi.yaml` (tanpa field timestamps tambahan), dan gunakan pesan validasi kustom `'Validasi gagal'` mengikuti konvensi `ItemController::store()` serta `openapi.yaml`.
- **File yang disentuh**:
  - `backend/routes/api.php` (tambah `GET /loans`, `POST /loans`, `POST /loans/{loan}/return` di dalam grup `auth:sanctum`)
  - `backend/app/Http/Controllers/LoanController.php` (baru)
- **Cara mengecek selesai / gagal (mandiri)**:
  - **Selesai**: Jalankan `php artisan test` dari folder `backend/` (atau `docker compose exec backend php artisan test` jika PHP tidak terpasang di host lokal). Seluruh test termasuk `LoanApiTest` dan `ItemApiTest` **PASS (hijau)**, dan `git diff backend/tests/Feature/LoanApiTest.php` kosong (file tes tidak diubah).
  - **Gagal**: Ada test yang gagal, status code atau JSON error tidak sesuai `openapi.yaml`, atau file tes ikut dimodifikasi untuk membuatnya hijau.
- **Usulan pesan commit**: `feat(api): implementasikan endpoint dan aturan bisnis peminjaman barang`

## Langkah 5: Integrasi frontend & verifikasi via Docker Compose
- **Tujuan**: Menambahkan tombol **Pinjam** pada tabel barang serta section **Peminjaman Aktif** dengan tombol **Kembalikan** di UI Vue, menampilkan pesan error dari backend (`error.response?.data?.message`), dan memverifikasi end-to-end di stack Docker Compose. Tombol **Pinjam** pada barang yang sedang dipinjam **tidak boleh di-disable** di UI agar demo penolakan aturan bisnis (`409` duplikat aktif dan `422` batas 2 pinjaman/stok kurang) tetap bisa diuji langsung dari browser.
- **File yang disentuh**:
  - `frontend/src/views/InventoryView.vue`
  - *(Catatan: tidak ada file `src/api.js` atau `src/services/` terpisah; instance Axios di `frontend/src/plugins/axios.js` sudah menyertakan `baseURL` dan interceptor Bearer token sehingga tidak perlu diubah.)*
- **Cara mengecek selesai / gagal (mandiri)**:
  - **Selesai**:
    1. `npm run build` di folder `frontend/` berhasil tanpa error.
    2. `docker compose up -d --build` (plus menjalankan migrasi pada container `backend_inventaris`) membuat semua layanan sehat (`GET http://localhost:8000/health` → `200`).
    3. Melalui UI di `http://localhost:8080`: login, pinjam 1 barang (stok berkurang & muncul di Peminjaman Aktif), coba pinjam barang yang sama (muncul pesan error `409`), coba pinjam barang ke-3 setelah 2 pinjaman aktif (muncul pesan error `422`), dan kembalikan barang (hilang dari Peminjaman Aktif & stok kembali).
  - **Gagal**: Build frontend gagal, toast error hanya menampilkan pesan generik tanpa alasan penolakan backend, atau stok tidak sinkron di UI setelah pinjam/kembalikan.
- **Usulan pesan commit**: `feat(ui): integrasikan aksi pinjam dan kembalikan barang di InventoryView`
