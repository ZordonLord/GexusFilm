<p align="center">
  <img src="frontend/public/gexusfilm-logo-assets/gexusfilm-original-bg-800.png" alt="GexusFilm" width="160">
</p>

<h1 align="center">GexusFilm</h1>

<p align="center">
  Каталог фильмов и сериалов с поиском, подборками, избранным и комментариями.
</p>

<p align="center">
  <a href="https://gexusfilm.net"><b>Открыть сайт</b></a> ·
  <a href="https://gexusfilm.net/movies">Фильмы</a> ·
  <a href="https://gexusfilm.net/tv">Сериалы</a> ·
  <a href="https://gexusfilm.net/search">Поиск</a>
</p>

<p align="center">
  <a href="https://gexusfilm.net">
    <img src="docs/screenshots/home.png" alt="GexusFilm — главная страница" width="900">
  </a>
</p>

<p align="center">
  <a href="https://gexusfilm.net/movie/105">
    <img src="docs/screenshots/movie.png" alt="GexusFilm — страница фильма" width="580">
  </a>
  <a href="https://gexusfilm.net">
    <img src="docs/screenshots/home-mobile.png" alt="GexusFilm на телефоне" width="220">
  </a>
</p>

<p align="center">
  <sub>Скриншоты с <a href="https://gexusfilm.net">gexusfilm.net</a></sub>
</p>

## О проекте

GexusFilm помогает быстро найти фильм или сериал, изучить описание, актёров и
доступные источники просмотра, сохранить интересное в избранное и обсудить его
в комментариях.

Сайт: **[gexusfilm.net](https://gexusfilm.net)**

Frontend написан на React и Vite, API — на PHP, данные хранятся в PostgreSQL,
каталог и изображения приходят из TMDB. Интерфейс и контент — на русском языке.

## Возможности

- тренды, популярные, новые и ожидаемые фильмы и сериалы;
- поиск по фильмам, сериалам и персонам;
- каталог с жанрами, годами, рейтингами, страной и сортировкой;
- страницы фильмов и сериалов: описание, актёры, сезоны, эпизоды, трейлеры и кадры;
- регистрация, вход, профиль и восстановление пароля;
- избранное, статусы просмотра и история посещённых страниц;
- «Посмотреть позже», оценки в 5 звёзд и прогресс просмотренных эпизодов;
- страницы персон с биографией и фильмографией;
- настройки профиля и комментарии;
- адаптивный интерфейс для компьютеров и телефонов.

## Стек

| Область | Технологии |
| --- | --- |
| Frontend | React 19, React Router 7, Vite 8, Axios |
| Backend | PHP 8.1+, Composer, собственный Router, PHP sessions |
| База данных | PostgreSQL 16 |
| Внешние данные | TMDB API через `ContentSourceInterface` |
| Тесты | PHPUnit 11, `node --test`, GitHub Actions |
| Качество кода | PHP_CodeSniffer, ESLint, `composer audit` |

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

Укажите `TMDB_API_KEY` и параметры PostgreSQL в `backend/.env`.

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

Для регистрации нужны SMTP и Cloudflare Turnstile. В development капча может
быть отключена, но для полноценной проверки аккаунтов задайте переменные из
`backend/.env.example`.

## Production

Production-версия доступна на **[gexusfilm.net](https://gexusfilm.net)**.

Схема: Nginx + PHP-FPM + собранный Vite frontend + PostgreSQL. Публичная точка
входа API — `backend/public/index.php`; статика frontend — `frontend/dist`.

```bash
composer --working-dir=backend install --no-dev --optimize-autoloader
npm --prefix frontend ci
npm --prefix frontend run build
```

Для production включите HTTPS, `APP_ENV=production`,
`SESSION_COOKIE_SECURE=true` и явный `CORS_ALLOWED_ORIGINS`.

## API

Все ответы — JSON. Приватные маршруты требуют входа, изменяющие запросы — CSRF.

| Метод | Endpoint | Назначение |
| --- | --- | --- |
| GET | [`/api/health`](https://gexusfilm.net/api/health) | Состояние API |
| GET | [`/api/ready`](https://gexusfilm.net/api/ready) | Готовность API и PostgreSQL |
| GET | [`/api/movies/trending`](https://gexusfilm.net/api/movies/trending) | Трендовые фильмы |
| GET | [`/api/tv-shows/trending`](https://gexusfilm.net/api/tv-shows/trending) | Трендовые сериалы |
| GET | `/api/search?q=matrix` | Поиск |
| GET | `/api/discover?type=movie&genre_id=28` | Каталог с фильтрами |
| GET | `/api/movies/{id}` | Детали фильма |
| POST | `/api/auth/login` | Вход |
| GET | `/api/me/favorites` | Избранное пользователя |
| GET | `/api/me/watch-later` | Список «Посмотреть позже» |
| GET | `/api/media/{type}/{id}/ratings` | Средняя оценка и число голосов |
| GET | `/api/me/progress/{type}/{id}` | Прогресс эпизодов сериала |
| GET | `/api/people/{id}` | Персона и фильмография |

Полный список маршрутов — в `backend/src/routes.php`.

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

GitHub Actions запускает эти проверки, browser E2E и HTTP smoke при push и pull request.
Browser E2E использует Playwright Test с mock API: критические страницы и действия
проверяются в Chromium desktop и Pixel 5 без production-записей и внешнего TMDB.
Отдельный workflow `Uptime` каждые 15 минут проверяет `/api/health`,
`/api/ready` и главную страницу на production. На сервере
`gexusfilm-healthcheck.timer` каждые 5 минут проверяет сервисы, диск, RAM,
PHP-FPM, 5xx, upstream/TMDB и `api_cache`; алерты уходят на `OPS_ALERT_EMAIL`.
Истёкшие записи `api_cache` удаляются пакетно командой
`php backend/bin/cache-prune.php` по `gexusfilm-cache-prune.timer` каждый час;
та же задача удаляет файлы `singleflight-*` старше часа из каталога TMDB-координации.

## Структура

```text
.
├── backend/
│   ├── public/index.php        # точка входа API
│   ├── src/                    # Router, controllers, services, repositories
│   ├── tests/                  # PHPUnit
│   ├── database.sql            # схема для новой базы
│   └── database/migrations/    # версионированные миграции
├── frontend/
│   ├── src/pages/              # страницы приложения
│   ├── src/components/         # общие компоненты
│   └── public/                 # логотип и статические файлы
├── docs/screenshots/           # скриншоты для README
└── docker-compose.yml          # PostgreSQL для локальной разработки
```

## Ссылки

- Сайт: [gexusfilm.net](https://gexusfilm.net)
- Фильмы: [gexusfilm.net/movies](https://gexusfilm.net/movies)
- Сериалы: [gexusfilm.net/tv](https://gexusfilm.net/tv)
- Поиск: [gexusfilm.net/search](https://gexusfilm.net/search)
- Состояние API: [gexusfilm.net/api/health](https://gexusfilm.net/api/health)

## Лицензия

Проект находится в разработке. Лицензия для публичного использования пока не
определена.

Данные и изображения предоставлены [TMDB](https://www.themoviedb.org/).
This product uses the TMDB API but is not endorsed or certified by TMDB.
