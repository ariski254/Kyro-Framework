<?php

declare(strict_types=1);

namespace Core\Database;

/**
 * Base database seeder class.
 */
abstract class Seeder {
    abstract public function run(): void;

    public function call(string $seederClass): void {
        $instance = new $seederClass();
        $instance->run();
    }
}
