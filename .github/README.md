<h1 align="center">Kyro PHP Framework</h1>
<p align="center">
  <strong>Framework PHP 8.2+ berarsitektur MVC yang ringan, terstruktur, dan siap untuk beban kerja perusahaan tanpa ketergantungan paket eksternal wajib.</strong>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-1d4ed8?style=flat-square" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/Architecture-MVC-111317?style=flat-square" alt="MVC Architecture">
  <img src="https://img.shields.io/badge/Version-2.0.0-15803d?style=flat-square" alt="Version 2.0.0">
  <img src="https://img.shields.io/badge/License-MIT-4b5260?style=flat-square" alt="MIT License">
</p>

---

## Ringkasan Arsitektur

**Kyro** memisahkan inti framework pada modul-modul dalam (`deep modules`) di direktori [core/](../core/) agar tim dapat mengontrol performa, keamanan, dan jejak memori secara penuh. Framework ini berjalan langsung menggunakan [Core\Autoloader](../core/Autoloader.php) bawaan maupun Composer, tanpa mengorbankan pola pengembangan modern seperti Dependency Injection, ORM dengan eager loading, migrasi lintas driver, maupun observabilitas terstruktur.

## Kemampuan Inti

- **DI Container & Boot Kompilasi**: [Container](../core/Container.php) mendukung binding singleton, alias, autowiring dengan cache metadata refleksi, dan deteksi dependensi siklik. Perintah `php kyro optimize` mengkompilasi `config`, tabel `routes`, dan `classmap` PSR-4 agar siap dibaca OPcache.
- **Router Statis O(1) & Dinamis Terindeks**: [Router](../core/Router.php) menyimpan rute statis dalam tabel hash O(1) dan mengelompokkan rute dinamis berdasarkan segmen awal. Mendukung constraint regex inline (`{id:\d+}`), `resource()`, `apiResource()`, `fallback()`, respons `405` dengan header `Allow`, alias middleware, dan parameter middleware (`role:admin,auditor`).
- **Keamanan & Isolasi HTTP**:
  - [Request](../core/Request.php): Pembacaan JSON payload secara lazy, whitelist `_method` (`PUT`, `PATCH`, `DELETE`), dan resolusi `ip()` yang hanya mempercayai header proxy dari daftar CIDR `TRUSTED_PROXIES`.
  - [Response](../core/Response.php): Perlindungan injeksi header CRLF, streaming unduhan tanpa `exit()`, dan dukungan cookie `HttpOnly`/`SameSite`.
  - [Validator](../core/Validator.php): Validasi UTF-8 dengan pelemparan [ValidationException](../core/Exceptions/ValidationException.php) melalui pipeline middleware sehingga header CORS, security, dan `X-Request-ID` tetap terjaga.
  - Kriptografi & Akses: Hashing `Argon2id` (fallback `Bcrypt`) pada [Hash](../core/Hash.php), enkripsi `AES-256-GCM` pada [Crypto](../core/Crypto.php), JWT `HS256` pada [Jwt](../core/Jwt.php), guard sesi/token pada [Auth](../core/Auth.php), proteksi [Csrf](../core/Csrf.php), pembatasan laju request pada [RateLimiter](../core/RateLimiter.php), serta [SecurityHeadersMiddleware](../core/Middlewares/SecurityHeadersMiddleware.php).
- **Database, Active Record ORM, & Migrasi Lintas Driver**: [QueryBuilder](../core/QueryBuilder.php) memvalidasi operator, arah urut, dan melakukan quoting identifier sesuai driver (`mysql`, `sqlite`, `pgsql`). [Database](../core/Database.php) mendukung transaksi bertingkat berbasis `SAVEPOINT`. [Model](../core/Model.php) menyediakan `$hidden`, `$casts`, dirty tracking, soft deletes, dan relasi anti-N+1 via `with()`. [Schema](../core/Database/Schema.php) dan [Migrator](../core/Database/Migrator.php) mengelola skema serta riwayat batch migrasi secara idempoten.
- **Observabilitas, Cache Atomik, Events, & Queue**: [Logger](../core/Logger.php) meredaksi kunci sensitif (`password`, `token`, `secret`, `api_key`) dalam format harian, JSON, atau `stderr`. [Cache](../core/Cache.php) mendukung driver `array`, `file` (penulisan atomik via `rename()`), dan `apcu`. [Queue](../core/Queue.php) mendukung driver `sync` dan `database` dengan retry dan tabel `failed_jobs`.
- **Diagnostik Runtime & Test Runner Mandiri**: Tersedia endpoint `/api/health` untuk probe readiness dan `php kyro test` yang menjalankan seluruh unit dan integrasi test dengan SQLite in-memory.

---

## Struktur Direktori

```text
kyro/
├── app/
│   ├── Controllers/       # Controller Web dan REST API
│   ├── Middlewares/       # Middleware aplikasi (contoh: RoleMiddleware)
│   ├── Models/            # Model Active Record (User, Product)
│   └── Views/             # Templat view HTML dan halaman error
├── config/                # Konfigurasi app, database, security, cors, cache, queue, logging, session
├── core/                  # Engine inti framework (App, Container, Router, ORM, Security, Queue, Logger)
├── database/
│   └── migrations/        # Migrasi skema lintas driver berbasis Schema & Blueprint
├── public/                # Web root publik (index.php)
├── routes/                # Definisi rute web.php dan api.php
├── storage/               # Direktori log, cache kompilasi, dan cache data
├── tests/                 # Test runner mandiri dan unit/integrasi test
├── .env.example           # Templat variabel environment
├── composer.json          # Metadata paket dan autoload PSR-4
├── DESIGN.md              # Dokumentasi sistem desain dan token CSS 3 lapis
├── PRODUCT.md             # Ringkasan tujuan produk dan permukaan antarmuka
└── kyro                   # CLI entrypoint
```

---

## Instalasi Cepat

```bash
git clone https://github.com/ariski254/Kyro-Framework.git kyro
cd kyro
cp .env.example .env
php kyro key:generate
php kyro migrate
php kyro test
php kyro serve
```

Untuk panduan langkah demi langkah konfigurasi `.env` dan daftar lengkap perintah CLI, lihat [README.md](../README.md).

---

## Contoh Penggunaan

### 1. Routing dan Middleware (`routes/web.php` & `routes/api.php`)

```php
use App\Controllers\ApiController;
use App\Controllers\ProductController;
use Core\Router;

// Rute dengan constraint regex inline dan nama rute
Router::get('/user/{id:\d+}', [ApiController::class, 'user'])->name('api.user');

// Rute CRUD REST API otomatis
Router::apiResource('/products', ProductController::class);

// Route group dengan proteksi JWT/Auth, RBAC role, dan rate limit (60 req/menit)
Router::group(['prefix' => '/admin', 'middleware' => ['auth', 'role:admin,auditor', 'throttle:60,1']], function (): void {
    Router::get('/health', [ApiController::class, 'health']);
});
```

### 2. Controller dan Validasi (`app/Controllers/ProductController.php`)

```php
namespace App\Controllers;

use App\Models\Product;
use Core\Controller;
use Core\Response;

class ProductController extends Controller {
    public function store(): Response {
        $data = $this->validate([
            'name' => 'required|string|min:3|max:120',
            'sku' => 'required|alpha_dash|unique:products,sku',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
        ]);

        $product = Product::create($data);
        return $this->json(['data' => $product], 201);
    }
}
```

### 3. Model ORM, Eager Loading, & Transaksi

```php
use App\Models\User;
use Core\Database;

// Mengambil data terpaginasi dengan eager loading untuk menghindari query N+1
$users = User::with(['orders'])->where('role', '=', 'member')->orderBy('id', 'DESC')->paginate(15, 1);

// Transaksi atomik dengan dukungan nested savepoint
Database::transaction(function (): void {
    $user = User::create([
        'name' => 'Rina',
        'email' => 'rina@company.example',
        'password' => \Core\Hash::make('sandi-kuat-123'),
        'role' => 'member',
    ]);
});
```

### 4. Migrasi Lintas Driver (`Core\Database\Schema`)

```php
use Core\Database\Blueprint;
use Core\Database\Schema;
use Core\Migration;

class CreateInvoicesTable extends Migration {
    public function up(): void {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('number')->unique();
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void {
        $this->dropTableIfExists('invoices');
    }
}
```

### 5. Auth JWT, Enkripsi, Cache, & Antrean Background

```php
use Core\Cache;
use Core\Crypto;
use Core\Jwt;
use Core\Queue;

// Token API HS256 berbatas waktu (3600 detik)
$token = Jwt::encode(['sub' => 1, 'role' => 'admin'], 3600);
$claims = Jwt::decode($token);

// Enkripsi terautentikasi AES-256-GCM
$sealed = Crypto::encrypt(['tenant_id' => 42]);
$plain = Crypto::decrypt($sealed);

// Cache atomik dan job background
$summary = Cache::remember('daily_summary', 300, fn () => ['total' => 12]);
Queue::push(\App\Jobs\GenerateReportJob::class, ['date' => date('Y-m-d')]);
```

---

## Lisensi

Dirilis di bawah lisensi [MIT License](../LICENSE).
