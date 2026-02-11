<?php
/**
 * PayTR Hash Test Script
 * Bu scripti tarayıcıda veya CLI'da çalıştırarak hash hesaplamasını test edin
 */

// KENDI DEGERLERINIZI GIRIN
$merchant_id    = 'XXXXXX';  // Mağaza No
$merchant_key   = 'BURAYA_MERCHANT_KEY';  // Mağaza Anahtarı
$merchant_salt  = 'BURAYA_MERCHANT_SALT'; // Mağaza Gizli Anahtarı

$merchant_oid   = 'TEST' . time();
$email          = 'test@test.com';
$payment_amount = 10000; // 100.00 TL = 10000 kuruş
$currency       = 'TL';
$test_mode      = '1';
$no_installment = '1';  // Tek çekim
$max_installment = '0';

// Sepet: [["Ürün Adı", "Birim Fiyat (TL)", Adet]]
$user_basket = base64_encode(json_encode([
    ["Test Urun", "100.00", 1]
]));

// Hash string oluştur
$hash_str = $merchant_id .
            $merchant_oid .
            $email .
            $payment_amount .
            $user_basket .
            $no_installment .
            $max_installment .
            $currency .
            $test_mode;

// Token hesapla
$paytr_token = base64_encode(
    hash_hmac('sha256', $hash_str . $merchant_salt, $merchant_key, true)
);

// Sonuçları göster
echo "=== PayTR Hash Test ===\n\n";
echo "merchant_id: $merchant_id\n";
echo "merchant_oid: $merchant_oid\n";
echo "email: $email\n";
echo "payment_amount: $payment_amount\n";
echo "user_basket: $user_basket\n";
echo "user_basket (decoded): " . base64_decode($user_basket) . "\n";
echo "no_installment: $no_installment\n";
echo "max_installment: $max_installment\n";
echo "currency: $currency\n";
echo "test_mode: $test_mode\n";
echo "\n";
echo "hash_str: $hash_str\n";
echo "hash_str + salt: " . $hash_str . $merchant_salt . "\n";
echo "\n";
echo "paytr_token: $paytr_token\n";