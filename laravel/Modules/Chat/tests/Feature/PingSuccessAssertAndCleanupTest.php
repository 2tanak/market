<?php

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Modules\Chat\Model\Messages\Model as Message;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PingSuccessAssertAndCleanupTest extends TestCase
{
    #[Test]
    public function verifies_ping_success_updated_status_to_two_without_queue_and_restores_db(): void
    {
        $snapshot = ChatTestSnapshot::loadFromRedis('test6:db_snapshot');

        $testMessages = Message::where('uuid', 'like', 'test-ok-ping-%')->get();
        $latestTestMessage = $testMessages->sortByDesc('id')->first();
        $msgId = $latestTestMessage?->id;

        try {
            $this->assertNotNull(
                $latestTestMessage,
                'Тестовое сообщение от PingSuccessNodeOk.test.js должно существовать перед проверкой БД'
            );

            // Дожидаемся завершения SQL-обновления после Redis::setex в dispatch(...)->afterResponse()
            $waitDeadline = microtime(true) + 1.0;
            while ((int) $latestTestMessage->status !== 2 && microtime(true) < $waitDeadline) {
                usleep(50_000);
                $latestTestMessage->refresh();
            }

            // 1. /api/ping_success (updateStatus) обновил статус сообщения в MySQL на 2
            $this->assertSame(2, (int) $latestTestMessage->status);

            // 2. В Redis статус также равен 2
            $this->assertSame('2', (string) Redis::get("msg_status:{$msgId}"));

            // 3. По варианту ok в Node очередь CheckMessageDelivery НЕ должна запускаться
            $queuedJob = DB::table('jobs')->get()->first(function ($job) use ($msgId) {
                return str_contains($job->payload, 'CheckMessageDelivery')
                    && str_contains($job->payload, 'i:' . $msgId . ';');
            });

            $this->assertNull(
                $queuedJob,
                "По ветке ok (/api/ping_success) задача CheckMessageDelivery НЕ должна создаваться для message_id={$msgId}"
            );
        } finally {
            ChatTestSnapshot::restore($snapshot, 'test6:db_snapshot', 'test-ok-ping-%');
        }

        // Контрольная проверка 100% возврата состояния БД, токенов, сессий и Redis
        if ($msgId) {
            $this->assertNull(Redis::get("msg_status:{$msgId}"));
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
