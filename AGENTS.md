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
- Все API JSON-контроллеры в модулях создавать строго в подпапке `app/Http/Controllers/Api/` соответствующего модуля (`namespace Modules\<Модуль>\Http\Controllers\Api;`).
- Не записывать в этот файл пароли, токены, ключи API и другие секреты.
- По просьбе пользователя пополнять и актуализировать этот файл новыми правилами и договоренностями по проекту, и **сразу автоматически делать коммит `AGENTS.md`** после каждого его изменения.
- Отправлять коммиты на удалённую ветку (`git push`) только по явной просьбе пользователя.
- Когда пользователь просит выполнить миграции и передаёт команду («сделай миграции ...», «сделай php artisan migrate ...»):
  - Открыть корневой `Makefile` и в секцию `migrate:` добавить переданную команду по примеру остальных команд этой секции (`docker-compose exec php-fpm <команда>`), если такой команды там ещё нет (не дублировать).
  - Запустить переданную команду в контейнере `php-fpm` (`docker-compose exec -T php-fpm <команда>`) и отчитаться о результате.
- **Правила написания Vue 3 компонентов (без лишнего мусора):**
  - Использовать `<script setup>` и прямой `v-model` / `v-model.number` вместо ручных `:value` + `@input` и лишних обработчиков обновления полей.
  - Если данные приходят с бэкенда в готовом распарсенном виде (`:prop="{{ json_encode(...) }}"`), не писать функции-нормализаторы, избыточные защитные проверки (`Array.isArray`, `?.`, `??`) и перегоны пропсов через `JSON.parse(JSON.stringify(...))`.
  - Не добавлять «на будущее» `defineEmits(['update:modelValue'])`, `watch` и `sync()`, если у компонента нет Vue-родителя/дочек (он монтируется прямо в Blade-форму и шлёт поля через `name="..."`) — добавлять только когда реально понадобится.
  - Для копирования/дублирования объектов использовать spread (`{ ...item }`), а не `JSON.parse(JSON.stringify(...))`.
  - Стили компонентов выносить в модульные SCSS-файлы (`Modules/<Модуль>/resources/assets/sass/...`) и подключать через `@use`, не раздувая `.vue`-файл большими `<style>` блоками.
- **Правила написания PHP/Laravel методов и хелперов (коротко и без «простыней»):**
  - **Когда упрощать:** простые выборки, чтение связей и передача данных на форму (`->with('rooms')->get()->toArray()` без ручных `collect()->map()->values()->all()`, лишних обёрток и кэша).
  - **Когда нормализация и обработка оправданы:** запись/синхронизация в БД (`create` / `update` / `delete`, проставление `sort_order`), приведение типов под колонки БД и очистка пустых строк/лишних полей перед сохранением.
  - **Чёткий контракт данных на входе:** заранее определяться с форматом входных данных и не писать лишние проверки «на все случаи жизни» (если JSON / если строка / если массив и т.д.). Если из БД приходит строка, преобразовывать её в массив на уровне модели через мутаторы/аксессоры или `$casts`, а не размазывать проверки по коду.
  - Писать функции максимально коротко, прямо и читаемо — только та логика, которая реально нужна сейчас.


## Правила навигации и короткие алиасы файлов

Если пользователь упоминает короткое имя файла (без полного пути), **НЕ запускай глобальный поиск (`find` / `grep`) по проекту** — сразу открывай точный путь из таблицы ниже:

| Короткий алиас | Точный путь от корня проекта (`market/`) |
| :--- | :--- |
| `chat.vue` | `laravel/Modules/Chat/resources/assets/js/components/Chat.vue` |
| `chats.vue` | `laravel/Modules/Chat/resources/assets/js/components/Chats.vue` |
| `socketmanager` / `SocketManager.vue` | `laravel/resources/js/socket/SocketManager.vue` |
| `socketservice` / `socketService.js` | `laravel/resources/js/socket/socketService.js` |
| `server.js` | `laravel/server.js` |
| `MessageController` | `laravel/Modules/Chat/app/Http/Controllers/MessageController.php` |
| `MessagesController` | `laravel/Modules/Chat/app/Http/Controllers/MessagesController.php` |
| `UsersController` | `laravel/Modules/Chat/app/Http/Controllers/UsersController.php` |
| `TokenService` | `laravel/Modules/Auth/app/Services/TokenService.php` |
| `CheckMessageDelivery` | `laravel/Modules/Chat/app/Jobs/CheckMessageDelivery.php` |
| `chat api` / `routes` | `laravel/Modules/Chat/routes/api.php` |
| `userStore` | `laravel/Modules/Chat/resources/assets/js/stores/userStore.js` |
| `MessagesStore` | `laravel/Modules/Chat/resources/assets/js/stores/MessagesStore.js` |
| `onlineStore` | `laravel/Modules/Chat/resources/assets/js/stores/onlineStore.js` |
| `ChatTestSnapshot` | `laravel/Modules/Chat/tests/Support/ChatTestSnapshot.php` |
| `server.js` | `laravel/server.js` |
| `AdvertsController` | `laravel\Modules\Adverts\app\Http\Controllers\StartController.php` |
| `view adverts` | `laravel\Modules\Adverts\resources\views\admin\` |
| `routes adverts` | `laravel\Modules\Adverts\routes\` |
| `model adverts` | `laravel\Modules\Adverts\app\Model\` |
| `admin sidebar` | `laravel\Modules\Admin\resources\views\__block\sidebar.blade.php` |


## Правила сохранения архитектуры и сквозных цепочек (Flow)

1. **Сначала читай Skills:** Перед анализом любого модуля или фичи сначала проверь `.agents/skills/<имя-модуля>/SKILL.md`. Если цепочка вызовов там уже описана — опирайся на неё и открывай только те файлы и строки, которые нужно изменить. Не перечитывай всю цепочку с нуля.
2. **Фиксация новой цепочки за один проход:** Когда пользователь просит разобраться с новой фичей, починить сквозной баг или пишет «зафиксируй цепочку / обнови скилл», пройди путь один раз и запиши в `.agents/skills/<модуль>/SKILL.md` в формате сквозного потока:
   - **Триггер в шаблоне (`*.vue`):** событие (`@click`, `watch`, `onMounted`) и вызываемая функция.
   - **Фронтенд-слой (Store / Socket):** метод Pinia-стора, axios-запрос (метод + URL) или `socket.emit(...)`.
   - **Backend-маршрут (`routes/api.php`):** HTTP-метод, URI, middleware (`auth:sanctum`) и экшен контроллера.
   - **Контроллер и сервисы (`Controller@method`):** валидация (`FormRequest`), сервис/модель, изменение колонок в БД/Redis, события (`Event` / `Job`).
   - **Обратный отклик:** что возвращается в JSON или улетает в сокет-канал и как обновляется UI.
3. **Поддержка актуальности:** После любых правок в маршрутах, сигнатурах методов, статусах или событиях кратко обнови соответствующую цепочку в `SKILL.md`, чтобы карта не устаревала.



## Автоматическое ведение карты архитектуры и цепочек (Autonomous Skills Sync)

Ты обязан самостоятельно поддерживать актуальную карту всех сквозных цепочек проекта в `.agents/skills/` **без дополнительных напоминаний от пользователя**.

### Триггеры срабатывания (делай это автоматически в конце задачи):
1. **Создан новый функционал** (новый маршрут, метод контроллера, Vue-компонент, метод Store, сокет-событие, Job или новая цепочка взаимодействия).
2. **Изменена существующая цепочка** (поменялись имена функций, аргументы, статусы, API-эндпоинты, события или схема БД/Redis).
3. **Ты впервые разобрался в модуле/фиче**, которой ещё нет в `.agents/skills/`.

### Алгоритм твоих действий:
1. **Проверь наличие скилла:** посмотри папку `.agents/skills/<имя-модуля>-architecture/SKILL.md` (например: `chat-architecture`, `auth-architecture`, `entity-architecture`, `admin-architecture`).
2. **Создай или обнови молча, без лишних вопросов:**
   - Если скилла для этого модуля ещё нет — создай `.agents/skills/<модуль>-architecture/SKILL.md` с валидным YAML-заголовком (`name`, `description`) и таблицей алиасов файлов.
   - Если скилл уже есть — допиши или обнови только затронутую цепочку в разделе `## Сквозные цепочки (End-to-End Flows)`.
3. **Формат записи каждой цепочки (строго сжато, без воды):**
   - `Шаблон (*.vue):` событие (`@click`, `watch`, `onMounted`) → имя функции
   - `Frontend (Store / Socket):` метод стора / `axios` (`METHOD /api/...`) / `socket.emit(...)`
   - `Route (api.php):` `METHOD /api/...` → `Controller@method`
   - `Backend (Controller / Service / Job):` ключевая логика, изменения в БД/Redis, диспатч `Event` / `Job`
   - `Отклик / UI:` возвращаемый JSON или сокет-событие и обновление стора
4. **Краткий отчёт:** в финальном ответе пользователю одной строкой укажи, какой файл в `.agents/skills/` был создан или обновлён.


- `make test_adverts` (команда **«проверить тесты adverts»**) — последовательный запуск тестов модуля `Adverts`: `make check_attribute && make check_category && make check_listing` (или напрямую через `docker-compose exec -T php-fpm php artisan test --group=check_attribute,check_category,check_listing`).

## Настройка headless Chrome и Chrome DevTools MCP (WSL2 / Linux без GUI)

Если пользователь просит открыть/проверить страницу в браузере, а MCP-сервер `chrome-devtools-headless` не настроен или недоступен (например, на новом компьютере / в чистом WSL2 без X-сервера):

1. **Установить Google Chrome на хост WSL2 / Linux:**
   ```bash
   curl -L -o /tmp/chrome.deb https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb && sudo apt update && sudo apt install -y /tmp/chrome.deb && rm -f /tmp/chrome.deb && google-chrome --version
   ```
2. **Установить `nodejs` и `npm` на хост WSL2** (нужен именно на хосте для запуска `npx chrome-devtools-mcp@latest`; Docker-контейнеру `node` это не мешает):
   ```bash
   sudo apt update && sudo apt install -y nodejs npm && node -v && npx -v
   ```
3. **Запустить headless Chrome на порту `9222` с отдельным `--user-data-dir`** (в Chrome 144+ флаг `--remote-debugging-port` запрещён на дефолтном профиле; в `market` этот запуск уже встроен в `./start.sh`, вызываемый из `make start` / `make sh`):
   ```bash
   nohup google-chrome --headless=new --no-sandbox --disable-gpu --remote-debugging-port=9222 --user-data-dir=/tmp/chrome-mcp &>/tmp/chrome-mcp.log &
   ```
4. **Прописать MCP-сервер строго в глобальный конфиг `~/.gemini/config/mcp_config.json`** (не в `~/.gemini/antigravity/mcp_config.json`!) под отдельным именем `chrome-devtools-headless` (чтобы не конфликтовал со встроенным `chrome-devtools` с `--autoConnect`, который ищет GUI-профиль `DevToolsActivePort`):
   ```json
   {
     "mcpServers": {
       "chrome-devtools-headless": {
         "command": "npx",
         "args": [
           "-y",
           "chrome-devtools-mcp@latest",
           "--browser-url=http://127.0.0.1:9222"
         ]
       }
     }
   }
   ```
5. **Перезапустить Antigravity** и открыть **новый чат** — после этого MCP-сервер `chrome-devtools-headless` сразу подключается к `http://127.0.0.1:9222`.
