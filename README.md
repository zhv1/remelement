# Ремэлемент — портал автозапчастей

![CI](https://github.com/zhv1/remelement/actions/workflows/ci.yml/badge.svg)

Веб-портал компании «Ремэлемент» (Новосибирск): собственное производство кузовных
ремонтных деталей (пороги, арки) и продажа б/у автозапчастей с разборки.
Каталог синхронизируется с Bazon API.

## Стек

- **Backend:** Laravel 13, PHP 8.3+
- **Frontend:** Inertia.js, React 19, TypeScript, Tailwind CSS 4, Vite
- **Админка:** Filament 5
- **Тесты:** Pest 4 и Playwright (Chromium)
- **База данных:** MySQL 8 (разработка и production), SQLite (изолированные тесты)
- **CI:** GitHub Actions (Pest, типы, линт, SSR-сборка, браузерные тесты)

## Возможности

- **Каталог** с фильтрами: категория, наименование, донор, цена, наличие
- **Умный поиск**: токенизация запроса (порядок слов не важен), поиск без учёта
  регистра кириллицы через колонку `search_index`, поиск по названию / артикулу / бренду
- **Живое автодополнение** в шапке и на главной (дебаунс, отмена запросов)
- **Похожие товары** с приоритетом парной зеркальной детали (лев. ↔ прав., перед. ↔ зад.)
- **Корзина** с лимитом количества по доступному остатку
- **Заказы** с резервированием остатков (блокировка гонок через `lockForUpdate`),
  защита от IDOR и троттлинг
- **Личный кабинет**: регистрация, история заказов
- **Админка Filament** (`/admin`): управление заказами и их статусами
- **Синхронизация с Bazon API v2** — инкрементальная каждые 30 минут, полная сверка ночью или вручную
- **SEO:** метатеги, Open Graph, JSON-LD, canonical URL и `/sitemap.xml`;
  серверный рендеринг Inertia (SSR) для исходного HTML
- Страницы: главная, каталог, карточка товара, о компании, доставка, контакты
  с переключаемыми картами (2ГИС / Яндекс)

## Учёт остатков и заказов

Доступный остаток товара: `available = max(0, amount - reserved)`.

- Новый заказ резервирует товар в транзакции; статусы `new`, `processing` и `ready`
  считаются активными.
- Отмена заказа освобождает резерв, выполнение уменьшает и `amount`, и `reserved`.
- Выполненный или отменённый заказ нельзя вернуть в работу.
- Письмо о новом заказе ставится в очередь после фиксации транзакции: сбой почты
  не отменяет заказ.

При синхронизации Bazon задаёт базовые `amount` и внешний `reserved`, а сайт добавляет
к резерву позиции своих активных заказов. **Выполненный заказ необходимо провести
в Bazon до следующей полной синхронизации**, иначе внешний остаток будет восстановлен
без учёта этой продажи.

## Локальный запуск

Требования: PHP 8.3+, Composer, Node.js 22+, MySQL 8

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
mysql -u root -p -e "CREATE DATABASE remelement CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
# Указать DB_DATABASE=remelement, DB_USERNAME и DB_PASSWORD в .env
php artisan migrate
npm run build                    # клиентская прод-сборка
# или: npm run dev               # dev-сервер с HMR
```

Для переноса каталога из прежней SQLite-базы после миграций:

```bash
php artisan bazon:sqlite-to-mysql /полный/путь/к/laravel --force
```

Команда переносит категории, автомобили-доноры и товары. Пользователи, заказы и
остальные локальные данные этой командой не копируются.

Для SSR соберите оба пакета и запустите отдельный SSR-процесс:

```bash
npm run build:ssr
php artisan inertia:start-ssr
```

В `.env` должно быть `INERTIA_SSR_ENABLED=true`. Для локальной разработки со всеми
процессами также предусмотрен `composer dev:ssr`.

Синхронизация товаров из Bazon:

```bash
php artisan bazon:sync-products
```

Инкрементальная синхронизация каждые 30 минут и полная сверка в 03:17 настроены
в `routes/console.php` — на сервере достаточно cron-записи `* * * * * php artisan schedule:run`.
Ручной запуск дельта-синхронизации: `php artisan bazon:sync-products --incremental`.

Production-развёртывание на Ubuntu 24.04, MySQL 8 и Nginx описано в
[`docs/deploy-vds.md`](docs/deploy-vds.md).

## Тесты и проверки

```bash
php artisan test           # Pest: Feature и Unit
npm run type-check         # типы TypeScript
npm run lint               # ESLint
npm run build:ssr          # клиентский и SSR-пакеты

npx playwright install chromium  # один раз на новой машине
npm run test:e2e           # покупка, ассоциативный поиск, мобильный UI и SEO
```

Pest по умолчанию использует SQLite в памяти (`phpunit.xml`), поэтому локальная
MySQL-база во время тестов не изменяется. Playwright сам запускает сервер на порту
`8001`, заново создаёт `database/e2e.sqlite`, выполняет миграции и удаляет файл после
прогона. Основная база из `.env` не используется.
Если `php` отсутствует в `PATH`, передайте полный путь к исполняемому файлу PHP
(не к `.bat`-обёртке). Пример для Git Bash:

```bash
PHP_BINARY=/полный/путь/к/php.exe npm run test:e2e
```

Все проверки автоматически запускаются в GitHub Actions на каждый пуш
(`.github/workflows/ci.yml`).

## Админка

Панель доступна по адресу `/admin`. Создать администратора:

```bash
php artisan make:filament-user
```

В продакшене доступ ограничивается списком email в переменной `ADMIN_EMAILS`
(см. `.env.example`); локально панель открыта для любого пользователя.

## Структура

```
app/Http/Controllers/   CatalogController, OrderController, SitemapController
app/Services/           поиск, похожие товары, остатки, заказы, Bazon
app/Console/Commands/   SyncBazonProducts (синхронизация Bazon)
app/Filament/           админка заказов
resources/js/pages/     страницы Inertia (Home, Catalog, Checkout, Contacts…)
resources/js/components/ SiteHeader, SearchAutocomplete, ProductCard, Seo…
tests/Feature/          Pest-тесты: заказы, каталог, поиск, админка, страницы
tests/e2e/              Playwright: изолированное окружение и браузерные сценарии
```

## Роадмап

- [x] Переход на MySQL
- [x] Деплой на production-сервер
- [ ] Email-уведомления о смене статуса заказа
- [ ] Оплата онлайн
