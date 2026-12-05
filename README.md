# GexusFilm

Киноагрегатор для поиска и выбора фильмов и сериалов. На текущем этапе проект
сохраняет простую цепочку данных:

```text
Frontend → PHP API → ContentSourceInterface → TMDB
                     └── PostgreSQL: медиаснапшоты + TTL-кэш полных ответов
```

Каталог и текстовый поиск получают актуальные результаты TMDB через backend.
PostgreSQL сохраняет media-снапшоты и полные TTL-кэш-ответы, но локальные строки
не ограничивают полноту выдачи поиска или discover.

Изображения TMDB во frontend загружаются через same-origin маршрут
`/tmdb-image/{size}/{filename}` на `film.gexus.ru`. Nginx направляет его только
на `https://image.tmdb.org/t/p/` с allowlist размеров и безопасных имён файлов;
дисковый proxy cache не используется.

> **Текущий статус:** базовый каталог фильмов и сериалов, поиск/discover, общий
> Media UI, единый API-клиент и REST-маршрутизация работают. Следующий фокус —
> пользовательские сценарии и качество MVP без преждевременного усложнения.

## Возможности

- каталоги фильмов: trending, popular, now playing и upcoming;
- каталоги сериалов: trending, popular, on the air и airing today;
- страницы деталей фильма и сериала, сезоны и эпизоды;
- поиск фильмов, сериалов и персон; каталог TMDB с URL-фильтрами и пагинацией;
- PostgreSQL-снапшоты медиа и TTL-кэш полных ответов TMDB;
- регистрация, вход, профиль и выход через серверные сессии;
- личное избранное и история посещённых страниц медиа;
- сохранение сводных и детальных данных медиа в PostgreSQL;
- локальная защита TMDB: singleflight, ограничение запросов и circuit breaker;
- единый frontend Media UI, front-controller и параметризованный Router.

## Стек

| Область | Технологии |
| --- | --- |
| Frontend | React 19, React Router 7, Vite 8, Axios |
| Backend | PHP 8.1+, Composer, PSR-4, собственный Router, PHP sessions |
| Database | PostgreSQL 16 |
| External API | TMDB API через `ContentSourceInterface` и `TmdbClient` |
| Tests | PHPUnit 11 |
| Code quality | PHP_CodeSniffer 3.13, ESLint |
| Local infrastructure | Docker Compose |

Стили frontend используют обычный CSS и централизованные CSS tokens; Tailwind
удалён. Предпочтительный способ организации стилей описан в заметке Obsidian
`01_Projects/GexusFilm/02_CodingStandards`.

## Архитектура

```text
React/Vite frontend
        │ HTTP / JSON
        ▼
public/index.php → Router → Controller → Service
                                      ├── Repository → PostgreSQL
                                      │                 └── movies snapshots / api_cache
                                      └── ContentSourceInterface → TmdbClient → TMDB
```

Основные принципы:

- `backend/public/index.php` — единая точка входа API;
- `Router` отвечает только за сопоставление HTTP-метода и пути;
- Controller принимает параметры и формирует транспортный ответ;
- Service содержит бизнес-правила и выбирает необходимые операции с PostgreSQL и
  внешним источником; Search/Discover получают актуальную выдачу через TMDB;
- Repository работает с PostgreSQL и не зависит от внешнего поискового сервиса;
- `ContentSourceInterface` скрывает конкретный внешний источник;
- PostgreSQL хранит media-снапшоты и полный TTL-кэш;
- Search/Discover не ограничиваются полнотой локальных `movies`;
- при недоступности PostgreSQL каталог/поиск продолжают обращаться к TMDB, если
  это позволяет конкретный сценарий;
- локальная защита TMDB не требует внешнего кэша и работает в пределах одного
  хоста.

### Будущая инфраструктура

Redis и Meilisearch намеренно исключены из текущего runtime, Compose, Composer и
переменных окружения. Вернуться к ним можно отдельными задачами после измерений
и появления сценариев, которые оправдывают усложнение:

- Redis — распределённый кэш, rate limit и auth-состояние при необходимости
  горизонтального масштабирования или пользовательских сессий;
- Meilisearch — полнотекстовый поиск и фасетные фильтры после подтверждения,
  что PostgreSQL-поиск перестал отвечать требованиям по скорости или качеству.

## Структура проекта

```text
.
├── backend/
│   ├── public/index.php           # front-controller
│   ├── src/
│   │   ├── Router.php             # HTTP-маршрутизация
│   │   ├── routes.php             # REST-маршруты
│   │   ├── TmdbClient.php         # клиент TMDB
│   │   ├── Service/               # бизнес-логика и ContentSourceInterface
│   │   ├── Repository/            # PostgreSQL и TTL-кэш
│   │   ├── Infrastructure/        # локальная защита TMDB
│   │   └── Http/Controllers/      # HTTP-контроллеры
│   ├── tests/                     # PHPUnit-тесты
│   ├── database.sql               # схема PostgreSQL
│   ├── composer.json              # PHP-зависимости и scripts
│   └── phpunit.xml
├── frontend/
│   ├── src/pages/                 # Home, Catalog, Search и Media
│   ├── src/components/            # общие Media-компоненты
│   ├── src/services/api.js        # единый Axios-клиент
│   └── package.json
├── docker-compose.yml             # только PostgreSQL
├── data/                          # локальные данные проекта
└── README.md
```

## Быстрый запуск

### Требования

- PHP 8.1+ с расширениями `pdo`, `pdo_pgsql`, `curl` и `mbstring`;
- Composer 2.x;
- Node.js 20.19+ или 22.12+ и npm;
- Docker и Docker Compose;
- API-ключ TMDB.

### 1. Настроить окружение

```bash
cp backend/.env.example backend/.env
cp .env.example .env
```

В Windows PowerShell:

```powershell
Copy-Item backend\.env.example backend\.env
Copy-Item .env.example .env
```

Укажите `TMDB_API_KEY` в `backend/.env`. Для локального Docker Compose
используются параметры PostgreSQL из примера:

```env
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=gexusfilm
DB_USERNAME=gexusfilm
DB_PASSWORD=gexusfilm-local-password
```

### 2. Подключить PostgreSQL

#### Вариант A: Docker Compose

```bash
docker compose up -d postgres
docker compose ps
```

Схема из `backend/database.sql` применяется автоматически при первом создании
Docker volume.

#### Вариант B: уже установленный PostgreSQL

Docker в этом сценарии не нужен. Создайте базу и пользователя в установленном
PostgreSQL (если они ещё не созданы). Например, подключитесь к PostgreSQL под
администратором и выполните:

```sql
CREATE USER gexusfilm WITH PASSWORD 'замените-на-сильный-пароль';
CREATE DATABASE gexusfilm OWNER gexusfilm;
```

Затем примените начальную схему проекта:

```bash
psql -h 127.0.0.1 -U gexusfilm -d gexusfilm -f backend/database.sql
```

Если PostgreSQL находится на другом сервере, замените `127.0.0.1` на его
hostname или IP. Команда `psql` попросит пароль пользователя PostgreSQL. Если
база и пользователь уже существуют, достаточно выполнить только команду `psql`.

Для существующей базы применяйте последующие изменения повторяемым runner-ом:

```powershell
composer --working-dir=backend migrate
```

Не редактируйте уже применённые migration-файлы в production. `database.sql`
содержит bootstrap-схему для новых установок; последовательность миграций хранится
в `backend/database/migrations/`.

В `backend/.env` укажите те же параметры подключения:

```env
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=gexusfilm
DB_USERNAME=gexusfilm
DB_PASSWORD=пароль-пользователя-postgresql
APP_ENV=development
SESSION_COOKIE_SECURE=false
CORS_ALLOWED_ORIGINS=
```

В production установите `APP_ENV=production`, `SESSION_COOKIE_SECURE=true` и задайте
`CORS_ALLOWED_ORIGINS` только для реальных origin frontend, если frontend и API
разнесены по origin. Не используйте wildcard CORS для credentials.

Для регистрации нужен SMTP-сервис с TLS или SSL: задайте `MAIL_HOST`, `MAIL_PORT`,
`MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` (`tls` или `ssl`) и
`MAIL_FROM_ADDRESS` в `backend/.env`. Без этих параметров backend не создаёт заявку.
Письма с кодом не содержат пароля; код действует 10 минут, повторная отправка
ограничена интервалом в 60 секунд.

В production также обязательна Cloudflare Turnstile: задайте в `backend/.env`
`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` и точные домены через
`TURNSTILE_ALLOWED_HOSTNAMES`. Тот же публичный site key задайте как
`VITE_TURNSTILE_SITE_KEY` в окружении сборки frontend. В development без этих
ключей капча отключена, но honeypot и IP rate limits остаются активны. Локальная
регистрация всё равно требует рабочую SMTP-конфигурацию.

Корневой `.env` в этом варианте не нужен: он используется только для подстановки
параметров Docker Compose.

### 3. Запустить backend

```bash
cd backend
composer install
php -S 127.0.0.1:8000 -t public public/index.php
```

`public/index.php` передаётся как router script PHP-сервера, чтобы REST-маршруты
работали без суффикса `.php`.

### 4. Запустить frontend

В новом терминале из корня проекта:

```bash
cd frontend
npm install
npm run dev
```

По умолчанию Vite проксирует `/api` на `http://localhost:8000`. Для другого
backend создайте файл `frontend/.env.local` (он не попадёт в Git):

```env
VITE_API_BASE_URL=http://localhost:8001
```

Значение — это только origin backend без завершающего `/`; frontend сам добавит
путь `/api`. Например, запрос уйдёт на `http://localhost:8001/api/movies/popular`.
После изменения env-файла перезапустите `npm run dev`. В качестве шаблона можно
скопировать `frontend/.env.example`.

В Windows PowerShell:

```powershell
Copy-Item frontend\.env.example frontend\.env.local
```

## Production

В production не используются `php -S` и `npm run dev`: это development-серверы.
Рекомендуемая схема для Linux-сервера — Nginx + PHP-FPM + собранный Vite
frontend:

```text
Browser → Nginx → frontend/dist
                 └── SPA fallback and /api/* → PHP-FPM → backend/public/index.php
                                                        ├── SEO HTML/robots.txt/sitemap.xml
                                                        ├── ContentSourceInterface → TMDB
                                                        └── PostgreSQL → snapshots / api_cache
```

### 1. Подготовить backend

На сервере создайте `backend/.env` с production-значениями и примените схему
PostgreSQL, как описано выше. Затем установите только production-зависимости:

```bash
cd /var/www/gexusfilm/backend
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
```

`backend/` не должен быть публичным document root. Публичной точкой входа API
остаётся только `backend/public/index.php` через PHP-FPM.

### 2. Собрать frontend

Для same-origin deployment, когда frontend и API находятся на одном домене,
`VITE_API_BASE_URL` не нужен: оставьте его пустым, и браузер будет обращаться к
`/api` на том же домене.

```bash
cd /var/www/gexusfilm/frontend
npm ci
npm run build
```

В production значение `VITE_API_BASE_URL` встраивается в JavaScript во время
сборки. Если API находится на отдельном домене, создайте перед сборкой
`frontend/.env.production.local`:

```env
VITE_API_BASE_URL=https://api.example.com
```

После изменения этого файла frontend нужно собрать заново. В runtime менять env
уже запущенного static build недостаточно.

### 3. Настроить Nginx

Пример server block для same-origin deployment (`example.com`). Путь к сокету
PHP-FPM замените на версию PHP, установленную на сервере:

```nginx
server {
    listen 80;
    server_name example.com;

    root /var/www/gexusfilm/frontend/dist;
    index index.html;

    location = / {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/gexusfilm/backend/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param DOCUMENT_ROOT /var/www/gexusfilm/backend/public;
        fastcgi_param REQUEST_URI $request_uri;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ^~ /api/ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/gexusfilm/backend/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param DOCUMENT_ROOT /var/www/gexusfilm/backend/public;
        fastcgi_param REQUEST_URI $request_uri;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location / {
        try_files $uri @gexusfilm_front_controller;
    }

    location @gexusfilm_front_controller {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/gexusfilm/backend/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param DOCUMENT_ROOT /var/www/gexusfilm/backend/public;
        fastcgi_param REQUEST_URI $request_uri;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
```

SPA routes MUST fall back to the PHP front controller instead of `index.html` so
direct visits to public media pages receive route-specific HTML/meta tags, 404
statuses, `robots.txt`, and `sitemap.xml`. Static asset paths continue to be
served directly from `frontend/dist`. Use the version-specific live Nginx example
in Obsidian `01_Projects/GexusFilm/08_ProductionDeployment.md` for deployment.

После проверки конфигурации включите и перезапустите сервисы:

```bash
sudo nginx -t
sudo systemctl enable --now php8.3-fpm nginx
sudo systemctl reload nginx
```

Для production настройте HTTPS (например, через Certbot), firewall и резервное
копирование PostgreSQL с хранением копии вне сервера и тестом восстановления.
Production deployment выполнен: HTTPS, Secure session cookie, CORS/proxy, миграции
и ежедневный PostgreSQL backup с проверенным восстановлением настроены. Остаются
финальный session/rate-limit review и e2e-in-CI; подробнее — заметки
Obsidian `Decisions` и `ProductBacklog`.

## API

Все endpoints возвращают JSON. Приватные маршруты требуют входа; изменяющие
cookie-auth запросы защищены CSRF-токеном из `GET /api/auth/csrf`.

| Endpoint | Назначение |
| --- | --- |
| `/api/movies/trending` | Трендовые фильмы |
| `/api/movies/popular` | Популярные фильмы |
| `/api/movies/now-playing` | Фильмы в кинотеатрах сейчас |
| `/api/movies/upcoming` | Предстоящие фильмы |
| `/api/movies/{id}` | Детали фильма |
| `/api/tv-shows/trending` | Трендовые сериалы |
| `/api/tv-shows/popular` | Популярные сериалы |
| `/api/tv-shows/on-the-air` | Сериалы в эфире |
| `/api/tv-shows/airing-today` | Сериалы, выходящие сегодня |
| `/api/tv-shows/{id}` | Детали сериала |
| `/api/tv-shows/{id}/season/{number}` | Сезон и эпизоды |
| `/api/trending?type=tv` | Общие тренды |
| `/api/genres?type=movie` | Жанры |
| `/api/search?q=matrix&type=movie` | Поиск |
| `/api/discover?type=movie&genre_id=28&page=1` | Подборка по фильтрам |
| `/api/health` | Состояние PostgreSQL/TMDB-контура |
| `GET /api/auth/csrf` | CSRF-токен и session cookie |
| `GET /api/auth/session` | Текущий пользователь или `user: null` |
| `POST /api/auth/register` | Регистрация (нейтральный ответ `202`) |
| `POST /api/auth/forgot-password` | Запрос кода сброса пароля (нейтральный ответ `202`) |
| `POST /api/auth/reset-password` | Сброс пароля по email-коду |
| `POST /api/auth/login` | Вход, серверная сессия |
| `POST /api/auth/logout` | Выход; требует CSRF |
| `GET /api/me` | Профиль текущего пользователя |
| `/api/me/favorites` | Чтение/добавление/удаление избранного |
| `GET /api/me/history` | Последние посещённые страницы медиа |
| `POST /api/me/history/{media_type}/{source_id}` | Запись посещения текущего медиа |
| `DELETE /api/me/history` | Очистка истории текущего пользователя |

`/api/search` и `/api/discover` получают актуальные результаты через
`ContentSourceInterface`/TMDB. PostgreSQL хранит media-снапшоты и полный TTL-кэш
ответов, но не ограничивает полноту поиска и каталога локальными записями.
Контракт сохраняет формат `page/results/total_pages/total_results`; детали и
параметры находятся в заметке Obsidian `01_Projects/GexusFilm/06_APIStandards`.

## Cookie consent

Необходимая session cookie нужна для входа и работает без отдельного согласия.
Согласие требуется только для новых записей избранного и истории посещений;
удаление уже сохранённых данных доступно без согласия. Выбор хранится в
`localStorage`; изменить его можно кнопкой «Настройки куки» в подвале. Проверка
выполняется на frontend; прямой вызов API её не заменяет и не считается
подтверждением согласия.

## Проверки

### Backend

```bash
cd backend
composer test
composer lint
composer audit
```

Или из корня:

```bash
composer --working-dir=backend test
composer --working-dir=backend lint
```

### Frontend

```bash
cd frontend
npm run lint
npm run build
```

## План развития

Каталог, поиск/discover, URL-фильтры, UI состояний и TMDB-пагинация реализованы.
Реализован первый сквозной этап аккаунтов и пользовательских сценариев: сессии,
email verification, восстановление пароля, избранное и история посещённых страниц.
Незавершённое: полноценная продакшен-настройка сессий/rate limit, e2e-in-CI и
UX-полировка мобильных/краевых состояний; см. [[ProductBacklog]] в Obsidian.

### Отложенная инфраструктура

- **Redis:** вернуть в план при необходимости распределённого кэша, auth-состояния
  или rate limit между несколькими backend-инстансами.
- **Meilisearch:** вернуть в план при доказанной недостаточной скорости/качестве
  PostgreSQL-поиска и готовой модели индексации.

### Дальнейший план

- CI/CD, мониторинг, резервные копии PostgreSQL, PWA, i18n и SEO;
- персоны, credits, videos, similar и рекомендации через `ContentSourceInterface`;
- AI-поиск, мульти-источник, социальные функции и монетизация — только после
  проверки ценности основного сценария.

## Конфигурация и безопасность

- не добавляйте `backend/.env`, `backend/vendor/`, `frontend/node_modules/` и
  локальные логи в Git;
- не размещайте TMDB API key во frontend;
- храните секреты только в переменных окружения или secret manager;
- не отключайте TLS-проверку TMDB;
- замените локальные пароли PostgreSQL перед production;
- `docker compose down -v` удаляет named volume PostgreSQL и может уничтожить
  локальные данные.

## Документация

Источником проектного бэклога и истории является Obsidian-проект GexusFilm:

- `ProductBacklog` — приоритеты, зависимости и критерии готовности;
- `TODO` — текущие шаги и проверенный технический контекст;
- `Roadmap` — этапы и release gates;
- `Changelog` / `Decisions` — история и rationale;
- `05_Architecture`, `06_APIStandards`, `07_DatabaseDesign` — текущие технические контракты.

## Лицензия

Проект находится в разработке. Лицензия для публичного использования пока не
определена.
