<?php

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Events\Privates;
use Modules\Chat\Model\Chats\Model as Chat;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('test_advert_chat')]
class AdvertChatFlowTest extends TestCase
{
    private function withSnapshotRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();

        try {
            $callback();
        } finally {
            ChatTestSnapshot::restore($snapshot, 'advert_chat_test:snapshot', 'test-advert-chat-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function test_1_users_api_validates_params_and_returns_julia_chat_for_listing_one(): void
    {
        $this->withSnapshotRollback(function (): void {
            $admin = User::findOrFail(1);
            $julia = User::findOrFail(2);
            $listing = Listing::findOrFail(1);

            $chat = Chat::firstOrCreate([
                'listing_id' => $listing->id,
                'buyer_id' => $admin->id,
                'seller_id' => $julia->id,
            ]);

            Sanctum::actingAs($admin);

            $usersUrl = route('api.users', [], false);
            $this->assertSame('/api/users', $usersUrl);

            // Проверка валидации невалидных параметров
            $this->getJson($usersUrl . '?page=0')
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['page']);

            $this->getJson($usersUrl . '?page=abc')
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['page']);

            $this->getJson($usersUrl . '?listing_id=abc')
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['listing_id']);

            $this->getJson($usersUrl . '?listing_id=999999')
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['listing_id']);

            // Валидный запрос: выборка списка чатов админа по продукту listing_id=1 (продавец Юлия, seller_id=2)
            $response = $this->getJson($usersUrl . '?listing_id=' . $listing->id . '&page=1');

            $response->assertOk()
                ->assertJsonStructure([
                    'data' => [
                        '*' => ['id', 'name', 'email', 'chat_id', 'listing_id', 'unread_count'],
                    ],
                    'pagination' => ['current_page', 'has_more', 'page'],
                ]);

            $users = $response->json('data');
            $this->assertIsArray($users);
            $this->assertNotEmpty($users, 'Массив users должен быть непустым для listing_id=1');

            $juliaItem = collect($users)->firstWhere('id', $julia->id);
            $this->assertNotNull($juliaItem, 'В списке чатов админа должна присутствовать Юлия (id=2)');
            $this->assertSame($chat->id, (int) $juliaItem['chat_id']);
            $this->assertSame($listing->id, (int) $juliaItem['listing_id']);
        });
    }

    #[Test]
    public function test_2_web_chat_route_with_user_partner_and_listing_id_returns_chat_view(): void
    {
        $this->withSnapshotRollback(function (): void {
            $admin = User::findOrFail(1);
            $julia = User::findOrFail(2);
            $listing = Listing::findOrFail(1);

            $chatUrl = route('chat', [
                'user_partner' => $julia->id,
                'listing_id' => $listing->id,
            ], false);

            $this->assertSame("/chat/{$julia->id}?listing_id={$listing->id}", $chatUrl);

            // Имитируем клик админа по кнопке «Сообщение» со страницы объявления listing_id=1
            $response = $this->actingAs($admin)->get($chatUrl);

            $response->assertOk()
                ->assertViewIs('chat::chat')
                ->assertViewHas('user_partner', function ($partner) use ($julia) {
                    return $partner instanceof User && (int) $partner->id === (int) $julia->id;
                })
                ->assertSee('<chats', false)
                ->assertSee('<chat></chat>', false);
        });
    }

    #[Test]
    public function test_3_admin_sends_first_message_when_chat_does_not_exist_yet(): void
    {
        $this->withSnapshotRollback(function (): void {
            Event::fake([Privates::class]);

            $admin = User::findOrFail(1);
            $julia = User::findOrFail(2);

            // Подбираем объявление Юлии (или любое другое), по которому у админа с Юлией ещё нет чата
            $listingWithoutChat = Listing::whereNotIn('id', function ($query) use ($admin, $julia) {
                $query->select('listing_id')
                    ->from('chats')
                    ->where('buyer_id', $admin->id)
                    ->where('seller_id', $julia->id);
            })->firstOrFail();

            Sanctum::actingAs($admin);

            $messageUrl = route('api.message', [], false);
            $this->assertSame('/api/message', $messageUrl);

            // Проверка валидации: без chat_id обязательны listing_id и seller_id
            $this->postJson($messageUrl, [
                'uuid' => 'test-advert-chat-invalid-' . uniqid(),
                'text' => 'Сообщение без chat_id и без listing_id',
            ])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['listing_id', 'seller_id']);

            $chatsCountBefore = DB::table('chats')->count();
            $messagesCountBefore = DB::table('messages')->count();

            $uuid = 'test-advert-chat-first-' . uniqid();
            $text = 'Первое сообщение админа Юлии по новому объявлению';

            $response = $this->postJson($messageUrl, [
                'uuid' => $uuid,
                'text' => $text,
                'listing_id' => $listingWithoutChat->id,
                'seller_id' => $julia->id,
            ]);

            $response->assertOk()
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('message.uuid', $uuid)
                ->assertJsonPath('message.text', $text)
                ->assertJsonPath('message.sender_id', $admin->id)
                ->assertJsonPath('message.status', 1);

            $createdChatId = (int) $response->json('message.chat_id');
            $this->assertGreaterThan(0, $createdChatId);

            // Проверяем, что создалась новая запись в chats и сообщение реально вставилось в messages
            $this->assertSame($chatsCountBefore + 1, DB::table('chats')->count());
            $this->assertDatabaseHas('chats', [
                'id' => $createdChatId,
                'listing_id' => $listingWithoutChat->id,
                'buyer_id' => $admin->id,
                'seller_id' => $julia->id,
            ]);

            $this->assertSame($messagesCountBefore + 1, DB::table('messages')->count());
            $this->assertDatabaseHas('messages', [
                'uuid' => $uuid,
                'chat_id' => $createdChatId,
                'sender_id' => $admin->id,
                'text' => $text,
                'status' => 1,
            ]);

            // Проверяем, что событие отправки в сокет было диспатчнуто
            Event::assertDispatched(Privates::class, function (Privates $event) use ($uuid, $createdChatId) {
                return ($event->message['uuid'] ?? null) === $uuid
                    && (int) ($event->message['chat_id'] ?? 0) === $createdChatId;
            });
        });
    }

    #[Test]
    public function test_4_admin_sends_message_to_julia_in_existing_chat(): void
    {
        $this->withSnapshotRollback(function (): void {
            Event::fake([Privates::class]);

            $admin = User::findOrFail(1);
            $julia = User::findOrFail(2);
            $listing = Listing::findOrFail(1);

            $existingChat = Chat::firstOrCreate([
                'listing_id' => $listing->id,
                'buyer_id' => $admin->id,
                'seller_id' => $julia->id,
            ]);

            Sanctum::actingAs($admin);

            $messageUrl = route('api.message', [], false);

            // Проверка валидации: пустой текст не проходит
            $this->postJson($messageUrl, [
                'uuid' => 'test-advert-chat-empty-' . uniqid(),
                'text' => '',
                'chat_id' => $existingChat->id,
                'seller_id' => $julia->id,
            ])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonValidationErrors(['text']);

            $chatsCountBefore = DB::table('chats')->count();
            $messagesCountBefore = DB::table('messages')->count();

            $uuid = 'test-advert-chat-existing-' . uniqid();
            $text = 'Повторное сообщение админа Юлии в существующей переписке';

            $response = $this->postJson($messageUrl, [
                'uuid' => $uuid,
                'text' => $text,
                'chat_id' => $existingChat->id,
                'seller_id' => $julia->id,
            ]);

            $response->assertOk()
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('message.uuid', $uuid)
                ->assertJsonPath('message.chat_id', $existingChat->id)
                ->assertJsonPath('message.text', $text)
                ->assertJsonPath('message.sender_id', $admin->id)
                ->assertJsonPath('message.status', 1);

            // Новый дубль чата не создаётся, сообщение добавлено в существующий chat_id
            $this->assertSame($chatsCountBefore, DB::table('chats')->count());
            $this->assertSame($messagesCountBefore + 1, DB::table('messages')->count());
            $this->assertDatabaseHas('messages', [
                'uuid' => $uuid,
                'chat_id' => $existingChat->id,
                'sender_id' => $admin->id,
                'text' => $text,
                'status' => 1,
            ]);

            // Проверяем отправку события в сокет
            Event::assertDispatched(Privates::class, function (Privates $event) use ($uuid, $existingChat) {
                return ($event->message['uuid'] ?? null) === $uuid
                    && (int) ($event->message['chat_id'] ?? 0) === (int) $existingChat->id;
            });
        });
    }

    #[Test]
    public function test_5_users_api_returns_empty_for_listing_76_when_chat_exists_only_for_another_listing(): void
    {
        $this->withSnapshotRollback(function (): void {
            $admin = User::findOrFail(1);
            $julia = User::findOrFail(2);
            $listingWithChat = Listing::findOrFail(1);
            $listingWithoutChat = Listing::findOrFail(76);

            // Убеждаемся, что переписка между админом и Юлией есть по другому продукту (listing_id=1),
            // но отсутствует по продукту listing_id=76
            Chat::firstOrCreate([
                'listing_id' => $listingWithChat->id,
                'buyer_id' => $admin->id,
                'seller_id' => $julia->id,
            ]);

            $this->assertDatabaseMissing('chats', [
                'listing_id' => $listingWithoutChat->id,
                'buyer_id' => $admin->id,
                'seller_id' => $julia->id,
            ]);

            Sanctum::actingAs($admin);

            $usersUrl = route('api.users', [], false);

            // 1. Запрос с listing_id=76: фильтр WHERE chats.listing_id = 76 отсекает чат по listing_id=1 -> data пустой
            $filteredResponse = $this->getJson($usersUrl . '?listing_id=' . $listingWithoutChat->id . '&page=1');
            $filteredResponse->assertOk()
                ->assertJsonCount(0, 'data');

            // 2. Запрос без listing_id: тот же чат с Юлией по listing_id=1 возвращается в списке
            $allResponse = $this->getJson($usersUrl . '?page=1');
            $allResponse->assertOk();

            $juliaInAll = collect($allResponse->json('data'))->firstWhere('id', $julia->id);
            $this->assertNotNull($juliaInAll, 'Без фильтра listing_id Юлия присутствует в списке (по listing_id=1)');
            $this->assertSame($listingWithChat->id, (int) $juliaInAll['listing_id']);
        });
    }
}
