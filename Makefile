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
	docker exec -d node npm run test_server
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

include make/*.mk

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
