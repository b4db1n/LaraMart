# LaraMart REST API v1 Dokümantasyonu

LaraMart, mobil uygulamalar ve harici istemciler için **Laravel Sanctum** tabanlı token kimlik doğrulamalı REST API v1 sunar.

- **Temel URL:** `http://127.0.0.1:8000/api/v1`
- **Postman Koleksiyonu:** `docs/api/laramart-api-v1.postman_collection.json`
- **İçerik Tipi:** `Accept: application/json`, `Content-Type: application/json`

---

## 1. Kimlik Doğrulama (Laravel Sanctum)

Korunan uç noktalarda `Authorization` başlığına Bearer token eklenir:

```http
Authorization: Bearer <token>
```

### Giriş Yap (`POST /api/v1/auth/login`)
- **Rate Limit:** Dakikada 10 istek (`api-auth`)
- **İstek:**
```json
{
  "email": "musteri1@laramart.test",
  "password": "password",
  "device_name": "postman-demo"
}
```
- **Yanıt (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "token": "1|xxxxxxxxxxxxxxxxxxxxxxxx",
    "token_type": "Bearer",
    "user": {
      "id": 7,
      "name": "Ayşe Yılmaz",
      "email": "musteri1@laramart.test",
      "roles": ["customer"]
    }
  }
}
```

### Profilim (`GET /api/v1/auth/me`)
- Token sahibi kullanıcı bilgisini döndürür.

### Çıkış Yap (`POST /api/v1/auth/logout`)
- Mevcut Bearer token'ı iptal eder.

---

## 2. Katalog Uç Noktaları (Herkese Açık)

| Metot | Adres | Açıklama |
| --- | --- | --- |
| `GET` | `/api/v1/products` | Sayfalı ürün listesi (`per_page=1..50`), filtreler (`q`, `kategori`, `marka`, `min`, `max`, `renk`, `beden`, `puan`, `sirala`) ve yazım hatasına toleranslı arama (`did_you_mean`) |
| `GET` | `/api/v1/products/{slug}` | Ürün detayı, varyantlar, görseller, ortalama puan |
| `GET` | `/api/v1/categories` | Önbellekli kategori ağacı (ana ve alt kategoriler) |
| `GET` | `/api/v1/categories/{slug}` | Kategori detayı ve sayfalı ürünleri |

---

## 3. Sepet Uç Noktaları (`auth:sanctum`)

| Metot | Adres | Açıklama |
| --- | --- | --- |
| `GET` | `/api/v1/cart` | Satıcı bazlı gruplanmış sepet, kargo ve toplam özeti |
| `POST` | `/api/v1/cart` *(veya `/api/v1/cart/items`)* | Sepete varyant ekler (`variant_id`, `quantity`), stok kontrolü yapar |
| `PATCH` | `/api/v1/cart/items/{id}` | Sepetteki ürün adedini günceller (`quantity: 0` siler) |
| `DELETE` | `/api/v1/cart/items/{id}` | Ürünü sepetten kaldırır |

---

## 4. Sipariş Uç Noktaları (`auth:sanctum`)

| Metot | Adres | Açıklama |
| --- | --- | --- |
| `GET` | `/api/v1/orders` | Kullanıcının sayfalı sipariş listesi ve satıcı bazlı alt siparişleri |
| `POST` | `/api/v1/orders` | Mevcut sepetten transaction + `lockForUpdate()` ile sipariş oluşturur (`address_id` opsiyonel, `coupon_code` opsiyonel, `idempotency_key` opsiyonel) |
| `GET` | `/api/v1/orders/{id}` | Sipariş detayı (`OrderPolicy` ile yalnızca kendi siparişi) |

---

## 5. Rate Limiting ve Standart Hata Formatı

| Kural | Limit | Kapsam |
| --- | --- | --- |
| `api` | 60 istek / dk | Tüm `/api/v1/*` uç noktaları |
| `api-auth` | 10 istek / dk | `POST /api/v1/auth/login` |
| `api-write` | 20 istek / dk | Sepet değiştirme ve sipariş oluşturma |

Tüm API hataları standart JSON formatında döner:

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Gönderilen veriler doğrulamadan geçemedi.",
    "details": {
      "variant_id": ["Seçili varyant geçersiz."]
    }
  }
}
```

Hata kodları: `VALIDATION_ERROR` (422), `DOMAIN_ERROR` (422), `UNAUTHENTICATED` (401), `FORBIDDEN` (403), `NOT_FOUND` (404), `RATE_LIMITED` (429).

---

## 6. Postman ile Hızlı Demo Akışı

1. Postman'da **Import** → `docs/api/laramart-api-v1.postman_collection.json` dosyasını aç.
2. **1. Giriş Yap (Login)** isteğini gönder → token otomatik kaydedilir.
3. **Ürünleri Listele** isteğini gönder → ilk ürünün `variant_id` değeri otomatik kaydedilir.
4. **Sepete Ürün Ekle** (`POST /api/v1/cart`) isteğini gönder → sepet özeti döner.
5. **Sipariş Listemi Çek** (`GET /api/v1/orders`) veya **Sepetten Sipariş Oluştur** (`POST /api/v1/orders`) isteğini gönder.
