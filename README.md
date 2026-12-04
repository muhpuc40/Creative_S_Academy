## Creative S Academy — API + admin panel

Laravel 12 (PHP 8.2). One project serves two things:

- **API** for the student website (`/api/v1/...`, Sanctum tokens) — api.creativesacademy.com
- **Admin panel** (Blade + Alpine.js + Tailwind v4, session login) — admin.creativesacademy.com

The student website is a separate Next.js project.

### Run it locally (XAMPP)

```bash
composer install
npm install
cp .env.example .env          # set DB_*, then:
php artisan key:generate
php artisan migrate:fresh --seed
php artisan storage:link
npm run build                 # or `npm run dev` while working on admin views
```

Keep these running while you work (or use `composer run dev`, which starts all of them):

```bash
php artisan serve             # http://127.0.0.1:8000
php artisan queue:work        # joins uploaded pieces (chunkit), sends SMS / email / browser notifications
php artisan schedule:work     # order expiry, upload cleanup, access-ending reminders, pruning
```

Once per server: `php artisan push:vapid-keys` (browser notification keys; never change them later).

### Rules of this project

- No Redis: cache, sessions and queue use files / the database (`CACHE_STORE=file`).
- Pre-launch, a table change edits its existing migration, then `php artisan migrate:fresh --seed`.
- Every throttle has its own name (third value, e.g. `throttle:5,1,register`).
- A controller method under a `v1/{type}/...` route names `string $type` in its signature, even
  when unused (otherwise Laravel passes route values by position).
- Uploaded files (course content, assignments, exam answers, submissions) live on the private
  `local` disk and are only served through signed / checked routes.
- Large uploads go through the `muhpuc40/chunkit` package in 10 MiB pieces: admins use its own
  `/chunkit` routes, students use `/api/v1/student/uploads` (see `config/chunkit.php`).

### Production

`APP_ENV=production`, `APP_DEBUG=false`, MySQL, HTTPS, `php artisan optimize`, a supervisor for
`queue:work`, cron `* * * * * php artisan schedule:run`, backups of the database and `storage/app`.
php.ini `upload_max_filesize` / `post_max_size` >= 16M; nginx `client_max_body_size 16m`.
