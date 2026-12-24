# LaraMart — 9. Hafta Performans ve Arama Raporu

## 1. Önbellek (Cache) Mimarisi

`App\Support\CatalogCache` sürüm anahtarlı (`laramart.catalog.version`) önbellek stratejisi kullanır:

- **Önbelleğe alınan bloklar:**
  - Ana sayfa kampanya afişleri (`homepageBanners`)
  - Mega menü ve API kategori ağacı (`megaMenuCategories`)
  - Ana sayfa Çok Satanlar ve Yeni Gelenler ürün blokları (`homepageProducts`)
  - Kategori/arama filtre seçenekleri (`filterOptions`)
  - Yazım hatasına toleranslı arama sözlüğü (`searchIndex`)
- **Otomatik önbellek temizleme:** `Product`, `ProductVariant`, `Category`, `Brand`, `Banner` veya `Review` kayıtlarında herhangi bir ekleme, güncelleme veya silme olduğunda `CatalogCache::flush()` otomatik tetiklenir.

---

## 2. 1.000 Ürünlü Veritabanı Ana Sayfa Sorgu Analizi

- **Hedef (Kabul Kriteri):** Ana sayfa 1.000 ürünlü veritabanında **15'ten az SQL sorgusu** ile açılmalıdır.
- **Teknik Optimizasyonlar:**
  - Çok Satanlar (8 ürün) ve Yeni Gelenler (8 ürün) kimlikleri hafif sorgularla çekilip tek bir birleştirilmiş `whereIn` + eager loading (`with(['seller', 'category', 'brand', 'variants', 'media'])`) ile yüklenir.
  - N+1 sorguları tamamen engellenmiştir.
- **Ölçülen Sonuç (Pest otomatik testiyle doğrulanmıştır):**
  - **Soğuk önbellek (ilk açılış):** **11 SQL sorgusu** (< 15)
  - **Sıcak önbellek (sonraki açılışlar — misafir):** **0 SQL sorgusu** (< 15)
  - **Sıcak önbellek (giriş yapmış müşteri):** **3 SQL sorgusu** (< 15)

> **Debugbar ile Canlı Gösterim:** `.env` dosyasında `DEBUGBAR_ENABLED=true` yapılarak ana sayfa altında sorgu sayısının `< 15` olduğu canlı gösterilebilir (sunum dışı yüksek hız için varsayılan `false` tutulur).

---

## 3. Veritabanı İndeksleri

Migration dosyalarıyla eklenen performans indeksleri (`2026_11_28_100001_add_performance_indexes` + `2026_12_24_155000_add_week9_indexes`):

| Tablo | İndeksli Alanlar | Amaç |
| --- | --- | --- |
| `products` | `slug` (unique), `status`, `(seller_id, status)`, `(category_id, status)`, `(status, brand_id)`, `(status, id)`, `name` | Vitrin, mağaza, kategori ve arama sorguları |
| `categories` | `slug` (unique), `(parent_id, sort)` | Mega menü ve kategori ağacı |
| `brands` | `slug` (unique), `name` | Marka filtresi ve arama |
| `sellers` | `slug` (unique), `status` | Mağaza vitrini ve onaylı satıcı kontrolü |
| `product_variants` | `(product_id, color, size)`, `(product_id, price, discount_price)` | Varyant ve fiyat aralığı filtreleri |
| `reviews` | `(product_id, is_approved, rating)` | Puan ortalaması ve minimum puan filtresi |
| `orders` | `(user_id, payment_status)`, `(payment_status, created_at)` | Müşteri siparişleri ve 30 günlük admin grafiği |
| `sub_orders` | `status`, `(seller_id, status)` | Satıcı sipariş yönetimi |
| `returns` | `status` | İade ekranı |
| `banners` | `(is_active, sort)` | Ana sayfa slider |

---

## 4. Laravel Scout + Yazım Hatasına Toleranslı Arama

- **Paket:** `laravel/scout` (`SCOUT_DRIVER=database` varsayılan; `.env` üzerinden `SCOUT_DRIVER=meilisearch` olarak tek satırda Meilisearch'e geçirilebilir).
- **Servis:** `App\Services\ProductSearchService`
  1. Birincil arama Laravel Scout (`Product::search($query)`) ve marka/kategori eşleşmesiyle çalışır.
  2. Doğrudan eşleşme yoksa Türkçe karakter normalizasyonu (`ş→s, ı→i, ğ→g, ü→u, ö→o, ç→c`) ve **Levenshtein mesafesi** ile yazım hatası toleransı devreye girer (ör. `kulaklk` → `kulaklık`, `klavy` → `klavye`, `espreso` → `espresso`).
  3. Hem web arayüzünde (`/arama` ve üst menü autocomplete) hem de REST API'de (`/api/v1/products?q=kulaklk`) `did_you_mean` önerisiyle çalışır.

---

## 5. Kuyruğa (Queue) Alınan Ağır İşler

| İş Türü | Sınıf | Tetikleyici |
| --- | --- | --- |
| E-posta & Bildirimler | `OrderConfirmationMail`, `SubOrderStatusUpdatedNotification`, `ReturnRequestDecidedNotification`, `SellerApplicationDecidedNotification`, `OrdersReportReadyNotification` | Sipariş, kargo, iade, satıcı onayı, rapor hazır |
| Görsel İşleme | `App\Jobs\ProcessProductImageJob` | Satıcı ürün görseli yüklediğinde |
| Rapor Üretimi | `App\Jobs\GenerateOrdersReportJob` | Admin panelinden "Kuyrukta Rapor Üret" tıklandığında |
