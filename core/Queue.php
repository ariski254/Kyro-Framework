<?php

declare(strict_types=1);

namespace Core;

use Core\Database\Blueprint;
use Core\Database\Schema;
use Throwable;

/**
 * Lightweight sync and database-backed job queue with retry tracking and failed_jobs table.
 */
class Queue {
    public static function ensureTables(): void {
        if (!Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('queue')->default('default');
                $table->string('job_class');
                $table->text('payload');
                $table->integer('attempts')->default(0);
                $table->integer('max_attempts')->default(3);
                $table->integer('available_at');
                $table->timestamp('created_at');
            });
        }

        if (!Schema::hasTable('failed_jobs')) {
            Schema::create('failed_jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('queue');
                $table->string('job_class');
                $table->text('payload');
                $table->text('exception');
                $table->timestamp('failed_at');
            });
        }
    }

    public static function push(string $jobClass, array $payload = [], string $queue = 'default', int $maxAttempts = 3, int $delaySeconds = 0): int|string|bool {
        $driver = (string)Config::get('queue.default', 'database');

        if ($driver === 'sync') {
            $job = App::getInstance()->make($jobClass);
            $job->handle($payload);
            return true;
        }

        self::ensureTables();
        return QueryBuilder::table('jobs')->insert([
            'queue' => $queue,
            'job_class' => $jobClass,
            'payload' => (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'attempts' => 0,
            'max_attempts' => max(1, $maxAttempts),
            'available_at' => time() + max(0, $delaySeconds),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function workOnce(string $queue = 'default'): bool {
        self::ensureTables();

        $jobRow = QueryBuilder::table('jobs')
            ->where('queue', '=', $queue)
            ->where('available_at', '<=', time())
            ->orderBy('id', 'ASC')
            ->first();

        if (!$jobRow) {
            return false;
        }

        $id = $jobRow['id'];
        $jobClass = (string)$jobRow['job_class'];
        $payload = json_decode((string)$jobRow['payload'], true);
        if (!is_array($payload)) {
            $payload = [];
        }
        $attempts = (int)$jobRow['attempts'] + 1;
        $maxAttempts = (int)$jobRow['max_attempts'];

        try {
            $job = App::getInstance()->make($jobClass);
            $job->handle($payload);
            QueryBuilder::table('jobs')->where('id', '=', $id)->delete();
            return true;
        } catch (Throwable $e) {
            if ($attempts >= $maxAttempts) {
                QueryBuilder::table('failed_jobs')->insert([
                    'queue' => $queue,
                    'job_class' => $jobClass,
                    'payload' => (string)$jobRow['payload'],
                    'exception' => $e->getMessage() . "\n" . $e->getTraceAsString(),
                    'failed_at' => date('Y-m-d H:i:s'),
                ]);
                QueryBuilder::table('jobs')->where('id', '=', $id)->delete();
                Logger::error('Queue job permanently failed', [
                    'job' => $jobClass,
                    'queue' => $queue,
                    'error' => $e->getMessage(),
                ]);
            } else {
                $backoff = min(300, (int)pow(2, $attempts) * 5);
                QueryBuilder::table('jobs')->where('id', '=', $id)->update([
                    'attempts' => $attempts,
                    'available_at' => time() + $backoff,
                ]);
            }
            return false;
        }
    }

    public static function pendingCount(string $queue = 'default'): int {
        self::ensureTables();
        return QueryBuilder::table('jobs')->where('queue', '=', $queue)->count();
    }
}
