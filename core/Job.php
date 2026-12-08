<?php

declare(strict_types=1);

namespace Core;

/**
 * Base class for background queue jobs.
 */
abstract class Job {
    abstract public function handle(array $payload): void;
}
