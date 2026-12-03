<?php

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Modules\Chat\Model\Messages\Model as Message;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReadMarkAssertAndCleanupTest extends TestCase
{
    #[Test]
    public function verifies_read_status_in_db_and_restores_snapshot_without_traces(): void
    {
        $snapshot = ChatTestSnapshot::loadFromRedis('read_mark:db_snapshot');
        $rawMeta = Redis::get('read_mark:meta');
        $meta = $rawMeta ? json_decode($rawMeta, true) : null;
        $checkedMessageIds = [];

        try {
            $this->assertNotNull($meta, 'Метаданные read_mark:meta от Vitest-теста должны быть записаны в Redis');
            $this->assertNotEmpty($meta['message_ids'] ?? [], 'Список message_ids для проверки не должен быть пустым');

            $expectedStatus = (int) ($meta['expected_db_status'] ?? 3);

            foreach ($meta['message_ids'] as $msgId) {
                $msgId = (int) $msgId;
                $checkedMessageIds[] = $msgId;

                $msg = Message::find($msgId);
                $this->assertNotNull($msg, "Тестовое сообщение id={$msgId} должно существовать в БД до отката слепка");

                $waitDeadline = microtime(true) + 1.5;
                while ((int) $msg->status !== $expectedStatus && microtime(true) < $waitDeadline) {
                    usleep(50_000);
                    $msg->refresh();
                }

                $this->assertSame(
                    $expectedStatus,
                    (int) $msg->status,
                    "Сообщение id={$msgId} в MySQL должно получить status={$expectedStatus}"
                );

                $queuedJob = ChatTestSnapshot::findJobForMessage($msgId);
                $this->assertNull(
                    $queuedJob,
                    "Активная задача очереди CheckMessageDelivery для прочитанного сообщения id={$msgId} должна отсутствовать в jobs"
                );
            }
        } finally {
            Redis::del('read_mark:meta');
            Redis::del('read_mark:users');
            ChatTestSnapshot::restore($snapshot, 'read_mark:db_snapshot', 'test-read-mark-%');
        }

        foreach ($checkedMessageIds as $msgId) {
            $this->assertNull(Redis::get("msg_status:{$msgId}"));
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
