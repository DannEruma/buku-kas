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

Nilai lokal yang perlu ada di `backend/.env`:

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

Setiap create/update/delete dicatat ke tabel `transaction_audits` (action, old/new values, IP klien, waktu).

## Validasi

- `type`: wajib `income` atau `expense`
- `title`: wajib, string, maksimal 200 karakter
- `amount`: wajib, bilangan bulat positif (Rp), minimal 1
- `category`: wajib, harus sesuai whitelist per `type`:
  - `expense`: `Makanan`, `Transportasi`, `Belanja`, `Tagihan`, `Kesehatan`, `Lainnya`
  - `income`: `Gaji`, `Freelance`, `Bonus`, `Hadiah`, `Lainnya`
- `transaction_date`: wajib, format `YYYY-MM-DD`
- `notes`: opsional, string, maksimal 2000 karakter

---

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
sudo apt install -y nginx php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip unzip git curl mariadb-server

curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg | sudo tee /usr/share/keyrings/cloudflare-main.gpg >/dev/null
echo "deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared any main" | sudo tee /etc/apt/sources.list.d/cloudflared.list
sudo apt update
sudo apt install -y cloudflared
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
APP_NAME=Laravel
APP_ENV=production
APP_KEY=
APP_TIMEZONE=UTC
APP_URL=https://kas.example.com

LOG_LEVEL=warning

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
    server_name kas.example.com;

    server_tokens off;
    root /var/www/kas-harian;
    index frontend/index.html;

    set_real_ip_from 127.0.0.1;
    real_ip_header CF-Connecting-IP;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "DENY" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
    add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    location = / {
        try_files /frontend/index.html =404;
    }

    location / {
        try_files $uri /frontend$uri =404;
    }

    location ~ \.php$ {
        return 404;
    }

    location /api/ {
        proxy_pass http://127.0.0.1:8080/api/;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Forwarded-Proto $http_x_forwarded_proto;
        proxy_hide_header X-Powered-By;
    }
}

server {
    listen 127.0.0.1:8080;
    server_name _;

    server_tokens off;
    root /var/www/kas-harian/backend/public;
    index index.php;

    client_max_body_size 1m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
    }

    location ~ /\.(?!well-known).* {
        deny all;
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

```bash
cloudflared tunnel login
cloudflared tunnel create kas-harian
cloudflared tunnel route dns kas-harian kas.example.com
```

`/etc/cloudflared/config.yml`:

```yaml
tunnel: <TUNNEL_ID>
credentials-file: /etc/cloudflared/<TUNNEL_ID>.json
ingress:
  - hostname: kas.example.com
    service: http://127.0.0.1:80
  - service: http_status:404
```

```bash
sudo mkdir -p /etc/cloudflared
sudo cp ~/.cloudflared/<TUNNEL_ID>.json /etc/cloudflared/
sudo chmod 600 /etc/cloudflared/<TUNNEL_ID>.json
sudo tee /etc/cloudflared/config.yml > /dev/null <<'EOF'
tunnel: <TUNNEL_ID>
credentials-file: /etc/cloudflared/<TUNNEL_ID>.json
ingress:
  - hostname: kas.example.com
    service: http://127.0.0.1:80
  - service: http_status:404
EOF
sudo cloudflared service install
sudo systemctl enable --now cloudflared
```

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
curl -i https://kas.example.com/api/transactions
```

Audit trail real client IP check (after creating/updating a transaction via the public domain):

```bash
sudo mariadb kas_harian -e "SELECT action, ip_address, created_at FROM transaction_audits ORDER BY id DESC LIMIT 5;"
```

`ip_address` must be the public client IP, not `127.0.0.1`.

### 8. Redeploy

```bash
cd /var/www/kas-harian
sudo git pull
cd backend
sudo composer install --no-dev --optimize-autoloader
sudo php artisan migrate --force
sudo php artisan config:cache
sudo cp /var/www/kas-harian/deploy/nginx/kas-harian.conf /etc/nginx/sites-available/kas-harian.conf
sudo systemctl reload php8.3-fpm nginx
```
