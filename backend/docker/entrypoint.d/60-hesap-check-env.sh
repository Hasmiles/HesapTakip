#!/bin/sh
# Konteyner açılırken canlı ortam ayarlarını kontrol eder ve sonucu
# Coolify loglarına yazar. Sadece ayar ADLARI yazılır, değerler asla.
# Ayar eksikse /up 500 döner ve deploy geri alınır; nedeni bu satırlarda görünür.
# Konteynerin açılmasını engellemez (exit kullanılmaz).

echo "🔎 (hesap:check-env) Ortam ayarları kontrol ediliyor..."
php /var/www/html/artisan hesap:check-env --no-ansi 2>&1 | sed 's/^/   (hesap:check-env) /' || true
