---
name: chat-architecture
description: >-
  Полная карта файлов, маршрутов, сокет-событий, статусов сообщений (1/2/3),
  онлайн-статусов, очередей Redis и тестов модулей Chat и Auth проекта market.
  Используй при любых задачах, вопросах, доработках и тестировании чата,
  SocketManager.vue, server.js, очередей доставки и онлайн-статусов.
---

# Карта модуля `Chat` и сокет-слоя (`market`)

## 1. Ключевые файлы

### Backend (`laravel/`)
- `Modules/Auth/app/Services/TokenService.php` — `verify_token($user, 'web-access')`: выдаёт/проверяет токен Sanctum в `personal_access_tokens` (TTL 24ч) и кэширует plain-токен в Redis по ключу `user:{id}:token`.
- `Modules/Chat/routes/api.php` — API-маршруты под `auth:sanctum`:
  - `GET /api/users` → `UsersController@index` (список собеседников с `current_chat_id`, `listing_id`, `listing_title` из связи `listing` с поддержкой мультиязычного мутатора на API через `SetLocale`, `unread_count_custom` и последним сообщением через `UserResource`; поддерживает опциональный query-параметр `listing_id` для фильтрации `chats.listing_id`).
  - `GET /api/chat/{user_partner?}` → `Api\ChatController@chat` (возвращает JSON-объект `$user_partner` напрямую с `listing_id` и `listing_title`).
  - `GET /api/messages/{chat_id}/{created_at}/{newm}/{page?}` → `MessagesController@messages` (пагинация по `60` сообщений, сортировка `ORDER BY id DESC` в `Model/Messages/Filter.php`).
  - `POST /api/message` → `MessageController@message` (валидация, `Chat::firstOrCreate`, запись сообщения со `status = 1`, вызов `event(new Privates(...))`).
  - `POST /api/ping` → `MessageController@forceQueue` (старт оффлайн-очереди: `msg_status:{id} = 1` в Redis + `CheckMessageDelivery::dispatch($msgId)->delay(30s)`).
  - `POST /api/ping_success` → `MessageController@updateStatus` (`dispatch(...)->afterResponse()`: повышает статус до `2` или `3` в `msg_status:{id}` и `messages.status`).
  - `POST /api/mark-as-read` → `MessageController@readStatus` (обновляет `messages.status = 3` по массиву `message_ids`, при наличии `msg_status:{id}` в Redis обновляет его на `3` для остановки очереди и публикует `Privates` с `event_type: 'messages_read'`).
  - `POST /api/verify-token` — проверка Bearer-токена для middleware `io.use(...)` в `server.js`.
  - `POST /api/test/message` → `Api\Test\MessageController@message` (тестовая отправка сообщения в изолированный Redis-канал `laravel_database_test_action` с параметром `test_scenario`, по умолчанию `'no_ack'`).
- `test_server/` (`test_server.js`, `helpers.js`, `scenarios/noAck.js`) — модульный тестовый Node-сервер, слушающий `laravel_database_test_action*` и запускающий нужный сценарий (например `no_ack` → имитация ветки `err` / таймаута ACK → `triggerLaravelJob` → `POST /api/ping`) без влияния на боевой `server.js`.
- `Modules/Chat/app/Jobs/CheckMessageDelivery.php` — воркер повторной доставки в контейнере `laravel-worker`:
  - читает `Redis::get("msg_status:{$messageId}")`;
  - если `2` или `3` — удаляет ключ из Redis и завершает задачу;
  - иначе проверяет/пересоздаёт `user:{senderId}:token` в Redis, повторно кидает `Privates` и делает `$this->release(now()->addSeconds(30))`.
- `Modules/Chat/app/Services/ChatTrace.php` и `scripts/trace_chat.js` — сквозная трассировка шагов цепочки чата в терминал (`make trace_chat` через Redis-канал `laravel_database_chat_trace`) и `storage/logs/chat_trace.log` (без вывода в консоль браузера).

### Node.js сервер (`laravel/server.js`)
- Слушает порт `process.env.PORT` (`3000`).
- `io.use(...)` проверяет `socket.handshake.auth.token` через `POST http://nginx/api/verify-token` и записывает `socket.verifiedUserId`.
- `socket.on('join')` подключает сокет в комнату `user_room_${verifiedUserId}`.
- `socket.on('status', data)` и `socket.on('disconnect')` рассылают `socket.broadcast.emit('status_update', { userId, status, lastSeen })`.
- `subClient.psubscribe('laravel_database_action*')`:
  1. Если `parsed.data.message.event_type` задан (`'messages_read'`) — сразу шлёт `io.to('user_room_' + sender_id).emit(eventName, parsed.data)` и выходит (`return false`), без ожидания `ack` и без обращения к `/api/ping_success`.
  2. Иначе проверяет наличие сокетов в `user_room_${partner_id}`:
     - есть сокеты → `io.to(targetRoom).timeout(5000).emit(eventName, parsed.data, callback)`: при таймауте (`err`) вызывает `triggerLaravelJob` (`/api/ping`), при ответе клиента вызывает `triggerLaravelStatusUpdate` (`/api/ping_success`) и шлёт обновлённый статус отправителю в `user_room_${sender_id}`;
     - нет сокетов → сразу вызывает `triggerLaravelJob` (`/api/ping`).

### Frontend (`laravel/resources/js/socket/` и `Modules/Chat/resources/assets/js/`)
- `resources/js/socket/socketService.js` — синглтон `socketInstance`, функции `initSocket`, `getSocket`, `disconnectSocket`, `listenSoket`, `joinRoom` (адрес берётся из `import.meta.env.VITE_URL` / `VITE_PORT`, пробрасываемых из `URL` и `PORT` в `laravel/.env`).
- `resources/js/socket/SocketManager.vue` — единственный менеджер сокета на странице (`<socket :is-ready="true">` в `chat::layouts.master`):
  - слушает `status_update` → `userStore.updateUserOnlineStatus(data)`;
  - слушает `laravel_database_action:privat` → `handleIncomingMessage(data.message, ack)` (3 ветки: моё сообщение, сообщение от друга при открытом чате → `ack({ status: 3 })`, блок `else` при закрытом чате → `ack({ status: 2 })`).
- `components/Chats.vue` — левая колонка контактов (принимает `:user_partner`, читает `listing_id` из `window.location.search`, прокидывает его только в `userStore.setUser` для `Chat.vue`, а список контактов по умолчанию грузит через `userStore.fetchUsers(page)` без `listing_id`; переход по клику на `/chat/{id}`, `@scroll` вызывает `switchOnlineStatus` с throttle 2000 мс).
- `components/Chat.vue` — правая область диалога:
  - `@mousedown="activity"` и `@scroll="handleScroll"` вызывают `switchOnlineStatus(socket, isOnlineStore)` (throttle 2000 мс в `utils/chat.js`);
  - при смене `user_partner.chat_id` загружает 60 сообщений (`await fetchAndSyncMessages()`) и запускает `startReadTimer()` (600 мс → `POST /api/mark-as-read` → `userStore.resetUnread(partnerId)`).
- `stores/userStore.js`, `stores/MessagesStore.js`, `stores/onlineStore.js` — Pinia-сторы контактов, сообщений и таймера бездействия онлайна (`timeOnline = 20000` мс).

## 2. Тестовые наборы модуля `Chat`

Все интеграционные тесты обязаны сохранять слепок до старта и полностью восстанавливать БД, `personal_access_tokens`, `AUTO_INCREMENT`, сессии и Redis через `Modules/Chat/tests/Support/ChatTestSnapshot.php`:

- `make check_service` — `tests/Feature/ServiceHealthTest.php`
- `make test_chat` — Feature и Node интеграционные тесты (`MessageRouteTest`, `MessageValidationTest`, `MessageDatabaseSaveTest`, `MessageRedisWriteTest`, `ForceQueueNodeErr`, `PingSuccessNodeOk`, `QueueStopOnStatusTwo`)
- `make send_message` — Vitest тесты `SocketManager.vue` (`SocketMyMessage.spec.js`, `SocketFriendOpenChat.spec.js`, `SocketFriendElseClosed.spec.js` + `SendMessageAssertAndCleanupTest.php`)
- `make online_status` — Vitest тесты онлайн/офлайн статусов (`OnlineStatusUliaOnline.spec.js`, `OnlineStatusUliaOffline.spec.js` + `OnlineStatusCleanupTest.php`)
- `make read-mark` — Vitest тесты прочтения сообщений на изолированных фейковых пользователях (`ReadMarkOpenChat.spec.js`, `ReadMarkSenderNotification.spec.js`, `ReadMarkQueueDeactivated.spec.js` + `prepare_read_mark.php` и `ReadMarkAssertAndCleanupTest.php`)
- `make test_advert_chat` — Группа тестов перехода с объявления в чат: запускает `AdvertChatFlowTest.php` (валидация и выборка `/api/users?listing_id=1`, `GET /chat/{user_partner}?listing_id=1` → `chat::chat`, первое и повторное сообщение через `POST /api/message` с откатом БД) и затем `$(MAKE) advert_first_message`
- `make advert_first_message` — 3 сквозных интеграционных теста первого сообщения с публичной страницы `/advert/76` новому оффлайн-пользователю, которого нет в списке чатов (`prepare_advert_first_msg.php`, `AdvertFirstMessageOfflineSave.spec.js`, `AdvertFirstMessageQueueStarted.spec.js`, `AdvertFirstMessageQueueLiquidated.spec.js` + `AdvertFirstMessageAssertAndCleanupTest.php` с полным откатом `users`, `listings`, `chats`, `messages`, `jobs`, `personal_access_tokens` и Redis)

### Тестовый сервер сценариев (`laravel/test_server/`)
**Правило при написании новых тестов чата:** перед тем как писать тяжёлый тест с авторизацией второго пользователя и имитацией онлайна/оффлайна/таймаута ACK, **всегда проверяй `laravel/test_server/scenarios/`** — если там уже есть подходящий сценарий, используй его через `POST /api/test/message` (или добавь новый компактный файл-сценарий в `scenarios/` и зарегистрируй его в `test_server.js`), чтобы не раздувать тесты.

- **Запуск:** стартует автоматически в `make start` через `docker exec -d node npm run test_server` (проверяется в `make check_service`; Socket.IO на порту `3001` / `TEST_PORT`, проброшен `3001:3001` в `docker-compose.yml`)
- **Трассировка (`laravel/test_server/trace.js`):** полностью перенесена из боевого `server.js` и боевого `Api\MessageController` в `test_server` и `Api\Test\MessageController` (боевые файлы очищены от `trace()` и `ChatTrace`).
- **Тестовые маршруты (`POST /api/test/*` → `Api\Test\MessageController`):** `message`, `ping` (`forceQueue`), `ping_success` (`updateStatus`), `mark-as-read` (`readStatus`), `verify-token` (`verifyToken`). Все обратные запросы `test_server` и `helpers.js` ходят строго на `/api/test/*`.
- **Изоляция:** `Api\Test\MessageController` шлёт события в `test_action` (Redis-канал `laravel_database_test_action`), поэтому боевой `server.js` (`laravel_database_action*`) их не перехватывает; на клиент `test_server.js` эмитит привычное `laravel_database_action:privat`.
- **Выбор сценария:** поле `test_scenario` в теле запроса (или `process.env.TEST_SCENARIO`, по умолчанию `'no_ack'` для `message` и `'mark_as_read'` для `mark-as-read`).
- **Доступные сценарии (`laravel/test_server/scenarios/`):**
  - `no_ack` (`scenarios/noAck.js`) — без условий и ожидания ACK сразу вызывает `triggerLaravelJob` (`POST /api/test/ping`, запуск очереди) и эмитит `laravel_database_action:privat` (со статусом, пришедшим с клиента) отправителю в `user_room_${sender_id}`.
  - `friend_closed` (`scenarios/friendClosed.js`) — полная цепочка доставки получателю с ACK: шлёт `laravel_database_action:privat` в `user_room_${partner_id}` с `timeout(5000)`, получает `ack({ status })` (2 или 3), вызывает `triggerLaravelStatusUpdate` (`POST /api/test/ping_success`) и эмитит обновлённый статус отправителю в `user_room_${sender_id}`.
  - `mark_as_read` (`scenarios/markAsRead.js`) — ветка `messages_read` из боевого `server.js` для `POST /api/test/mark-as-read` (`Api\Test\MessageController@readStatus` шлёт в `test_action` с `test_scenario: 'mark_as_read'`): при наличии `event_type` сразу эмитит `laravel_database_action:privat` отправителю в `user_room_${sender_id}`.
- **Общие хелперы (`laravel/test_server/helpers.js`):** `createHelpers(trace)` → `triggerLaravelJob` (`/api/test/ping`), `triggerLaravelStatusUpdate` (`/api/test/ping_success`).


## 3. Сквозные цепочки (End-to-End Flows)

### Цепочка 1: Отправка сообщения
1. `Chat.vue` (`send()`) → оптимистично добавляет сообщение в `MessagesStore.setMessage(message)` и шлёт `POST /api/message` (`{ uuid, text, chat_id | listing_id, seller_id }`).
2. После ответа сервера → `MessagesStore.updateMessageStatus(savedMessage)` и `userStore.updateUserLastMessage(partnerId, savedMessage.last_message, savedMessage.chat_id)` (обновляет превью последнего сообщения и поднимает диалог в `Chats.vue`).
3. `Modules/Chat/routes/api.php` → `MessageController@message`.
4. `MessageController@message` → создаёт/находит чат (`Chat::firstOrCreate`), сохраняет запись в `messages` со `status = 1`, диспатчит `event(new Privates($message))`.
5. `server.js` (`subClient` ловит `laravel_database_action:privat`) → если получатель в `user_room_{partner_id}`, шлёт сокет-событие с `timeout(5000)` и ждёт `ack`; если оффлайн или таймаут — дёргает `POST /api/ping` → `CheckMessageDelivery::dispatch()->delay(30s)`.

### Цепочка 2: Прочтение сообщений (Read Mark)
1. `Chat.vue` (`watch` на `user_partner.chat_id`) → `fetchAndSyncMessages()` → запускает `startReadTimer()` (600 мс).
2. По таймеру → `POST /api/mark-as-read` с массивом `message_ids` → вызывает `userStore.resetUnread(partnerId)`.
3. `Modules/Chat/routes/api.php` → `MessageController@readStatus`.
4. `MessageController@readStatus` → обновляет `messages.status = 3` по `message_ids`, кидает `event(new Privates(..., event_type: 'messages_read'))`.
5. `server.js` → видит `event_type === 'messages_read'`, сразу шлёт событие в `user_room_{sender_id}` без ожидания `ack`, на фронте у отправителя галочки меняются на статус `3`.

### Цепочка 3: Индикатор набора текста (`typing`)
- `Шаблон (Chat.vue):` `@input="handleTyping"` на `<textarea>` (и автосброс `stopTyping()` при `send()`, смене `user_partner.chat_id`, `onUnmounted`).
- `Frontend (Socket):` `socket.emit('typing', { userId, partnerId, status: true })`, через 2000 мс бездействия — `stopTyping(partnerId)` шлёт `status: false`.
- `Node.js (server.js):` `socket.on('typing', data)` → берёт `socket.verifiedUserId`, проверяет `data?.partnerId`, шлёт `socket.to('user_room_' + partnerId).emit('status_typing', { userId, status })`.
- `Отклик / UI:` `SocketManager.vue` (`s.on('status_typing')`) → `userStore.updateUserTypingStatus(data)` обновляет `typing` в `users` и `user_partner` (также сбрасывается в `false` при приходе нового сообщения от собеседника и при `status === 'offline'` в `updateUserOnlineStatus`); отображается в списке `Chats.vue` (`contact.typing`), в шапке `Chat.vue` и внизу окна переписки в виде анимированного WhatsApp-облачка с тремя прыгающими точками (`.typing-row > .typing-bubble` в `user.scss`).