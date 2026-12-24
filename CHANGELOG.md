# Değişiklik Günlüğü (CHANGELOG)

Bu proje [Semantic Versioning](https://semver.org/) (`X.Y.Z`) sürüm standardını izler.

## [1.0.0] — 2026-12-24 (Hafta 10 — Final Sürümü)
### Eklenenler
- **Güvenlik Sertleştirmesi:** `SecurityHeaders` middleware (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, HTTPS'te `HSTS`).
- **Üretim Ortamı & Otomasyon:** `.env.production.example` (`APP_DEBUG=false`, HTTPS cookie), `routes/console.php` üzerinde zamanlanmış Cron görevleri (`sanctum:prune-expired`, `queue:prune-failed`, eski misafir sepet temizliği) ve `deploy/` altında Nginx, Supervisor ve Crontab şablonları.
- **Final Test Kapsamı:** 93 otomatik Pest testi — güvenlik kontrol listesi (CSRF, XSS, SQL injection, mass assignment, dosya yükleme tür/boyut, login rate limit) ve uçtan uca final kabul senaryosu testi dahil.
- **Final Teslim Belgeleri:** `docs/final/proje-raporu.md`, `docs/final/final-sunum-rehberi.md` ve `docs/yayin/canliya-alma-rehberi.md`.

## [0.9.0] — 2026-12-24 (Hafta 9 — REST API, Performans ve Gelişmiş Arama)
### Eklenenler
- **Laravel Sanctum REST API v1:** `/api/v1/auth/login`, `/auth/me`, `/auth/logout`, `/products`, `/categories`, `/cart`, `/orders`, API Resource sınıfları, sayfalama, rate limiting (`api`, `api-auth`, `api-write`) ve standart JSON hata formatı.
- **Laravel Scout + Yazım Hatasına Toleranslı Arama:** `ProductSearchService` ile Türkçe karakter normalizasyonu, Levenshtein mesafesi ve `"Bunu mu demek istediniz?"` önerisi (hem web hem API).
- **Ana Sayfa Önbellekleme & İndeksler:** `CatalogCache::homepageProducts()` ile 1.000 ürünlü veritabanında soğuk önbellekte 11, sıcak önbellekte 0–3 sorgu (`< 15` kabul kriteri); ürün/kategori/yorum değişiminde otomatik önbellek temizleme; ek performans indeksleri.
- **Kuyruklu Ağır İşler:** `ProcessProductImageJob` (görsel işleme) ve `GenerateOrdersReportJob` + `OrdersReportReadyNotification` (asenkron admin CSV raporu).
- **API Dokümantasyonu & Postman:** `docs/api/laramart-api-v1.postman_collection.json`, `docs/api/api-dokumantasyonu.md` ve `docs/api/performans-raporu.md`.
- **Windows Araçları:** `start-server.bat`, `close-server.bat` ve SQLite WAL/SHM güvenli `reset-db.bat`.

## [0.8.0] — 2026-12-14 (Hafta 8 + Altın Kurallar Altyapısı)
- **Admin Paneli (9 Yönetim Ekranı):** Dashboard, Satıcı Başvuru Onay/Red (e-posta bildirimli), Siparişler & Excel UTF-8 CSV Dışa Aktarma, Kategoriler, Markalar, Ürünler, Kuponlar, Bannerlar, Kullanıcılar ve Yorumlar.
- **Analitik & Komisyon:** Toplam ödenmiş ciro (DB ile birebir tutarlı), günlük ciro, en çok satan 10 ürün, son 30 gün satış grafiği, `CommissionCalculator` ve satıcı aylık hakediş paneli.
- **Altın Kurallar Cross-Platform Altyapısı:** İşletim sistemine göre ayrılmış `scripts/` araçları, gizlilik maskeli loglama, SHA sabitli CI/CD, çift katmanlı dokümantasyon ve insanca hata sayfaları (`E403`, `E404`).

## [0.7.0] — 2026-11-28 (Hafta 7)
- `SubOrderStatus` Enum durum makinesi, satıcı kargo yönetimi, 14 günlük iade akışı, doğrulanmış yorum & moderasyon, Laravel Notifications ve 210 görselin WebP optimizasyonu (%93 küçülme).

## [0.6.0] — 2026-11-27 (Hafta 6)
- Checkout, iyzico Sandbox + 3D Secure akışı, `CreateOrderAction` (`DB::transaction` + `lockForUpdate()` + idempotency), kuyruklu onay e-postası, Siparişlerim, Dark Mode, yeni LaraMart logosu ve AJAX favoriler.

## [0.1.0] – [0.5.0] — 2026-11-27 (Hafta 1–5)
- 20 zorunlu tablo, 100 ürün & 210 benzersiz varyant görseli, rol bazlı kimlik doğrulama, kategori CRUD + mega menü, Livewire ürün detay & arama autocomplete, dinamik kategori filtreleri, satıcı paneli, sepet, misafir-üye sepet birleşmesi, satıcı bazlı kargo, kuponlar, favoriler ve adres defteri.
