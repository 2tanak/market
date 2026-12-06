-- Шаг 1: Создаем категорию "Электроника"
INSERT INTO `ads_categories` (`id`, `name`, `slug`, `parent_id`, `created_at`, `updated_at`) VALUES
(1, 'Электроника', 'elektronika', NULL, NOW(), NOW());

-- Шаг 2: Создаем атрибуты для электроники
INSERT INTO `attributes` (`id`, `name`, `slug`, `type`, `options`, `created_at`, `updated_at`) VALUES
(1, 'Год выпуска', 'year', 'integer', NULL, NOW(), NOW()),
(2, 'Бренд', 'brand', 'select', '["Apple","Samsung","Xiaomi","Sony","LG","Asus","Lenovo","HP","Dell","Nintendo","Garmin","Dyson"]', NOW(), NOW()),
(3, 'Модель', 'model', 'text', NULL, NOW(), NOW()),
(4, 'Состояние', 'condition', 'select', '["Новое","Б/у (идеальное)","Б/у (хорошее)","На запчасти"]', NOW(), NOW()),
(5, 'Память (ГБ)', 'storage', 'integer', NULL, NOW(), NOW()),
(6, 'Оперативная память (ГБ)', 'ram', 'integer', NULL, NOW(), NOW()),
(7, 'Цвет', 'color', 'select', '["Черный","Белый","Серебристый","Серый","Синий","Золотой","Титановый"]', NOW(), NOW()),
(8, 'Диагональ экрана', 'screen_size', 'number', NULL, NOW(), NOW()),
(9, 'Состояние АКБ (%)', 'battery_health', 'integer', NULL, NOW(), NOW()),
(10, 'Разрешение экрана', 'resolution', 'select', '["Full HD","2K","4K","8K"]', NOW(), NOW());

-- Шаг 3: Связываем все атрибуты с категорией "Электроника"
INSERT INTO `attribute_category` (`id`, `ads_category_id`, `attribute_id`) VALUES
(1, 1, 1),
(2, 1, 2),
(3, 1, 3),
(4, 1, 4),
(5, 1, 5),
(6, 1, 6),
(7, 1, 7),
(8, 1, 8),
(9, 1, 9),
(10, 1, 10);

-- Шаг 4: Создаем 30 разных товаров электроники (продавец user_id = 2)
INSERT INTO `listings` (`id`, `user_id`, `ads_category_id`, `title`, `description`, `price`, `status`, `properties`, `created_at`, `updated_at`) VALUES
(1, 2, 1, 'iPhone 15 Pro Max 256GB', 'В идеальном состоянии, носился в чехле и со стеклом. Полный комплект.', 520000, 'active', '{"year": 2023, "brand": "Apple", "model": "15 Pro Max", "condition": "Б/у (идеальное)", "storage": 256, "ram": 8, "color": "Титановый", "battery_health": 94}', NOW(), NOW()),
(2, 2, 1, 'iPhone 16 Pro 512GB Новый', 'Запечатанный, официальная гарантия 1 год, не активирован.', 690000, 'active', '{"year": 2024, "brand": "Apple", "model": "16 Pro", "condition": "Новое", "storage": 512, "ram": 8, "color": "Черный", "battery_health": 100}', NOW(), NOW()),
(3, 2, 1, 'Samsung Galaxy S24 Ultra 256GB', 'Отличный флагман со стилусом S-Pen. Без царапин и сколов.', 440000, 'active', '{"year": 2024, "brand": "Samsung", "model": "Galaxy S24 Ultra", "condition": "Б/у (идеальное)", "storage": 256, "ram": 12, "color": "Серый", "screen_size": 6.8}', NOW(), NOW()),
(4, 2, 1, 'Xiaomi 14 512GB', 'Компактный флагман с камерой Leica. Коробка и зарядка 90Вт в комплекте.', 310000, 'active', '{"year": 2024, "brand": "Xiaomi", "model": "14", "condition": "Б/у (хорошее)", "storage": 512, "ram": 12, "color": "Черный", "screen_size": 6.36}', NOW(), NOW()),
(5, 2, 1, 'iPhone 13 128GB', 'Работает без нареканий, True Tone и Face ID на месте. Не вскрывался.', 215000, 'active', '{"year": 2021, "brand": "Apple", "model": "13", "condition": "Б/у (хорошее)", "storage": 128, "ram": 4, "color": "Синий", "battery_health": 86}', NOW(), NOW()),
(6, 2, 1, 'Samsung Galaxy A55 5G 256GB', 'Новый смартфон, куплен в подарок, но не подошел.', 185000, 'active', '{"year": 2024, "brand": "Samsung", "model": "Galaxy A55", "condition": "Новое", "storage": 256, "ram": 8, "color": "Белый", "screen_size": 6.6}', NOW(), NOW()),
(7, 2, 1, 'Xiaomi Redmi Note 13 Pro 256GB', 'Экран AMOLED 120 Гц, камера 200 Мп. Пользовались 3 месяца.', 125000, 'active', '{"year": 2024, "brand": "Xiaomi", "model": "Redmi Note 13 Pro", "condition": "Б/у (идеальное)", "storage": 256, "ram": 8, "color": "Черный"}', NOW(), NOW()),
(8, 2, 1, 'iPhone 12 mini 64GB на запчасти', 'Разбит экран, не работает Face ID. Плата чистая, от iCloud отвязан.', 45000, 'active', '{"year": 2020, "brand": "Apple", "model": "12 mini", "condition": "На запчасти", "storage": 64, "ram": 4, "color": "Белый", "battery_health": 74}', NOW(), NOW()),
(9, 2, 1, 'MacBook Air 13 M3 16/512GB', 'Легкий и мощный ноутбук для работы. 18 циклов перезарядки.', 640000, 'active', '{"year": 2024, "brand": "Apple", "model": "MacBook Air M3", "condition": "Б/у (идеальное)", "storage": 512, "ram": 16, "color": "Серый", "screen_size": 13.6}', NOW(), NOW()),
(10, 2, 1, 'MacBook Pro 14 M3 Pro 18/512GB', 'Состояние нового, русская и английская гравировка клавиатуры.', 920000, 'active', '{"year": 2023, "brand": "Apple", "model": "MacBook Pro 14", "condition": "Б/у (идеальное)", "storage": 512, "ram": 18, "color": "Черный", "screen_size": 14.2}', NOW(), NOW()),
(11, 2, 1, 'Ноутбук Asus ROG Strix G16', 'Игровой ноутбук, RTX 4060, Intel Core i7. Тянет все современные игры.', 580000, 'active', '{"year": 2024, "brand": "Asus", "model": "ROG Strix G16", "condition": "Б/у (идеальное)", "storage": 1024, "ram": 16, "color": "Серый", "screen_size": 16.0}', NOW(), NOW()),
(12, 2, 1, 'Ноутбук Lenovo ThinkPad X1 Carbon Gen 11', 'Бизнес-ультрабук, карбоновый корпус, вес 1.1 кг.', 510000, 'active', '{"year": 2023, "brand": "Lenovo", "model": "ThinkPad X1 Carbon", "condition": "Б/у (хорошее)", "storage": 512, "ram": 16, "color": "Черный", "screen_size": 14.0}', NOW(), NOW()),
(13, 2, 1, 'Ноутбук HP Pavilion 15', 'Отличный вариант для учебы и офисных задач. Установлен Windows 11.', 230000, 'active', '{"year": 2023, "brand": "HP", "model": "Pavilion 15", "condition": "Б/у (хорошее)", "storage": 512, "ram": 8, "color": "Серебристый", "screen_size": 15.6}', NOW(), NOW()),
(14, 2, 1, 'Ноутбук Dell XPS 15 9530 OLED', 'Сенсорный OLED дисплей, 32 ГБ ОЗУ, SSD 1 ТБ. Идеален для монтажа.', 850000, 'active', '{"year": 2023, "brand": "Dell", "model": "XPS 15 9530", "condition": "Б/у (идеальное)", "storage": 1024, "ram": 32, "color": "Серебристый", "screen_size": 15.6}', NOW(), NOW()),
(15, 2, 1, 'Планшет Apple iPad Air M2 11"', 'Новый планшет, 128 ГБ, Wi-Fi версия.', 320000, 'active', '{"year": 2024, "brand": "Apple", "model": "iPad Air M2", "condition": "Новое", "storage": 128, "ram": 8, "color": "Синий", "screen_size": 11.0}', NOW(), NOW()),
(16, 2, 1, 'Планшет Samsung Galaxy Tab S9 256GB', 'Стилус в комплекте, влагозащита IP68, яркий экран 120 Гц.', 340000, 'active', '{"year": 2023, "brand": "Samsung", "model": "Galaxy Tab S9", "condition": "Б/у (идеальное)", "storage": 256, "ram": 12, "color": "Серый", "screen_size": 11.0}', NOW(), NOW()),
(17, 2, 1, 'Планшет Xiaomi Pad 6 256GB', 'Отлично подходит для фильмов и игр. Чехол-книжка в подарок.', 145000, 'active', '{"year": 2023, "brand": "Xiaomi", "model": "Pad 6", "condition": "Б/у (хорошее)", "storage": 256, "ram": 8, "color": "Черный", "screen_size": 11.0}', NOW(), NOW()),
(18, 2, 1, 'Телевизор LG OLED C4 55"', 'Настоящий черный цвет, 144 Гц, HDMI 2.1 для консолей. Новый в коробке.', 680000, 'active', '{"year": 2024, "brand": "LG", "model": "OLED55C4", "condition": "Новое", "color": "Черный", "screen_size": 55.0, "resolution": "4K"}', NOW(), NOW()),
(19, 2, 1, 'Телевизор Samsung QLED Q70C 65"', 'Большой экран 65 дюймов, Smart TV, пульт на солнечной батарее.', 490000, 'active', '{"year": 2023, "brand": "Samsung", "model": "QE65Q70C", "condition": "Б/у (идеальное)", "color": "Черный", "screen_size": 65.0, "resolution": "4K"}', NOW(), NOW()),
(20, 2, 1, 'Телевизор Sony Bravia XR 55"', 'Шикарная цветопередача и звук, Google TV.', 530000, 'active', '{"year": 2023, "brand": "Sony", "model": "XR-55X90L", "condition": "Б/у (идеальное)", "color": "Черный", "screen_size": 55.0, "resolution": "4K"}', NOW(), NOW()),
(21, 2, 1, 'Игровой монитор LG UltraGear 27"', 'IPS матрица, 165 Гц, отклик 1 мс, без битых пикселей.', 135000, 'active', '{"year": 2023, "brand": "LG", "model": "UltraGear 27GN800", "condition": "Б/у (идеальное)", "color": "Черный", "screen_size": 27.0, "resolution": "2K"}', NOW(), NOW()),
(22, 2, 1, 'Монитор Dell UltraSharp U2723QE 4K', 'Профессиональный монитор с USB-C хабом и зарядкой 90Вт.', 295000, 'active', '{"year": 2023, "brand": "Dell", "model": "U2723QE", "condition": "Б/у (идеальное)", "color": "Серебристый", "screen_size": 27.0, "resolution": "4K"}', NOW(), NOW()),
(23, 2, 1, 'Монитор Asus TUF Gaming 24"', 'Бюджетный игровой монитор 144 Гц, Full HD.', 75000, 'active', '{"year": 2022, "brand": "Asus", "model": "VG249Q", "condition": "Б/у (хорошее)", "color": "Черный", "screen_size": 23.8, "resolution": "Full HD"}', NOW(), NOW()),
(24, 2, 1, 'Sony PlayStation 5 Slim 1TB (с дисководом)', 'В комплекте 2 геймпада DualSense и 3 игры на дисках.', 265000, 'active', '{"year": 2024, "brand": "Sony", "model": "PlayStation 5 Slim", "condition": "Б/у (идеальное)", "storage": 1024, "ram": 16, "color": "Белый"}', NOW(), NOW()),
(25, 2, 1, 'Nintendo Switch OLED 64GB', 'Яркий OLED экран, док-станция и чехол в комплекте.', 140000, 'active', '{"year": 2023, "brand": "Nintendo", "model": "Switch OLED", "condition": "Б/у (идеальное)", "storage": 64, "color": "Белый", "screen_size": 7.0}', NOW(), NOW()),
(26, 2, 1, 'Наушники Sony WH-1000XM5', 'Лучшее шумоподавление, кейс и кабели в комплекте.', 145000, 'active', '{"year": 2023, "brand": "Sony", "model": "WH-1000XM5", "condition": "Б/у (идеальное)", "color": "Черный"}', NOW(), NOW()),
(27, 2, 1, 'Наушники Apple AirPods Pro 2 (USB-C)', 'Оригинал, любые проверки. Чек из официального магазина.', 110000, 'active', '{"year": 2024, "brand": "Apple", "model": "AirPods Pro 2", "condition": "Новое", "color": "Белый"}', NOW(), NOW()),
(28, 2, 1, 'Умные часы Apple Watch Series 9 45mm', 'В комплекте оригинальный спортивный ремешок и зарядка.', 175000, 'active', '{"year": 2023, "brand": "Apple", "model": "Watch Series 9", "condition": "Б/у (идеальное)", "storage": 64, "color": "Черный", "battery_health": 97}', NOW(), NOW()),
(29, 2, 1, 'Спортивные часы Garmin Fenix 7 Pro', 'Сапфировое стекло, солнечная зарядка, встроенный фонарик.', 390000, 'active', '{"year": 2024, "brand": "Garmin", "model": "Fenix 7 Pro Solar", "condition": "Б/у (идеальное)", "storage": 32, "color": "Серый"}', NOW(), NOW()),
(30, 2, 1, 'Фотоаппарат Sony Alpha A7 IV (Body)', 'Пробег всего 4500 кадров, использовался только для фото в студии.', 980000, 'active', '{"year": 2023, "brand": "Sony", "model": "Alpha A7 IV", "condition": "Б/у (идеальное)", "color": "Черный"}', NOW(), NOW());