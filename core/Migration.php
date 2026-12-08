<?php

declare(strict_types=1);

namespace Core;

use Core\Database\Schema;

/**
 * Base database migration class.
 */
abstract class Migration {
    abstract public function up(): void;
    abstract public function down(): void;

    protected function execute(string $sql, array $params = []): bool {
        return Database::statement($sql, $params);
    }

    protected function dropTableIfExists(string $table): void {
        Schema::dropIfExists($table);
    }
}
