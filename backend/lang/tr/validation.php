<?php

/*
| Türkçe doğrulama mesajları. Uygulamada kullanılan kurallar çevrildi;
| çevrilmeyen bir kural olursa İngilizce mesaja düşer.
*/

return [
    'accepted' => ':attribute kabul edilmelidir.',
    'alpha_dash' => ':attribute sadece harf, rakam, tire ve alt çizgi içerebilir.',
    'array' => ':attribute bir liste olmalıdır.',
    'boolean' => ':attribute alanı doğru veya yanlış olmalıdır.',
    'date' => ':attribute geçerli bir tarih olmalıdır.',
    'date_format' => ':attribute :format biçiminde olmalıdır.',
    'email' => ':attribute geçerli bir e-posta adresi olmalıdır.',
    'exists' => 'Seçilen :attribute geçersiz.',
    'in' => 'Seçilen :attribute geçersiz.',
    'integer' => ':attribute tam sayı olmalıdır.',
    'max' => [
        'array' => ':attribute en fazla :max öğe içerebilir.',
        'file' => ':attribute en fazla :max kilobayt olabilir.',
        'numeric' => ':attribute en fazla :max olabilir.',
        'string' => ':attribute en fazla :max karakter olabilir.',
    ],
    'min' => [
        'array' => ':attribute en az :min öğe içermelidir.',
        'file' => ':attribute en az :min kilobayt olmalıdır.',
        'numeric' => ':attribute en az :min olmalıdır.',
        'string' => ':attribute en az :min karakter olmalıdır.',
    ],
    'nullable' => '',
    'numeric' => ':attribute sayı olmalıdır.',
    'regex' => ':attribute biçimi geçersiz.',
    'required' => ':attribute alanı zorunludur.',
    'string' => ':attribute metin olmalıdır.',
    'unique' => 'Bu :attribute zaten kayıtlı.',

    'attributes' => [
        'name' => 'ad',
        'username' => 'kullanıcı adı',
        'password' => 'şifre',
        'phone' => 'telefon',
        'email' => 'e-posta',
        'price' => 'fiyat',
        'discount_price' => 'indirimli fiyat',
        'amount' => 'tutar',
        'description' => 'açıklama',
        'date' => 'tarih',
        'due_date' => 'son ödeme tarihi',
        'paid_at' => 'ödeme tarihi',
        'title' => 'başlık',
        'type' => 'tür',
        'items' => 'ürünler',
        'items.*.product_id' => 'ürün',
        'items.*.quantity' => 'adet',
        'payment_method' => 'ödeme yöntemi',
        'opening_balance' => 'açılış bakiyesi',
        'notes' => 'not',
        'reason' => 'iptal nedeni',
        'month' => 'ay',
        'format' => 'dosya biçimi',
    ],
];
