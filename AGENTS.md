# Инструкции по проекту `market`

## Среда разработки (Docker) и адрес проекта

- Исходный код приложения находится в директории `laravel/` и монтируется в контейнеры по пути `/var/www/app`.
- **Единственный источник хоста/IP проекта — переменная `URL` в `laravel/.env`** (`APP_URL=http://${URL}`):
  - Скрипт `./start.sh` (вызывается в `make start`, `make restart`, `make sh`) автоматически синхронизирует `URL` из `laravel/.env` в корневой `.env` для `docker-compose.yml`.
  - В конфигах (`sanctum.php`, `vite.config.js`, `vitest.config.js`), клиентском коде (`socketService.js`) и тестах запрещено хардкодить статические адреса (`127.0.0.1`, `localhost` и др.) — везде использовать `URL` из `laravel/.env`.
- `node_modules` хранится в отдельном Docker volume (`node_modules:/var/www/app/node_modules`), поэтому **все команды `npm` и `npx` запускать только внутри контейнера `node`**:
  - Установка пакетов: `docker-compose exec node npm install <pkg> --no-audit --no-fund`
  - Сборка / скрипты / Vitest: `docker-compose exec node npm run <script>`
- **Все команды `php`, `artisan` и `composer` запускать внутри контейнера `php-fpm`**:
  - `docker-compose exec php-fpm php artisan ...`
  - `docker-compose exec php-fpm composer ...`
- При неинтерактивном запуске (из скриптов/агента) добавлять флаг `-T` к `docker-compose exec`.
- Контейнеры проекта: `nginx`, `php-fpm`, `queue-worker` (`laravel-worker`), `mysql`, `phpmyadmin`, `node`, `redis`.

## Стек и структура проекта

- **Backend:** PHP 8.3+, Laravel 13, Laravel Sanctum, `nwidart/laravel-modules`, Predis (Redis), MySQL 8.
- **Модули (`laravel/Modules/`):** `Admin`, `Auth`, `Entity`, `Blog`, `Chat`, `Adverts`.
- **Frontend и тесты:** Vue 3, Vue Router, Pinia, Vite 8, Tailwind CSS 4, Sass (`sass-embedded`), Axios, Socket.IO (`server.js` на порту `3000`), PHPUnit, `node:test`, Vitest (`happy-dom` + `@vue/test-utils` в `laravel/vitest.config.js`).
- **Vite-алиасы (`laravel/vite.config.js` и `laravel/vitest.config.js`):**
  - `@base_resources` → `laravel/resources/js`
  - `@socket` и `@base` → `laravel/resources/js/socket`
  - `@modules` → `laravel/Modules`
  - `@chat` → `laravel/Modules/Chat/resources/assets/js`

## Как устроена авторизация, сокеты и модуль `Chat`

Подробная пофайловая схема также лежит в навыке `.agents/skills/chat-architecture/SKILL.md`. Ключевые принципы, которые нужно помнить всегда:

1. **Авторизация и токены (`Modules/Auth`):**
   - При входе (`AuthController::check_login` и `Api\AuthController::login`) сервис `TokenService::verify_token($user, 'web-access')` не плодит дубли, а переиспользует актуальный токен (до 24ч) из `personal_access_tokens` и хранит plain-токен в Redis по ключу `user:{id}:token` (с префиксом `laravel_database_`), сохраняя `api_token` в сессию.
   - В `Modules/Admin/resources/views/__block/head.blade.php` в браузер передаются `window.apiToken` и `window.authUser`, а `resources/js/bootstrap.js` подставляет `Authorization: Bearer ...` в `axios`.
   - При подключении сокета `laravel/server.js` валидирует токен через `POST /api/verify-token`, сохраняет `socket.verifiedUserId`, а по `socket.emit('join')` вводит клиента в комнату `user_room_{userId}`.

2. **Единая точка управления сокетом на клиенте:**
   - Соединение открывает и слушает **только** renderless-компонент `<socket :is-ready="true">` (`laravel/resources/js/socket/SocketManager.vue` через синглтон `socketService.js`), подключённый в `Modules/Chat/resources/views/layouts/master.blade.php`.
   - Компоненты `Chat.vue` и `Chats.vue` сами соединение не создают и `disconnectSocket()` не вызывают; при необходимости берут текущий сокет через `getSocket()`.

3. **Цепочка сообщений и статусов (`1 → 2 → 3`):**
   - **Отправка (`status = 1`):** `Chat.vue::send()` оптимистично добавляет сообщение в `MessagesStore` и шлёт `POST /api/message` (`MessageController::message`) → запись в `messages` (`status = 1`) → broadcast события `Privates` в Redis (`laravel_database_action`, на сокете `laravel_database_action:privat`).
   - **Доставка онлайн и `ack` (`status = 2` / `3`):** если в `user_room_{partner_id}` есть сокеты, `server.js` шлёт событие с `timeout(5000)` и колбэком `ack`. В `SocketManager.vue` три чёткие ветки:
     1) **«Моё сообщение» (`sender_id == authUser.id`):** обновляет галочки в `MessagesStore` (`updateMessageStatus` для одиночного ответа или `updateMessagesStatus` при `event_type === 'messages_read'`).
     2) **«Сообщение от друга» при открытом чате (`messagesStore.isOpen == sender_id`):** отвечает `ack({ status: 3 })` и добавляет сообщение в `MessagesStore`.
     3) **Блок `else` при закрытом чате (`isOpen === null` или другой диалог):** отвечает `ack({ status: 2 })` и увеличивает счётчик непрочитанных в `userStore`.
     Получив `ack`, `server.js` вызывает `POST /api/ping_success` (`MessageController::updateStatus`), записывающий статус в Redis (`msg_status:{id}`) и MySQL (только на повышение), и отправляет обновлённый статус обратно в `user_room_{sender_id}`.
   - **Оффлайн-очередь (`CheckMessageDelivery`):** если получатель оффлайн или не прислал `ack` за 5 сек (ветка `err`), `server.js` вызывает `POST /api/ping` (`MessageController::forceQueue`) → ставится `msg_status:{id} = 1` в Redis и отложенная задача `CheckMessageDelivery` (интервал 30 сек в `laravel-worker`). Воркер останавливает очередь и сам чистит ключ `msg_status:{id}` и запись в `jobs`, как только видит в Redis статус `2` или `3`.
   - **Прочтение при открытии чата (`startReadTimer` → `POST /api/mark-as-read`):** при открытии чата загружается стартовая страница (по 60 сообщений в `MessagesController::messages`), после чего `startReadTimer` (600 мс) отправляет `server_id` непрочитанных сообщений собеседника на `POST /api/mark-as-read` (`MessageController::readStatus`). Контроллер обновляет MySQL на `status = 3` и кидает событие `Privates` с полем **`event_type: 'messages_read'`** — `server.js` перехватывает эту метку напрямую (без ожидания `ack` и без `msg_status`) и сразу шлёт уведомление отправителю в `user_room_{sender_id}`.

4. **Статусы «в сети» / «офлайн» (`online` / `offline`):**
   - Активность отслеживается через `handleActivity(socket, isOnlineStore)` (`utils/chat.js` + `stores/onlineStore.js`): отправляет `socket.emit('status', 'online')` и запускает 20-секундный таймер бездействия, по истечении которого шлёт `socket.emit('status', 'offline')`. При закрытии сокета `server.js` также рассылает `offline` в `disconnect`.
   - `server.js` шлёт `status_update` → `SocketManager.vue` вызывает `userStore.updateUserOnlineStatus`. В `userStore.fetchUsers()` объект `user_partner` привязан по ссылке к элементу `this.users`, поэтому смена `users[i].online` реактивно обновляет и список `Chats.vue`, и шапку `Chat.vue` (`'online'` → «в сети», `'offline'` → «был(а) недавно»).

## Тестирование и отладка (`Makefile`)

- Не выносить и не дробить рабочий код компонентов искусственно ради тестов (выносить код только ради архитектуры; `.vue`-компоненты тестировать напрямую через `Vitest`).
- Тесты **не должны оставлять никаких следов** в рабочей БД, `personal_access_tokens`, `AUTO_INCREMENT`, `storage/framework/sessions` и Redis — для интеграционных тестов всегда использовать слепок и откат `Modules/Chat/tests/Support/ChatTestSnapshot.php`.
- Цели в `Makefile`:
  - `make check_service` — проверка работоспособности `laravel-worker`, `server.js` и `vite`.
  - `make test_chat` — бэкенд и серверная цепочка доставки/очередей модуля `Chat`.
  - `make send_message` — 3 клиентских Vitest-теста веток `SocketManager.vue` («Моё сообщение», открытый чат, блок `else`).
  - `make online_status` — 2 клиентских Vitest-теста статусов `online` и `offline`.
  - `make trace_chat` / `make clear_trace` — живая трассировка шагов чата в консоли и очистка `storage/logs/chat_trace.log`.

## Правила работы и стиль

- Общаться с пользователем на русском языке.
- Не изменять файлы и код без явной просьбы пользователя выполнить задачу: если пользователь просто задаёт вопрос (например, «почему сломалось», «почему не работает»), только объяснять причину и решение, не внося правки самостоятельно.
- При просьбе пользователя найти поломку / причину проблемы сначала проверить `Makefile` (там собрана структура тестовых целей: `check_service`, `test_chat`, `send_message`, `online_status` и др.) и определить, какие существующие тесты помогут быстро локализовать проблему.
- Писать сообщения коммитов на русском языке — кратко и по сути изменений.
- Когда пользователь просит сделать коммит («сделай коммит» и т.п.):
  - Проанализировать `git status` и `git diff` всех изменённых файлов и автоматически придумать максимально релевантное и точное название коммита.
  - Обязательно конкретизировать область изменений: указывать модуль, слой/компонент и суть правок (например: `изменения в модуле Chat: контроллер UsersController — ...`, `модуль Chat: обновление компонента Chats.vue и шаблона sidebar.blade.php` и т.д.), а не общие формулировки.
- Перед переключением ветки (`git checkout` / `git switch`) всегда сначала коммитить текущие изменения (если они есть), чтобы рабочее дерево было чистым и ничего не мешало и не портилось в ветке.
- При разрешении merge-конфликтов в `Makefile` всегда сохранять существующие цели без дублей и добавлять новые изменения/цели, которых раньше не было.
- Когда пользователь просит «навести порядок» (в файле, папке или модуле) — выполнить аккуратное форматирование кода (ровные отступы, единый стиль, PSR-12 для PHP, Prettier для Vue) и удалить неиспользуемые импорты (`use` / `import`).
- При передаче пропсов в Vue-компоненты из Blade использовать корректное экранирование (`json_encode(...)` для объектов, массивов и динамических строк в директивах `:prop="..."`).
- Не записывать в этот файл пароли, токены, ключи API и другие секреты.
- По просьбе пользователя пополнять и актуализировать этот файл новыми правилами и договоренностями по проекту, и **сразу автоматически делать коммит `AGENTS.md`** после каждого его изменения.
- Отправлять коммиты на удалённую ветку (`git push`) только по явной просьбе пользователя.
