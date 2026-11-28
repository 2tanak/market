<?php

require __DIR__ . '/../../../../vendor/autoload.php';

$app = require_once __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Modules\Chat\Tests\Support\ChatTestSnapshot;

$snapshotKey = $argv[1] ?? 'test5:db_snapshot';
ChatTestSnapshot::saveToRedis($snapshotKey);
