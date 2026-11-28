<?php

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Modules\Chat\Model\Messages\Model as Message;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class QueueStopAssertAndCleanupTest extends TestCase
{
    #[Test]
    public function verifies_worker_stopped_queue_and_wiped_jobs_and_redis_then_restores_db(): void
    {
        $snapshot = ChatTestSnapshot::loadFromRedis('test7:db_snapshot');

        $testMessages = Message::where('uuid', 'like', 'test-stop-queue-%')->get();
        $latestTestMessage = $testMessages->sortByDesc('id')->first();
        $msgId = $latestTestMessage?->id;

        try {
            $this->assertNotNull(
                $latestTestMessage,
                'Тестовое сообщение от QueueStopOnStatusTwo.test.js должно существовать для проверки'
            );

            // 1. Подтверждаем, что задача реально была в таблице jobs до остановки
            $this->assertSame(
                '1',
                (string) Redis::get("test7:saw_job:{$msgId}"),
                'Задача CheckMessageDelivery должна была реально существовать в таблице jobs'
            );

            // 2. Статус сообщения в БД обновлён на 2
            $this->assertSame(2, (int) $latestTestMessage->status);

            // 3. Проверяем ДО любой ручной очистки: сама джоба CheckMessageDelivery стёрла ключ msg_status в Redis
            $this->assertNull(
                Redis::get("msg_status:{$msgId}"),
                'Ключ msg_status в Redis должен быть уже удалён самой джобой CheckMessageDelivery'
            );

            // 4. Проверяем ДО любой ручной очистки: сама очередь остановилась и стёрла запись из таблицы jobs
            // (даём воркеру до 1 сек завершить DatabaseJob::delete() сразу после Redis::del внутри handle())
            $remainingJob = null;
            $waitJobDeleteDeadline = microtime(true) + 1.0;
            do {
                $remainingJob = DB::table('jobs')->get()->first(function ($job) use ($msgId) {
                    return str_contains($job->payload, 'CheckMessageDelivery')
                        && str_contains($job->payload, 'i:' . $msgId . ';');
                });
                if ($remainingJob === null) {
                    break;
                }
                usleep(50_000);
            } while (microtime(true) < $waitJobDeleteDeadline);

            $this->assertNull(
                $remainingJob,
                "Таблица jobs уже должна быть пуста от задачи message_id={$msgId} (воркер сам остановил очередь)"
            );
        } finally {
            ChatTestSnapshot::restore($snapshot, 'test7:db_snapshot', 'test-stop-queue-%');
        }

        // Контрольная проверка 100% возврата состояния БД, токенов, сессий и Redis
        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
