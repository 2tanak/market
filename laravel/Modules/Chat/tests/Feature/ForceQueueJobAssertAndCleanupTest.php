<?php

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Modules\Chat\Model\Messages\Model as Message;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ForceQueueJobAssertAndCleanupTest extends TestCase
{
    #[Test]
    public function verifies_force_queue_job_stops_queue_and_restores_database_state(): void
    {
        $snapshot = ChatTestSnapshot::loadFromRedis('test5:db_snapshot');

        $testMessages = Message::where('uuid', 'like', 'test-err-queue-%')->get();
        $latestTestMessage = $testMessages->sortByDesc('id')->first();
        $msgId = $latestTestMessage?->id;

        try {
            $this->assertNotNull(
                $latestTestMessage,
                'Тестовое сообщение от ForceQueueNodeErr.test.js должно существовать перед проверкой очереди'
            );

            // 1. Статус сообщения в БД специально 1
            $this->assertSame(1, (int) $latestTestMessage->status);

            // 2. forceQueue записал статус 1 в Redis
            $this->assertSame('1', (string) Redis::get("msg_status:{$msgId}"));

            // 3. В таблице jobs создана отложенная задача CheckMessageDelivery
            $matchedJob = DB::table('jobs')->get()->first(function ($job) use ($msgId) {
                return str_contains($job->payload, 'CheckMessageDelivery')
                    && str_contains($job->payload, 'i:' . $msgId . ';');
            });

            $this->assertNotNull(
                $matchedJob,
                "В таблице jobs должна находиться задача CheckMessageDelivery для message_id={$msgId}"
            );
        } finally {
            ChatTestSnapshot::restore($snapshot, 'test5:db_snapshot', 'test-err-queue-%');
        }

        // Контрольная проверка остановки очереди и 100% возврата состояния БД, токенов, сессий и Redis
        if ($msgId) {
            $remainingJob = DB::table('jobs')->get()->first(function ($job) use ($msgId) {
                return str_contains($job->payload, 'CheckMessageDelivery')
                    && str_contains($job->payload, 'i:' . $msgId . ';');
            });
            $this->assertNull($remainingJob, 'Очередь CheckMessageDelivery для тестового сообщения должна быть остановлена');
            $this->assertNull(Redis::get("msg_status:{$msgId}"), 'Ключ msg_status в Redis должен быть очищен');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
