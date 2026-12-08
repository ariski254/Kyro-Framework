#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$filter = $argv[1] ?? null;
exit(\Tests\TestRunner::run(__DIR__, $filter));
