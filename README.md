# HostBill PayTR Ödeme Modülü

HostBill için PayTR sanal POS entegrasyonu. Kredi kartı ile 3D Secure ve Non-3D ödeme, taksitli ödeme ve iade yönetimi sunar.

## Özellikler

- **3D Secure ve Non-3D** ödeme desteği
- **Taksitli ödeme** (2-12 ay) — kart ailesi bazlı komisyon yönetimi
- **Otomatik BIN sorgulama** ile kart programı tespiti (PayTR BIN servisi)
- **İade yönetimi** — karta iade ve bakiyeye iade (admin panelinden)
- **Çoklu para birimi** desteği (TRY, USD, EUR, GBP, RUB) ve otomatik kur dönüşümü
- **Özel kart formu** — gerçek zamanlı validasyon, Luhn kontrolü, kart tipi algılama
- **Kart ailesi yönetimi** — tarih ve tutar bazlı kampanya kuralları
- **Hata ayıklama modu** — detaylı API log'ları

## Kurulum

1. Bu repo'nun içeriğini HostBill kurulum dizinine kopyalayın:

```bash
cp -r includes/ /path/to/hostbill/includes/
```

2. HostBill admin panelinden **Settings > Modules > Payment Gateways** sayfasına gidin
3. **PayTR** modülünü aktif edin
4. PayTR mağaza bilgilerinizi girin (Merchant ID, Key, Salt)

## Dosya Yapısı

```
includes/
├── modules/
│   └── Payment/
│       └── paytr/
│           ├── class.paytr.php                  # Ana modül sınıfı
│           ├── admin/
│           │   └── class.paytr_controller.php   # Admin controller (kart ailesi + iade)
│           ├── user/
│           │   └── class.paytr_controller.php   # Kullanıcı controller (ödeme + taksit)
│           ├── ajax/
│           │   └── installments.php             # BIN sorgulama & taksit hesaplama
│           ├── callback/
│           │   └── callback.php                 # PayTR IPN callback handler
│           └── templates/
│               └── admin/                       # Admin panel şablonları
└── extend/
    └── hooks/
        └── before_displayadminheader_99.php     # Admin sidebar hook'u
```

## Konfigürasyon

| Ayar | Açıklama |
|------|----------|
| Mağaza ID | PayTR Merchant ID |
| Mağaza Anahtarı | PayTR Merchant Key |
| Mağaza Gizli Anahtarı | PayTR Merchant Salt |
| Test Modu | Test/Canlı mod seçimi |
| Non-3D | 3D'siz ödeme izni |
| Taksit | Taksitli ödeme desteği |
| Maksimum Taksit | Maksimum taksit sayısı (2-12) |
| Para Birimi Seçimi | Müşterinin para birimi seçebilmesi |

## Veritabanı

Modül aktif edildiğinde aşağıdaki tablolar otomatik oluşturulur:

- `hb_paytr_card_families` — Kart ailesi tanımları ve taksit kuralları
- `hb_paytr_refunds` — İade kayıtları

## Detaylı Dokümantasyon

Teknik detaylar için [PAYTR_MODULE.md](includes/modules/Payment/paytr/PAYTR_MODULE.md) dosyasına bakın.

## Lisans

MIT License — [LICENSE](LICENSE)
