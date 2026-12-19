# Deploying Holdfast on Laravel Forge

Holdfast is one Laravel app plus one websocket server (Reverb). Reverb only announces "game X is now at version N"; every page then fetches its own private view over HTTP, and a 15-second poll covers a dropped socket. So a Reverb outage degrades the game to slower updates; it does not break it.

## 1. Site

- PHP 8.4, Nginx. Web directory `/public`. Create the site, then install the repository with a branch deploy.
- **Database:** SQLite is fine for a small group (one file, no setup). Create `database/database.sqlite` on the server, set `DB_CONNECTION=sqlite` and leave `DB_DATABASE` unset (defaults to that file). Use MySQL instead if many games run at once: SQLite takes a write lock per save.
- **Sessions, cache, queue** use the database (`SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`). Broadcasts are sent immediately (`ShouldBroadcastNow`), so no queue worker is needed for play.

## 2. Environment

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your.domain
APP_KEY=            # php artisan key:generate --show

SESSION_SECURE_COOKIE=true
HOLDFAST_BOT_DELAY_MS=1500

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=      # any numbers
REVERB_APP_KEY=     # any random string
REVERB_APP_SECRET=  # any random string
REVERB_HOST=your.domain
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
REVERB_ALLOWED_ORIGINS=https://your.domain

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

The `VITE_*` values are baked into the JavaScript at build time, so set them **before** the first deploy and redeploy after changing them.

## 3. Reverb

Forge can run Reverb for the site (the Reverb option on the site's application settings: it starts the daemon and adds the Nginx proxy). If you set it up by hand instead:

- A daemon (Forge → Daemons) running `php artisan reverb:start` in the site directory, restarted on every deploy with `php artisan reverb:restart`.
- An Nginx location that proxies the websocket path to port 8080 with the upgrade headers:

```
location /app {
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Scheme $scheme;
    proxy_set_header SERVER_PORT $server_port;
    proxy_set_header REMOTE_ADDR $remote_addr;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_pass http://0.0.0.0:8080;
}
location /apps { proxy_pass http://0.0.0.0:8080; proxy_set_header Host $http_host; }
```

Raise the system open-files limit if you ever expect hundreds of simultaneous viewers.

## 4. Deploy script

```
cd $FORGE_SITE_PATH
git pull origin $FORGE_SITE_BRANCH

$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci
npm run build

( flock -w 10 9 || exit 1
    echo 'Restarting FPM...'; sudo -S service $FORGE_PHP_FPM reload ) 9>/tmp/fpmlock

$FORGE_PHP artisan migrate --force
$FORGE_PHP artisan optimize
$FORGE_PHP artisan reverb:restart
```

`npm ci` needs Node 20+ on the server (Forge installs it). A migration runs on every deploy: this release adds `games.deploy_choice` and `games.deploy`.

## 5. After the first deploy

1. Open the site over https and start a practice match: the board, the bot's moves and the log should all update without a refresh.
2. In the browser console, a websocket to `wss://your.domain/app/...` should be open. If it is not, the game still plays through the 15-second poll: check the Nginx proxy and the `VITE_REVERB_*` values.
3. Open a match from a second device with its **watch link** to confirm spectators see no hands.

## 6. Backups

- SQLite: schedule a nightly `sqlite3 database/database.sqlite ".backup '/home/forge/backups/holdfast-$(date +%F).sqlite'"` (Forge scheduler) and copy it off the server. With MySQL, use Forge's database backups.
- Matches are small. Finished games can be deleted after a while if the table grows.

## 7. Things to watch

- `throttle` limits are per IP (create 20/min, actions 240/min, bot step 900/min). Behind Forge's Nginx the client IP is correct as long as `TrustProxies` is not widened; check `bootstrap/app.php` if a load balancer is added later.
- Rejoin links are passwords for a seat. They are only shown to their owner.
- Regenerate `resources/game/draft_ratings.json` after changing cards or bots (`php artisan holdfast:simulate --games=13000 --map=mixed --ratings=resources/game/draft_ratings.json`); it is just a data file, no migration.

## Slow-paced (asynchronous) games

Games created with a Daily or Relaxed pace give each decision 24 or 72 hours. Two things need to be running on the server:

- **The scheduler**: add the Forge scheduler (or a cron entry `* * * * * cd /path/to/site && php artisan schedule:run`). It runs `holdfast:async-tick` every five minutes, which plays on for anyone whose clock has run out (an easy bot takes the rest of that turn, or the answer).
- **Mail**: signed-in players get an email when it is their move (`App\Notifications\YourTurn`). Set `MAIL_MAILER` and the `MAIL_*` settings; with the default `log` mailer the emails only appear in the log.

### Monitoring

`GET /health` returns JSON and a 503 when it matters: while slow games exist, it fails if the scheduler has not run `holdfast:async-tick` in 15 minutes or a game is more than 15 minutes past its deadline. Point an uptime monitor (Forge's, or any free one) at it alongside Laravel's own `/up`. Set `LOG_STACK=daily` and `LOG_LEVEL=warning` (the default `single` file at `debug` grows without limit and buries real errors), `LOG_CHANNEL` and a mail address for errors, or add an error tracker such as Sentry, so a failure in the autopilot is not silent.

## After upgrading Laravel or Inertia

Compiled Blade views are cached. After the Inertia 3 upgrade a stale cache still renders the old page markup (Inertia 3 sends the first page in a `<script data-page>` tag, not a `data-page` attribute), and the whole site fails to start in the browser. The deploy script must clear it: `php artisan view:clear` (or `php artisan optimize:clear`) after `composer install`. Laravel 13 needs PHP 8.3 or later (the server runs 8.4).

## Live game server (`/live` and `/delve`, optional)

The arena (`/live`) and the dungeon crawler (`/delve`) are not served by Laravel: they talk to a second long-running process, `php artisan live:serve`
(ReactPHP, plain websockets), beside Reverb. **Merging the code does not start it.** If a page sits on "Connecting…", the browser cannot reach this
process.

1. **Daemon (Forge → Daemons):** command `php artisan live:serve`, directory the app's current release, user `forge`. It listens on `LIVE_PORT`
   (default 8090). Restart it on every deploy (add it to the deploy script) and expect a restart to end every live room: rooms are in memory.
2. **Make it reachable.** Either:
    - open TCP `LIVE_PORT` in the firewall; the page then uses `ws://<host>:8090`. This only works on a plain-HTTP site: an HTTPS page cannot open `ws://`
      (mixed content, the connection is blocked and the page just keeps saying "Connecting…"); or
    - proxy a path of the site to it (the right way on HTTPS), in the site's nginx config, as for Reverb:

        ```nginx
        location /live-ws {
            proxy_pass http://127.0.0.1:8090;
            proxy_http_version 1.1;
            proxy_set_header Upgrade $http_upgrade;
            proxy_set_header Connection "Upgrade";
            proxy_set_header Host $host;
            proxy_read_timeout 3600s;
        }
        ```

        and set `LIVE_URL=wss://your.domain/live-ws` in `.env` (then `php artisan config:clear`, or redeploy).
3. `LIVE_ENABLED=false` hides both pages. Other variables: `LIVE_HOST` (default `0.0.0.0`; use `127.0.0.1` when proxying), `LIVE_PORT`.

**Checking it:** on the server `ss -ltn | grep 8090` shows the listener; `php artisan live:serve` in a terminal prints errors; in the browser the console shows a
mixed-content or failed-handshake error when the socket cannot open. `GET /health` does not cover this process yet.

Capacity is about 1,000 connections a process unless `ext-ev`, `ext-event` or `ext-uv` is installed (`stream_select` limit); measurements and next
steps are in `docs/LIVE.md`.

## Admin section

After deploying, run `php artisan migrate --force`, then make the first administrator from the server: `php artisan holdfast:admin you@example.com` (the account must already exist; `--list` shows the administrators, `--revoke` takes it away). They get an Admin link in the header and `/admin`. The System page reads the scheduler's heartbeats and the live game server's report, so it shows those as failing until the Forge scheduler (`php artisan schedule:run` every minute) and the `live:serve` daemon are running.
