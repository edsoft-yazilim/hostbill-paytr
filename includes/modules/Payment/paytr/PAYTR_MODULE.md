# PayTR Ödeme Modülü - HostBill Entegrasyonu

> **Versiyon:** 3.0+
> **Platform:** HostBill
> **Desteklenen Para Birimleri:** TRY, TL, USD, EUR, GBP, RUB

---

## İçindekiler

1. [Genel Bakış](#genel-bakış)
2. [Dosya Yapısı](#dosya-yapısı)
3. [Kurulum ve Yapılandırma](#kurulum-ve-yapılandırma)
4. [Ödeme Akışı](#ödeme-akışı)
5. [Token Oluşturma ve Güvenlik](#token-oluşturma-ve-güvenlik)
6. [Kart Ailesi ve Taksit Sistemi](#kart-ailesi-ve-taksit-sistemi)
7. [BIN Sorgulama](#bin-sorgulama)
8. [Admin Yönetim Paneli](#admin-yönetim-paneli)
9. [API Uç Noktaları](#api-uç-noktaları)
10. [İade İşlemleri](#iade-işlemleri)
11. [Hata Ayıklama](#hata-ayıklama)
12. [Teknik Notlar](#teknik-notlar)

---

## Genel Bakış

PayTR modülü, HostBill üzerinde kredi kartı ile ödeme almayı sağlayan kapsamlı bir ödeme geçidi entegrasyonudur. Temel özellikleri:

- **3D Secure ve Non-3D** ödeme desteği
- **Taksitli ödeme** (2-12 ay)
- **Kart ailesi bazlı komisyon yönetimi** (tarih ve tutar bazlı kurallar)
- **Otomatik BIN sorgulama** ile kart programı tespiti
- **Çoklu para birimi** desteği ve otomatik kur dönüşümü
- **Özel kart formu** — gerçek zamanlı validasyon, Luhn kontrolü, kart tipi algılama
- **İade işleme** API üzerinden

---

## Dosya Yapısı

```
includes/modules/Payment/paytr/
├── class.paytr.php                      # Ana modül sınıfı (~2500 satır)
├── callback/
│   └── callback.php                     # IPN callback handler
├── admin/
│   └── class.paytr_controller.php       # Admin panel controller
├── user/
│   └── class.paytr_controller.php       # Kullanıcı tarafı controller
├── ajax/
│   └── installments.php                 # BIN sorgulama & taksit hesaplama (AJAX)
├── templates/
│   ├── admin/
│   │   ├── card_families.tpl            # Kart ailesi listesi
│   │   ├── edit_card_family.tpl         # Kart ailesi düzenleme formu
│   │   └── css/                         # Admin stilleri
├── test_hash.php                        # Hash hesaplama testi
├── test_token.php                       # Token ve API testi (kapsamlı debug)
├── test_paytr_exact.php                 # Resmi PayTR örneği
├── test_curl.php                        # CURL test
└── test_official_example.php            # Referans implementasyon
```

---

## Kurulum ve Yapılandırma

### Modül Aktivasyonu

Modül aktif edildiğinde `install()` metodu otomatik olarak `hb_paytr_card_families` tablosunu oluşturur.

### Yapılandırma Ayarları

| Ayar | Tip | Varsayılan | Açıklama |
|------|-----|------------|----------|
| **Mağaza ID** | input | — | PayTR'den alınan Merchant ID |
| **Mağaza Anahtarı** | input | — | Merchant API Key (şifre) |
| **Mağaza Gizli Anahtarı** | input | — | Merchant Salt (hash için) |
| **Test Modu** | checkbox | `1` | Test modu aktif/pasif |
| **Non-3D** | checkbox | `0` | 3D'siz ödeme izni |
| **Taksit** | checkbox | `0` | Taksit desteği |
| **Maksimum Taksit** | select | — | Maksimum taksit sayısı (2-12) |
| **Hata Ayıklama Modu** | checkbox | `1` | Debug log aktif/pasif |
| **Müşteri Dili** | select | `tr` | Ödeme sayfası dili (tr/en) |
| **Para Birimi Seçimi** | checkbox | `1` | Müşterinin USD/TL seçimi yapabilmesi |

---

## Ödeme Akışı

### 1. Form Gösterimi (`drawForm`)

Kullanıcıya özel bir kart formu sunulur:

```
┌──────────────────────────────────────┐
│  Kart Sahibi: [________________]     │
│  Kart No:     [0000 0000 0000 0000]  │
│  Son Kullanma: [MM/YY]  CVV: [___]   │
│                                      │
│  ┌─ Taksit Seçenekleri ───────────┐  │
│  │ ○ Tek Çekim      500.00 TL    │  │
│  │ ○ 3 Taksit       172.50 TL/ay │  │
│  │ ○ 6 Taksit        88.33 TL/ay │  │
│  │ ○ 9 Taksit        60.00 TL/ay │  │
│  └────────────────────────────────┘  │
│              [Ödeme Yap]             │
└──────────────────────────────────────┘
```

**Form özellikleri:**
- Kart numarası otomatik formatlanır (4'lü gruplar)
- Luhn algoritması ile geçerlilik kontrolü
- Kart tipi algılama (VISA, Mastercard, AMEX, Troy)
- 6+ hane girildiğinde AJAX ile BIN sorgulama tetiklenir
- Taksit seçenekleri dinamik olarak hesaplanır

### 2. Ödeme İşleme (`capture`)

```
Kullanıcı Form Gönderir
        │
        ▼
  Kart bilgileri POST'tan alınır
        │
        ▼
  Client IP tespit edilir
        │
        ▼
  Benzersiz merchant_oid oluşturulur
  (Format: HB{invoice_id}T{timestamp})
        │
        ▼
  HMAC-SHA256 token üretilir
        │
        ▼
  Ödeme bilgileri SESSION'a kaydedilir
        │
        ├──── 3D Secure (varsayılan) ────┐
        │     Gizli form ile PayTR'ye    │
        │     otomatik yönlendirme       │
        │                                │
        ├──── Non-3D (sync_mode=1) ──────┐
        │     Doğrudan API yanıtı        │
        │     Anında sonuç               │
        ▼                                ▼
  PayTR 3D sayfası gösterilir     JSON yanıt işlenir
        │                                │
        ▼                                ▼
  Callback ile sonuç döner        İşlem kaydedilir
```

### 3. IPN Callback (`callback`)

PayTR, ödeme sonucunu callback URL'sine POST eder:

```
PayTR POST → callback.php
        │
        ▼
  Hash doğrulaması yapılır
        │
        ▼
  merchant_oid'den invoice_id çıkarılır
  (regex: /HB(\d+)T\d+/)
        │
        ▼
  Duplicate kontrol (draftTransaction)
        │
        ▼
  SESSION'dan ödeme bilgisi alınır
        │
        ├── status = "success" → İşlem kaydedilir, fatura ödendi
        │
        └── status ≠ "success" → Hata loglanır
        │
        ▼
  "OK" yanıtı döndürülür
```

**Callback payload:**

| Alan | Açıklama |
|------|----------|
| `merchant_oid` | Sipariş referansı (`HB{id}T{ts}`) |
| `status` | `success` veya hata |
| `total_amount` | Tutar (kuruş cinsinden) |
| `hash` | HMAC doğrulama hash'i |
| `failed_reason_code` | Hata kodu (başarısızsa) |
| `failed_reason_msg` | Hata mesajı (başarısızsa) |

---

## Token Oluşturma ve Güvenlik

Tüm API iletişimlerinde **HMAC-SHA256** kullanılır:

```php
$token = base64_encode(hash_hmac('sha256', $hash_str . $merchant_salt, $merchant_key, true));
```

### Ödeme Token'ı

```
hash_str = merchant_id + user_ip + merchant_oid + email +
           payment_amount + payment_type + installment_count +
           currency + test_mode + non_3d
```

> **Dikkat:** Sıralama kritiktir! Değerler bu sırayla birleştirilmelidir.

### Callback Doğrulama Hash'i

```
hash_str = merchant_oid + merchant_salt + status + total_amount
token = base64(HMAC-SHA256(hash_str, merchant_key))
```

### BIN Sorgulama Token'ı

```
hash_str = bin_number + merchant_id + merchant_salt
token = base64(HMAC-SHA256(hash_str, merchant_key))
```

### İade Token'ı

```
hash_str = merchant_id + merchant_oid + return_amount + merchant_salt
token = base64(HMAC-SHA256(hash_str, merchant_key))
```

---

## Kart Ailesi ve Taksit Sistemi

### Kart Ailesi Tanımları

Modül, PayTR'nin desteklediği kart programlarını yönetir:

| Program Adı | Banka | Anahtar |
|-------------|-------|---------|
| Axess | Akbank | `axess` |
| Bonus | Garanti BBVA | `bonus` |
| CardFinans | QNB Finansbank | `cardfinans` |
| Combo | Halkbank | `combo` |
| World | Yapı Kredi | `world` |
| Paraf | Halkbank | `paraf` |
| Advantage | HSBC | `advantage` |
| Maximum | İş Bankası | `maximum` |
| Sağlam Kart | Kuveyt Türk | `saglamkart` |
| Miles & Smiles | Garanti BBVA | `miles_smiles` |
| Wings | Akbank | `wings` |
| Bankkart | Ziraat Bankası | `bankkart` |
| Diğer | — | `none` |

### Veritabanı Şeması (`hb_paytr_card_families`)

```sql
id                      VARCHAR(50)   -- PK (cf_XXXXX)
card_family_name        VARCHAR(255)  -- PayTR program adı
type                    VARCHAR(50)   -- Kart tipi (Kredi/Banka/Ön Ödemeli)
bin_prefixes            TEXT          -- Deprecated (BIN servisi kullanılıyor)
single_payment_pos      VARCHAR(100)  -- Tek çekim POS
installment_payment_pos VARCHAR(100)  -- Taksitli POS
show_in_installment_list TINYINT(1)  -- Müşteriye gösterilsin mi
status                  VARCHAR(20)   -- active / inactive
installment_rules       TEXT          -- JSON taksit kuralları
created_at              TIMESTAMP
updated_at              TIMESTAMP
```

### Taksit Kuralı Yapısı (JSON)

```json
{
  "installment_count": 3,
  "commission_rate": 2.5,
  "bank_commission_rate": 1.2,
  "min_amount": "50.00",
  "max_amount": "5000.00",
  "start_at": "2026-01-01",
  "end_at": "2026-12-31"
}
```

Kurallar şu kriterlere göre filtrelenir:
- **Tarih aralığı:** `start_at ≤ bugün ≤ end_at`
- **Tutar aralığı:** `min_amount ≤ tutar ≤ max_amount`
- **Maksimum taksit:** Genel yapılandırmadaki limit

### Taksit Hesaplama Formülü

```
komisyonlu_toplam = baz_tutar × (1 + komisyon_oranı / 100)
aylık_taksit = komisyonlu_toplam / taksit_sayısı
```

---

## BIN Sorgulama

Müşteri kart numarasının ilk 6+ hanesini girdiğinde AJAX ile BIN sorgulama yapılır.

### İstek

```
POST https://www.paytr.com/odeme/api/bin-detail

Parametreler:
  bin_number   = İlk 6-8 hane
  merchant_id  = Mağaza ID
  paytr_token  = HMAC token
```

### Yanıt

```json
{
  "status": "success",
  "brand": "VISA",
  "card_type": "CREDIT CARD",
  "card_program": "BONUS",
  "issuer": "Garanti BBVA",
  "bank_code": "62"
}
```

### Akış

```
Kullanıcı 6+ hane girer
    │
    ▼
AJAX → /ajax/installments.php
    │
    ▼
PayTR BIN servisi sorgulanır
    │
    ▼
card_program → card_family_name eşleştirilir
    │
    ▼
Veritabanından ilgili kart ailesi bulunur
    │
    ▼
Geçerli taksit kuralları filtrelenir
    │
    ▼
Taksit seçenekleri hesaplanıp döndürülür
```

---

## Admin Yönetim Paneli

### Rotalar

| URL | Açıklama |
|-----|----------|
| `?cmd=paytr&action=card_families` | Kart ailesi listesi |
| `?cmd=paytr&action=edit_card_family&id={id}` | Kart ailesi düzenleme/oluşturma |
| `?cmd=paytr&action=delete_card_family&id={id}` | Kart ailesi silme |
| `?cmd=paytr&action=ajax_get_card_family&id={id}` | AJAX veri çekme |

### Kart Ailesi Yönetimi

Admin panelinden şunlar yapılabilir:
- Yeni kart ailesi tanımlama
- Taksit kuralları ekleme/düzenleme/silme
- Tarih ve tutar bazlı kampanya kuralları oluşturma
- POS bilgisi girme (tek çekim / taksitli)
- Kart ailesini aktif/pasif yapma
- Müşteri taksit listesinde göster/gizle

---

## API Uç Noktaları

| Uç Nokta | Yöntem | Açıklama |
|-----------|--------|----------|
| `https://www.paytr.com/odeme` | POST | Ana ödeme işlemi |
| `https://www.paytr.com/odeme/api/bin-detail` | POST | BIN sorgulama servisi |
| `https://www.paytr.com/odeme/iade` | POST | İade işlemi |

### Ödeme POST Parametreleri

| Parametre | Açıklama | Örnek |
|-----------|----------|-------|
| `merchant_id` | Mağaza ID | `123456` |
| `user_ip` | Müşteri IP adresi | `192.168.1.1` |
| `merchant_oid` | Sipariş numarası | `HB1042T1707312345` |
| `email` | Müşteri e-posta | `musteri@email.com` |
| `payment_amount` | Tutar (kuruş) | `50000` (= 500.00 TL) |
| `payment_type` | Ödeme tipi | `card` |
| `installment_count` | Taksit sayısı | `0` (tek çekim), `3`, `6`... |
| `currency` | Para birimi | `TL` |
| `test_mode` | Test modu | `1` veya `0` |
| `non_3d` | 3D'siz ödeme | `1` veya `0` |
| `paytr_token` | HMAC token | Base64 string |
| `cc_owner` | Kart sahibi | `AD SOYAD` |
| `card_number` | Kart numarası | `4355084355084358` |
| `expiry_month` | Son kullanma ay | `12` |
| `expiry_year` | Son kullanma yıl | `30` |
| `cvv` | CVV kodu | `000` |
| `user_basket` | Sepet (base64 JSON) | `W1si...` |
| `merchant_ok_url` | Başarılı dönüş URL | — |
| `merchant_fail_url` | Başarısız dönüş URL | — |
| `sync_mode` | Senkron mod (Non-3D) | `1` |

---

## İade İşlemleri

`refund()` metodu ile API üzerinden iade yapılabilir:

```php
$module->refund($transaction_number, $amount);
```

### İade Token'ı

```
hash_str = merchant_id + merchant_oid + return_amount + merchant_salt
token = base64(HMAC-SHA256(hash_str, merchant_key))
```

### İade POST Parametreleri

```
merchant_id    = Mağaza ID
merchant_oid   = Orijinal sipariş numarası
return_amount  = İade tutarı (kuruş)
paytr_token    = HMAC token
```

---

## Hata Ayıklama

### Debug Modu

`Hata Ayıklama Modu` açık olduğunda modül detaylı log tutar:

- Token oluşturma adımları
- API istek/yanıt detayları
- Kart bilgisi (maskelenmiş: `XXXX-XXXX-XXXX-XXXX`)
- Callback doğrulama sonuçları
- Taksit hesaplama detayları

### Test Dosyaları

| Dosya | Kullanım |
|-------|----------|
| `test_hash.php` | Hash hesaplama doğrulama |
| `test_token.php` | Kapsamlı token testi ve API debug |
| `test_paytr_exact.php` | Resmi PayTR örneği ile karşılaştırma |
| `test_curl.php` | CURL bağlantı testi |
| `test_official_example.php` | Referans implementasyon |

---

## Teknik Notlar

### Kritik Kurallar

1. **payment_amount her zaman kuruş cinsindendir:**
   ```php
   $amount_kurus = (int) round($amount * 100);
   // 500.00 TL → 50000
   ```

2. **installment_count değerleri:**
   - Tek çekim: `"0"` (not `"1"`)
   - Taksitli: `"2"`, `"3"`, ... `"12"`

3. **Para birimi normalizasyonu:**
   - HostBill'de `TRY` kullanılır
   - PayTR API'ye `TL` olarak gönderilir

4. **Token hash sıralaması kritiktir** — parametreler belirtilen sırada birleştirilmelidir, aksi halde token geçersiz olur.

5. **merchant_oid formatı:**
   - Sadece alfanümerik: `HB{invoice_id}T{timestamp}`
   - Callback'te regex ile invoice_id çıkarılır: `/HB(\d+)T\d+/`

6. **Kart bilgileri asla loglanmaz** — maskeleme uygulanır.

### Veritabanı Tablosu Otomatik Oluşturma

Modül ilk kullanımda `hb_paytr_card_families` tablosunu otomatik oluşturur. Eski versiyon tanımları (`v2 bank definitions`) otomatik olarak v3 kart ailelerine migrate edilir.

### Güvenlik Önlemleri

- Tüm API isteklerinde HMAC-SHA256 imza doğrulaması
- Callback'lerde hash kontrolü
- Kart verilerinin loglanmaması
- SSL doğrulama aktif (varsayılan)
- CSRF koruması (admin işlemlerinde token kontrolü)

---

## Desteklenen Özellikler Özeti

| Özellik | Durum |
|---------|-------|
| 3D Secure ödemeler | ✅ |
| Non-3D ödemeler | ✅ |
| Çoklu para birimi | ✅ |
| Taksitli ödeme (2-12 ay) | ✅ |
| Kart ailesi bazlı komisyon | ✅ |
| Tarih bazlı kampanyalar | ✅ |
| Tutar bazlı taksit limitleri | ✅ |
| BIN sorgulama | ✅ |
| İade işleme | ✅ |
| Debug loglama | ✅ |
| Dil seçeneği (TR/EN) | ✅ |
| Otomatik kur dönüşümü | ✅ |
| Luhn kart validasyonu | ✅ |
| Kart tipi algılama | ✅ |