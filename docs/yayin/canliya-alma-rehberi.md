# LaraMart — Canlıya Alma (Production Deployment) ve Güvenlik Rehberi

## 1. Sunucu Gereksinimleri

- Ubuntu 24.04 LTS / Debian 12+ / RHEL 9+
- PHP **8.3+** (`pdo_mysql`, `pdo_sqlite`, `mbstring`, `gd`, `intl`, `bcmath`, `opcache`, `zip`)
- Composer 2.7+, Node.js 22+
- MySQL 8.0+ (veya yerel demo için SQLite WAL)
- Nginx + Certbot (HTTPS / Let's Encrypt) + Supervisor + Cron

## 2. Adım Adım Kurulum

```bash
# 1. Projeyi sunucuya al
git clone https://github.com/Thunder1200/LaraMart.git /var/www/laramart
cd /var/www/laramart

# 2. Üretim ortamı .env dosyasını oluştur
cp .env.production.example .env
# .env içine DB_PASSWORD, MAIL_* ve IYZICO_* bilgilerini gir
php artisan key:generate

# 3. Bağımlılıkları kur ve arayüzü derle
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build

# 4. Veritabanı ve depolama bağlantısını hazırla
php artisan migrate --force
php artisan storage:link

# 5. Üretim önbelleklerini oluştur
php artisan optimize
php artisan view:cache
```

## 3. HTTPS, Queue Worker ve Cron Ayarları

- **Nginx + HTTPS:** `deploy/nginx.conf.example` şablonunu `/etc/nginx/sites-available/laramart` olarak yerleştirip `certbot --nginx` ile SSL sertifikasını etkinleştirin.
- **Queue Worker (Supervisor):** `deploy/supervisor-laramart-worker.conf` dosyasını `/etc/supervisor/conf.d/` içine kopyalayıp:
  ```bash
  sudo supervisorctl reread
  sudo supervisorctl update
  sudo supervisorctl start laramart-worker:*
  ```
- **Cron (`schedule:run`):** `deploy/crontab.example` satırını sunucu crontab'ına ekleyin. Zamanlanmış görevleri doğrulamak için:
  ```bash
  php artisan schedule:list
  ```

## 4. Yayın Öncesi Güvenlik Kontrol Listesi

- [x] `APP_ENV=production`, `APP_DEBUG=false`, `DEBUGBAR_ENABLED=false`
- [x] HTTPS + `SESSION_SECURE_COOKIE=true` + `HSTS` başlığı (`SecurityHeaders` middleware)
- [x] CSRF koruması aktif (yalnızca harici `odeme/iyzico/callback` istisna)
- [x] XSS koruması: Tüm Blade şablonlarında `{{ }}` otomatik kaçış
- [x] SQL Injection koruması: Eloquent ORM ve parametreli sorgular
- [x] Mass Assignment koruması: Tüm modellerde açık `$fillable` tanımı
- [x] Dosya yükleme kontrolü: Yalnızca `jpg,jpeg,png,webp` ve en fazla `2 MB` (`StoreProductRequest`, `UpdateProductRequest`)
- [x] Login Rate Limit: Web girişinde 5 deneme (`RateLimiter`), API girişinde 10 istek/dk (`api-auth`)
- [x] Git deposunda `.env` veya gizli anahtar yok (CI `Secret Hygiene Check` ile doğrulanır)
