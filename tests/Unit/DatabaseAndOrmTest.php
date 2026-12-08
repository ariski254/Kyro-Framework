<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use Core\Config;
use Core\Database;
use Core\Database\Blueprint;
use Core\Database\Migrator;
use Core\Database\Schema;
use Core\Exceptions\HttpException;
use Core\Model;
use Core\QueryBuilder;
use Tests\TestCase;

class SampleAuthor extends Model {
    protected ?string $table = 'authors';
    protected array $fillable = ['name', 'meta', 'active'];
    protected array $casts = [
        'meta' => 'array',
        'active' => 'bool',
    ];
    protected bool $timestamps = true;

    public function posts() {
        return $this->hasMany(SamplePost::class, 'author_id');
    }
}

class SamplePost extends Model {
    protected ?string $table = 'posts';
    protected array $fillable = ['author_id', 'title', 'views'];
    protected array $casts = ['views' => 'int', 'author_id' => 'int'];
    protected bool $timestamps = false;
    protected bool $softDeletes = true;

    public function author() {
        return $this->belongsTo(SampleAuthor::class, 'author_id');
    }
}

class DatabaseAndOrmTest extends TestCase {
    protected function setUp(): void {
        Config::reset();
        Database::disconnect();
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);
        Database::flushQueryLog();
    }

    protected function tearDown(): void {
        Database::disconnect();
        Config::reset();
    }

    public function testSchemaAndBlueprintCreateTablesAcrossDrivers(): void {
        Schema::create('authors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('meta')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->integer('author_id');
            $table->string('title');
            $table->integer('views')->default(0);
            $table->softDeletes();
        });

        $this->assertTrue(Schema::hasTable('authors'));
        $this->assertTrue(Schema::hasTable('posts'));
    }

    public function testQueryBuilderBlocksSqlInjectionAndSupportsAdvancedClauses(): void {
        $this->testSchemaAndBlueprintCreateTablesAcrossDrivers();

        $this->assertThrows(\InvalidArgumentException::class, function () {
            QueryBuilder::table('authors')->orderBy('id; DROP TABLE authors;--', 'ASC');
        });
        $this->assertThrows(\InvalidArgumentException::class, function () {
            QueryBuilder::table('authors')->where('name', 'UNION SELECT', 'x');
        });
        $this->assertThrows(\InvalidArgumentException::class, function () {
            QueryBuilder::table('authors')->orderBy('id', 'SIDEWAYS');
        });

        QueryBuilder::table('authors')->insertBatch([
            ['name' => 'Alice', 'meta' => '{"tier":"ent"}', 'active' => 1],
            ['name' => 'Bob', 'meta' => '{"tier":"pro"}', 'active' => 0],
            ['name' => 'Cara', 'meta' => '{"tier":"ent"}', 'active' => 1],
        ]);

        $rows = QueryBuilder::table('authors')
            ->where('active', '=', 1)
            ->where(function (QueryBuilder $q): void {
                $q->where('name', '=', 'Alice')->orWhere('name', '=', 'Cara');
            })
            ->orderBy('id', 'DESC')
            ->get();

        $this->assertCount(2, $rows);
        $this->assertSame('Cara', $rows[0]['name']);

        $page = QueryBuilder::table('authors')->whereIn('name', ['Alice', 'Bob'])->paginate(1, 2);
        $this->assertSame(2, $page['total']);
        $this->assertSame(2, $page['last_page']);
        $this->assertCount(1, $page['data']);
    }

    public function testNestedTransactionsUseSavepointsCorrectly(): void {
        $this->testSchemaAndBlueprintCreateTablesAcrossDrivers();

        Database::transaction(function (): void {
            QueryBuilder::table('authors')->insert(['name' => 'Outer', 'active' => 1]);

            try {
                Database::transaction(function (): void {
                    QueryBuilder::table('authors')->insert(['name' => 'Inner', 'active' => 1]);
                    throw new \RuntimeException('Rollback inner only');
                });
            } catch (\RuntimeException) {
                // Caught inner failure; outer must survive
            }
        });

        $names = QueryBuilder::table('authors')->pluck('name');
        $this->assertSame(['Outer'], $names);
    }

    public function testModelHidesSecretsCastsTypesTracksDirtyAndSoftDeletes(): void {
        $this->testSchemaAndBlueprintCreateTablesAcrossDrivers();
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('member');
            $table->timestamps();
        });

        $user = User::create([
            'name' => 'Ariski',
            'email' => 'ariski@kyro.dev',
            'password' => 'hashed-secret',
            'role' => 'admin',
        ]);

        $json = json_decode((string)json_encode($user), true);
        $this->assertArrayHasKey('email', $json);
        $this->assertFalse(array_key_exists('password', $json));

        $author = SampleAuthor::create([
            'name' => 'Rina',
            'meta' => ['dept' => 'Platform'],
            'active' => true,
        ]);
        $found = SampleAuthor::find($author->id);
        $this->assertSame(['dept' => 'Platform'], $found->meta);
        $this->assertTrue($found->active);

        $found->name = 'Rina Updated';
        $this->assertTrue($found->isDirty('name'));
        $this->assertSame(['name' => 'Rina Updated'], $found->getDirty());
        $found->save();
        $this->assertFalse($found->isDirty());

        $post = SamplePost::create(['author_id' => $author->id, 'title' => 'Kyro Scale', 'views' => 10]);
        $post->delete();
        $this->assertNull(SamplePost::find($post->id));
        $this->assertNotNull(SamplePost::withTrashed()->where('id', '=', $post->id)->first());
        $post->restore();
        $this->assertNotNull(SamplePost::find($post->id));
    }

    public function testEagerLoadingEliminatesNPlusOneQueries(): void {
        $this->testSchemaAndBlueprintCreateTablesAcrossDrivers();

        $a1 = SampleAuthor::create(['name' => 'A1', 'active' => 1]);
        $a2 = SampleAuthor::create(['name' => 'A2', 'active' => 1]);
        SamplePost::create(['author_id' => $a1->id, 'title' => 'P1', 'views' => 1]);
        SamplePost::create(['author_id' => $a1->id, 'title' => 'P2', 'views' => 2]);
        SamplePost::create(['author_id' => $a2->id, 'title' => 'P3', 'views' => 3]);

        Database::enableQueryLog();
        Database::flushQueryLog();

        $authors = SampleAuthor::with(['posts'])->orderBy('id', 'ASC')->get();
        $queryCount = count(Database::getQueryLog());

        $this->assertSame(2, $queryCount);
        $this->assertCount(2, $authors[0]->posts);
        $this->assertCount(1, $authors[1]->posts);
    }

    public function testMigratorRunsIdempotentlyAndSupportsRollback(): void {
        $migDir = sys_get_temp_dir() . '/kyro_migs_' . uniqid('', true);
        mkdir($migDir, 0755, true);

        try {
            file_put_contents($migDir . '/2026_01_01_000001_create_tenants_table.php', <<<'PHP'
<?php
use Core\Migration;
use Core\Database\Schema;
use Core\Database\Blueprint;

class CreateTenantsTable extends Migration {
    public function up(): void {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('tenants');
    }
}
PHP);

            $migrator = new Migrator($migDir);
            $ran1 = $migrator->run();
            $this->assertCount(1, $ran1);
            $this->assertTrue(Schema::hasTable('tenants'));

            $ran2 = $migrator->run();
            $this->assertCount(0, $ran2);

            $rolled = $migrator->rollback();
            $this->assertCount(1, $rolled);
            $this->assertFalse(Schema::hasTable('tenants'));
        } finally {
            foreach (glob($migDir . '/*.php') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($migDir);
        }
    }

    public function testFindOrFailThrows404HttpException(): void {
        $this->testSchemaAndBlueprintCreateTablesAcrossDrivers();
        $this->assertThrows(HttpException::class, fn () => SampleAuthor::findOrFail(999));
    }
}
