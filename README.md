# Kyro PHP Framework v2.0

Panduan pengembangan lokal dan pengoperasian produksi untuk proyek **Kyro Framework**. Dokumentasi arsitektur lengkap dan contoh kode tersedia di [.github/README.md](.github/README.md).

## Persyaratan

- PHP `>= 8.2` dengan ekstensi `pdo`, `mbstring`, `openssl`, dan `json`
- Driver PDO sesuai database target (`pdo_mysql`, `pdo_sqlite`, atau `pdo_pgsql`)
- Composer bersifat opsional, karena Kyro menyertakan [Core\Autoloader](core/Autoloader.php) bawaan

## Memulai Cepat

1. Salin berkas konfigurasi environment:
```bash
cp .env.example .env
```

2. Sesuaikan koneksi database dan keamanan di `.env`:
```env
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=kyro
DB_USER=root
DB_PASS=
```

3. Pasang autoload Composer (lewati langkah ini jika tidak menggunakan Composer):
```bash
composer install
```

4. Buat kunci aplikasi (`APP_KEY` digunakan untuk enkripsi `AES-256-GCM` dan penandatanganan `JWT`):
```bash
php kyro key:generate
```

5. Jalankan migrasi tabel awal:
```bash
php kyro migrate
```

6. Verifikasi kesehatan sistem dan jalankan test suite:
```bash
php kyro health
php kyro test
```

7. Jalankan server pengembangan lokal:
```bash
php kyro serve
```
Buka `http://localhost:8000` di browser untuk memeriksa dashboard diagnostik runtime dan probe `/api/health`.

## Daftar Perintah CLI (`php kyro`)

| Perintah | Fungsi | Opsi |
|---|---|---|
| `php kyro serve` | Menjalankan server pengembangan lokal | `--host=127.0.0.1`, `--port=8000` |
| `php kyro route:list` | Menampilkan tabel metode, URI, action, dan middleware | - |
| `php kyro optimize` | Mengkompilasi cache config, route, dan classmap PSR-4 | - |
| `php kyro optimize:clear` | Menghapus seluruh cache hasil kompilasi | - |
| `php kyro config:cache` | Mengkompilasi berkas `config/*.php` ke satu berkas cache | - |
| `php kyro config:clear` | Menghapus cache konfigurasi | - |
| `php kyro route:cache` | Mengkompilasi peta rute statis dan dinamis | - |
| `php kyro route:clear` | Menghapus cache rute | - |
| `php kyro key:generate` | Membuat kunci acak `base64` dan menyimpannya ke `.env` | - |
| `php kyro migrate` | Menjalankan migrasi yang belum dieksekusi | - |
| `php kyro migrate:rollback` | Mengembalikan batch migrasi terakhir | `--step=1` |
| `php kyro migrate:status` | Menampilkan daftar migrasi beserta status batch | - |
| `php kyro migrate:reset` | Mengembalikan seluruh batch migrasi | - |
| `php kyro migrate:fresh` | Menghapus ulang seluruh tabel migrasi lalu migrasi dari awal | `--seed` |
| `php kyro db:seed` | Menjalankan database seeder | `--class=Database\Seeders\DatabaseSeeder` |
| `php kyro make:controller <Name>` | Membuat controller baru di `app/Controllers` | `--resource`, `--api` |
| `php kyro make:model <Name>` | Membuat model Active Record di `app/Models` | `-m`, `--migration` |
| `php kyro make:middleware <Name>` | Membuat middleware baru di `app/Middlewares` | - |
| `php kyro make:migration <Name>` | Membuat berkas migrasi lintas driver di `database/migrations` | - |
| `php kyro make:job <Name>` | Membuat kelas job antrean di `app/Jobs` | - |
| `php kyro make:view <Name>` | Membuat templat tampilan HTML di `app/Views` | - |
| `php kyro queue:work` | Memproses antrean job dari tabel `jobs` | `--queue=default`, `--once` |
| `php kyro health` | Memeriksa koneksi database, izin tulis `storage`, dan OPcache | - |
| `php kyro test` | Menjalankan rangkaian unit dan integrasi test | `[FilterNamaTest]` |

## Lokasi Penulisan Kode

- **Rute Web & API**: [routes/web.php](routes/web.php) dan [routes/api.php](routes/api.php) (otomatis berawalan `/api`)
- **Controller**: [app/Controllers/](app/Controllers/)
- **Middleware Aplikasi**: [app/Middlewares/](app/Middlewares/)
- **Model ORM**: [app/Models/](app/Models/)
- **Templat View & Error**: [app/Views/](app/Views/)
- **Konfigurasi**: [config/app.php](config/app.php), [config/database.php](config/database.php), [config/security.php](config/security.php), [config/cors.php](config/cors.php), [config/cache.php](config/cache.php), [config/queue.php](config/queue.php), [config/logging.php](config/logging.php), [config/session.php](config/session.php)
- **Migrasi Database**: [database/migrations/](database/migrations/)
- **Automated Tests**: [tests/Unit/](tests/Unit/)

## Persiapan Deploy Produksi

Atur `APP_ENV=production` dan `APP_DEBUG=false` di `.env`, tentukan `TRUSTED_PROXIES` serta `CORS_ALLOWED_ORIGINS` secara spesifik, aktifkan `OPcache`, lalu jalankan:

```bash
php kyro optimize
```
