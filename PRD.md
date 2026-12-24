# PRD — Fitur Peminjaman Barang (`loans`)

## 1. Masalah

Aplikasi inventaris saat ini hanya mendukung CRUD stok barang (`items`) secara manual melalui endpoint `/api/items`. Tidak ada pencatatan siapa yang sedang meminjam barang, kapan dipinjam, dan kapan dikembalikan. Akibatnya, pengurangan/pengembalian stok rawan tidak sinkron dengan kondisi fisik, pengguna dapat meminjam terlalu banyak barang sekaligus tanpa batas, dan tidak ada pencegahan pinjaman ganda untuk barang yang sama.

## 2. Penggunanya siapa

- **Pengguna terautentikasi** (akun terdaftar di tabel `users` yang login menggunakan token Laravel Sanctum via `POST /api/login`) yang meminjam barang inventaris dan mengembalikan barang yang sedang mereka pinjam melalui aplikasi web Vue (`InventoryView.vue`) atau REST API.

## 3. Out of scope

- Persetujuan peminjaman oleh admin atau peran/role terpisah (RBAC).
- Tanggal jatuh tempo (`due_date`), denda keterlambatan, dan notifikasi/email pengingat.
- Pengembalian sebagian (partial return) atau perpanjangan durasi pinjaman.
- Halaman riwayat/audit lengkap untuk peminjaman yang sudah dikembalikan dan ekspor laporan (CSV/PDF).
- Peminjaman lintas beberapa user dalam satu transaksi.

## 4. Acceptance criteria

Seluruh endpoint memerlukan header `Authorization: Bearer <token>` (middleware `auth:sanctum`). Request tanpa token valid selalu menghasilkan `401 Unauthorized` dan tidak mengubah data. Urutan prioritas evaluasi error: untuk `POST /api/loans` adalah `401` → validasi input `422` → duplikat pinjaman aktif `409` → batas 2 pinjaman aktif `422` → stok kurang `422`; untuk `POST /api/loans/{loan}/return` adalah `401` → data tidak ditemukan `404` → kepemilikan `403` → sudah dikembalikan `409`.

- **AC-1 — Peminjaman valid mengurangi stok secara atomik:**
  Diberikan user login memiliki `0` atau `1` peminjaman aktif (`returned_at IS NULL`) dan item dengan `quantity = 10`, ketika mengirim `POST /api/loans` dengan `{ "item_id": <id>, "quantity": 3 }`, sistem mengembalikan **`201 Created`** beserta objek pinjaman (`user_id`, `item_id`, `quantity = 3`, `returned_at = null`, dan relasi `item` dengan `item.quantity = 7`), menyimpan `1` baris baru di tabel `loans`, serta menurunkan `items.quantity` menjadi `7` dalam satu transaksi database.
- **AC-2 — Batas maksimal 2 peminjaman aktif per user *(aturan bisnis)*:**
  Diberikan user login sudah memiliki `2` baris `loans` dengan `returned_at IS NULL` untuk 2 item berbeda, ketika mengirim `POST /api/loans` untuk item ke-3 yang valid dan memiliki stok mencukupi, sistem menolak dengan **`422 Unprocessable Content`** beserta pesan error JSON (`message` dan `errors.item_id`), tidak membuat baris baru di `loans`, dan tidak mengubah `items.quantity` item ke-3.
- **AC-3 — Larangan duplikat peminjaman aktif atas item yang sama *(aturan bisnis)*:**
  Diberikan user login masih memiliki `1` baris `loans` dengan `returned_at IS NULL` untuk `item_id = X`, ketika mengirim `POST /api/loans` lagi dengan `item_id = X` (meski jumlah pinjaman aktif `< 2` dan stok mencukupi), sistem menolak dengan **`409 Conflict`**, tidak membuat baris baru di `loans`, dan tidak mengubah `items.quantity`.
- **AC-4 — Stok tidak boleh kurang atau negatif:**
  Diberikan item memiliki `quantity = 2`, ketika mengirim `POST /api/loans` dengan `quantity = 3` (atau `quantity < 1`), sistem menolak dengan **`422 Unprocessable Content`** beserta `errors.quantity`, tidak membuat baris baru di `loans`, dan `items.quantity` tetap `2`.
- **AC-5 — Daftar peminjaman aktif & pengembalian atomik:**
  - `GET /api/loans` mengembalikan **`200 OK`** berisi array pinjaman aktif (`returned_at IS NULL`) milik user yang sedang login saja, menyertakan objek `item` (`id`, `name`, `location`, `quantity`), diurutkan dari `id` terbaru.
  - Diberikan pinjaman aktif milik user login (`quantity = 3`, `items.quantity = 7`), ketika mengirim `POST /api/loans/{loan}/return`, sistem mengembalikan **`200 OK`**, mengisi `loans.returned_at` dengan timestamp saat ini, dan menambah `items.quantity` menjadi `10` dalam satu transaksi database.
  - Jika `POST /api/loans/{loan}/return` dipanggil ulang pada pinjaman yang sudah memiliki `returned_at IS NOT NULL`, sistem menolak dengan **`409 Conflict`** dan `items.quantity` tetap `10`.
  - Jika user B mencoba mengembalikan pinjaman milik user A, sistem menolak dengan **`403 Forbidden`** dan tidak mengubah data. Jika `{loan}` tidak ada, sistem mengembalikan **`404 Not Found`**.
