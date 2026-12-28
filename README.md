# BeuniqueS2

Car wash CRM and staff app. Laravel (PHP 8.3) and MySQL on the server, React in the browser.

| Address | For |
| --- | --- |
| `/` | Landing page about the CRM. After login, the CRM for owner, manager and front desk |
| `/login` | CRM login |
| `/staff` | Staff app. Open it on a phone and choose "Add to Home screen" |
| `/book` | Customers book a slot |
| `/b/...` | Customer's own page: status, photos, bill, rating. The link goes out on WhatsApp |
| `/tv` | Job board for a screen in the shop |

## Run it on your computer

Needs PHP 8.3, Composer, Node 22 and MySQL 8 or MariaDB 10.11.

```sh
cp .env.example .env          # fill DB_*, OWNER_MOBILE and OWNER_PASSWORD
composer install && npm install
php artisan key:generate
php artisan migrate --seed    # SEED_DEMO=true also adds sample data
npm run build
php artisan serve
```

Tests use their own database, `aquashine_test` (see `phpunit.xml`): `php artisan test`

## Put it on shared hosting

The server needs PHP 8.3 with `pdo_mysql`, `gd`, `intl`, `mbstring` and `zip`, a MySQL database and cron. It does not need Node.

1. On your computer run `sh scripts/make-release.sh`. It makes `release/aquashine.zip`.
2. Upload and extract the zip outside `public_html`, then point the domain at its `public` folder. If the host can't do that, extract it into the domain's folder; the `.htaccess` there sends every request to `public`.
3. Copy `.env.example` to `.env` and set:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`
   - `SESSION_SECURE_COOKIE=true`
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - `OWNER_NAME`, `OWNER_MOBILE`, `OWNER_PASSWORD` for the first login
   - `MAIL_*` if bills should go out by email
4. In the host's terminal, inside the folder:

   ```sh
   php artisan key:generate
   php artisan migrate --seed --force
   php artisan optimize
   ```

   Without a terminal, run each line once as a cron job.
5. Add a cron job that runs every minute. It sends the daily reminders at 9:30 AM.

   ```
   * * * * * cd /home/USER/aquashine && php artisan schedule:run >/dev/null 2>&1
   ```

The site must be on HTTPS, or phones will not allow the camera and GPS.

**Moving from Railway:** export the MySQL database and import it on the new host, copy everything in `storage/app`, and keep the same `APP_KEY`.

**Backups:** save the MySQL database and `storage/app` (photos and selfies).

## Updates to beuniques2.com

Every change on `main` goes live by itself, within about 5 minutes:

1. `.github/workflows/deploy.yml` builds the release, runs the tests and commits the result to the `hosting-build` branch. If a test fails, nothing is sent.
2. A cron job on the hosting runs `deploy/bigrock-deploy.sh` every 3 minutes. It copies a new `hosting-build` commit into `~/aquashine-app` and updates the database. `.env` and `storage` stay as they are. Its log is `~/aquashine-deploy.log`.
3. The workflow waits until `/build/version.txt` on the site shows the new commit, and fails if that takes over 10 minutes.

Don't edit files on the hosting or in `hosting-build` by hand, the next deploy replaces them. The cron job runs its own copy, `~/aquashine-deploy.sh`, so a change to `deploy/bigrock-deploy.sh` has to be copied there.

## Deploy on Railway

The `Dockerfile` does everything. The service needs a MySQL database, a volume at `/app/storage/app` for photos, and the variables from step 3 plus `APP_KEY` and `LOG_CHANNEL=stderr`.

## Good to know

- **Film on the home page:** `scripts/make-wash-film.sh` cuts it from real clips by Tima Miroshnichenko on Pexels, free for commercial use. To use a video from the shop instead, replace `public/landing/wash.mp4`, `wash.webm` and `wash.webp`, and set the stage times in `STEPS` in `Landing.jsx`.
- **Prices:** by default staff only pick service types and type what the customer pays when the vehicle is ready (GST included). Settings > Price list can switch this to automatic prices by vehicle type. A job keeps the way it was started with.
- **Shop photo and logo:** upload both in Settings. WhatsApp takes the picture from the link in the message (`og:image`), so keep `{link}` in every template. With the Cloud API, a picture attached to the message itself needs Meta templates approved with an image header, then turn on "Template me image header".
- **WhatsApp:** by default a button opens WhatsApp with the message written, and a person presses send. For automatic sending, choose "WhatsApp Cloud API" in Settings and add the phone number ID, the token and the names of your approved Meta templates.
- **Sample data:** remove it before real use from Settings, or with `php artisan crm:clear-demo`.
- **Attendance:** set the branch location in Settings, or check-in works from anywhere.
- **Payments:** the UPI QR opens the customer's app with the amount. Staff mark the bill paid.
