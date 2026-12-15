SITE_URL := $(shell grep -E '^URL=' ./laravel/.env | head -n 1 | cut -d '=' -f2- | tr -d '\r"'\''')

start:
	@clear
	#mkdir -p ./laravel
	$(MAKE) sh
	docker-compose down
	docker-compose up -d --build
	docker-compose exec node npm config set maxsockets 2
	docker-compose exec node npm config set audit false
	docker-compose exec node npm config set fund false
	@if [ ! -d "./laravel/vendor" ]; then \
	echo "Ожидание установки пакетов composer..."; \
	docker-compose exec -it --user www php-fpm composer install; \
	fi
	if ! docker-compose exec node test -d /var/www/app/node_modules/.bin; then \
	echo "Ожидание установки пакетов npm node_modules..."; \
	docker-compose exec -u root node chown -R www:www /var/www/app/node_modules; \
	docker-compose exec -it --user www node npm install; \
	fi
	docker exec -d node npm run server
	docker-compose exec -d --user www node npm run dev
	@echo "Ожидание запуска контейнеров..."
	@sleep 3
	docker exec laravel-worker php artisan queue:monitor default
	$(MAKE) check_service
	@echo ""
	@echo "========================"
	@echo "  ПРОЕКТ УСПЕШНО ЗАПУЩЕН!"
	@echo "  САЙТ ДОСТУПЕН ПО АДРЕСУ: http://$(SITE_URL)"
	@echo "========================"
	@echo ""
	
	
composer_update:
	docker-compose exec php-fpm composer install
	docker-compose exec node npm install
	docker-compose exec php-fpm composer dump-autoload	

node:
	docker compose up -d node
	sed -i 's/\r$//' start.sh
	chmod +x start.sh
	
sh:
	#sed -i 's/\r$//' start.sh
	chmod +x start.sh
	./start.sh

pr_install:
	docker-compose exec php-fpm composer create-project laravel/laravel .
	


chmod:
	chmod -R 775 ./laravel/.env
	docker-compose exec --user root php-fpm chmod -R 775 /var/www/app/storage /var/www/app/bootstrap/cache
	docker-compose exec --user root php-fpm chmod -R g+s /var/www/app/storage /var/www/app/bootstrap/cache
	docker-compose exec --user root php-fpm chown -R 1000:1000 /var/www/app/storage /var/www/app/bootstrap/cache

v_13:
	docker-compose exec php-fpm php artisan config:publish database
	
nwidart:
	docker-compose exec --user www php-fpm composer require nwidart/laravel-modules
	docker-compose exec --user www php-fpm php artisan vendor:publish --provider="Nwidart\Modules\LaravelModulesServiceProvider"
	docker-compose exec --user www php-fpm php artisan module:make Admin
	docker-compose exec --user www php-fpm php artisan module:make Auth
	docker-compose exec --user www php-fpm php artisan module:make Entity
	docker-compose exec --user www php-fpm php artisan module:make Chat
	docker-compose exec --user www php-fpm php artisan module:make Adverts
	docker-compose exec --user www php-fpm composer dump-autoload
	
migrate:
	docker-compose exec php-fpm php artisan migrate
	docker-compose exec php-fpm php artisan migrate:fresh --seed
	docker-compose exec php-fpm php artisan migrate:fresh --seeder="Modules\Adverts\database\seeders\ElektronikaSeeder"
	docker-compose exec php-fpm php artisan module:make-migration create_attribute_category_table Adverts
	docker-compose exec php-fpm php artisan module:make-migration add_release_form_to_listings_table Adverts
	docker-compose exec php-fpm php artisan db:seed --class="Modules\\Adverts\\database\\seeders\\FeaturesSeeder"
	docker-compose exec php-fpm php artisan db:seed --class="Modules\\Adverts\\database\\seeders\\RoomTypesSeeder"
	docker-compose exec php-fpm php artisan db:seed --class="Modules\\Auth\\database\\seeders\\RoleSeeder"
	docker-compose exec php-fpm php artisan db:seed --class="Modules\\Auth\\database\\seeders\\PermissionSeeder"
	docker-compose exec php-fpm php artisan db:seed --class="Modules\\Auth\\database\\seeders\\UserRoleSeeder"
clear:
	docker-compose exec php-fpm php artisan optimize:clear
	docker-compose exec php-fpm php artisan config:clear
	docker compose exec php-fpm composer dump-autoload
	
sanctum:
	docker-compose exec php-fpm php artisan install:api
	docker-compose exec php-fpm php artisan config:publish cors

redis:
	docker-compose exec php-fpm composer require predis/predis
grafika:
	docker-compose exec node npm install vue @vitejs/plugin-vue
	docker-compose exec node npm install @vitejs/plugin-vue --save-dev
	npm install axios --save-dev
	npm install socket.io-client --save-dev

	
chat:
	docker-compose exec node npm install cors
	docker-compose exec node npm install vue-router
	docker-compose exec node npm install cors --loglevel verbose
	docker-compose exec node npm install express --maxsockets=1 --no-audit --no-fund --loglevel verbose
	docker-compose exec node npm install ioredis
	docker-compose exec node npm install nodemon --maxsockets=1 --no-audit --no-fund --loglevel verbose
	docker-compose exec node npm install socket.io --maxsockets=1 --no-audit --no-fund 
	docker-compose exec node npm install socket.io-client --maxsockets=1 --no-audit --no-fund --loglevel verbose
	docker exec node npm install -D prettier
	
restart:
	$(MAKE) sh
	docker-compose down
	docker-compose up -d

composer_install:
	docker-compose exec php-fpm composer install

# Проверка цепочки отправки и доставки сообщений (модуль Chat)
test_chat:
# Тест 1. Проверка маршрута POST /api/message: попадание в экшен MessageController::message и защита auth:sanctum
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/MessageRouteTest.php
# Тест 2. Сверка полей объекта отправки из Chat.vue с правилами валидации в MessageController::message
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/MessageValidationTest.php
# Тест 3. Проверка реального сохранения сообщения в БД по маршруту /api/message с полным откатом транзакции
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/MessageDatabaseSaveTest.php
# Тест 8. Проверка записи и обновления статуса в Redis по ключу msg_status:{msgId} (/api/ping и /api/ping_success) с очисткой
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/MessageRedisWriteTest.php
# Подготовка слепка состояния БД перед Тестом 5 (status = 1 -> forceQueue)
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_test5_snapshot.php test5:db_snapshot
# Тест 5. Ветка err в Node: приход события Privates со status=1, отсутствие ack, запуск forceQueue, остановка очереди и откат БД
	@NODE_STATUS=0; \
	docker-compose exec -T node node --env-file=./.env --test Modules/Chat/tests/Integration/ForceQueueNodeErr.test.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/ForceQueueJobAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Подготовка слепка состояния БД перед Тестом 6 (status = 2 -> /api/ping_success)
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_test5_snapshot.php test6:db_snapshot
# Тест 6. Ветка ok в Node: приход события Privates, подтверждение ack({ status: 2 }), вызов /api/ping_success и откат БД
	@NODE_STATUS=0; \
	docker-compose exec -T node node --env-file=./.env --test Modules/Chat/tests/Integration/PingSuccessNodeOk.test.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/PingSuccessAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Подготовка слепка БД и ускорителя таймера отложенной джобы перед Тестом 7
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_test5_snapshot.php test7:db_snapshot
	@docker-compose exec -d -T php-fpm php Modules/Chat/tests/Integration/test7_job_accelerator.php
# Тест 7. Старт очереди (status=1), повтор от воркера, возврат status=2, проверка что очередь сама стёрла jobs и Redis, и полный откат БД
	@NODE_STATUS=0; \
	docker-compose exec -T node node --env-file=./.env --test Modules/Chat/tests/Integration/QueueStopOnStatusTwo.test.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/QueueStopAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS

# Проверка клиентской обработки сообщений в SocketManager.vue (Vitest)
send_message:
# Тест 1. Проверка ветки «Моё сообщение» (sender_id == userId): обновление статуса моего сообщения в MessagesStore (status=2 и messages_read -> status=3)
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_test5_snapshot.php send_msg:db_snapshot
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/SocketMyMessage.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/SendMessageAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Тест 2. Проверка ветки «Сообщение от друга» (чат открыт): приход ack, ответ status=3 и добавление в MessagesStore
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_test5_snapshot.php send_msg:db_snapshot
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/SocketFriendOpenChat.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/SendMessageAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Тест 3. Проверка блока else (чат закрыт): приход ack, ответ status=2 и увеличение счётчика непрочитанных в userStore
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_test5_snapshot.php send_msg:db_snapshot
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/SocketFriendElseClosed.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/SendMessageAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS

# Проверка статусов «в сети» / «офлайн» (online / offline) на Vitest
online_status:
# Тест 1. Отправка статуса online: имитация Юлии в сети (handleActivity) и получение ответа status_update (online)
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_test5_snapshot.php online_test:db_snapshot
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/OnlineStatusUliaOnline.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/OnlineStatusCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Тест 2. Юлия офлайн: уход Юлии в offline (по таймеру бездействия и при disconnect) и получение ответа status_update (offline)
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_test5_snapshot.php online_test:db_snapshot
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/OnlineStatusUliaOffline.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/OnlineStatusCleanupTest.php || exit 1; \
	exit $$NODE_STATUS

# Проверка прочтения сообщений при открытии чата (startReadTimer -> /api/mark-as-read -> SocketManager + очередь) на фейковых данных
read-mark:
# Тест 1. Юлия открыла чат (Chat.vue -> startReadTimer), сообщения прочитались и улетели на /api/mark-as-read со status=3
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_read_mark.php
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/ReadMarkOpenChat.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/ReadMarkAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Тест 2. Уведомление messages_read со status=3 улетело отправителю в SocketManager.vue
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_read_mark.php
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/ReadMarkSenderNotification.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/ReadMarkAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Тест 3. Очередь CheckMessageDelivery деактивирована после прочтения чата (ключ msg_status и задача в jobs удалены воркером)
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_read_mark.php
	@docker-compose exec -d -T php-fpm php Modules/Chat/tests/Integration/test7_job_accelerator.php
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/ReadMarkQueueDeactivated.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/ReadMarkAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS

# Проверка цепочки перехода с объявления в чат: валидация /api/users, GET /chat/{user_partner}?listing_id=..., первое и повторное сообщение /api/message (с откатом БД)
test_advert_chat:
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/AdvertChatFlowTest.php

# Проверка работоспособности сервисов (queue-worker, node server, vite)
check_service:
	docker-compose exec -T php-fpm php artisan test tests/Feature/ServiceHealthTest.php

# Проверка CRUD и валидации атрибутов модуля Adverts (создание, обновление, удаление, откат БД)
check_attribute:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/AttributesAdminCrudTest.php

# Проверка CRUD и валидации категорий модуля Adverts (создание, обновление, удаление, pivot attribute_category, откат БД)
check_category:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CategoriesAdminCrudTest.php

# Проверка CRUD, валидации и виртуальных колонок объявлений модуля Adverts (создание, обновление, удаление, properties, откат БД)
check_listing:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/AdvertsAdminCrudTest.php

# Проверка сохранения, обновления и удаления удобств (features) объявлений модуля Adverts (pivot feature_listing, откат БД)
check_features_advert:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/AdvertFeaturesCrudTest.php

# Проверка диспетчеризации недвижимости (NedvijimostController / Extends\Action) и валидации смены категории при наличии features/propertyTypes
check_nedvijimost:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/NedvijimostDispatchAndValidationTest.php

# Проверка CRUD (create / update / delete) типов размещения и комнат (listing_property_types, listing_rooms, откат БД)
check_adverts_rooms:
	docker-compose exec -T php-fpm php artisan test --group=check_adverts_rooms

# Проверка аватара профиля пользователя (auth::profile.avatar, привязка files к users, откат БД и файлов)
check_avatar:
	docker-compose exec -T php-fpm php artisan test Modules/Auth/tests/Feature/ProfileAvatarTest.php --group=check_avatar

# Проверка профиля пользователя (обновление данных профиля + аватар check_avatar, откат БД и файлов)
check_profile:
	docker-compose exec -T php-fpm php artisan test Modules/Auth/tests/Feature/ProfileEditTest.php --group=check_profile
	$(MAKE) check_avatar

# Проверка слайдера объявлений (обновление, файлы, удаление фото, создание, удаление объявления — откат БД и файлов)
check_slider:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CheckSliderRecordUpdateTest.php --group=check_slider
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CheckFilesSliderTest.php --group=check_slider
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CheckDeleteSliderImageTest.php --group=check_slider
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CheckCreateSliderTest.php --group=check_slider
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CheckDeleteListingSliderTest.php --group=check_slider

# Последовательный запуск всех тестов модуля Adverts (атрибуты, категории, объявления, удобства, недвижимость, комнаты)
test_adverts: check_attribute check_category check_listing check_features_advert check_nedvijimost check_adverts_rooms

# Проверка CRUD и привязки ролей для прав (permissions) модуля Auth (откат БД)
check_permission:
	docker-compose exec -T php-fpm php artisan test Modules/Auth/tests/Feature/PermissionCrudTest.php

# Проверка CRUD и привязки ролей для пользователей (users) модуля Auth (откат БД)
check_user:
	docker-compose exec -T php-fpm php artisan test Modules/Auth/tests/Feature/UserCrudTest.php

# Проверка CRUD ролей (roles) модуля Auth (откат БД)
check_role:
	docker-compose exec -T php-fpm php artisan test Modules/Auth/tests/Feature/RoleCrudTest.php

# Последовательный запуск всех тестов модуля Auth (права, пользователи, роли)
check_auth: check_permission check_user check_role

# Проверка регистрации пользователя и присвоения роли user (откат БД и Redis)
check_register:
	docker-compose exec -T php-fpm php artisan test Modules/Auth/tests/Feature/RegistrationTest.php

# Группа тестов аутентификации и регистрации
check_authenticate: check_register

# Живая пошаговая трассировка цепочки чата в консоли терминала (Ctrl+C для выхода)
trace_chat:
	docker-compose exec node node --env-file=./.env scripts/trace_chat.js

# Ручная очистка лог-файла трассировки чата (storage/logs/chat_trace.log)
clear_trace:
	docker-compose exec -T php-fpm php artisan chat:trace-clear


spatie_permission:
	docker-compose exec php-fpm composer require spatie/laravel-permission
	docker-compose exec php-fpm php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
	docker-compose exec php-fpm php artisan migrate
	docker-compose exec php-fpm php artisan make:migration add_slug_to_permissions_table
	docker-compose exec php-fpm php artisan make:migration add_slug_to_roles_table
