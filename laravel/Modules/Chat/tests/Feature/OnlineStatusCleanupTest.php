<?php

namespace Modules\Chat\Tests\Feature;

use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OnlineStatusCleanupTest extends TestCase
{
    #[Test]
    public function restores_tokens_sessions_and_redis_after_online_status_test(): void
    {
        $snapshot = ChatTestSnapshot::loadFromRedis('online_test:db_snapshot');

        try {
            $this->assertNotNull($snapshot, 'Слепок состояния перед тестом онлайн-статуса должен существовать');
        } finally {
            ChatTestSnapshot::restore($snapshot, 'online_test:db_snapshot', 'test-online-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
