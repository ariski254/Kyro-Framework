<?php

declare(strict_types=1);

namespace Core\Database;

use Core\Database;
use Core\QueryBuilder;

/**
 * Batch-tracked database migration runner supporting idempotent up, rollback, reset, and status.
 */
class Migrator {
    private string $migrationsPath;

    public function __construct(?string $migrationsPath = null) {
        $this->migrationsPath = $migrationsPath ?? dirname(__DIR__, 2) . '/database/migrations';
    }

    public function ensureRepository(): void {
        if (!Schema::hasTable('migrations')) {
            Schema::create('migrations', function (Blueprint $table): void {
                $table->id();
                $table->string('migration')->unique();
                $table->integer('batch');
                $table->timestamp('migrated_at');
            });
        }
    }

    /**
     * @return string[] Executed migration filenames
     */
    public function run(): array {
        $this->ensureRepository();
        $files = $this->getMigrationFiles();
        $ran = $this->getRanMigrations();
        $pending = array_values(array_diff(array_keys($files), $ran));

        if (empty($pending)) {
            return [];
        }

        $nextBatch = $this->getLastBatchNumber() + 1;
        $executed = [];

        foreach ($pending as $name) {
            $instance = $this->resolveMigrationInstance($files[$name]);
            $instance->up();
            QueryBuilder::table('migrations')->insert([
                'migration' => $name,
                'batch' => $nextBatch,
                'migrated_at' => date('Y-m-d H:i:s'),
            ]);
            $executed[] = $name;
        }

        return $executed;
    }

    /**
     * @return string[] Rolled-back migration filenames
     */
    public function rollback(int $steps = 1): array {
        $this->ensureRepository();
        $files = $this->getMigrationFiles();
        $rolled = [];

        for ($i = 0; $i < $steps; $i++) {
            $lastBatch = $this->getLastBatchNumber();
            if ($lastBatch <= 0) {
                break;
            }

            $rows = QueryBuilder::table('migrations')
                ->where('batch', '=', $lastBatch)
                ->orderBy('id', 'DESC')
                ->get();

            foreach ($rows as $row) {
                $name = (string)$row['migration'];
                if (isset($files[$name])) {
                    $instance = $this->resolveMigrationInstance($files[$name]);
                    $instance->down();
                }
                QueryBuilder::table('migrations')->where('id', '=', $row['id'])->delete();
                $rolled[] = $name;
            }
        }

        return $rolled;
    }

    public function reset(): array {
        $this->ensureRepository();
        $batches = $this->getLastBatchNumber();
        return $batches > 0 ? $this->rollback($batches) : [];
    }

    public function status(): array {
        $this->ensureRepository();
        $files = $this->getMigrationFiles();
        $rows = QueryBuilder::table('migrations')->orderBy('id', 'ASC')->get();
        $ranMap = [];
        foreach ($rows as $r) {
            $ranMap[$r['migration']] = (int)$r['batch'];
        }

        $status = [];
        foreach (array_keys($files) as $name) {
            $status[] = [
                'migration' => $name,
                'ran' => isset($ranMap[$name]),
                'batch' => $ranMap[$name] ?? null,
            ];
        }
        return $status;
    }

    private function getMigrationFiles(): array {
        if (!is_dir($this->migrationsPath)) {
            return [];
        }
        $paths = glob($this->migrationsPath . '/*.php') ?: [];
        sort($paths);
        $map = [];
        foreach ($paths as $path) {
            $map[basename($path, '.php')] = $path;
        }
        return $map;
    }

    private function getRanMigrations(): array {
        return QueryBuilder::table('migrations')->orderBy('id', 'ASC')->pluck('migration');
    }

    private function getLastBatchNumber(): int {
        $max = QueryBuilder::table('migrations')->max('batch');
        return $max !== null ? (int)$max : 0;
    }

    private function resolveMigrationInstance(string $file): object {
        $before = get_declared_classes();
        require_once $file;
        $after = get_declared_classes();
        $added = array_values(array_diff($after, $before));

        $basename = basename($file, '.php');
        $parts = explode('_', $basename);
        $expectedClass = str_replace(' ', '', ucwords(implode(' ', array_slice($parts, 4))));

        $class = null;
        if ($expectedClass !== '' && class_exists($expectedClass)) {
            $class = $expectedClass;
        } elseif (!empty($added)) {
            $class = end($added);
        }

        if ($class === null || !class_exists($class)) {
            throw new \RuntimeException("Unable to resolve migration class in [{$file}].");
        }

        return new $class();
    }
}
