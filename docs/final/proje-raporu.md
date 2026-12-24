# LaraMart — Çok Satıcılı E-Ticaret Pazaryeri Final Proje Raporu

**Sürüm:** `v1.0.0`  
**Depo:** https://github.com/Thunder1200/LaraMart  
**Teknoloji Yığını:** Laravel 13, PHP 8.3, Livewire 4, Laravel Sanctum, Laravel Scout, Tailwind CSS v4, SQLite WAL / MySQL 8, Pest 4, Larastan 3, Laravel Pint

---

## 1. Proje Özeti ve Amaç

**LaraMart**, birden fazla bağımsız satıcının kendi mağazası altında ürün sergileyebildiği; müşterilerin tek sepette farklı satıcılardan alışveriş yapabildiği, siparişlerin satıcı bazlı alt siparişlere bölündüğü, komisyonların otomatik hesaplandığı ve hem web hem de REST API v1 üzerinden yönetilebilen çok satıcılı bir e-ticaret pazaryeri platformudur.

### Temel Roller
| Rol | Ana Yetkiler |
| :--- | :--- |
| **Misafir** | Vitrin, dinamik kategori filtreleme, yazım hatasına toleranslı arama, mağaza sayfaları, misafir sepeti |
| **Müşteri** | Üyelik, sepet birleştirme, kupon, iyzico 3D Secure ödeme, sipariş/kargo takibi, 14 gün iade, doğrulanmış yorum, favoriler, adres defteri, satıcı başvurusu, REST API |
| **Satıcı** | Ürün & stok CRUD (Policy korumalı), alt sipariş durum makinesi ve kargo girişi, iade onay/red, brüt ciro/komisyon/net kazanç ve aylık hakediş paneli |
| **Yönetici (Admin)** | 9 kaynak yönetimi, satıcı başvuru onay/red, yorum moderasyonu, anlık/kuyruklu CSV rapor, günlük/toplam ciro, en çok satan 10 ürün ve 30 günlük satış grafiği |

---

## 2. Yazılım Mimarisi ve Katmanlar

LaraMart, bakımı kolay ve test edilebilir katmanlı Laravel mimarisiyle geliştirilmiştir:

```mermaid
flowchart LR
    Client["Web Tarayıcı / Mobil İstemci (REST API v1)"] --> Routes["routes/web.php & routes/api.php"]
    Routes --> Middleware["SecurityHeaders, Sanctum, Role & RateLimit"]
    Middleware --> Controllers["Thin Controllers & Livewire Components"]
    Controllers --> Requests["Form Requests (Doğrulama)"]
    Controllers --> Policies["Policies (Yetkilendirme)"]
    Controllers --> Actions["Actions & Services (İş Mantığı)"]
    Actions --> Models["Eloquent Modelleri & Enum Durum Makinesi"]
    Actions --> Cache["CatalogCache (Sürüm Anahtarlı Önbellek)"]
    Actions --> Queue["Queue Jobs & Notifications"]
    Models --> DB["SQLite WAL / MySQL 8 (İndeksli)"]
```

- **İş Mantığı:** `app/Actions/` (`CreateOrderAction`, `UpdateSubOrderStatusAction`, `CreateReturnRequestAction`, `DecideReturnRequestAction`, `CreateReviewAction`, `IssueApiTokenAction` vb.) ve `app/Services/` (`CartService`, `CartCalculator`, `CommissionCalculator`, `ProductSearchService`, `AdminAnalyticsService`, `SellerEarningsService`).
- **Doğrulama:** Tüm form ve API girdileri `app/Http/Requests/` sınıflarında Türkçe doğrulama kurallarıyla denetlenir.
- **Yetkilendirme:** 8 adet Policy (`ProductPolicy`, `OrderPolicy`, `SubOrderPolicy`, `ReturnRequestPolicy`, `ReviewPolicy`, `AddressPolicy`, `CategoryPolicy`, `SellerPolicy`) + rol middleware'leri.
- **Durum Makinesi:** `App\Enums\SubOrderStatus` geçersiz durum geçişlerini (ör. `Teslim Edildi → Hazırlanıyor`) domain seviyesinde engeller.

---

## 3. Veritabanı Tasarımı (ER Diyagramı)

Veritabanı, parasal alanlarda `decimal(10,2)`, eşzamanlı stok/sipariş işlemlerinde `DB::transaction` + `lockForUpdate()` ve idempotency anahtarı kullanır.

```mermaid
erDiagram
    USERS ||--o{ ADDRESSES : owns
    USERS ||--o| SELLERS : applies_as
    USERS ||--o| CARTS : owns
    USERS ||--o{ ORDERS : places
    USERS ||--o{ REVIEWS : writes
    USERS ||--o{ FAVORITES : saves
    SELLERS ||--o{ PRODUCTS : lists
    SELLERS ||--o{ SUB_ORDERS : fulfills
    SELLERS ||--o{ SELLER_PAYOUTS : receives
    CATEGORIES ||--o{ CATEGORIES : parent_of
    CATEGORIES ||--o{ PRODUCTS : contains
    BRANDS ||--o{ PRODUCTS : brands
    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    PRODUCTS ||--o{ REVIEWS : receives
    CARTS ||--o{ CART_ITEMS : contains
    PRODUCT_VARIANTS ||--o{ CART_ITEMS : added_to
    COUPONS ||--o{ ORDERS : discounts
    ORDERS ||--o{ SUB_ORDERS : splits_into
    ORDERS ||--o{ PAYMENTS : paid_by
    SUB_ORDERS ||--o{ ORDER_ITEMS : contains
    ORDER_ITEMS ||--o| RETURNS : may_have
    ORDER_ITEMS ||--o| REVIEWS : verified_for
```

---

## 4. 10 Haftalık Geliştirme Özeti

1. **Hafta 1:** Laravel 13 kurulumu, 20 tablo migration, factory/seeder (1 admin, 5 satıcı, 20 müşteri, 15 kategori, 100 ürün), ER diyagramı, wireframe.
2. **Hafta 2:** Kimlik doğrulama, `spatie/laravel-permission` rolleri, `/admin` & `/satici` middleware korumaları, kategori CRUD, dinamik mega menü, Türkçe dil paketi.
3. **Hafta 3:** Ürün & varyant kataloğu, 210 benzersiz renk varyantı WebP görseli, ana sayfa vitrini, sayfalama/sıralama, Livewire varyant değişimi.
4. **Hafta 4:** Livewire arama autocomplete, kategoriye özel dinamik URL filtreleri, satıcı başvurusu, satıcı ürün CRUD & Policy koruması, mağaza sayfası (`/magaza/{slug}`).
5. **Hafta 5:** Misafir/üye sepet birleştirme, satıcı bazlı kargo (300 TL ücretsiz eşiği), stok koruması, AJAX favoriler, adres defteri, kuponlar ve birim testler.
6. **Hafta 6:** Checkout, sözleşme onayı, iyzico sandbox 3D Secure, atomik `CreateOrderAction` (`lockForUpdate()` + idempotency), kuyruklu e-posta, Siparişlerim, Dark Mode.
7. **Hafta 7:** `SubOrderStatus` Enum durum makinesi, satıcı kargo takibi, Laravel Notifications (e-posta + zil), 14 gün iade akışı, doğrulanmış yorum & moderasyon.
8. **Hafta 8:** 9 ekranlı Admin Paneli, satıcı onay/red, `CommissionCalculator`, admin & satıcı finansal dashboard'ları, Excel UTF-8 CSV dışa aktarma, Altın Kurallar cross-platform altyapısı.
9. **Hafta 9:** Laravel Sanctum REST API v1, API Resources, Rate Limiting, standart JSON hata formatı, Postman koleksiyonu, Laravel Scout + Türkçe yazım hatasına toleranslı arama, ana sayfa önbellekleme (< 15 sorgu), veritabanı indeksleri ve kuyruklu görsel/rapor işleri.
10. **Hafta 10:** Güvenlik sertleştirmesi (`SecurityHeaders`), üretim ortamı yapılandırmaları (`.env.production.example`, Nginx, Supervisor, Cron `schedule:run`), 93 otomatik test, GitHub Actions CI/CD ve final teslim paketi.

---

## 5. REST API v1 Özeti

- **Kimlik Doğrulama:** Laravel Sanctum Bearer Token (`POST /api/v1/auth/login`, `GET /api/v1/auth/me`, `POST /api/v1/auth/logout`).
- **Katalog:** `GET /api/v1/products`, `GET /api/v1/products/{slug}`, `GET /api/v1/categories`, `GET /api/v1/categories/{slug}`.
- **Sepet & Sipariş:** `GET/POST /api/v1/cart`, `PATCH/DELETE /api/v1/cart/items/{id}`, `GET/POST /api/v1/orders`, `GET /api/v1/orders/{id}`.
- **Dokümantasyon & Postman:** `docs/api/api-dokumantasyonu.md` ve `docs/api/laramart-api-v1.postman_collection.json`.

---

## 6. Performans ve Güvenlik Doğrulama Sonuçları

| Ölçüt | Hedef | Gerçekleşen Sonuç |
| :--- | :--- | :--- |
| 1.000 Ürünlü Ana Sayfa Sorgusu | `< 15 sorgu` | **11 sorgu** (soğuk cache) / **0–3 sorgu** (sıcak cache) |
| Ürün Görsel Optimizasyonu | Hızlı yükleme | 210 görsel WebP + 420px thumbnail (%93,1 boyut azaltımı) |
| Otomatik Test Kapsamı | `≥ 40 test` | **93 Pest testi (2.460+ doğrulama)** |
| Statik Analiz & Kod Stili | Sıfır hata | **Larastan 0 hata** + **Laravel Pint geçti** |
| CI/CD Pipeline | Her push'ta yeşil | GitHub Actions (Pint, Larastan, ShellCheck, Pest, 3 OS script doğrulama) |

### Güvenlik Kontrol Listesi
- **CSRF:** Tüm web formlarında aktif; yalnızca harici ödeme callback istisna.
- **XSS:** Blade `{{ }}` otomatik kaçış (otomatik testle doğrulandı).
- **SQL Injection:** Eloquent ORM ve parametreli sorgular.
- **Mass Assignment:** Tüm modellerde açık `$fillable` listesi.
- **Dosya Yükleme:** Yalnızca `jpg,jpeg,png,webp`, en fazla `2 MB` ve en fazla 5 görsel.
- **Rate Limiting:** Web girişinde 5 deneme, API girişinde 10 istek/dk, genel API 60 istek/dk.
- **HTTP Güvenlik Başlıkları:** `SecurityHeaders` middleware (`nosniff`, `SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, HTTPS'te `HSTS`).

---

## 7. Demo Hesaplar ve Canlıya Alma

- **Yönetici (Admin):** `admin@laramart.test` / `password`
- **Satıcı:** `satici1@laramart.test` / `password` *(ve `satici2`–`satici5`)*
- **Müşteri:** `musteri1@laramart.test` / `password` *(ve `musteri2`–`musteri20`)*
- **Canlıya Alma Şablonları:** `.env.production.example`, `deploy/nginx.conf.example`, `deploy/supervisor-laramart-worker.conf`, `deploy/crontab.example`, `docs/yayin/canliya-alma-rehberi.md`.
