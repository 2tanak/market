
#!/bin/bash

# 1. Если файла .env вообще нет, создаем его из шаблона
if [ ! -f .env ]; then
    cp .env.example .env
fi

# 2. Гарантируем, что переменные USER_UID и USER_GID есть в файле (если их не было)
if ! grep -q "USER_UID=" .env; then echo "USER_UID=" >> .env; fi
if ! grep -q "USER_GID=" .env; then echo "USER_GID=" >> .env; fi

# 3. Находим старые значения и заменяем их на актуальные ID пользователя
sed -i "s/^USER_UID=.*/USER_UID=$(id -u)/" .env
sed -i "s/^USER_GID=.*/USER_GID=$(id -g)/" .env

# 4. Синхронизируем URL из ./laravel/.env в корневой .env (единый источник адреса — laravel/.env)
if [ -f ./laravel/.env ]; then
    LARAVEL_URL=$(grep -E '^URL=' ./laravel/.env | head -n 1 | cut -d '=' -f2- | tr -d '\r"'\''')
    if [ -n "$LARAVEL_URL" ]; then
        if ! grep -q "^URL=" .env; then echo "URL=" >> .env; fi
        sed -i "s|^URL=.*|URL=${LARAVEL_URL}|" .env
    fi
fi
