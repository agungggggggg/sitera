# Checklist Setup VPS Staging — SITERA

Panduan ringkas deployment staging menggunakan kredit **DigitalOcean** dari **GitHub Student Developer Pack** (kredit gratis \$200 / 1 tahun) + domain gratis (`.me` / `.tech` / `.live`) + SSL **Let's Encrypt**.

> **Catatan:** File prototype `public/sitera/*.html` tetap dipertahankan di repository agar test `tests/js/mobile-shell.test.cjs` tetap hijau, tetapi **diblokir otomatis (HTTP 404)** oleh `deploy/nginx-sitera.conf` pada environment staging/produksi.

## 1. Provisioning VPS & Domain
1. Buat **Droplet** DigitalOcean:
   - OS: **Ubuntu 24.04 LTS**
   - Spec: **2 vCPU / 2–4 GB RAM** (cukup untuk staging + uji beban ringan)
   - Region: **Singapore (`sgp1`)** (latensi terendah ke Indonesia)
   - Autentikasi: **SSH Key** (hindari login password root)
2. Arahkan DNS **A record** domain staging (mis. `staging.sitera-uji.me`) ke IP publik Droplet.

## 2. Install Stack (Nginx, PHP 8.3, MariaDB, Composer)
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mariadb-server git unzip curl certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-xml php8.3-mbstring \
  php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath php8.3-intl
```
Salin konfigurasi PHP khusus SITERA:
```bash
sudo cp /var/www/sitera/deploy/php-sitera.ini /etc/php/8.3/fpm/conf.d/99-sitera.ini
sudo systemctl reload php8.3-fpm
```

## 3. Database MariaDB
```bash
sudo mysql_secure_installation
sudo mysql -u root -p -e "
  CREATE DATABASE sitera CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'sitera_app'@'127.0.0.1' IDENTIFIED BY 'GANTI_PASSWORD_KUAT';
  GRANT ALL PRIVILEGES ON sitera.* TO 'sitera_app'@'127.0.0.1';
  FLUSH PRIVILEGES;
"
```

## 4. Clone & Setup Aplikasi Laravel
```bash
sudo mkdir -p /var/www/sitera
sudo chown -R $USER:www-data /var/www/sitera
git clone https://github.com/agungggggggg/sitera.git /var/www/sitera
cd /var/www/sitera
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Pastikan variabel penting di `.env` staging:
```dotenv
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.sitera-uji.me
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sitera
DB_USERNAME=sitera_app
DB_PASSWORD=GANTI_PASSWORD_KUAT

CACHE_STORE=database
SESSION_DRIVER=database
SESSION_LIFETIME=30
SESSION_SECURE_COOKIE=true
SITERA_DEFAULT_PASSWORD=GANTI_PASSWORD_DEFAULT_AMAN
```

Jalankan migrasi & optimasi:
```bash
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwx storage bootstrap/cache
```

## 5. Konfigurasi Nginx + HTTPS (Certbot)
```bash
sudo cp /var/www/sitera/deploy/nginx-sitera.conf /etc/nginx/sites-available/sitera
sudo sed -i 's/staging.example.com/staging.sitera-uji.me/g' /etc/nginx/sites-available/sitera
sudo ln -s /etc/nginx/sites-available/sitera /etc/nginx/sites-enabled/sitera
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d staging.sitera-uji.me
```

## 6. Smoke Test Wajib Setelah Staging Aktif
1. Pastikan `https://staging.sitera-uji.me/sitera/superadmin-review.html` mengembalikan **HTTP 404**.
2. Jalankan PHPUnit pada database uji MariaDB terpisah (bukan DB utama staging) untuk memastikan test concurrency **`GET_LOCK`** yang sebelumnya `skipped` di SQLite lokal ikut **PASS**.
3. Uji unggah berkas **PDF ~9,5 MB** dan **PPTX ~24 MB** langsung lewat HTTPS (pastikan tidak muncul `413 Payload Too Large` atau `504 Gateway Timeout`).
4. Uji perangkat HP Android (Chrome) dan iPhone (Safari) di jaringan seluler.
5. Aktifkan cron backup harian database + folder `storage/app`:
   ```bash
   0 2 * * * mysqldump -u sitera_app -p'GANTI_PASSWORD_KUAT' sitera | gzip > /var/backups/sitera/db-$(date +\%F).sql.gz
   15 2 * * * tar -czf /var/backups/sitera/storage-$(date +\%F).tar.gz -C /var/www/sitera/storage app
   ```
   (Lakukan minimal 1× simulasi restore sebelum go-live.)
