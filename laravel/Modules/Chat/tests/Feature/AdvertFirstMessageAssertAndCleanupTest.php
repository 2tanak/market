<?php

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Modules\Chat\Model\Messages\Model as Message;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdvertFirstMessageAssertAndCleanupTest extends TestCase
{
    #[Test]
    public function verifies_advert_first_message_stage_and_restores_clean_database_state(): void
    {
        $snapshot = ChatTestSnapshot::loadFromRedis('advert_first_msg:db_snapshot');
        $rawMeta = Redis::get('advert_first_msg:meta');
        $meta = $rawMeta ? json_decode($rawMeta, true) : null;
        $msgId = isset($meta['msg_id']) ? (int) $meta['msg_id'] : null;

        try {
            $this->assertNotNull($meta, 'Метаданные advert_first_msg:meta должны быть записаны тестом в Redis');
            $this->assertNotNull($msgId, 'В метаданных должен присутствовать msg_id созданного сообщения');

            $msg = Message::find($msgId);
            $this->assertNotNull($msg, "Первое сообщение id={$msgId} должно существовать в таблице messages");

            // Проверяем, что для нового собеседника создалась запись комнаты в chats с нужным listing_id
            $this->assertDatabaseHas('chats', [
                'id' => (int) $msg->chat_id,
                'listing_id' => (int) $meta['listing_id'],
                'buyer_id' => (int) $meta['buyer_id'],
                'seller_id' => (int) $meta['seller_id'],
            ]);

            $this->assertSame((int) $meta['buyer_id'], (int) $msg->sender_id);
            $this->assertSame((string) $meta['text'], (string) $msg->text);

            $mode = $meta['mode'] ?? '';

            if ($mode === 'test1_saved') {
                // Тест 1: сообщение вставилось в БД со status = 1, когда второго юзера нет в сети
                $this->assertSame(1, (int) $msg->status);
            } elseif ($mode === 'test2_queue_started') {
                // Тест 2: запустилась оффлайн-очередь (msg_status:{id}=1 в Redis и задача CheckMessageDelivery в jobs)
                $this->assertSame(1, (int) $msg->status);
                $this->assertSame('1', (string) Redis::get("msg_status:{$msgId}"));

                $queuedJob = ChatTestSnapshot::findJobForMessage($msgId);
                $this->assertNotNull(
                    $queuedJob,
                    "В таблице jobs должна быть создана отложенная задача CheckMessageDelivery для message_id={$msgId}"
                );
            } elseif ($mode === 'test3_queue_liquidated') {
                // Тест 3: когда второй юзер вышел в сеть, сообщение доставлено (status=2), а очередь сама ликвидировалась
                $this->assertSame(
                    '1',
                    (string) Redis::get("test7:saw_job:{$msgId}"),
                    'Задача CheckMessageDelivery должна была реально существовать в таблице jobs до выхода юзера в сеть'
                );

                $waitStatusDeadline = microtime(true) + 1.5;
                while ((int) $msg->status !== 2 && microtime(true) < $waitStatusDeadline) {
                    usleep(50_000);
                    $msg->refresh();
                }
                $this->assertSame(2, (int) $msg->status);

                // Проверяем ДО очистки слепка: воркер сам удалил ключ из Redis и запись из таблицы jobs
                $this->assertNull(
                    Redis::get("msg_status:{$msgId}"),
                    'Ключ msg_status в Redis должен быть удалён самим воркером CheckMessageDelivery'
                );

                $remainingJob = null;
                $waitJobDeleteDeadline = microtime(true) + 1.0;
                do {
                    $remainingJob = ChatTestSnapshot::findJobForMessage($msgId);
                    if ($remainingJob === null) {
                        break;
                    }
                    usleep(50_000);
                } while (microtime(true) < $waitJobDeleteDeadline);

                $this->assertNull(
                    $remainingJob,
                    "Очередь CheckMessageDelivery в таблице jobs должна быть ликвидирована воркером для message_id={$msgId}"
                );
            } else {
                $this->fail("Неизвестный режим проверки mode={$mode}");
            }
        } finally {
            Redis::del('advert_first_msg:meta');
            Redis::del('advert_first_msg:context');
            ChatTestSnapshot::restore($snapshot, 'advert_first_msg:db_snapshot', 'test-advert-first-%');
        }

        // Контрольная проверка полного возврата БД (users, listings, chats, messages, jobs, tokens), сессий и Redis
        if ($msgId) {
            $this->assertNull(Redis::get("msg_status:{$msgId}"));
            $this->assertNull(ChatTestSnapshot::findJobForMessage($msgId));
            $this->assertNull(DB::table('messages')->where('id', $msgId)->first());
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
