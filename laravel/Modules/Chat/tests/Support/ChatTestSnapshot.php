<?php

namespace Modules\Chat\Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ChatTestSnapshot
{
    /**
     * Снимает полный слепок состояния БД, Redis и файловых сессий перед интеграционным тестом.
     */
    public static function capture(): array
    {
        return [
            'messages_count' => DB::table('messages')->count(),
            'max_message_id' => (int) DB::table('messages')->max('id'),
            'messages_statuses' => DB::table('messages')->orderBy('id')->pluck('status', 'id')->all(),
            'chats_count' => DB::table('chats')->count(),
            'max_chat_id' => (int) DB::table('chats')->max('id'),
            'chats_updated_at' => DB::table('chats')->orderBy('id')->pluck('updated_at', 'id')->all(),
            'max_listing_id' => (int) DB::table('listings')->max('id'),
            'listings_owners' => self::getListingsOwners(),
            'max_user_id' => (int) DB::table('users')->max('id'),
            'jobs_count' => DB::table('jobs')->count(),
            'max_job_id' => (int) DB::table('jobs')->max('id'),
            'jobs_rows' => self::getJobsRows(),
            'failed_jobs_count' => DB::table('failed_jobs')->count(),
            'max_failed_job_id' => (int) DB::table('failed_jobs')->max('id'),
            'max_token_id' => (int) DB::table('personal_access_tokens')->max('id'),
            'tokens_rows' => self::getPersonalAccessTokensRows(),
            'session_db_ids' => DB::table('sessions')->orderBy('id')->pluck('id')->all(),
            'session_files' => self::getSessionFileNames(),
            'cache_rows' => self::getCacheRows(),
            'cache_lock_keys' => DB::table('cache_locks')->orderBy('key')->pluck('key')->all(),
            'all_table_counts' => self::getAllTableCounts(),
            'redis_keys' => self::getRedisKeysSnapshot('default'),
            'redis_cache_keys' => self::getRedisKeysSnapshot('cache'),
        ];
    }

    /**
     * Сохраняет слепок в Redis под указанным временным ключом.
     */
    public static function saveToRedis(string $snapshotKey): void
    {
        $snapshot = self::capture();
        Redis::setex($snapshotKey, 180, json_encode($snapshot));
    }

    /**
     * Читает слепок из Redis.
     */
    public static function loadFromRedis(string $snapshotKey): ?array
    {
        $raw = Redis::get($snapshotKey);

        return $raw ? json_decode($raw, true) : null;
    }

    /**
     * Полностью возвращает БД, AUTO_INCREMENT, токены, сессии, кэш и Redis к состоянию из слепка.
     */
    public static function restore(?array $snapshot, string $snapshotKey, string $testUuidLike): void
    {
        // 1. Гарантированно останавливаем и вычищаем задачи очереди для тестовых сообщений
        $testMessageIds = DB::table('messages')
            ->where('uuid', 'like', $testUuidLike)
            ->pluck('id')
            ->all();

        if (is_array($snapshot) && isset($snapshot['max_message_id'])) {
            $extraIds = DB::table('messages')
                ->where('id', '>', (int) $snapshot['max_message_id'])
                ->pluck('id')
                ->all();
            $testMessageIds = array_values(array_unique(array_merge($testMessageIds, $extraIds)));
        }

        foreach ($testMessageIds as $id) {
            Redis::setex("msg_status:{$id}", 5, 3);
            self::deleteJobsForMessage((int) $id);

            Redis::del("msg_status:{$id}");
            Redis::del("test7:saw_job:{$id}");
        }

        // Удаляем тестовые сообщения
        DB::table('messages')->where('uuid', 'like', $testUuidLike)->delete();

        if (is_array($snapshot)) {
            // 2. Таблица messages (удаляем новые и возвращаем статусы существовавших сообщений)
            DB::table('messages')->where('id', '>', (int) $snapshot['max_message_id'])->delete();
            if (! empty($snapshot['messages_statuses']) && is_array($snapshot['messages_statuses'])) {
                foreach ($snapshot['messages_statuses'] as $msgId => $msgStatus) {
                    DB::table('messages')->where('id', (int) $msgId)->update(['status' => (int) $msgStatus]);
                }
            }

            // 3. Таблица chats (новые комнаты и updated_at существующих)
            DB::table('chats')->where('id', '>', (int) $snapshot['max_chat_id'])->delete();
            if (! empty($snapshot['chats_updated_at']) && is_array($snapshot['chats_updated_at'])) {
                foreach ($snapshot['chats_updated_at'] as $chatId => $updatedAt) {
                    DB::table('chats')->where('id', (int) $chatId)->update(['updated_at' => $updatedAt]);
                }
            }

            // 3.1. Таблица listings (возвращаем user_id и updated_at ДО удаления временных users из-за ON DELETE CASCADE)
            if (isset($snapshot['max_listing_id'])) {
                DB::table('listings')->where('id', '>', (int) $snapshot['max_listing_id'])->delete();
            }
            if (! empty($snapshot['listings_owners']) && is_array($snapshot['listings_owners'])) {
                $currentOwners = self::getListingsOwners();
                foreach ($snapshot['listings_owners'] as $listingId => $origMeta) {
                    if (($currentOwners[$listingId] ?? null) !== $origMeta) {
                        DB::table('listings')->where('id', (int) $listingId)->update([
                            'user_id' => (int) $origMeta['user_id'],
                            'updated_at' => $origMeta['updated_at'],
                        ]);
                    }
                }
            }

            // 4. Таблица jobs и failed_jobs (сохраняем живые задачи, которые уже были до теста)
            $savedJobs = $snapshot['jobs_rows'] ?? [];
            foreach ($savedJobs as $savedJob) {
                $savedMsgId = self::extractMessageIdFromPayload($savedJob['payload'] ?? '');
                if ($savedMsgId !== null && self::findJobForMessage($savedMsgId) === null) {
                    $rowToInsert = $savedJob;
                    unset($rowToInsert['id']);
                    $rowToInsert['reserved_at'] = null;
                    $rowToInsert['available_at'] = time() + 30;
                    DB::table('jobs')->insert($rowToInsert);
                }
            }
            DB::table('failed_jobs')->where('id', '>', (int) $snapshot['max_failed_job_id'])->delete();

            // 5. Таблица personal_access_tokens (удаляем созданные тестом токены и возвращаем прежние один в один)
            $savedTokens = $snapshot['tokens_rows'] ?? [];
            $savedTokenIds = array_column($savedTokens, 'id');

            if (empty($savedTokenIds)) {
                DB::table('personal_access_tokens')->delete();
            } else {
                DB::table('personal_access_tokens')->whereNotIn('id', $savedTokenIds)->delete();
            }

            foreach ($savedTokens as $tokenRow) {
                $exists = DB::table('personal_access_tokens')->where('id', $tokenRow['id'])->exists();
                if ($exists) {
                    DB::table('personal_access_tokens')->where('id', $tokenRow['id'])->update($tokenRow);
                } else {
                    DB::table('personal_access_tokens')->insert($tokenRow);
                }
            }

            // 5.1. Таблица users (удаляем временных фейковых пользователей, созданных тестом)
            if (isset($snapshot['max_user_id'])) {
                DB::table('users')->where('id', '>', (int) $snapshot['max_user_id'])->delete();
            }

            // 6. Таблица sessions и файловые сессии (удаляем сессии, созданные вызовами /login и /api/login в тестах)
            $savedSessionIds = $snapshot['session_db_ids'] ?? [];
            if (empty($savedSessionIds)) {
                DB::table('sessions')->delete();
            } else {
                DB::table('sessions')->whereNotIn('id', $savedSessionIds)->delete();
            }

            $savedSessionFiles = array_flip($snapshot['session_files'] ?? []);
            $sessionDir = storage_path('framework/sessions');
            if (is_dir($sessionDir)) {
                foreach (scandir($sessionDir) ?: [] as $file) {
                    if ($file === '.' || $file === '..' || $file === '.gitignore') {
                        continue;
                    }
                    if (! isset($savedSessionFiles[$file])) {
                        @unlink($sessionDir . DIRECTORY_SEPARATOR . $file);
                    }
                }
            }

            // 7. Таблицы cache и cache_locks
            $savedCacheRows = $snapshot['cache_rows'] ?? [];
            $savedCacheKeys = array_column($savedCacheRows, 'key');
            if (empty($savedCacheKeys)) {
                DB::table('cache')->delete();
            } else {
                DB::table('cache')->whereNotIn('key', $savedCacheKeys)->delete();
            }
            foreach ($savedCacheRows as $cacheRow) {
                if (! DB::table('cache')->where('key', $cacheRow['key'])->exists()) {
                    DB::table('cache')->insert($cacheRow);
                }
            }

            $savedLockKeys = $snapshot['cache_lock_keys'] ?? [];
            if (empty($savedLockKeys)) {
                DB::table('cache_locks')->delete();
            } else {
                DB::table('cache_locks')->whereNotIn('key', $savedLockKeys)->delete();
            }

            // 8. Возвращаем счётчики AUTO_INCREMENT для всех затронутых таблиц
            $maxCurrentJobId = (int) DB::table('jobs')->max('id');
            DB::statement('ALTER TABLE messages AUTO_INCREMENT = ' . (((int) $snapshot['max_message_id']) + 1));
            DB::statement('ALTER TABLE chats AUTO_INCREMENT = ' . (((int) $snapshot['max_chat_id']) + 1));
            DB::statement('ALTER TABLE jobs AUTO_INCREMENT = ' . (max((int) $snapshot['max_job_id'], $maxCurrentJobId) + 1));
            DB::statement('ALTER TABLE failed_jobs AUTO_INCREMENT = ' . (((int) $snapshot['max_failed_job_id']) + 1));
            DB::statement('ALTER TABLE personal_access_tokens AUTO_INCREMENT = ' . (((int) $snapshot['max_token_id']) + 1));
            if (isset($snapshot['max_listing_id'])) {
                DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . (((int) $snapshot['max_listing_id']) + 1));
            }
            if (isset($snapshot['max_user_id'])) {
                DB::statement('ALTER TABLE users AUTO_INCREMENT = ' . (((int) $snapshot['max_user_id']) + 1));
            }

            // 9. Восстанавливаем ключи Redis (включая user:{id}:token, msg_status:* и кэш)
            self::restoreRedisKeys('default', $snapshot['redis_keys'] ?? []);
            self::restoreRedisKeys('cache', $snapshot['redis_cache_keys'] ?? []);
        }

        // Убираем служебные ключи тестов
        Redis::del('test7:done');
        Redis::del('test7:wakeup_job');
        Redis::del($snapshotKey);
    }

    /**
     * Проверяет, что после очистки абсолютно все таблицы БД, токены, сессии и ключи Redis совпадают со слепком.
     */
    public static function assertMatchesSnapshot(TestCase $test, ?array $snapshot): void
    {
        if (! is_array($snapshot)) {
            return;
        }

        $test->assertSame(
            $snapshot['all_table_counts'],
            self::getAllTableCounts(),
            'Количество записей во всех таблицах БД должно остаться один в один таким же, как до теста'
        );

        $test->assertSame(
            $snapshot['chats_updated_at'],
            DB::table('chats')->orderBy('id')->pluck('updated_at', 'id')->all(),
            'Временные метки updated_at в таблице chats должны вернуться в исходное состояние'
        );

        if (isset($snapshot['listings_owners'])) {
            $test->assertSame(
                $snapshot['listings_owners'],
                self::getListingsOwners(),
                'Владельцы (user_id) и updated_at в таблице listings должны вернуться в исходное состояние'
            );
        }

        $test->assertSame(
            $snapshot['tokens_rows'],
            self::getPersonalAccessTokensRows(),
            'Таблица personal_access_tokens (включая id и last_used_at) должна остаться один в один как до теста'
        );

        $test->assertSame(
            array_keys($snapshot['redis_keys']),
            array_keys(self::getRedisKeysSnapshot('default')),
            'Набор ключей в Redis (DB 0) должен остаться один в один таким же, как до теста'
        );

        $newSessionFiles = array_values(array_diff(self::getSessionFileNames(), $snapshot['session_files'] ?? []));
        $test->assertEmpty(
            $newSessionFiles,
            'После теста не должно оставаться новых файлов сессий в storage/framework/sessions'
        );
    }

    public static function getAllTableCounts(): array
    {
        $counts = [];
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = (string) array_values((array) $row)[0];
            $counts[$table] = DB::table($table)->count();
        }
        ksort($counts);

        return $counts;
    }

    public static function getPersonalAccessTokensRows(): array
    {
        return DB::table('personal_access_tokens')
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public static function getListingsOwners(): array
    {
        $owners = [];
        foreach (DB::table('listings')->orderBy('id')->get(['id', 'user_id', 'updated_at']) as $row) {
            $owners[(int) $row->id] = [
                'user_id' => (int) $row->user_id,
                'updated_at' => $row->updated_at,
            ];
        }

        return $owners;
    }

    public static function getJobsRows(): array
    {
        return DB::table('jobs')
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public static function jobMatchesMessageId(string $payload, int $msgId): bool
    {
        return str_contains($payload, 'CheckMessageDelivery')
            && str_contains($payload, 'messageId\";i:' . $msgId . ';');
    }

    public static function extractMessageIdFromPayload(string $payload): ?int
    {
        if (! str_contains($payload, 'CheckMessageDelivery')) {
            return null;
        }

        if (preg_match('/messageId\\\\";i:(\d+);/', $payload, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    public static function findJobForMessage(int $msgId): ?object
    {
        return DB::table('jobs')->get()->first(
            fn ($job) => self::jobMatchesMessageId((string) $job->payload, $msgId)
        );
    }

    public static function deleteJobsForMessage(int $msgId): void
    {
        $ids = DB::table('jobs')
            ->get()
            ->filter(fn ($job) => self::jobMatchesMessageId((string) $job->payload, $msgId))
            ->pluck('id')
            ->all();

        if (! empty($ids)) {
            DB::table('jobs')->whereIn('id', $ids)->delete();
        }
    }

    public static function getCacheRows(): array
    {
        return DB::table('cache')
            ->orderBy('key')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public static function getSessionFileNames(): array
    {
        $dir = storage_path('framework/sessions');
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach (scandir($dir) ?: [] as $file) {
            if ($file === '.' || $file === '..' || $file === '.gitignore') {
                continue;
            }
            $files[] = $file;
        }
        sort($files);

        return $files;
    }

    public static function getRedisKeysSnapshot(string $connection = 'default'): array
    {
        $conn = Redis::connection($connection);
        $prefix = (string) config('database.redis.options.prefix', '');
        $rawKeys = $conn->keys('*') ?: [];

        $items = [];
        foreach ($rawKeys as $rawKey) {
            $logicalKey = ($prefix !== '' && str_starts_with($rawKey, $prefix))
                ? substr($rawKey, strlen($prefix))
                : $rawKey;

            if (self::isTemporaryTestKey($logicalKey)) {
                continue;
            }

            $type = (string) $conn->type($logicalKey);
            $isString = ($type === 'string' || $type === '1');

            $items[$logicalKey] = [
                'type' => $isString ? 'string' : $type,
                'value' => $isString ? $conn->get($logicalKey) : null,
                'pttl' => (int) $conn->pttl($logicalKey),
            ];
        }

        ksort($items);

        return $items;
    }

    private static function restoreRedisKeys(string $connection, array $savedKeys): void
    {
        $conn = Redis::connection($connection);
        $prefix = (string) config('database.redis.options.prefix', '');
        $currentRawKeys = $conn->keys('*') ?: [];

        // Удаляем все ключи, которых не было до запуска теста
        foreach ($currentRawKeys as $rawKey) {
            $logicalKey = ($prefix !== '' && str_starts_with($rawKey, $prefix))
                ? substr($rawKey, strlen($prefix))
                : $rawKey;

            if (! array_key_exists($logicalKey, $savedKeys)) {
                $conn->del($logicalKey);
            }
        }

        // Восстанавливаем значения и TTL ключей, которые существовали до запуска теста
        foreach ($savedKeys as $logicalKey => $meta) {
            if (($meta['type'] ?? '') !== 'string') {
                continue;
            }

            $currentValue = $conn->get($logicalKey);
            if ($currentValue !== $meta['value']) {
                $pttl = (int) ($meta['pttl'] ?? -1);
                if ($pttl > 0) {
                    $conn->psetex($logicalKey, $pttl, $meta['value']);
                } else {
                    $conn->set($logicalKey, $meta['value']);
                }
            }
        }
    }

    private static function isTemporaryTestKey(string $logicalKey): bool
    {
        return str_starts_with($logicalKey, 'test5:')
            || str_starts_with($logicalKey, 'test6:')
            || str_starts_with($logicalKey, 'test7:')
            || str_starts_with($logicalKey, 'send_msg:')
            || str_starts_with($logicalKey, 'online_test:')
            || str_starts_with($logicalKey, 'read_mark:')
            || str_starts_with($logicalKey, 'advert_first_msg:')
            || str_starts_with($logicalKey, 'healthcheck:');
    }
}
