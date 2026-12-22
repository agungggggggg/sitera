# Checklist Setup VPS Staging Sementara — SITERA (Azure for Students)

Panduan ringkas deployment staging dan pemakaian sementara menggunakan kredit **Microsoft Azure for Students** dari **GitHub Student Developer Pack** (kredit gratis \$100 / 12 bulan tanpa kartu kredit) + domain gratis (`.me` / `.live` / `.app`) + SSL **Let's Encrypt**.

> **Catatan:** Server Azure ini digunakan untuk **testing, demo, dan pemakaian sementara**. Apabila Kementerian Pertanian RI sudah menetapkan VPS produksi berbayar, seluruh aplikasi, database, dan berkas laporan dapat dimigrasikan dengan bersih tanpa *vendor lock-in* (lihat Bagian 7).
>
> **Catatan keamanan:** File prototype `public/sitera/*.html` tetap dipertahankan di repository agar test `tests/js/mobile-shell.test.cjs` tetap hijau, tetapi **diblokir otomatis (HTTP 404)** oleh `deploy/nginx-sitera.conf` pada environment staging/produksi.

## 1. Provisioning VM Azure for Students & Domain
1. Buat **Virtual Machine** di Azure Portal (subscription **Azure for Students**):
   - Image / OS: **Ubuntu Server 24.04 LTS (x64)**
   - Size (pilih sesuai kebutuhan uji):
     - **`Standard_B1ms`** (1 vCPU / 2 GB RAM, estimasi ~\$16/bulan sebelum Auto-Shutdown; ~\$10–13/bulan jika dimatikan malam hari) — **pilihan paling hemat & optimal** untuk staging harian, dengan opsi *resize* ke `Standard_B2s` saat demo besar.
     - **`Standard_B2s`** (2 vCPU / 4 GB RAM, estimasi ~\$35/bulan) — gunakan bila perlu pengujian multi-user padat atau ekspor Excel besar bersamaan.
   - Disk: **30–64 GB Standard SSD (LRS)**
   - Region: **Indonesia Central (Jakarta)** atau **Southeast Asia (Singapore)** (latensi terendah ke Indonesia)
   - Autentikasi: **SSH public key** (hindari login password)
   - **Networking (NSG Inbound Rules):** buka hanya port **22 (SSH)**, **80 (HTTP)**, dan **443 (HTTPS)** (jangan buka port 3306/MariaDB ke publik).
   - **Hemat kredit:** aktifkan fitur **Auto-Shutdown** (mis. pukul 23:00 WIB saat tidak ada pengujian), serta atur **Boot Diagnostics = Disable** dan **Backup = Disable** saat membuat VM agar tidak ada biaya tambahan di luar compute & disk.
2. Arahkan DNS **A record** domain staging (mis. `staging.sitera-uji.me` dari Namecheap/Name.com paket GitHub Student) ke **Public IP** VM Azure.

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

Opsional (disarankan jika memakai `Standard_B1ms` 2 GB RAM) — tambahkan **2 GB Swap** agar ekspor Excel / Composer tidak terkena *out-of-memory*:
```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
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
SITERA_SUPPORT_CONTACT=0812-XXXX-XXXX
# TRUSTED_PROXIES= # Biarkan kosong untuk Nginx langsung; isi IP proxy jika memakai Cloudflare/LB
```

Jalankan migrasi, seeder role, pembuatan Super Admin pertama, & optimasi:
```bash
php artisan migrate --force
php artisan db:seed --force
php artisan sitera:create-admin
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwx storage bootstrap/cache
```
> `db:seed --force` mengisi 4 role standar SITERA (`pelapor_daerah`, `verifikator_pusat`, `pimpinan_kementan`, `super_admin`), sedangkan `sitera:create-admin` membuat akun **Super Admin pertama** secara interaktif (password diminta tersembunyi tanpa pernah disimpan di repository).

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
5. Aktifkan cron backup harian database + folder `storage/app` (gunakan `~/.my.cnf` chmod `600` untuk kredensial MySQL agar password tidak tampil di daftar proses `ps`):
   ```bash
   0 2 * * * mysqldump --defaults-extra-file=/root/.my.cnf sitera | gzip > /var/backups/sitera/db-$(date +\%F).sql.gz
   15 2 * * * tar -czf /var/backups/sitera/storage-$(date +\%F).tar.gz -C /var/www/sitera/storage app
   ```
   (Lakukan minimal 1× simulasi restore sebelum go-live.)

## 7. Migrasi ke VPS Produksi Berbayar Kementan
Karena SITERA berjalan di stack standar (Nginx + PHP 8.3 + MariaDB + Laravel) tanpa layanan *proprietary* Azure, pemindahan ke VPS berbayar pilihan Kementan nantinya cukup 5 langkah:
1. **Export data dari VM Azure lama (simpan di direktori privat `chmod 700`, bukan `/tmp`):**
   ```bash
   mkdir -p ~/sitera-migration && chmod 700 ~/sitera-migration
   mysqldump --defaults-extra-file=/root/.my.cnf sitera | gzip > ~/sitera-migration/sitera-final.sql.gz
   tar -czf ~/sitera-migration/sitera-storage.tar.gz -C /var/www/sitera/storage app
   ```
2. **Siapkan VPS produksi baru** (Ubuntu 24.04 LTS + jalankan Bagian 2–3 di atas), lalu salin `~/sitera-migration/sitera-final.sql.gz`, `~/sitera-migration/sitera-storage.tar.gz`, dan file `.env` (sesuaikan `APP_ENV=production`, `APP_URL`, dan kredensial DB) ke direktori privat di server baru.
3. **Deploy kode dari Git:** `git clone https://github.com/agungggggggg/sitera.git /var/www/sitera`, lalu `composer install --no-dev --optimize-autoloader`.
4. **Restore database & berkas laporan:**
   ```bash
   gunzip -c ~/sitera-migration/sitera-final.sql.gz | mysql --defaults-extra-file=/root/.my.cnf sitera
   tar -xzf ~/sitera-migration/sitera-storage.tar.gz -C /var/www/sitera/storage
   php artisan migrate --force && php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
5. **Terapkan Nginx + SSL & arahkan DNS domain resmi Kementan** (Bagian 5), lakukan smoke test (Bagian 6), lalu matikan/hapus VM Azure sementara setelah verifikasi selesai.
