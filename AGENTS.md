# AGENTS.md — Aturan Kerja Repo

## Stack Repository
- **Backend**: PHP `^8.3`, Laravel `^13.17`, Laravel Sanctum `^4.0`, PHPUnit `^12.5.12` (`backend/`)
- **Database**: MySQL `8.0` via Docker Compose (`docker-compose.yml`); SQLite untuk pengujian (`backend/phpunit.xml` memakai `:memory:`, CI `.github/workflows/ci.yml` memakai `database/database.sqlite`)
- **Frontend**: Vue `^3.5`, Vue Router `^5.3`, Axios `^1.20`, Tailwind CSS `^4.3`, Vite `^8.2` (`frontend/`)
- **Observability**: Endpoint `/health` dan `/metrics`, Prometheus, Grafana, cAdvisor, node-exporter

## Aturan Kerja Wajib
1. **Lindungi DB dev saat testing**: selalu periksa `backend/phpunit.xml` (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`) sebelum menjalankan `php artisan test` atau `php artisan migrate:fresh`.
2. **Disiplin commit**: **1 langkah di `plan.md` = 1 commit**. Jangan menggabungkan beberapa langkah ke dalam satu commit.
3. **Integritas TDD**: dilarang mengubah file tes hanya agar tes menjadi hijau. Perbaiki kode produksi agar sesuai kontrak (`PRD.md`, `erd.md`, `openapi.yaml`).
4. **Jangan mendahului instruksi**: jangan menulis, mengubah, atau menghapus file kode maupun menjalankan `git commit` / `git push` sebelum diminta secara eksplisit oleh pengguna.
5. **Konsistensi dokumen**: `backend/AGENTS.md` adalah file bootstrap Laravel yang sudah ada — jangan ditimpa kecuali diminta.
