> Moving the existing database to MySQL: follow [MYSQL_LIVE_MIGRATION.md](docs/MYSQL_LIVE_MIGRATION.md). Preserve the existing APP_KEY for encrypted data; a new key is only for a fresh empty installation.

> Local URL (6 November 2026): http://127.0.0.1:8000/dashboard. Other local PHP web-server instances were closed at the owner's request; only this CRM web server is running. WhatsApp setup: [future-only guide](docs/WHATSAPP_SETUP.md). Latest progress: [development progress](DEVELOPMENT_PROGRESS.md).

# Real Estate CRM

Laravel 12 web application for one real-estate company. This is a browser-based website, not a desktop application. The original PHP inbox at the parent folder is kept separate and untouched; this Laravel app has its own database and user accounts.

## Current implementation

The application now includes company/branch/project administration, six roles with database-backed capabilities, employee availability/capacity, customer identity and lead details/stages, repeat enquiries, audited manual transfers, round-robin/least-active routing, follow-up queues/history, site visits, plot inventory, bookings, payment/refund ledgers, database notifications, a scheduled reminder command and a queued website lead endpoint. The colorful AdminLTE interface has a fixed sidebar, responsive mobile navigation, Livewire search and Tailwind utilities.

Existing manual lead capture, CSV/XLSX imports and scoped CSV reports remain available. All 13 lead source reference records are installed by additive migrations. Company settings default to Asia/Kolkata and INR. Source attribution survives repeat enquiries; booked leads remain distinct from closed won.

**This is a working increment, not the complete production specification.** Read [DEVELOPMENT_PROGRESS.md](DEVELOPMENT_PROGRESS.md) for the exact implemented/tested features and remaining work. External Meta/Google/WhatsApp/portal adapters are not connected. Local PHP is 8.2.12/SQLite; deploy on PHP 8.3+ and MySQL 8 and verify concurrency there before production use.

Import files are limited to 5 MB and 5,000 data rows. CSV, tab-delimited CSV, XML Spreadsheet 2003 .xls and .xlsx first-sheet imports are supported. Binary .xls must be resaved. PHP ZIP/SimpleXML are required for Excel imports.

## Local development on Windows/XAMPP

This folder is the Laravel project. The original prototype is still in the parent folder.

1. PHP 8.2 or newer and Composer are required; PHP 8.3 is recommended for the Ubuntu deployment.
2. From this folder, install dependencies if needed:

   ```powershell
   composer install
   ```

3. Configure the local `.env` database. SQLite is the existing workspace's local database. On local HTTP set APP_URL=http://127.0.0.1:8000 and SESSION_SECURE_COOKIE=false; use secure cookies and HTTPS in production. To use MySQL, set `DB_CONNECTION=mysql` and the database variables.
4. Create an application key if `.env` does not already have one:

   ```powershell
   php artisan key:generate
   ```

5. Apply the migrations and create an administrator interactively:

   ```powershell
   php artisan migrate
   php artisan crm:create-admin
   ```

   The command asks for the administrator name, email, and a 12-character-minimum password. Password input is hidden.

6. Build frontend assets, then start the website:

   ```powershell
   npm install
   npm run build
   ```

   ```powershell
   php artisan serve --host 127.0.0.1 --port 8000
   ```

7. Open `http://127.0.0.1:8000/dashboard`. Configure Company & branches, Teams, Employees and Projects, then capture leads, schedule follow-ups/visits and review reports.

8. Run background processes in separate terminals: `php artisan queue:work --tries=3` and `php artisan schedule:work`. The web server alone does not process jobs or reminders.

9. Optional local-only development samples: `php artisan db:seed --class=SampleDataSeeder`. Samples are visibly marked and use random unshared passwords; the seeder refuses production. No sample data is loaded automatically.

See [integration setup](docs/INTEGRATIONS.md) for website endpoint provisioning, mail setup and outstanding provider work.

Run tests with:

```powershell
php artisan test
```

Tests use an in-memory SQLite database and do not touch the prototype's MySQL database or imported sample files.

## Ubuntu VPS deployment (Nginx, PHP-FPM, MySQL)

Use Ubuntu 24.04 or another supported LTS, PHP 8.3, MySQL 8, Composer 2, Nginx, and HTTPS. Point the domain's DNS A/AAAA records to the VPS first. Do not expose the XAMPP development server or use `php artisan serve` in production.

### 1. Install runtime packages

```bash
sudo apt update
sudo apt install -y nginx mysql-server unzip git \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-xml php8.3-zip \
  php8.3-mbstring php8.3-curl php8.3-bcmath php8.3-intl
```

Install Composer 2 using the official Composer instructions and verify its installer checksum before running it. The current UI requires compiled Vite/Tailwind assets. Build with `npm ci` and `npm run build`, or deploy the locally built `public/build` directory.

### 2. Create the production database

Choose a unique database password and keep it out of source control and chat:

```sql
CREATE DATABASE real_estate_crm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'crm_user'@'localhost' IDENTIFIED BY 'REPLACE_WITH_A_UNIQUE_PASSWORD';
GRANT ALL PRIVILEGES ON real_estate_crm.* TO 'crm_user'@'localhost';
FLUSH PRIVILEGES;
```

Use the password only in the server's environment file. Restrict MySQL to localhost unless a separate secured architecture requires otherwise.

### 3. Install the application

Deploy the contents of this `online-crm` folder outside other public web roots, for example to `/var/www/real-estate-crm`. Configure the web server document root to `/var/www/real-estate-crm/public`, never the project root.

```bash
cd /var/www/real-estate-crm
composer install --no-dev --prefer-dist --optimize-autoloader
cp .env.example .env
```

Edit `.env` on the server:

```dotenv
APP_NAME="Real Estate CRM"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://crm.example.com
APP_TIMEZONE=Asia/Kolkata
APP_KEY=

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=real_estate_crm
DB_USERNAME=crm_user
DB_PASSWORD=REPLACE_WITH_A_UNIQUE_PASSWORD

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
```

For a **fresh empty installation**, generate its key, migrate and create the first admin. For **moving the current database**, follow [the MySQL migration guide](docs/MYSQL_LIVE_MIGRATION.md), import the verified full SQL, retain the existing APP_KEY and admin account, and do not run key:generate or seed sample data.

After configuration/import:

```bash
php artisan config:clear
php artisan migrate:status
php artisan optimize
sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
```

Keep .env readable only by the deployment user and PHP-FPM group. Start supervised queue workers and a single cron scheduler.

### 4. Nginx virtual host

Create `/etc/nginx/sites-available/real-estate-crm` and replace the example domain and PHP-FPM socket with the actual VPS values:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name crm.example.com;
    root /var/www/real-estate-crm/public;
    index index.php;

    add_header X-Content-Type-Options nosniff always;
    add_header Referrer-Policy same-origin always;
    add_header X-Frame-Options DENY always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Enable the site and verify Nginx configuration:

```bash
sudo ln -s /etc/nginx/sites-available/real-estate-crm /etc/nginx/sites-enabled/real-estate-crm
sudo nginx -t
sudo systemctl reload nginx
```

After DNS points to the host, configure TLS with Certbot and its Nginx plugin, then keep HTTP redirected to HTTPS. Permit only required firewall ports (normally SSH, HTTP, and HTTPS); do not expose MySQL.

### 5. Updating the deployment

Back up MySQL before deploying changes. Then update code and run:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
php artisan migrate --force
php artisan optimize
sudo systemctl reload php8.3-fpm
```

The VPS, domain, DNS, production database credentials, TLS certificate, and backups are not provisioned from this workspace. Set these up with your hosting provider before sharing the online URL.

## Tests

The feature suite covers login routing, member/team creation, lead assignment and scope, status authorization, report scope/export, duplicate handling, and CSV/XLS/XLSX parsing:

```bash
php artisan test
```
