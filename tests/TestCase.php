<?php

declare(strict_types=1);

namespace Tests;

use AssertionError;
use Throwable;

abstract class TestCase {
    protected function setUp(): void {
    }

    protected function tearDown(): void {
    }

    public function runTestMethod(string $method): void {
        $this->setUp();
        try {
            $this->$method();
        } finally {
            $this->tearDown();
        }
    }

    protected function assertTrue(bool $condition, string $message = ''): void {
        if (!$condition) {
            throw new AssertionError($message !== '' ? $message : 'Failed asserting that condition is true.');
        }
    }

    protected function assertFalse(bool $condition, string $message = ''): void {
        if ($condition) {
            throw new AssertionError($message !== '' ? $message : 'Failed asserting that condition is false.');
        }
    }

    protected function assertEquals(mixed $expected, mixed $actual, string $message = ''): void {
        if ($expected != $actual) {
            throw new AssertionError($this->formatDiff($expected, $actual, $message));
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void {
        if ($expected !== $actual) {
            throw new AssertionError($this->formatDiff($expected, $actual, $message));
        }
    }

    protected function assertNull(mixed $actual, string $message = ''): void {
        if ($actual !== null) {
            throw new AssertionError($message !== '' ? $message : 'Failed asserting that value is null.');
        }
    }

    protected function assertNotNull(mixed $actual, string $message = ''): void {
        if ($actual === null) {
            throw new AssertionError($message !== '' ? $message : 'Failed asserting that value is not null.');
        }
    }

    protected function assertCount(int $expectedCount, array|\Countable $haystack, string $message = ''): void {
        $actualCount = count($haystack);
        if ($expectedCount !== $actualCount) {
            throw new AssertionError($message !== '' ? $message : "Expected count {$expectedCount}, got {$actualCount}.");
        }
    }

    protected function assertArrayHasKey(string|int $key, array $array, string $message = ''): void {
        if (!array_key_exists($key, $array)) {
            throw new AssertionError($message !== '' ? $message : "Failed asserting that array has key [{$key}].");
        }
    }

    protected function assertStringContains(string $needle, string $haystack, string $message = ''): void {
        if (!str_contains($haystack, $needle)) {
            throw new AssertionError($message !== '' ? $message : "Failed asserting that '{$haystack}' contains '{$needle}'.");
        }
    }

    protected function assertStringNotContains(string $needle, string $haystack, string $message = ''): void {
        if (str_contains($haystack, $needle)) {
            throw new AssertionError($message !== '' ? $message : "Failed asserting that string does not contain '{$needle}'.");
        }
    }

    protected function assertInstanceOf(string $expectedClass, mixed $actual, string $message = ''): void {
        if (!is_object($actual) || !($actual instanceof $expectedClass)) {
            $got = is_object($actual) ? get_class($actual) : gettype($actual);
            throw new AssertionError($message !== '' ? $message : "Failed asserting that {$got} is instance of {$expectedClass}.");
        }
    }

    protected function assertThrows(string $expectedClass, callable $fn, ?string $expectedMessagePart = null): Throwable {
        try {
            $fn();
        } catch (Throwable $e) {
            if (!($e instanceof $expectedClass)) {
                throw new AssertionError("Expected exception {$expectedClass}, got " . get_class($e) . ": {$e->getMessage()}");
            }
            if ($expectedMessagePart !== null && !str_contains($e->getMessage(), $expectedMessagePart)) {
                throw new AssertionError("Exception message '{$e->getMessage()}' does not contain '{$expectedMessagePart}'.");
            }
            return $e;
        }
        throw new AssertionError("Expected exception {$expectedClass} was not thrown.");
    }

    private function formatDiff(mixed $expected, mixed $actual, string $message): string {
        $prefix = $message !== '' ? $message . ' ' : '';
        return $prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . '.';
    }
}
