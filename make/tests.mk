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

# Группа проверки перехода с объявления в чат: контрактные тесты (AdvertChatFlowTest) + живая цепочка первого сообщения и очереди (advert_first_message)
test_advert_chat:
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/AdvertChatFlowTest.php
	$(MAKE) advert_first_message

# Сквозная проверка первого сообщения с публичной страницы /advert/76 новому оффлайн-пользователю (которого нет в списке чатов) + очередь доставки и её ликвидация при выходе в сеть
advert_first_message:
# Тест 1. Клик «Сообщение» на /advert/76 -> открытие чата с новым юзером и listing_id -> отправка первого сообщения на сервер и запись в БД при оффлайне получателя
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_advert_first_msg.php
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/AdvertFirstMessageOfflineSave.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/AdvertFirstMessageAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Тест 2. При тех же условиях (первое сообщение с /advert/76 новому оффлайн-юзеру) автоматически запустилась очередь CheckMessageDelivery
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_advert_first_msg.php
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/AdvertFirstMessageQueueStarted.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/AdvertFirstMessageAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS
# Тест 3. Очередь CheckMessageDelivery сама ликвидировалась (очищены jobs и Redis), когда созданный второй юзер попал в сеть
	@docker-compose exec -T php-fpm php Modules/Chat/tests/Integration/prepare_advert_first_msg.php
	@docker-compose exec -d -T php-fpm php Modules/Chat/tests/Integration/test7_job_accelerator.php
	@NODE_STATUS=0; \
	docker-compose exec -T node npm run test -- Modules/Chat/tests/Integration/AdvertFirstMessageQueueLiquidated.spec.js || NODE_STATUS=$$?; \
	docker-compose exec -T php-fpm php artisan test Modules/Chat/tests/Feature/AdvertFirstMessageAssertAndCleanupTest.php || exit 1; \
	exit $$NODE_STATUS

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

# Проверка диспетчеризации недвижимости (NedvijimostController / Extends\Action) и валидации смены категории при наличии features/children
check_nedvijimost:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/NedvijimostDispatchAndValidationTest.php

# Проверка создания нового объявления недвижимости с дочерними объявлениями и комнатами (4 сценария, откат БД)
create_adverts_rooms:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CreateAdvertsRoomsTest.php --group=create_adverts_rooms

# Проверка обновления объявления недвижимости с дочерними объявлениями и комнатами (4 сценария, откат БД)
update_adverts_rooms:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/UpdateAdvertsRoomsTest.php --group=update_adverts_rooms

# Проверка изменения данных самого дочернего объявления без изменения его комнаты (откат БД)
update_child_advert:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/UpdateChildAdvertTest.php --group=update_child_advert

# Проверка изменения данных в комнате у дочернего объявления (откат БД)
update_room:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/UpdateRoomTest.php --group=update_room

# Проверка удаления дочернего объявления и связанных комнат из БД (откат БД)
delete_child_adverts:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/DeleteChildAdvertsTest.php --group=delete_child_adverts

# Проверка удаления отдельной комнаты у дочернего объявления без удаления самого объявления (откат БД)
delete_room:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/DeleteRoomTest.php --group=delete_room

# Группа тестов дочерних объявлений и комнат модуля Adverts
adverts_rooms: create_adverts_rooms update_adverts_rooms update_child_advert update_room delete_child_adverts delete_room

# Проверка создания нового родительского и дочерних объявлений со своими фото слайдера (откат БД и файлов)
create_child_advert_clider:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CreateChildAdvertSliderTest.php --group=create_child_advert_clider

# Проверка обновления дочернего объявления с 3 фото слайдера (изоляция от фото родителя, откат БД и файлов)
update_child_adverts_slider:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/UpdateChildAdvertsSliderTest.php --group=update_child_adverts_slider

# Проверка обновления двух дочерних объявлений со своими фото слайдера без перемешивания (откат БД и файлов)
check_update_child_two_adverts_slider:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/CheckUpdateChildTwoAdvertsSliderTest.php --group=check_update_child_two_adverts_slider

# Проверка удаления сохранённой картинки слайдера дочернего объявления у существующего родителя (откат БД и файлов)
delete_child_saved_slider_image:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/DeleteChildSavedSliderImageTest.php --group=delete_child_saved_slider_image

# Проверка удаления временной картинки слайдера дочернего объявления до сохранения нового родителя (откат БД и файлов)
delete_child_temp_slider_image:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/DeleteChildTempSliderImageTest.php --group=delete_child_temp_slider_image

# Проверка удаления дочернего объявления вместе с его файлами (files + диск) и комнатами (listing_rooms)
delete_child_with_files_and_rooms:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/DeleteChildWithFilesAndRoomsTest.php --group=delete_child_with_files_and_rooms

# Проверка удаления родительского объявления вместе со всеми дочерними, их файлами, комнатами и удобствами
delete_parent_with_children_files_and_rooms:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/DeleteParentWithChildrenFilesAndRoomsTest.php --group=delete_parent_with_children_files_and_rooms

# Проверка Vue-компонента AdminPropertyRooms.vue (выбор картинок, скрытые поля slider_images / existing_slider_images, удаление)
check_vue_child_slider:
	docker-compose exec -T node npm run test -- Modules/Adverts/tests/Unit/AdminPropertyRoomsSlider.spec.js

# Группа тестов слайдера дочерних объявлений модуля Adverts
check_child_clider: create_child_advert_clider update_child_adverts_slider check_update_child_two_adverts_slider delete_child_saved_slider_image delete_child_temp_slider_image delete_child_with_files_and_rooms delete_parent_with_children_files_and_rooms check_vue_child_slider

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

# Проверка CRUD родительского объявления с главной картинкой (инпут avatar, вставка в files и создание/удаление файлов на диске)
check_advert_avatar:
	docker-compose exec -T php-fpm php artisan test Modules/Adverts/tests/Feature/AdvertAvatarCrudTest.php --group=check_advert_avatar

# Последовательный запуск всех тестов модуля Adverts (атрибуты, категории, объявления, аватар, удобства, недвижимость, комнаты, слайдер дочек)
test_adverts: check_attribute check_category check_listing check_advert_avatar check_features_advert check_nedvijimost adverts_rooms check_child_clider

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

# Проверка API-входа (POST /api/login: валидация 422, выдача user+token, ошибка 401, откат БД и Redis)
check_api_login:
	docker-compose exec -T php-fpm php artisan test Modules/Auth/tests/Feature/ApiLoginTest.php

# Группа тестов API-авторизации модуля Auth
check_api_auth: check_api_login

