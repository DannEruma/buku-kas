# Kas Harian

Aplikasi web pencatatan pengeluaran dan pemasukan harian dengan backend Laravel 11 dan frontend HTML5, CSS3, serta Vanilla JavaScript.

## Struktur Proyek

```text
StudyJam/
├── backend/
│   ├── app/
│   │   ├── Http/Controllers/TransactionController.php
│   │   ├── Http/Requests/TransactionRequest.php
│   │   └── Models/Transaction.php
│   ├── config/cors.php
│   ├── database/migrations/2026_12_23_000001_create_transactions_table.php
│   ├── routes/api.php
│   └── .env
└── frontend/
    ├── index.html
    ├── styles.css
    └── app.js
```

## Menjalankan Backend (Port 8000)

Pastikan MySQL atau MariaDB berjalan dan basis data `kas_harian` sudah dibuat.

```powershell
cd backend
php artisan migrate
php artisan serve --port=8000
```

Pada MariaDB 10.4 (bawaan XAMPP), pastikan baris ini ada di `backend/.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kas_harian
DB_USERNAME=root
DB_PASSWORD=
DB_COLLATION=utf8mb4_unicode_ci
```

## Menjalankan Frontend

Jalankan server statis sederhana dari folder proyek:

```powershell
php -S localhost:5173 -t frontend
```

Lalu buka `http://localhost:5173` di browser.

## Endpoint API

| Method | Endpoint | Keterangan |
| :--- | :--- | :--- |
| GET | `/api/transactions` | Daftar semua transaksi terbaru dulu beserta ringkasan saldo |
| POST | `/api/transactions` | Tambah transaksi baru (201) |
| GET | `/api/transactions/{id}` | Detail satu transaksi (200) |
| PUT | `/api/transactions/{id}` | Ubah transaksi, mempertahankan `created_at` (200) |
| DELETE | `/api/transactions/{id}` | Hapus transaksi (204) |

## Validasi

- `type`: wajib `income` atau `expense`
- `title`: wajib, string, maksimal 200 karakter
- `amount`: wajib, bilangan bulat positif (Rp), minimal 1
- `category`: wajib, string, maksimal 60 karakter
- `transaction_date`: wajib, format `YYYY-MM-DD`
- `notes`: opsional, string, maksimal 2000 karakter
