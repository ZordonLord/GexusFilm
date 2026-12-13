# GexusFilm Frontend

React/Vite frontend проекта GexusFilm. Основное описание архитектуры, настройки
окружения и локального/production-запуска находится в корневом [`README.md`](../README.md).

## Команды

Из каталога `frontend/`:

```bash
npm install
npm run dev
npm test
npm run lint
npm run build
npm run e2e
npm audit --omit=dev --audit-level=high
```

`npm run e2e` собирает production-бандл, поднимает `vite preview` на
`127.0.0.1:4173` и запускает Playwright Test с mock API. Для локального запуска
нужен установленный Chromium: `npx playwright install chromium`.

Vite в dev-режиме проксирует `/api` на локальный backend. Не размещайте TMDB
credentials или другие секреты в `VITE_*`: переменные Vite встраиваются в
публичный клиентский bundle.