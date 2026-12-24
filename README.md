# LaraMart — Çok Satıcılı E-Ticaret Pazaryeri (v1.0.0)

**Laravel 13**, **Livewire 4**, **Laravel Sanctum**, **Laravel Scout**, **Tailwind CSS v4** ve **SQLite / MySQL 8** ile geliştirilmiş; müşteri, satıcı, yönetici ve REST API v1 katmanlarına sahip çok satıcılı e-ticaret platformu.

## 30 Saniyede Başla (İşletim Sistemine Göre Tek Tık)

Tüm kurulum, başlatma, kapatma, veritabanı sıfırlama, güncelleme, sağlık kontrolü ve kaldırma araçları `scripts/` klasörü altında işletim sistemine göre ayrılmıştır:

| İşletim Sistemi | Klasör | Kurulum | Sunucu Başlat | Sunucu Kapat | Güncelleme | Sağlık Kontrolü | Kaldırma |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Windows 10 / 11** | `scripts/windows/` | `install.bat` | `start-server.bat` | `close-server.bat` | `update.bat` | `doctor.bat` | `uninstall.bat` |
| **macOS (Intel / Apple Silicon)** | `scripts/macos/` | `install.command` | `start.command` | — | `update.command` | `doctor.command` | `uninstall.command` |
| **Linux (Debian / Fedora / Arch)** | `scripts/linux/` | `install.desktop` | `start.desktop` | — | `update.desktop` | `doctor.desktop` | `uninstall.desktop` |

> Windows'ta veritabanını onaylı ve otomatik yedekli şekilde demo durumuna döndürmek için `scripts/windows/reset-db.bat` dosyasını kullanabilirsiniz.
> Kurulum öncesi hiçbir şey indirilmez; her adım tahmini boyutuyla özetlenir ve açık **`E/H`** onayınız istenir.

## Demo Hesaplar (Şifre: `password`)

| Rol | E-posta | Şifre | Panel Adresi |
| :--- | :--- | :--- | :--- |
| **Yönetici (Admin)** | `admin@laramart.test` | `password` | `/admin` |
| **Satıcı** | `satici1@laramart.test` *(1–5)* | `password` | `/satici` |
| **Müşteri** | `musteri1@laramart.test` *(1–20)* | `password` | `/hesabim` |

## Proje Yapısı

```text
LaraMart/
├── app/                   # Actions, Enums, Http (Web & API v1), Jobs, Livewire, Models, Notifications, Policies, Services
├── config/                # Laravel, Sanctum, Scout, Permission ve MediaLibrary yapılandırmaları
├── database/              # 29 Migration, Factory ve 100 ürünlü Seeder (210 WebP varyant görseli)
├── deploy/                # Üretim ortamı Nginx (HTTPS), Supervisor (queue) ve Crontab şablonları
├── docs/                  # Tüm dokümantasyon
│   ├── kilavuzlar/        # Basit Kılavuz, Teknik Kılavuz, SSS, Sunum Listeleri
│   ├── api/               # REST API v1 Dokümanı, Postman Koleksiyonu, Performans Raporu
│   ├── yayin/             # Canlıya Alma (Production) ve Güvenlik Rehberi
│   ├── final/             # Final Proje Raporu ve 15 Dakikalık Canlı Demo Rehberi
│   └── analiz/            # ER diyagramı, wireframe, rakip analizi, kanban görevleri
├── lang/                  # Türkçe uygulama çevirileri
├── logs/                  # Gizlilik maskeli çalışma logları (last-run.log)
├── public/                # Web kökü, WebP görseller, logo ve hızlı yerel router
├── resources/             # Blade şablonları, Dark Mode, Tailwind CSS v4 ve JS varlıkları
├── routes/                # web.php, api.php (v1), auth.php, console.php (Cron)
├── scripts/               # İşletim sistemine göre ayrılmış scriptler (windows/, linux/, macos/, shared/)
├── tests/                 # Unit ve Feature Pest testleri (93 test)
├── user-data/             # Kullanıcı çıktıları (uninstaller asla dokunmaz)
├── .env.production.example# Üretim ortamı şablonu (APP_DEBUG=false, HTTPS, Cron)
├── CHANGELOG.md           # Sürüm değişiklik günlüğü
├── versions.json          # Sabitlenmiş çalışma ortamı ve paket sürümleri
└── README.md
```

## Desteklenen İşletim Sistemleri ve Dağıtımlar

| Aile | Desteklenen Sistemler | Paket Yöneticisi |
| :--- | :--- | :--- |
| **Windows** | Windows 10, Windows 11 (`x86_64` / `ARM64`) | `winget` |
| **macOS** | Desteklenen güncel macOS sürümleri (Intel & Apple Silicon) | `brew` |
| **Debian / Ubuntu** | Debian, Ubuntu, Kubuntu, Xubuntu, Linux Mint, Pop!_OS, Zorin OS, elementary OS, MX Linux | `apt` |
| **Fedora / Red Hat** | Fedora Workstation, Silverblue / Kinoite / Bazzite *(immutable)*, Nobara, RHEL, AlmaLinux, Rocky Linux, CentOS Stream | `dnf` / `rpm-ostree` |
| **Arch Ailesi** | Arch Linux, EndeavourOS, CachyOS, Artix Linux *(OpenRC / runit / s6 / dinit)* | `pacman` |

## Dokümantasyon ve Final Teslim Belgeleri

- **Teknik Bilgisi Olmayanlar İçin:** [Basit Kılavuz](docs/kilavuzlar/basit-kilavuz.md)
- **Geliştiriciler İçin:** [Teknik Kılavuz](docs/kilavuzlar/teknik-kilavuz.md)
- **Sorun Giderme ve Hata Kodları:** [SSS / Sorun Giderme](docs/kilavuzlar/sss.md)
- **REST API v1 & Postman:** [API Dokümantasyonu](docs/api/api-dokumantasyonu.md) • [Postman Koleksiyonu](docs/api/laramart-api-v1.postman_collection.json) • [Performans Raporu](docs/api/performans-raporu.md)
- **Canlıya Alma & Güvenlik:** [Canlıya Alma Rehberi](docs/yayin/canliya-alma-rehberi.md)
- **Final Teslim Paketi:** [Final Proje Raporu](docs/final/proje-raporu.md) • [15 Dakikalık Final Sunum Rehberi](docs/final/final-sunum-rehberi.md)
- **Veritabanı & Tasarım:** [ER Diyagramı](docs/analiz/er-diagram.md) • [Wireframe](docs/analiz/wireframe.html) • [Rakip Analizi](docs/analiz/rakip-analizi.md)
- **Sürüm Geçmişi:** [CHANGELOG.md](CHANGELOG.md) • **Sürüm Tablosu:** [versions.json](versions.json)
