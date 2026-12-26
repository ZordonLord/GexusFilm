<p align="center">
  <a href="https://gexusfilm.net">
    <img src="frontend/public/gexusfilm-logo-assets/gexusfilm-original-bg-800.png" alt="GexusFilm" width="380">
  </a>
</p>

<h1 align="center">GexusFilm</h1>

<p align="center">
  <b>Русскоязычный каталог фильмов и сериалов:</b> поиск, подборки, подробные страницы,<br>
  личные списки, оценки, прогресс эпизодов и комментарии.
</p>

<p align="center">
  <a href="https://github.com/ZordonLord/GexusFilm/actions/workflows/ci.yml">
    <img src="https://github.com/ZordonLord/GexusFilm/actions/workflows/ci.yml/badge.svg?branch=master" alt="CI">
  </a>
  <img src="https://img.shields.io/badge/React-19-61DAFB?style=flat-square&logo=react&logoColor=white" alt="React 19">
  <img src="https://img.shields.io/badge/Vite-8-646CFF?style=flat-square&logo=vite&logoColor=white" alt="Vite 8">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/PostgreSQL-16-4169E1?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL 16">
  <img src="https://img.shields.io/badge/TMDB-API-01B4E4?style=flat-square&logo=themoviedb&logoColor=white" alt="TMDB API">
</p>

<p align="center">
  <a href="https://gexusfilm.net"><b>Открыть сайт</b></a> ·
  <a href="https://gexusfilm.net/movies">Фильмы</a> ·
  <a href="https://gexusfilm.net/tv">Сериалы</a> ·
  <a href="https://gexusfilm.net/discover">Подборки</a> ·
  <a href="https://gexusfilm.net/search">Поиск</a>
</p>

<p align="center">
  <a href="https://gexusfilm.net/movies?sort_by=popularity.desc">
    <img src="docs/screenshots/catalog.jpg" alt="GexusFilm — каталог фильмов" width="920">
  </a>
</p>

<p align="center">
  <sub>Живой сайт: <a href="https://gexusfilm.net">gexusfilm.net</a> · скриншоты с production-версии</sub>
</p>

## О проекте

**GexusFilm** помогает быстро найти фильм или сериал, изучить описание, актёров,
рейтинги и официальные источники просмотра, сохранить интересное в личные списки
и обсудить в комментариях.

Проект построен вокруг легального каталога-навигатора: метаданные, постеры и
доступность просмотра приходят из **TMDB API**, а плееры, торренты и пиратские
источники не используются. Интерфейс и контент — на русском языке; в каталоге
скрываются тайтлы без русского названия, а поиск остаётся без ограничений.

Сайт: **[gexusfilm.net](https://gexusfilm.net)**

## Возможности

- **Каталог и поиск** — тренды за день и неделю, популярные, топ, новинки,
  ожидаемые фильмы и сериалы, подборки, поиск по фильмам, сериалам и персонам.
- **Фильтры каталога** — жанры, годы, рейтинг, страна, сортировка, русские
  релизы, диапазон дат; сетка или список, настраиваемое число карточек.
- **Страницы медиа** — описание, постеры и кадры, трейлеры, рейтинг TMDB и
  пользовательский рейтинг GexusFilm, съёмочная группа, актёры, сезоны и
  эпизоды, коллекции, официальные источники просмотра.
- **Сериалы** — карточка «Эпизоды» с последней вышедшей и следующей серией,
  прогресс просмотра по эпизодам.
- **Аккаунт** — регистрация, подтверждение почты, вход, сброс пароля, профиль,
  настройки, удаление аккаунта; постоянный вход на 30 дней.
- **Личная библиотека** — избранное, списки «Посмотреть позже» со статусами,
  оценки в 5 звёзд, история посещённых страниц.
- **Комментарии** — обсуждения на страницах медиа с модерацией, ограничениями
  частоты и защитой Cloudflare Turnstile.
- **Письма** — брендированные HTML-письма с логотипом, кодом, кнопками и
  deep links на нужный шаг авторизации, с plain-text альтернативой.
- **Интерфейс** — тёмная адаптивная тема для компьютеров и телефонов, скелетоны
  загрузки, SEO-оболочка и critical CSS для быстрого первого экрана.

## Скриншоты

<table>
  <tr>
    <td width="50%" align="center">
      <a href="https://gexusfilm.net"><img src="docs/screenshots/home.jpg" alt="Главная страница GexusFilm" width="100%"></a>
      <br><sub>Главная</sub>
    </td>
    <td width="50%" align="center">
      <a href="https://gexusfilm.net/movie/550-fight_club_1999"><img src="docs/screenshots/movie.jpg" alt="Страница фильма GexusFilm" width="100%"></a>
      <br><sub>Страница фильма</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <a href="https://gexusfilm.net/tv/1399-game_of_thrones_2011"><img src="docs/screenshots/series.jpg" alt="Страница сериала GexusFilm" width="100%"></a>
      <br><sub>Страница сериала</sub>
    </td>
    <td width="50%" align="center">
      <a href="https://gexusfilm.net"><img src="docs/screenshots/home-mobile.jpg" alt="GexusFilm на телефоне" width="230"></a>
      <br><sub>Мобильная версия</sub>
    </td>
  </tr>
</table>

## Стек

| Слой | Технологии |
| --- | --- |
| Frontend | React 19, React Router 7, Vite 8, Axios, CSS |
| Backend | PHP 8.1+, Composer, собственный Router, PDO, PHP sessions |
| База данных | PostgreSQL 16: пользователи, библиотека, комментарии, `api_cache`, `email_outbox`, `remember_tokens` |
| Внешние данные | TMDB API через `ContentSourceInterface`, изображения через same-origin `/tmdb-image/` |
| Почта | PHPMailer, SMTP, HTML + plain-text шаблоны, очередь `email_outbox` и `mail-worker` |
| Защита | CSRF, rate limiting, Cloudflare Turnstile, хеширование паролей, HttpOnly/Secure cookies |
| SSR и SEO | `SiteRenderer`, critical CSS, JSON-LD, Open Graph, sitemap, robots |
| Тесты | PHPUnit 11, `node --test`, Playwright Test (Chromium desktop + mobile), GitHub Actions |
| Качество | PHP_CodeSniffer, ESLint, `composer audit`, `npm audit` |
| Инфраструктура | Nginx + PHP-FPM, systemd timers для почты, очистки кэша, healthcheck и backup |

## Архитектура

```mermaid
flowchart LR
    Browser[Браузер] --> Nginx[Nginx]
    Nginx --> Frontend[React SPA + SSR-оболочка]
    Nginx --> API[PHP-FPM API]
    API --> DB[(PostgreSQL)]
    API --> TMDB[TMDB API]
    API --> Outbox[(email_outbox)]
    Worker[mail-worker] --> Outbox
    Worker --> SMTP[SMTP]
    Timers[systemd timers] --> DB
```

- **Frontend** — SPA на React; индексируемые страницы получают серверную
  SEO-оболочку, inline critical CSS и загружают основной CSS без блокировки
  первого рендера. React монтируется после загрузки стилей и данных страницы.
- **Backend** — тонкие контроллеры, сервисы и репозитории; каталог `/api/discover`
  фильтрует тайтлы без русского названия, поиск `/api/search` не фильтруется.
- **Auth** — короткая PHP-сессия + долгоживущий remember-токен в БД (хранится
  только SHA-256 хэш), отзываемый через `session_version` при смене пароля и
  админ-отзыве сессий.
- **Почта** — письма ставятся в `email_outbox`, отправляются отдельным
  воркером и содержат HTML-версию с inline-логотипом и plain-text альтернативу.
- **Кэш и устойчивость** — TTL-кэш ответов TMDB в PostgreSQL, singleflight и
  circuit breaker для внешнего источника, rate limiting и health/ready-эндпоинты.

## Быстрый старт

### Требования

- PHP 8.1+ с расширениями `pdo`, `pdo_pgsql`, `curl` и `mbstring`;
- Composer 2.x;
- Node.js 20.19+ или 22.12+;
- PostgreSQL 16 или Docker;
- API-ключ TMDB.

### 1. Настройте окружение

```bash
cp backend/.env.example backend/.env
cp .env.example .env
```

В Windows PowerShell:

```powershell
Copy-Item backend\.env.example backend\.env
Copy-Item .env.example .env
```

Укажите `TMDB_API_KEY` и параметры PostgreSQL в `backend/.env`. Для production
также задайте `APP_URL`, SMTP (`MAIL_*`), Cloudflare Turnstile (`TURNSTILE_*`),
`CORS_ALLOWED_ORIGINS` и `SESSION_COOKIE_SECURE=true`.

### 2. Запустите PostgreSQL

```bash
docker compose up -d postgres
```

Схема из `backend/database.sql` применяется автоматически при первом создании
volume. Для существующей базы используйте миграции:

```bash
composer --working-dir=backend migrate
```

### 3. Запустите backend

```bash
cd backend
composer install
php -S 127.0.0.1:8000 -t public public/index.php
```

### 4. Запустите frontend

```bash
cd frontend
npm install
npm run dev
```

Vite откроет приложение на `http://localhost:5173` и проксирует `/api` на
`http://localhost:8000`.

Для регистрации и писем нужны SMTP и Cloudflare Turnstile; в development капча
может быть отключена, а почта без SMTP сохраняется в `email_outbox`. Для
отправки писем запустите воркер:

```bash
php backend/bin/mail-worker.php
```

## Production

Production-версия доступна на **[gexusfilm.net](https://gexusfilm.net)**.

Схема: Nginx + PHP-FPM + собранный Vite frontend + PostgreSQL. Публичная точка
входа API — `backend/public/index.php`; статика frontend — `frontend/dist`.

```bash
composer --working-dir=backend install --no-dev --optimize-autoloader
npm --prefix frontend ci
npm --prefix frontend run build
```

Фоновые задачи: `mail-worker` (очередь писем), `cache-prune` (истёкший кэш,
singleflight-файлы и просроченные remember-токены), healthcheck и backup по
systemd timers.

## API

Все ответы — JSON. Приватные маршруты требуют входа, изменяющие запросы — CSRF.
Полный список маршрутов — в `backend/src/routes.php`.

| Метод | Endpoint | Назначение |
| --- | --- | --- |
| GET | [`/api/health`](https://gexusfilm.net/api/health) | Состояние API |
| GET | [`/api/ready`](https://gexusfilm.net/api/ready) | Готовность API и PostgreSQL |
| GET | [`/api/movies/trending`](https://gexusfilm.net/api/movies/trending) | Трендовые фильмы |
| GET | [`/api/tv-shows/trending`](https://gexusfilm.net/api/tv-shows/trending) | Трендовые сериалы |
| GET | `/api/search?q=matrix` | Поиск фильмов, сериалов и персон |
| GET | `/api/discover?type=movie&genre_id=28` | Каталог с фильтрами |
| GET | `/api/movies/{id}` | Детали фильма |
| GET | `/api/tv-shows/{id}` | Детали сериала и эпизоды |
| GET | `/api/people/{id}` | Персона и фильмография |
| GET | `/api/auth/session` | Текущий пользователь |
| GET | `/api/auth/csrf` | CSRF-токен |
| POST | `/api/auth/register` | Регистрация |
| POST | `/api/auth/verify-email` | Подтверждение почты кодом |
| POST | `/api/auth/resend-verification` | Повторная отправка кода |
| POST | `/api/auth/login` | Вход |
| POST | `/api/auth/forgot-password` | Запрос кода сброса пароля |
| POST | `/api/auth/reset-password` | Сброс пароля |
| GET | `/api/me/favorites` | Избранное пользователя |
| GET | `/api/me/watch-later` | Список «Посмотреть позже» |
| GET | `/api/me/history` | История посещений |
| GET | `/api/media/{type}/{id}/ratings` | Средняя оценка и число голосов |
| GET | `/api/me/progress/{type}/{id}` | Прогресс эпизодов сериала |
| GET | `/api/media/{type}/{id}/comments` | Комментарии к медиа |

## Проверки

```bash
composer --working-dir=backend test
composer --working-dir=backend lint
composer --working-dir=backend audit

npm --prefix frontend run lint
npm --prefix frontend test
npm --prefix frontend run build
npm --prefix frontend run e2e
npm --prefix frontend audit --omit=dev --audit-level=high
```

GitHub Actions запускает эти проверки, browser E2E и HTTP smoke при push и pull
request. Browser E2E использует Playwright Test с mock API: критические страницы
и действия проверяются в Chromium desktop и Pixel 5 без production-записей и
внешнего TMDB. Отдельный workflow `Uptime` каждые 15 минут проверяет
`/api/health`, `/api/ready` и главную страницу на production.

## Структура

```text
.
├── backend/
│   ├── bin/                    # mail-worker.php, cache-prune.php, migrate.php
│   ├── public/index.php        # точка входа API
│   ├── src/
│   │   ├── Http/               # controllers, middleware, AuthSession
│   │   ├── Service/            # бизнес-логика и TMDB-сервисы
│   │   ├── Repository/         # доступ к PostgreSQL
│   │   ├── Infrastructure/     # Mail, Backup, Resilience
│   │   └── Seo/                # SSR-оболочка и метаданные
│   ├── tests/                  # PHPUnit
│   ├── database.sql            # схема для новой базы
│   └── database/migrations/    # версионированные миграции
├── frontend/
│   ├── src/pages/              # страницы приложения
│   ├── src/components/         # общие компоненты
│   ├── src/contexts/           # Auth и пользовательские состояния
│   ├── src/services/           # API-клиент
│   ├── src/styles/             # темы, critical CSS, стили
│   ├── e2e/                    # Playwright Test
│   └── public/                 # логотипы и статические файлы
├── docs/screenshots/           # скриншоты для README
├── deploy/production/          # примеры unit-файлов и скриптов
└── docker-compose.yml          # PostgreSQL для локальной разработки
```

## Ссылки

- Сайт: [gexusfilm.net](https://gexusfilm.net)
- Фильмы: [gexusfilm.net/movies](https://gexusfilm.net/movies)
- Сериалы: [gexusfilm.net/tv](https://gexusfilm.net/tv)
- Подборки: [gexusfilm.net/discover](https://gexusfilm.net/discover)
- Поиск: [gexusfilm.net/search](https://gexusfilm.net/search)
- Состояние API: [gexusfilm.net/api/health](https://gexusfilm.net/api/health)

## Лицензия

Проект находится в активной разработке. Лицензия для публичного использования
пока не определена.

Данные и изображения предоставлены [TMDB](https://www.themoviedb.org/).
This product uses the TMDB API but is not endorsed or certified by TMDB.
