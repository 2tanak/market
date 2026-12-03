<?php

require __DIR__ . '/../../../../vendor/autoload.php';

$app = require_once __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redis;
use Modules\Chat\Tests\Support\ChatTestSnapshot;

// 1. Сначала снимаем слепок чистой БД (до создания временных пользователей)
ChatTestSnapshot::saveToRedis('read_mark:db_snapshot');

// 2. Создаём двух временных фейковых пользователей, чтобы не задевать реальную сессию Юлии в браузере
$suffix = uniqid();
$now = now();
$passwordHash = Hash::make('12345678');

$senderEmail = "fake_sender_{$suffix}@mail.ru";
$uliaEmail = "fake_ulia_{$suffix}@mail.ru";

$senderId = DB::table('users')->insertGetId([
    'name' => 'FakeSender',
    'email' => $senderEmail,
    'password' => $passwordHash,
    'created_at' => $now,
    'updated_at' => $now,
]);

$uliaId = DB::table('users')->insertGetId([
    'name' => 'FakeUlia',
    'email' => $uliaEmail,
    'password' => $passwordHash,
    'created_at' => $now,
    'updated_at' => $now,
]);

$listingId = (int) (DB::table('listings')->value('id') ?: 1);

Redis::setex('read_mark:users', 180, json_encode([
    'sender' => [
        'id' => $senderId,
        'name' => 'FakeSender',
        'email' => $senderEmail,
    ],
    'ulia' => [
        'id' => $uliaId,
        'name' => 'FakeUlia',
        'email' => $uliaEmail,
    ],
    'listing_id' => $listingId,
]));
