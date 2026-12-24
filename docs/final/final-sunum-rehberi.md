# LaraMart — 15 Dakikalık Final Sunumu ve Canlı Demo Rehberi

## Sunum Öncesi 1 Dakikalık Hazırlık
1. `scripts/windows/reset-db.bat` ile veritabanını temiz demo haline getir.
2. `scripts/windows/start-server.bat` ile sunucuyu ve kuyruk sürecini başlat (`http://127.0.0.1:8000`).
3. Postman'da `docs/api/laramart-api-v1.postman_collection.json` koleksiyonunu hazır aç.

---

## Dakika Dakika Canlı Akış (15 Dakika)

### 1. Açılış ve Vitrin (0:00 – 2:30)
- **Ana Sayfa:** Logo, kampanya bannerları, dinamik mega menü, Çok Satanlar, Yeni Gelenler, **Dark Mode** geçişi.
- **Yazım Hatasına Toleranslı Arama (Hafta 9):** Arama kutusuna `kulaklk` yaz → anlık öneriler ve *"Bunu mu demek istediniz?"* bağlantısı.
- **Dinamik Filtreler:** Telefon & Aksesuar kategorisine gir → kategoriye özel teknik filtreler, URL paylaşılabilirliği ve renk varyantı görsel geçişi.

### 2. Final Kabul Senaryosu — Yeni Üyelik ve 2 Satıcıdan Alışveriş (2:30 – 6:30)
- **Kayıt Ol (`/register`):** Yeni müşteri hesabı oluştur (ör. `hoca@laramart.test`) → giriş yap.
- **2 Farklı Satıcıdan Ürün Ekle:**
  - `TechZone Elektronik` (1. satıcı) → 1 ürün sepete ekle.
  - `ModaEvim Giyim` (2. satıcı) → 1 ürün sepete ekle.
- **Sepet (`/sepet`):** Satıcı bazlı gruplama, 300 TL üstü ücretsiz kargo, `HOSGELDIN10` kupon indirimi.
- **Adres & Ödeme (`/odeme`):** Adres ekle, mesafeli satış sözleşmesini onayla → önce **Başarısız Ödeme** (sepet/stok korunur), sonra **Başarılı Ödeme** → 1 sipariş + 2 alt sipariş + stok düşümü.

### 3. Satıcı Kargo, Bildirim, İade ve Yorum Akışı (6:30 – 9:30)
- **Satıcı (`satici1@laramart.test`):** `/satici/siparisler` ekranında gelen alt siparişi sırayla **Hazırlanıyor → Kargoya Verildi** (kargo firması + takip no) → **Teslim Edildi** yap.
- **Durum Kilidi:** Teslim Edildi sonrası geriye dönüş olmadığını göster.
- **Satıcı Kazançları (`/satici`):** Brüt ciro, komisyon kesintisi, net kazanç ve aylık hakediş tablosu.
- **Müşteri:** Bildirim zili (`/hesabim/bildirimler`), 4 aşamalı kargo çubuğu (`/hesabim/siparisler`), 14 günlük iade talebi ve teslim sonrası açılan yorum formuyla puan/yorum gönderme.

### 4. Yönetici Paneli ve Raporlar (9:30 – 11:30)
- **Admin (`admin@laramart.test`):**
  - `/admin` — Toplam ödenmiş ciro (DB ile birebir tutarlı), günlük ciro, komisyon, 30 günlük satış grafiği, en çok satan 10 ürün.
  - `/admin/yorumlar` — Bekleyen yorumu onayla.
  - `/admin/siparisler` — **Excel/CSV İndir** ve **Kuyrukta Rapor Üret**.
  - Diğer yönetim ekranlarına hızlı bakış (`/admin/saticilar`, `/admin/kategoriler`, `/admin/kuponlar`).

### 5. REST API v1 (Postman) ve Performans/Test Kanıtı (11:30 – 14:00)
- **Postman:**
  1. `POST /api/v1/auth/login` → Sanctum Bearer token al.
  2. `POST /api/v1/cart` → token ile sepete ürün ekle.
  3. `GET /api/v1/orders` → sipariş listesini çek.
  4. Token olmadan `/api/v1/orders` → standart `401 UNAUTHENTICATED` hatasını göster.
- **Performans & Testler:**
  - `php artisan test` çıktısı (**93 test yeşil** — 1.000 ürünlü ana sayfa `< 15` sorgu testi ve güvenlik testleri dahil).
  - GitHub Actions CI yeşil durumu ve `deploy/` üretim şablonları.

### 6. Kapanış ve Sorular (14:00 – 15:00)
- Mimari (Actions, Services, Policies, Form Requests, Enum) ve güvenlik kontrol listesi kısa özeti; hocanın soruları.
