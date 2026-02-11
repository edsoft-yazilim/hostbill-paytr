<?php
/**
 * PayTR Token Test - Direkt PayTR'a istek göndererek token doğrulaması yapar
 */

// Mağaza bilgileri
$merchant_id = 'XXXXXX';
$merchant_key = 'BURAYA_MERCHANT_KEY';
$merchant_salt = 'BURAYA_MERCHANT_SALT';

// Test değerleri
$user_ip = '1.2.3.4';
$merchant_oid = 'TEST' . time();
$email = 'test@test.com';
$payment_amount = '100';  // 1 TL = 100 kuruş
$payment_type = 'card';
$installment_count = '0';  // Tek çekim
$currency = 'TL';
$test_mode = '1';
$non_3d = '0';

// Hash string oluştur (PayTR formatı)
$hash_str = $merchant_id . $user_ip . $merchant_oid . $email . $payment_amount . $payment_type . $installment_count . $currency . $test_mode . $non_3d;

// Token hesapla
$token = base64_encode(hash_hmac('sha256', $hash_str . $merchant_salt, $merchant_key, true));

echo "<h2>PayTR Token Test</h2>";
echo "<style>body{font-family:Arial,sans-serif;margin:20px;} pre{background:#f5f5f5;padding:15px;border-radius:5px;} .success{color:green;} .error{color:red;}</style>";

echo "<h3>1. Değerler</h3>";
echo "<pre>";
echo "merchant_id: {$merchant_id}\n";
echo "merchant_key length: " . strlen($merchant_key) . "\n";
echo "merchant_salt length: " . strlen($merchant_salt) . "\n";
echo "user_ip: {$user_ip}\n";
echo "merchant_oid: {$merchant_oid}\n";
echo "email: {$email}\n";
echo "payment_amount: {$payment_amount}\n";
echo "payment_type: {$payment_type}\n";
echo "installment_count: '{$installment_count}'\n";
echo "currency: {$currency}\n";
echo "test_mode: {$test_mode}\n";
echo "non_3d: {$non_3d}\n";
echo "</pre>";

echo "<h3>2. Hash String</h3>";
echo "<pre>{$hash_str}</pre>";

echo "<h3>3. Generated Token</h3>";
echo "<pre>{$token}</pre>";

// Form oluştur - manuel test için
echo "<h3>4. Test Form (PayTR'a gönderilecek)</h3>";
echo "<form action='https://www.paytr.com/odeme' method='post' target='_blank'>";
echo "<input type='hidden' name='merchant_id' value='{$merchant_id}'>";
echo "<input type='hidden' name='user_ip' value='{$user_ip}'>";
echo "<input type='hidden' name='merchant_oid' value='{$merchant_oid}'>";
echo "<input type='hidden' name='email' value='{$email}'>";
echo "<input type='hidden' name='payment_type' value='{$payment_type}'>";
echo "<input type='hidden' name='payment_amount' value='{$payment_amount}'>";
echo "<input type='hidden' name='currency' value='{$currency}'>";
echo "<input type='hidden' name='test_mode' value='{$test_mode}'>";
echo "<input type='hidden' name='non_3d' value='{$non_3d}'>";
echo "<input type='hidden' name='merchant_ok_url' value='https://example.com/ok'>";
echo "<input type='hidden' name='merchant_fail_url' value='https://example.com/fail'>";
echo "<input type='hidden' name='user_name' value='Test User'>";
echo "<input type='hidden' name='user_address' value='Test Address'>";
echo "<input type='hidden' name='user_phone' value='05551234567'>";
echo "<input type='hidden' name='user_basket' value='" . base64_encode(json_encode([['Test',number_format(1,2,'.',''),1]])) . "'>";
echo "<input type='hidden' name='debug_on' value='1'>";
echo "<input type='hidden' name='client_lang' value='tr'>";
echo "<input type='hidden' name='lang' value='tr'>";
echo "<input type='hidden' name='paytr_token' value='{$token}'>";
echo "<input type='hidden' name='cc_owner' value='Test User'>";
echo "<input type='hidden' name='card_number' value='4355084355084358'>";
echo "<input type='hidden' name='expiry_month' value='12'>";
echo "<input type='hidden' name='expiry_year' value='30'>";
echo "<input type='hidden' name='cvv' value='000'>";
echo "<input type='hidden' name='installment_count' value='{$installment_count}'>";
echo "<input type='hidden' name='no_installment' value='0'>";
echo "<input type='hidden' name='max_installment' value='0'>";
echo "<br><button type='submit' style='padding:10px 20px;font-size:16px;cursor:pointer;'>PayTR'a Gönder (Test)</button>";
echo "</form>";
