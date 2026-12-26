<?php

namespace Modules\Chat\Http\Controllers\Api\Test;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use Modules\Chat\Events\Privates;
use Modules\Chat\Jobs\CheckMessageDelivery;
use Modules\Chat\Model\Chats\Model as Chat;
use Modules\Chat\Model\Messages\Model as Messages;
use Modules\Chat\Resources\MessageResource;
use Modules\Chat\Services\ChatTrace;

class MessageController extends Controller
{
    public function privatIndex(Request $request)
    {
        return view('chat::privat');
    }


    public function readStatus(Request $request)
    {
        // прочитано юзером после открытия чата

        $validator = Validator::make($request->all(), [
            'sender_id' => 'required|integer',
            'chat_id' => 'required|integer',
            'status' => 'required|integer|in:2,3',
            'message_ids' => 'required|array|min:1',
            'message_ids.*' => 'integer',
			'test_scenario' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'Invalid data'], 422);
        }
        $newStatus = (int) $request->status;
        $sender_id = $request->sender_id;
        $chat_id = $request->chat_id;
        $ids = $request->message_ids;
        $myId = auth()->id();
        $channels = 'test_action';
        $testScenario = $request->input('test_scenario', 'mark_as_read');
        dispatch(function () use ($newStatus, $sender_id, $myId, $ids, $channels, $chat_id, $testScenario) {
            Messages::whereIn('id', $ids)
                ->where('chat_id', $chat_id)
                ->where('sender_id', $sender_id)
                ->where('status', '<', $newStatus)
                ->update(['status' => $newStatus]);

            foreach ($ids as $msgId) {
                $redisKey = "msg_status:{$msgId}";
                if (Redis::exists($redisKey)) {
                    Redis::setex($redisKey, 86400, $newStatus);
                }
            }

            ChatTrace::step(
                'MYSQL',
                "readStatus(chat_id={$chat_id}): сообщения " . json_encode($ids) . " помечены статусом {$newStatus} (прочитано user_id={$myId})"
            );

            event(new Privates([
                'event_type' => 'messages_read',
                'message_ids' => $ids,
                'sender_id' => $sender_id,
                'seller_id' => $myId,
                'reader_id' => $myId,
                'status' => $newStatus,
                'channels' => $channels,
                'test_scenario' => $testScenario,
            ]));
        })->afterResponse();

        return response()->json(['status' => $newStatus, 'ids' => $ids]);
    }
	
	
	 public function message(Request $request)
    {
        $myId = auth()->id();

        ChatTrace::step(
            'HTTP',
            "1) Маршрут: {$request->method()} /{$request->path()} -> MessageController@message (отправитель user_id={$myId})"
        );

        ChatTrace::step(
            'HTTP',
            '2) Пришёл Request с данными: ' . ChatTrace::formatPairs($request->all()),
            $request->all()
        );

        // Валидация под новую структуру комнат
        $validator = Validator::make($request->all(), [
            'uuid' => 'required|string|max:191',
            'text' => 'required|string|max:5000',
            'chat_id' => 'nullable|integer|exists:chats,id',
            'listing_id' => 'required_without:chat_id|nullable|integer|exists:listings,id',
            'seller_id' => 'required_without:chat_id|nullable|integer|exists:users,id',
            'status' => 'nullable|integer|in:1,2,3',
            'test_scenario' => 'nullable|string|max:100',
        ]);
        if ($validator->fails()) {
            $reasons = [];
            foreach ($validator->errors()->toArray() as $field => $messages) {
                $reasons[] = $field . ': ' . implode(', ', $messages);
            }

            ChatTrace::step(
                'VALID_ERR',
                '3) Валидация НЕ ПРОЙДЕНА! Причина -> ' . implode(' | ', $reasons),
                $validator->errors()->toArray()
            );

            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        ChatTrace::step('VALID', '3) Валидация успешно ПРОЙДЕНА');

        $validatedData = $validator->validated();
        $chatId = $validatedData['chat_id'] ?? null;

        if (! $chatId) {
            if ((int) $myId === (int) $validatedData['seller_id']) {
                ChatTrace::step('VALID_ERR', 'Отказ: попытка отправить сообщение самому себе (user_id=' . $myId . ')');

                return response()->json(['status' => 'error', 'message' => 'Нельзя писать самому себе'], 400);
            }

            $chat = Chat::firstOrCreate([
                'listing_id' => $validatedData['listing_id'],
                'buyer_id' => $myId,
                'seller_id' => $validatedData['seller_id'],
            ]);
            $chatId = $chat->id;
        } else {
            // Если chat_id пришел — просто проверяем, что юзер состоит в этом чате
            $chat = Chat::where('id', $chatId)
                ->where(function ($query) use ($myId) {
                    $query->where('buyer_id', $myId)->orWhere('seller_id', $myId);
                })
                ->firstOrFail();
        }

        $messageData = [
            'uuid' => $validatedData['uuid'],
            'chat_id' => $chatId,
            'sender_id' => $myId,
            'text' => $validatedData['text'],
            'status' => 1, // Статус: отправлено на сервер
        ];

        try {
            $message = Messages::create($messageData)->load(['sender', 'chat.listing']);
        } catch (QueryException $e) {
            Log::channel('chat')->error('Ошибка в чате: '.$e->getMessage(), [
                'uuid' => $messageData['uuid'],
                'trace' => $e->getTraceAsString(),
            ]);
            if ($e->errorInfo[1] == 1062) {

                $messageData['uuid'] = $messageData['uuid'].'_dup_'.now()->format('H-i-s');

                $message = Messages::create($messageData)->load(['sender', 'chat.listing']);
            } else {
                throw $e;
            }
        }
        // 3. ОБЯЗАТЕЛЬНО: обновляем updated_at у чата, чтобы он поднялся в топ списков чатов
        $chat->touch();

        $receiverId = $validatedData['seller_id']
            ?? ((int) $chat->buyer_id === (int) $myId ? $chat->seller_id : $chat->buyer_id);

        ChatTrace::step(
            'MYSQL',
            "4) Сообщение сохранено в БД: id={$message->id}, uuid=\"{$message->uuid}\", chat_id={$chatId}, sender_id={$myId}, seller_id={$receiverId}, status={$message->status} -> отправка события Privates в Redis"
        );

        $resource = (new MessageResource($message))->additional(['seller_id' => $receiverId]);

        $payload = $resource->resolve();
        $payload['channels'] = 'test_action';
        $payload['test_scenario'] = $validatedData['test_scenario'] ?? 'no_ack';
        if (isset($validatedData['status'])) {
            $payload['status'] = (int) $validatedData['status'];
        }

        event(new Privates($payload));

        return response()->json([
            'status' => 'success',
            'message' => $resource,
        ]);

    }

    public function forceQueue(Request $request)
    {
        $msgId = $request->message_id;
        $redisKey = "msg_status:{$msgId}";

        $currentStatus = Redis::get($redisKey);
        if (is_null($currentStatus)) {
            Redis::setex($redisKey, 86400, 1);

            Log::channel('ping_socket')->info("Первый оффлайн! Создаем Job для ID: {$msgId}");

            CheckMessageDelivery::dispatch($msgId)->delay(now()->addSeconds(30));

            $msg = Messages::with('chat')->find($msgId);
            $receiverId = $msg?->chat
                ? ((int) $msg->chat->buyer_id === (int) $msg->sender_id ? $msg->chat->seller_id : $msg->chat->buyer_id)
                : null;
            $shortText = $msg
                ? (mb_strlen((string) $msg->text) > 40 ? mb_substr((string) $msg->text, 0, 40) . '…' : (string) $msg->text)
                : '';
            $startedAt = now()->format('Y-m-d H:i:s.v');

            ChatTrace::step(
                'QUEUE',
                "ОЧЕРЕДЬ ЗАПУЩЕНА [CheckMessageDelivery] | время запуска={$startedAt}, message_id={$msgId}"
                . ($msg ? ", uuid=\"{$msg->uuid}\", chat_id={$msg->chat_id}, sender_id={$msg->sender_id}, receiver_id={$receiverId}, text=\"{$shortText}\"" : '')
                . ", ключ={$redisKey}=1"
            );

            return response()->json(['status' => 'job_started']);
        }

        Log::channel('ping_socket')->info("Дублирующий запрос для ID: {$msgId}, статус уже: {$currentStatus}");

        return response()->json(['status' => 'already_processed']);
    }

    public function updateStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'message_id' => 'required|integer',
            'status' => 'required|integer|in:2,3',
        ]);

        if ($validator->fails()) {
            ChatTrace::step(
                'VALID_ERR',
                'Маршрут POST /api/test/ping_success -> updateStatus: ошибка валидации -> ' . ChatTrace::formatPairs($request->all())
            );

            return response()->json(['error' => 'Invalid data'], 422);
        }

        $msgId = $request->message_id;
        $newStatus = (int) $request->status;
        $redisKey = "msg_status:{$msgId}";

        dispatch(function () use ($msgId, $redisKey, $newStatus) {
            $currentStatus = (int) Redis::get($redisKey);

            if ($newStatus > $currentStatus) {
                Redis::setex($redisKey, 86400, $newStatus);

                Messages::where('id', $msgId)
                    ->where('status', '<', $newStatus)
                    ->update(['status' => $newStatus]);

                Log::channel('ping_socket')->info("Статус сообщения {$msgId} изменен на {$newStatus}");

                ChatTrace::step(
                    'MYSQL',
                    "Маршрут POST /api/test/ping_success -> updateStatus(msg_id={$msgId}): обновлён ключ Redis {$redisKey}={$newStatus} и MySQL messages.status={$newStatus}"
                );
            } else {
                ChatTrace::step(
                    'MYSQL',
                    "Маршрут POST /api/test/ping_success -> updateStatus(msg_id={$msgId}): статус в Redis уже {$currentStatus} >= {$newStatus}, обновление пропущено"
                );
            }
        })->afterResponse();

        return response()->json(['status' => $newStatus]);
    }

    public function verifyToken(Request $request)
    {
        $user = $request->user();

        ChatTrace::step(
            'HTTP',
            "POST /api/test/verify-token -> user_id={$user->id} ({$user->email})"
        );

        return response()->json([
            'success' => true,
            'user_id' => $user->id,
            'email' => $user->email,
        ]);
    }
}
