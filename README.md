# Holdfast

A virtual tabletop for a sci-fi hex-territory card game. Laravel 12, Inertia/Vue 3, Reverb, SQLite, with a server-authoritative PHP engine in `app/Game`.

```
composer install && npm ci
cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate
composer dev   # or: php artisan serve, npm run dev, php artisan reverb:start
./vendor/bin/pest
```

Docs: `CLAUDE.md` (design rules), `docs/DEPLOY-FORGE.md` (hosting), `docs/ART.md` (artwork), `e2e/README.md` (browser tests).
