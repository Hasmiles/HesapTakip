# Hesap: canlıya çıkış (Coolify + Cloudflare)

Bu belge Hesap uygulamasının sunucuya nasıl kurulacağını anlatır.
Kısa cümleler, sırayla yapılacak adımlar.

## 1. Mimari

- **Backend (Laravel API):** `backend/` klasörü. Docker imajı olarak Coolify'da çalışır.
- **Adres:** `https://hesap.hasmiles.com` (tek seviye alt alan: Cloudflare'in ücretsiz SSL sertifikası `*.hasmiles.com`'u kapsar, `api.hesap.hasmiles.com` gibi iki seviyeli adresi kapsamaz).
- **Akış:** Telefon → Cloudflare (HTTPS) → Traefik (Coolify) → konteyner (port 8080).
- **Veritabanı:** Coolify'da tek bir **MariaDB** servisi. Sudoku, Vordıl ve Hesap bunu paylaşır; her projenin kendi veritabanı ve kullanıcısı vardır. Dışarıya port açılmaz.
- **Mobil uygulama (Expo):** `frontend/` klasörü. Sunucuya kurulmaz, APK olarak derlenir.
  - API adresini derleme sırasında alır: `EXPO_PUBLIC_API_URL=https://hesap.hasmiles.com/api`
  - Bunu `frontend/eas.json` içinde ilgili profile ekle:
    ```json
    "production": { "autoIncrement": true, "android": { "buildType": "apk" }, "env": { "EXPO_PUBLIC_API_URL": "https://hesap.hasmiles.com/api" } }
    ```
  - Ya da `app.json` → `expo.extra.apiUrl` alanına yaz.
  - Adres verilmeden derlenen APK hiçbir yere bağlanmaz (yerel IP'ye düşmez). Bu bilerek böyle.
  - Adres değişirse yeni APK derlemek gerekir.

## 2. Cloudflare

- `hesap.hasmiles.com` için A kaydı → VPS IP'si, turuncu bulut (proxy) açık.
- SSL/TLS modu: **Full (strict)**. Coolify, Let's Encrypt sertifikası alır.
- Gerçek IP için backend'de `TRUSTED_PROXIES=*` olmalı. Yoksa:
  - istek sınırı herkesi tek kişi sanar,
  - rapor indirme bağlantısı (imzalı link) çalışmaz.

## 3. Veritabanı: ortak MariaDB (Coolify)

1. Ortak MariaDB servisi daha önce kurulduysa yeni servis açma, sadece 2. adımı yap. Kurulmadıysa: Coolify → New Resource → Database → **MariaDB** (ad: `mariadb`). Public port kapalı kalsın.
   MariaDB seçmemizin bir nedeni de imajdaki `mysqldump` istemcisinin MariaDB ile sorunsuz çalışması.
2. Servisin terminalinden root ile bağlan ve uygulamaya ayrı kullanıcı aç:
   ```sql
   CREATE DATABASE hesap CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'hesap'@'%' IDENTIFIED BY 'GUCLU_SIFRE';
   GRANT ALL PRIVILEGES ON hesap.* TO 'hesap'@'%';
   FLUSH PRIVILEGES;
   ```
3. `DB_HOST` olarak servisin iç adını kullan (Coolify'da servis sayfasında yazar).
4. Uygulama root kullanıcısıyla çalışmaz; ayar kontrolü buna izin vermez.

## 4. Coolify uygulama ayarları

| Ayar | Değer |
|---|---|
| Build pack | Dockerfile |
| Repository / branch | `Hasmiles/HesapTakip`, canlı dalı |
| Base directory | `/backend` |
| Dockerfile location | `/Dockerfile` |
| Port (Ports Exposes) | `8080` |
| Domain | `https://hesap.hasmiles.com` |
| Health check path | `/up` (port 8080) |
| Post-deployment command | `php artisan migrate --force && php artisan optimize` |
| Persistent storage | Volume → hedef yol `/var/www/html/storage/app` |
| Scheduled task | `php artisan schedule:run`, sıklık `* * * * *` |

Notlar:
- `/up` veritabanına bakmaz. Veritabanı kısa süre giderse konteyner boşuna yeniden başlamaz.
- `/api/health` veritabanı ve cache'i kontrol eder (200 ya da 503). Uptime izleme (ör. Uptime Kuma) için bunu kullan.
- Ortam ayarları eksikse (APP_KEY, DB, ADMIN_API_SECRET, APP_DEBUG, https APP_URL) her istek 500 döner.
  Bu yüzden `/up` de 500 döner ve hatalı sürüm trafiğe alınmaz. Hata Coolify loglarında yazar.
- İstersen post-deploy komutunun başına `php artisan hesap:check-env &&` ekle; eksik ayar varsa deploy hata verir.
- Docker build sırasında `.env` gerekmez; kontrol sadece HTTP isteklerinde yapılır.

### Zamanlanmış görevler (`schedule:run`)

- 03:00 veritabanı yedeği (`hesap:backup`)
- 03:30 bakiye kontrolü (`hesap:recalc-balances`, sadece rapor eder)
- 04:00 süresi dolan giriş token'larını silme (`sanctum:prune-expired`)

## 5. Canlı ortam değişkenleri

Tam liste ve açıklamalar: `backend/.env.production.example`. Coolify → Environment Variables'a yapıştır.

| Anahtar | Değer |
|---|---|
| `APP_NAME` | `"Çay Ocağı Hesap"` |
| `APP_ENV` | `production` |
| `APP_KEY` | `php artisan key:generate --show` ile üret (staging'den farklı) |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://hesap.hasmiles.com` |
| `APP_TIMEZONE` | `Europe/Istanbul` |
| `APP_LOCALE` | `tr` |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `warning` |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` / `DB_PORT` | MySQL servis adı / `3306` |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `hesap` / `hesap` / güçlü şifre |
| `DB_TIMEOUT` | `5` |
| `SESSION_DRIVER` | `array` (API token kullanır) |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `sync` |
| `TRUSTED_PROXIES` | `*` |
| `SANCTUM_TOKEN_EXPIRATION` | `1440` (1 gün, dakika) |
| `FRONTEND_URL` | Boş. Sadece Expo web sürümü yayınlanırsa onun adresi |
| `ADMIN_API_SECRET` | 64 karakterlik rastgele değer (bkz. bölüm 6) |
| `BACKUP_MYSQLDUMP_PATH` / `BACKUP_KEEP` | `mysqldump` / `14` |
| `SENTRY_DSN` | Boşsa Sentry kapalı |
| `SENTRY_ENVIRONMENT` | `production` |
| `SENTRY_TRACES_SAMPLE_RATE` | `0.1` |
| `SENTRY_SEND_DEFAULT_PII` | `false` |
| `FEATURE_REPORTS` / `FEATURE_CANCELLATIONS` / `FEATURE_MATERIAL_TRANSACTIONS` | `true` |

İlk deploy'dan sonra kullanıcı oluştur (açık kayıt yok):

```
php artisan hesap:user kullaniciadi --name="Adın"
```

Coolify'da uygulamanın **Terminal** sekmesinden çalıştırılır.

### Başlangıç verisi: fiyat listesi ve defterdeki veresiyeler

- Fiyat listesi: `backend/database/seeders/ProductSeeder.php`.
- Veresiyeler: `backend/database/seeders/VeresiyeSeeder.php` içindeki listeye `['Ad Soyad', 'telefon ya da null', borç]` satırları yazılır, deploy edilir.
- İkisi de tekrar çalıştırılabilir: var olan ürünün fiyatını ezmez, aynı adlı müşteriyi ikinci kez eklemez.
- Terminal sekmesinde:

```bash
php artisan db:seed --class=ProductSeeder --force
php artisan db:seed --class=VeresiyeSeeder --force
```

`DemoSeeder` örnek müşteri ve hareket ekler, canlıda **çalıştırma**.

## 6. Admin panele bağlama

1. Anahtar üret: `php -r "echo bin2hex(random_bytes(32));"`
2. Bu değeri **Hesap** uygulamasının Coolify ortamına `ADMIN_API_SECRET` olarak yaz.
3. Aynı değeri **admin panelde** Projeler → Hesap → Düzenle → anahtar alanına gir
   (ya da panelin `.env` dosyasındaki `SEED_HESAP_SECRET` satırına yazıp `php artisan db:seed`).
4. Panelde API adresi: `https://hesap.hasmiles.com`. "Kontrol et" → durum "Ayakta" olmalı.
5. Panel kartları: bugünkü adisyon sayısı, bugün veresiye, bugün kasaya giren, bugünkü gider, müşterilerden alacak, aktif müşteri, ödemesi yaklaşan (5 gün içinde ya da gecikmiş fatura/kira/vergi). Grafik: son 7 gün satış (TL). Ana sayfa özetinde "müşteri · adisyon bugün · ödeme yaklaşıyor" yazar.
6. Panelden açılan bakım modu ve IP engeli herkese açık API'ye uygulanır (`/api/internal/*` hariç).

Canlı, staging ve local için **ayrı** anahtarlar kullan.

## 7. Staging (test ortamı)

- Coolify'da ikinci bir uygulama: aynı repo, test dalı.
- Adres: `https://hesap-staging.hasmiles.com`
- Ayrı veritabanı ve kullanıcı: `hesap_staging`. Canlı veritabanı **kopyalanmaz**.
- Ayrı `APP_KEY`, ayrı `ADMIN_API_SECRET`, `APP_ENV=staging`, `SENTRY_ENVIRONMENT=staging`.
- Örnek ayarlar: `backend/.env.staging.example`.
- Test APK'sı için `eas.json` → `preview` profiline staging adresini ver.

## 8. Yedek

İki katman var:

**a) Coolify veritabanı yedeği (asıl yedek, sunucu dışına)**
1. Coolify → Settings → S3 Storages → Cloudflare R2 (ya da S3) ekle.
   R2 için endpoint: `https://<ACCOUNT_ID>.r2.cloudflarestorage.com`, bölge `auto`.
2. MySQL servisi → Backups → Scheduled backup: her gün 03:15, "Save to S3" açık.
3. Saklama: en az 14 gün.
4. **Bir kez geri yüklemeyi dene** (staging'e). Denenmemiş yedek yedek sayılmaz.

**b) Uygulamanın kendi yedeği (`hesap:backup`, ek güvence)**
- Her gece 03:00'te `storage/app/backups` altına `.sql.gz` yazar, son 14 tanesini tutar.
- Bu klasör kalıcı volume'da olmalı (bölüm 4, persistent storage). Yoksa her deploy'da silinir.
- Elle almak için: `php artisan hesap:backup`
- İlk deploy'dan sonra bir kez elle çalıştır. İmajdaki istemci MariaDB'nin mysqldump'ıdır;
  MySQL 8'e bağlanırken kimlik doğrulama hatası verirse asıl yedek olarak (a) yeterlidir.
- Bu yedek aynı sunucuda durur; sunucu giderse o da gider. Bu yüzden (a) şart.

**Geri yükleme:**
```
gunzip -c hesap-2026-11-21_030000.sql.gz | mysql -h MYSQL_SERVIS -u hesap -p hesap
php artisan hesap:recalc-balances   # bakiyeleri kontrol et
```

## 9. Geri dönüş (rollback)

1. **Kod:** Coolify → uygulama → Deployments → önceki başarılı deploy → **Redeploy**.
   Ya da git'te hatalı commit'i `git revert` edip push et.
2. **Migration:** Tüm migration'ların `down()` metodu var. Son adımı geri almak için:
   `php artisan migrate:rollback --step=1` (önce yedek al!).
   Veri silen bir geri alma yerine çoğu zaman sadece kodu geri almak yeterlidir.
3. **Veri bozulduysa:** uygulamayı bakım moduna al (admin panel ya da `php artisan down`),
   bölüm 8'deki gibi son yedeği geri yükle, `php artisan up`.
4. **Bir özellik sorun çıkarıyorsa:** deploy etmeden kapat (bölüm 10).

## 10. Özellik anahtarları (kill switch)

Varsayılanlar `backend/config/features.php` içinde. Coolify terminalinden:

```
php artisan feature:list
php artisan feature:off reports          # aylık rapor ve PDF/CSV indirme
php artisan feature:off cancellations    # adisyon/tahsilat iptali
php artisan feature:off material_transactions   # malzeme carisi alım/ödeme
php artisan feature:on reports
php artisan feature:reset reports        # config'deki varsayılana dön
```

- Kapalı özellik sunucuda 503 ve Türkçe mesaj döner. Uygulama bu mesajı gösterir.
- `GET /api/features` herkese açık; sadece açık/kapalı bilgisi döner.
- Değer cache'te durur (`CACHE_STORE=database`); deploy'da kaybolmaz. `cache:clear` sonrası varsayılana döner.

## 11. Hata takibi ve analitik

- **Backend (Sentry):** `SENTRY_DSN` gir, yeniden deploy et. Boşsa hiçbir şey gönderilmez.
  Kişisel veri gönderilmez (`SENTRY_SEND_DEFAULT_PII=false`, SQL değerleri kapalı).
  Her yanıtta `X-Request-Id` başlığı var; 500 hatasında bu kimlik yanıtta da döner. Loglarda bununla ara.
- **Mobil (Sentry / PostHog):** Şimdilik eklenmedi, çünkü native modül ve yeni derleme ister.
  Eklemek için: `npx expo install @sentry/react-native` (ve/veya `posthog-react-native`),
  `app.json` → `plugins` içine Sentry eklentisini ekle, DSN'i `EXPO_PUBLIC_SENTRY_DSN` ile ver,
  `eas build` ile yeniden derle. Uygulamadaki `ErrorBoundary` bileşeni hataları buraya iletecek yerdir.

## 12. Canlıya çıkmadan önce kontrol listesi

- [ ] `php artisan test` localde geçiyor.
- [ ] Coolify ortam değişkenleri dolu, `php artisan hesap:check-env` "tamam" diyor.
- [ ] `APP_DEBUG=false`, `APP_ENV=production`, `APP_URL` https.
- [ ] DB kullanıcısı root değil, şifre güçlü, MySQL dışarı açık değil.
- [ ] `TRUSTED_PROXIES=*`.
- [ ] Persistent storage `/var/www/html/storage/app` bağlı.
- [ ] Scheduled task `php artisan schedule:run` her dakika.
- [ ] Coolify MySQL yedeği R2/S3'e gidiyor, bir kez geri yükleme denendi.
- [ ] `https://hesap.hasmiles.com/up` → 200, `/api/health` → `"status":"ok"`.
- [ ] Rastgele bir adres JSON 404 dönüyor, iz (stack trace) görünmüyor.
- [ ] Admin panel "Ayakta" gösteriyor.
- [ ] Kullanıcı `hesap:user` ile oluşturuldu.
- [ ] APK, canlı adresle (`EXPO_PUBLIC_API_URL`) derlendi ve telefonda giriş denendi.
- [ ] Localdeki eski kayıtlar taşınacaksa: yedekten geri yükle, `hesap:recalc-balances` çalıştır.

## 13. Strix ile güvenlik testi

Strix bir yapay zekâ sızma testi (pentest) aracıdır. Gerçekten saldırı dener.

- **Sadece STAGING'e karşı çalıştır.** Canlıya asla.
- Staging'de gerçek müşteri verisi olmasın. Sahte müşteri ve ürünlerle doldur.
- Staging için ayrı bir test kullanıcısı aç: `php artisan hesap:user strix --name="Strix Test"`.
- Strix'e verilecek hedefler:
  - `https://hesap-staging.hasmiles.com/api` (tüm API)
  - Giriş: `POST /api/auth/login` (test kullanıcısı adı ve şifresi)
  - Herkese açık uçlar: `/api/health`, `/api/features`, `/up`, `/api/reports/monthly/download` (imzalı link)
  - Admin uçları: `/api/internal/admin/*` (imzasız isteği reddetmeli)
  - İstersen kaynak kodu: `backend/` klasörü
- Bakılacak konular: giriş olmadan veri okuma, istek sınırı, imzalı link, hata mesajında bilgi sızması,
  admin imzasının atlatılması.
- Test sırasında istek sınırı ve panelin IP engeli Strix'i durdurabilir; bu beklenen bir sonuçtur.
- Test bitince staging veritabanını sıfırla ve test kullanıcısını sil.
