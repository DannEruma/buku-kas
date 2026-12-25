# Kas Harian

Aplikasi web pencatatan pengeluaran dan pemasukan harian dengan backend Laravel 11 dan frontend HTML5, CSS3, serta Vanilla JavaScript.

## Struktur Proyek

```text
.
├── backend/
│   ├── app/Http/Controllers/TransactionController.php
│   ├── app/Http/Middleware/RequireJsonContentType.php
│   ├── app/Http/Middleware/SecurityHeaders.php
│   ├── app/Http/Requests/TransactionRequest.php
│   ├── app/Models/Transaction.php
│   ├── app/Models/TransactionAudit.php
│   ├── config/api.php
│   ├── config/cors.php
│   ├── config/trustedproxy.php
│   ├── database/migrations/
│   ├── routes/api.php
│   └── .env.example
├── deploy/nginx/kas-harian.conf
└── frontend/
    ├── index.html
    ├── styles.css
    ├── app.js
    └── router.php
```

## Menjalankan Lokal

Siapkan `backend/.env`:

```bash
cd backend
cp .env.example .env
php artisan key:generate
```

variabel yang perlu dikonfigurasi di `backend/.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kas_harian
DB_USERNAME=kas_harian
DB_PASSWORD=
```

Jalankan backend:

```bash
cd backend
composer install
php artisan migrate
php artisan serve --port=8000
```

Jalankan frontend dengan router proxy lokal:

```bash
php -S localhost:5173 -t frontend frontend/router.php
```

Buka `http://localhost:5173`. Frontend memanggil `/api` (same-origin); `frontend/router.php` mem-proxy request ke `http://127.0.0.1:8000`.

## Endpoint API

Request `POST/PUT/PATCH` wajib memakai `Content-Type: application/json`.

| Method | Endpoint | Keterangan |
| :--- | :--- | :--- |
| GET | `/api/transactions?page=N` | Daftar transaksi terbaru per halaman beserta `meta`, `links`, dan `summary` saldo |
| POST | `/api/transactions` | Tambah transaksi baru (201) |
| GET | `/api/transactions/{id}` | Detail satu transaksi (200) |
| PUT | `/api/transactions/{id}` | Ubah transaksi, mempertahankan `created_at` (200) |
| DELETE | `/api/transactions/{id}` | Hapus transaksi (204) |

## Production Deployment

Single VM deployment: nginx serves the static frontend, proxies `/api` to Laravel on `127.0.0.1:8080`, and Cloudflare Tunnel exposes the VM without opening port 80/443.

```text
Browser -> Cloudflare Tunnel -> nginx 127.0.0.1:80 (frontend + /api proxy)
                                    -> nginx 127.0.0.1:8080 -> PHP-FPM -> Laravel
                                    -> MariaDB 127.0.0.1
```

### 1. Install packages (Ubuntu/Debian)

```bash
sudo apt update
sudo apt install -y nginx php8.4-fpm php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip unzip git curl mariadb-server composer
```

### 2. Create database

```bash
sudo mariadb -e "CREATE DATABASE kas_harian CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mariadb -e "CREATE USER 'kas_harian'@'127.0.0.1' IDENTIFIED BY 'CHANGE_ME';"
sudo mariadb -e "GRANT ALL PRIVILEGES ON kas_harian.* TO 'kas_harian'@'127.0.0.1'; FLUSH PRIVILEGES;"
```

### 3. Deploy application

```bash
sudo mkdir -p /var/www/kas-harian
sudo git clone <REPO_URL> /var/www/kas-harian
cd /var/www/kas-harian/backend
sudo composer install --no-dev --optimize-autoloader
sudo cp .env.example .env
sudo nano .env
```

Production `backend/.env`:

```env
APP_NAME=KasHarian
APP_ENV=production
APP_KEY=
APP_TIMEZONE=Asia/Jakarta
APP_URL=https://your-hostname.eepiswlan.ai.id

LOG_LEVEL=warning

VERIFIER_TOKEN=

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kas_harian
DB_USERNAME=kas_harian
DB_PASSWORD=CHANGE_ME

SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
```

`VERIFIER_TOKEN` is the unique token registered with the external verifier.

Generate key and run migrations:

```bash
cd /var/www/kas-harian/backend
sudo php artisan key:generate
sudo php artisan migrate --force
sudo php artisan config:cache
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chown root:www-data .env
sudo chmod 640 .env
```

### 4. Configure nginx

Config: `deploy/nginx/kas-harian.conf`

Adjust `server_name`, root paths, backend URL, and PHP-FPM socket directly in the file if your server differs.

```nginx
# Single-VM nginx configuration.
# Adjust server_name, root paths, backend URL, and PHP-FPM socket if needed.

server {
    listen 127.0.0.1:80;
    server_name your-hostname.eepiswlan.ai.id;

    server_tokens off;
    root /var/www/kas-harian;
    index frontend/index.html;

    set_real_ip_from 127.0.0.1;
    real_ip_header CF-Connecting-IP;

    add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'" always;

    location / {
        try_files $uri $uri/ /frontend$uri =404;
    }

    location ~ \.php$ {
        return 404;
    }

    location /api/ {
        proxy_pass http://127.0.0.1:8080/api/;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Forwarded-Proto $http_x_forwarded_proto;
        proxy_hide_header X-Powered-By;
    }
}

server {
    listen 127.0.0.1:8080;
    root /var/www/kas-harian/backend/public;

    location / {
        try_files $uri /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }
}
```

Install and enable (run as root):

```bash
sudo -i
cp /var/www/kas-harian/deploy/nginx/kas-harian.conf /etc/nginx/sites-available/kas-harian.conf
ln -sf /etc/nginx/sites-available/kas-harian.conf /etc/nginx/sites-enabled/kas-harian.conf
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
exit
```

### 5. Configure Cloudflare Tunnel

Follow the instructions to install cloudflared at free-tunnels.eepiswlan.ai.id


### 6. Firewall

Only SSH is required inbound; Cloudflare Tunnel is outbound.

```bash
sudo ufw allow OpenSSH
sudo ufw enable
```

### 7. Verify

```bash
# Direct backend -> 200
curl -i http://127.0.0.1:8080/api/transactions

# Public API via nginx -> 200
curl -i https://your-hostname.eepiswlan.ai.id/api/transactions
```
