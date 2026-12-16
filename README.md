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
- **База данных:** SQLite (разработка) → MySQL (планируется)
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
- **Личный кабинет**: регистрация, история заказов и сделок
- **Сделки** — резервы, оплаты и выдача запчастей: клиент видит свои сделки
  в кабинете (`/my-deals`), сотрудники управляют ими в админке
- **Админка Filament** (`/admin`): управление заказами и их статусами, сделки
  с оплатами, позициями и историей
- **Синхронизация с Bazon API** — по расписанию (ночью) или вручную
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

Сделки используют тот же учёт остатков: резерв создаётся при входе в `reserved`,
`paid` или `ready`, выдача списывает товар, отмена освобождает резерв. Подробнее —
[`docs/deals-module.md`](docs/deals-module.md).

## Локальный запуск

Требования: PHP 8.3+, Composer, Node.js 22+

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
touch database/database.sqlite   # или файл из DB_DATABASE в .env
php artisan migrate
npm run build                    # клиентская прод-сборка
# или: npm run dev               # dev-сервер с HMR
```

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

Автоматическая ночная синхронизация настроена в `routes/console.php` —
на сервере достаточно cron-записи `* * * * * php artisan schedule:run`.

## Тесты и проверки

```bash
php artisan test           # Pest: Feature и Unit
npm run type-check         # типы TypeScript
npm run lint               # ESLint
npm run build:ssr          # клиентский и SSR-пакеты

npx playwright install chromium  # один раз на новой машине
npm run test:e2e           # покупка, ассоциативный поиск, мобильный UI и SEO
```

Playwright сам запускает сервер на порту `8001`, заново создаёт `database/e2e.sqlite`,
выполняет миграции и удаляет файл после прогона. Основная база из `.env` не используется.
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
app/Http/Controllers/   CatalogController, OrderController, DealController, SitemapController
app/Services/           поиск, похожие товары, остатки, заказы, сделки, Bazon
app/Console/Commands/   SyncBazonProducts (синхронизация Bazon)
app/Filament/           админка заказов и сделок
resources/js/pages/     страницы Inertia (Home, Catalog, Deals, Checkout, Contacts…)
resources/js/components/ SiteHeader, SearchAutocomplete, ProductCard, Seo…
tests/Feature/          Pest-тесты: заказы, каталог, поиск, админка, страницы
tests/e2e/              Playwright: изолированное окружение и браузерные сценарии
```

## Роадмап

- [ ] Переход на MySQL
- [ ] Деплой на продакшен-сервер
- [ ] Email-уведомления о смене статуса заказа
- [ ] Оплата онлайн
