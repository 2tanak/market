<?php

require __DIR__ . '/../../../../vendor/autoload.php';

$app = require_once __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redis;
use Modules\Chat\Tests\Support\ChatTestSnapshot;

// 1. Сохраняем полный слепок чистой БД до создания тестовых пользователей и привязки объявления
ChatTestSnapshot::saveToRedis('advert_first_msg:db_snapshot');

// 2. Создаём покупателя и второго нового пользователя-продавца (которого гарантированно нет в списке чатов и в сети)
$suffix = uniqid();
$now = now();
$passwordHash = Hash::make('12345678');

$buyerEmail = "test_buyer_{$suffix}@mail.ru";
$sellerEmail = "test_new_seller_{$suffix}@mail.ru";

$buyerId = DB::table('users')->insertGetId([
    'name' => 'TestBuyer',
    'email' => $buyerEmail,
    'password' => $passwordHash,
    'created_at' => $now,
    'updated_at' => $now,
]);

$sellerId = DB::table('users')->insertGetId([
    'name' => 'TestNewSeller',
    'email' => $sellerEmail,
    'password' => $passwordHash,
    'created_at' => $now,
    'updated_at' => $now,
]);

// 3. Берём публичное объявление id=76 (либо первое родительское, если 76 отсутствует) и временно назначаем его второму юзеру
$listing = DB::table('listings')->where('id', 76)->first()
    ?? DB::table('listings')->whereNull('parent_id')->orderBy('id')->first();

if (! $listing) {
    throw new RuntimeException('В таблице listings не найдено ни одного объявления для теста');
}

$listingId = (int) $listing->id;
DB::table('listings')->where('id', $listingId)->update(['user_id' => $sellerId]);

Redis::setex('advert_first_msg:context', 180, json_encode([
    'buyer' => [
        'id' => $buyerId,
        'name' => 'TestBuyer',
        'email' => $buyerEmail,
    ],
    'seller' => [
        'id' => $sellerId,
        'name' => 'TestNewSeller',
        'email' => $sellerEmail,
    ],
    'listing_id' => $listingId,
]));
