# ERD — Fitur Peminjaman Barang (`loans`)

Diagram berikut memodelkan tabel baru `loans` beserta tabel lama (`users` dan `items`) yang sudah ada pada repo ini.

## 1. Diagram Relasi (Mermaid)

```mermaid
erDiagram
    users ||--o{ loans : "memiliki (user_id, ON DELETE RESTRICT)"
    items ||--o{ loans : "dipinjam (item_id, ON DELETE RESTRICT)"

    users {
        bigint_unsigned id PK
        varchar_255 name "NOT NULL"
        varchar_255 email UK "NOT NULL"
        timestamp email_verified_at "NULL"
        varchar_255 password "NOT NULL"
        varchar_100 remember_token "NULL"
        timestamp created_at "NULL"
        timestamp updated_at "NULL"
    }

    items {
        bigint_unsigned id PK
        varchar_255 name "NOT NULL"
        int quantity "NOT NULL"
        varchar_255 location "NOT NULL"
        timestamp created_at "NULL"
        timestamp updated_at "NULL"
    }

    loans {
        bigint_unsigned id PK
        bigint_unsigned user_id FK "NOT NULL"
        bigint_unsigned item_id FK "NOT NULL"
        int_unsigned quantity "NOT NULL"
        timestamp returned_at "NULL, DEFAULT NULL"
        timestamp created_at "NULL"
        timestamp updated_at "NULL"
    }
```

## 2. Detail Tabel & Kolom

### Tabel lama: `users`
Sumber: `backend/database/migrations/0001_01_01_000000_create_users_table.php` (tidak diubah).

| Kolom | Tipe Data | Nullability | Default | Key / Constraint |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `NOT NULL` | auto-increment | `PRIMARY KEY` |
| `name` | `VARCHAR(255)` | `NOT NULL` | — | — |
| `email` | `VARCHAR(255)` | `NOT NULL` | — | `UNIQUE` |
| `email_verified_at` | `TIMESTAMP` | `NULL` | `NULL` | — |
| `password` | `VARCHAR(255)` | `NOT NULL` | — | — |
| `remember_token` | `VARCHAR(100)` | `NULL` | `NULL` | — |
| `created_at` | `TIMESTAMP` | `NULL` | `NULL` | — |
| `updated_at` | `TIMESTAMP` | `NULL` | `NULL` | — |

### Tabel lama: `items`
Sumber: `backend/database/migrations/2026_10_20_141456_create_items_table.php` (tidak diubah).

| Kolom | Tipe Data | Nullability | Default | Key / Constraint |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `NOT NULL` | auto-increment | `PRIMARY KEY` |
| `name` | `VARCHAR(255)` | `NOT NULL` | — | — |
| `quantity` | `INT` (signed) | `NOT NULL` | — | — |
| `location` | `VARCHAR(255)` | `NOT NULL` | — | — |
| `created_at` | `TIMESTAMP` | `NULL` | `NULL` | — |
| `updated_at` | `TIMESTAMP` | `NULL` | `NULL` | — |

### Tabel baru: `loans`
Migrasi yang akan dibuat pada Langkah 2: `backend/database/migrations/*_create_loans_table.php`.

| Kolom | Tipe Data | Nullability | Default | Key / Constraint |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | `NOT NULL` | auto-increment | `PRIMARY KEY` |
| `user_id` | `BIGINT UNSIGNED` | `NOT NULL` | — | `FOREIGN KEY` → `users.id` (`ON DELETE RESTRICT`) |
| `item_id` | `BIGINT UNSIGNED` | `NOT NULL` | — | `FOREIGN KEY` → `items.id` (`ON DELETE RESTRICT`) |
| `quantity` | `INT UNSIGNED` | `NOT NULL` | — | `UNSIGNED` |
| `returned_at` | `TIMESTAMP` | `NULL` | `NULL` | Penanda status (`NULL` = aktif, terisi = sudah dikembalikan) |
| `created_at` | `TIMESTAMP` | `NULL` | `NULL` | — |
| `updated_at` | `TIMESTAMP` | `NULL` | `NULL` | — |

Index pendukung pada `loans`:
- `INDEX loans_user_returned_idx (user_id, returned_at)` — mempercepat hitung jumlah pinjaman aktif per user dan query `GET /api/loans`.
- `INDEX loans_user_item_returned_idx (user_id, item_id, returned_at)` — mempercepat pengecekan duplikat pinjaman aktif atas item yang sama.

## 3. Pembagian Tanggung Jawab Aturan

### Ditegakkan oleh Database
- **Primary Key**: `users.id`, `items.id`, `loans.id`.
- **Unique**: `users.email` (`UNIQUE`, sudah ada).
- **Foreign Key & aksi hapus**:
  - `loans.user_id` → `users.id` dengan `ON DELETE RESTRICT` (mencegah penghapusan akun user yang masih memiliki baris `loans` secara diam-diam tanpa mengembalikan stok `items.quantity`).
  - `loans.item_id` → `items.id` dengan `ON DELETE RESTRICT` (mencegah penghapusan item yang masih direferensikan oleh tabel `loans`).
- **Not Null**: `loans.user_id`, `loans.item_id`, `loans.quantity`, serta kolom wajib pada `users` dan `items`.
- **Unsigned**: `loans.quantity` (`INT UNSIGNED`) hanya mencegah nilai negatif di level MySQL (pada SQLite tidak ditegakkan secara ketat oleh engine); nilai `0` tetap dicegah oleh validasi aplikasi `min:1`.

> **Catatan tentang `UNIQUE(user_id, item_id)`:** sengaja **tidak** dipasang sebagai composite `UNIQUE` biasa karena satu user boleh meminjam barang yang sama berulang kali setelah pinjaman sebelumnya dikembalikan (`returned_at IS NOT NULL`). MySQL 8.0 tidak mendukung partial unique index (`WHERE returned_at IS NULL`); meskipun sebenarnya bisa diakali dengan trik generated column + composite `UNIQUE`, pendekatan tersebut sengaja tidak dipilih demi menjaga kesederhanaan dan kompatibilitas migrasi dengan SQLite (PHPUnit/CI), sehingga keunikan pinjaman aktif ditegakkan di logika aplikasi.

### Ditegakkan oleh Logika Aplikasi (Laravel)
- **Validasi input**: `item_id` wajib integer dan `exists:items,id`; `quantity` wajib integer `min:1`.
- **Maksimal 2 peminjaman aktif per user (`422`)**: menghitung `loans` milik user dengan `returned_at IS NULL`; menolak jika jumlah sudah `>= 2`.
- **Larangan duplikat peminjaman aktif (`409`)**: memeriksa apakah user sudah memiliki baris `loans` dengan `item_id` sama dan `returned_at IS NULL`.
- **Stok mencukupi & pembaruan atomik (`422`)**: dijalankan dalam `DB::transaction()` menggunakan penguncian baris (`lockForUpdate()`) pada baris `users` milik peminjam (untuk mencegah race condition saat dua request paralel dari user yang sama meminjam dua item berbeda secara bersamaan) dan pada baris `items`; jika `items.quantity < loans.quantity`, batalkan dan kembalikan `422`. Saat meminjam, kurangi `items.quantity`; saat mengembalikan, isi `returned_at = now()` dan tambah kembali `items.quantity`.
- **Aturan pengembalian (`403` / `409`)**: hanya pemilik pinjaman (`loan.user_id === auth()->id()`) yang boleh mengembalikan (`403`), dan pinjaman yang sudah memiliki `returned_at IS NOT NULL` ditolak (`409`).
