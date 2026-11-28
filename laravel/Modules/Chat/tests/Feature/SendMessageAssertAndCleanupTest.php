<?php

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Modules\Chat\Model\Messages\Model as Message;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendMessageAssertAndCleanupTest extends TestCase
{
    #[Test]
    public function verifies_db_status_without_queue_and_restores_snapshot(): void
    {
        $snapshot = ChatTestSnapshot::loadFromRedis('send_msg:db_snapshot');
        $rawMeta = Redis::get('send_msg:meta');
        $meta = $rawMeta ? json_decode($rawMeta, true) : null;

        $msg = isset($meta['uuid'])
            ? Message::where('uuid', $meta['uuid'])->first()
            : Message::where('uuid', 'like', 'test-send-msg-%')->orderByDesc('id')->first();

        try {
            $this->assertNotNull($msg, 'Тестовое сообщение от Vitest-теста должно существовать в БД перед откатом');

            if (isset($meta['expected_db_status'])) {
                $expectedStatus = (int) $meta['expected_db_status'];
                $waitDeadline = microtime(true) + 1.0;
                while ((int) $msg->status !== $expectedStatus && microtime(true) < $waitDeadline) {
                    usleep(50_000);
                    $msg->refresh();
                }

                $this->assertSame($expectedStatus, (int) $msg->status);
            }

            $msgId = $msg->id;
            $queuedJob = DB::table('jobs')->get()->first(function ($job) use ($msgId) {
                return str_contains($job->payload, 'CheckMessageDelivery')
                    && str_contains($job->payload, 'i:' . $msgId . ';');
            });

            $this->assertNull(
                $queuedJob,
                "При успешном ack от доступного получателя задача CheckMessageDelivery НЕ должна создаваться (message_id={$msgId})"
            );
        } finally {
            Redis::del('send_msg:meta');
            ChatTestSnapshot::restore($snapshot, 'send_msg:db_snapshot', 'test-send-msg-%');
        }

        if ($msg) {
            $this->assertNull(Redis::get("msg_status:{$msg->id}"));
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
