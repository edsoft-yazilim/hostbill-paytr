<!doctype html>
<html>
<head>
    <meta charset="UTF-8">
</head>

<?php
    // PayTR örnek kodunun birebir kopyası
    $merchant_id = 'XXXXXX';
    $merchant_key = 'BURAYA_MERCHANT_KEY';
    $merchant_salt = 'BURAYA_MERCHANT_SALT';

    $merchant_ok_url = "https://example.com/?cmd=clientarea";
    $merchant_fail_url = "https://example.com/?cmd=clientarea";

    $user_basket = base64_encode(json_encode(array(
        array("Test Ürün", "1.00", 1)
    )));

    $merchant_oid = "TEST" . time();
    $test_mode = "1";
    $non_3d = "0";
    $client_lang = "tr";

    $user_ip = "1.2.3.4";
    $email = "test@example.com";

    // 1 TL ödeme - kuruş formatında
    $payment_amount = "100";
    $currency = "TL";
    $payment_type = "card";

    // Tek çekim için "0" kullanılmalı
    $installment_count = "0";

    $post_url = "https://www.paytr.com/odeme";

    // Hash oluştur
    $hash_str = $merchant_id . $user_ip . $merchant_oid . $email . $payment_amount . $payment_type . $installment_count . $currency . $test_mode . $non_3d;
    $token = base64_encode(hash_hmac('sha256', $hash_str . $merchant_salt, $merchant_key, true));

    echo "<h3>Debug Bilgileri</h3>";
    echo "<pre>";
    echo "Hash String: " . $hash_str . "\n";
    echo "Token: " . $token . "\n";
    echo "installment_count: '" . $installment_count . "'\n";
    echo "</pre>";
?>

<body>
    <h2>PayTR Direkt API Test</h2>
    <form action="<?php echo $post_url;?>" method="post">
      Kart Sahibi Adı: <input type="text" name="cc_owner" value="Test Kullanici"><br><br>
      Kart Numarası: <input type="text" name="card_number" value="4355084355084358"><br><br>
      Kart Son Kullanma Ay: <input type="text" name="expiry_month" value="12"><br><br>
      Kart Son Kullanma Yıl: <input type="text" name="expiry_year" value="30"><br><br>
      Kart Güvenlik Kodu: <input type="text" name="cvv" value="000"><br><br>
      <input type="hidden" name="merchant_id" value="<?php echo $merchant_id;?>">
      <input type="hidden" name="user_ip" value="<?php echo $user_ip;?>">
      <input type="hidden" name="merchant_oid" value="<?php echo $merchant_oid;?>">
      <input type="hidden" name="email" value="<?php echo $email;?>">
      <input type="hidden" name="payment_type" value="<?php echo $payment_type;?>">
      <input type="hidden" name="payment_amount" value="<?php echo $payment_amount;?>">
      <input type="hidden" name="currency" value="<?php echo $currency;?>">
      <input type="hidden" name="test_mode" value="<?php echo $test_mode;?>">
      <input type="hidden" name="non_3d" value="<?php echo $non_3d;?>">
      <input type="hidden" name="merchant_ok_url" value="<?php echo $merchant_ok_url;?>">
      <input type="hidden" name="merchant_fail_url" value="<?php echo $merchant_fail_url;?>">
      <input type="hidden" name="user_name" value="Test Kullanici">
      <input type="hidden" name="user_address" value="Test Adres">
      <input type="hidden" name="user_phone" value="05551234567">
      <input type="hidden" name="user_basket" value="<?php echo $user_basket; ?>">
      <input type="hidden" name="debug_on" value="1">
      <input type="hidden" name="client_lang" value="<?php echo $client_lang; ?>">
      <input type="hidden" name="lang" value="<?php echo $client_lang; ?>">
      <input type="hidden" name="paytr_token" value="<?php echo $token; ?>">
      <input type="hidden" name="installment_count" value="<?php echo $installment_count; ?>">
      <input type="hidden" name="no_installment" value="0">
      <input type="hidden" name="max_installment" value="0">
      <br>
      <input type="submit" value="Ödeme Yap" style="padding:15px 30px;font-size:18px;cursor:pointer;">
    </form>
</body>
</html>
