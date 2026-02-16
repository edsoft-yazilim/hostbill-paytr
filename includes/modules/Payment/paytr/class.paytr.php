<?php

/**
 * PayTR Direkt API Payment Gateway Module for HostBill
 *
 * This module uses a custom card form to collect card details
 * and processes payments through PayTR Direkt API.
 * Supports Card Family (Kart Ailesi) based installment options with BIN prefix matching.
 *
 * Required methods:
 * - capture
 * - callback
 * - refund
 * - drawForm (custom card form)
 *
 * @package HostBill
 * @subpackage Payment
 * @version 5.2.0
 * @author Özkan Kutuk <ozkan@edsoft.net>
 * @copyright 2026 Özkan Kutuk
 * @license MIT
 * @see https://www.paytr.com
 * @see https://dev.hostbillapp.com/dev-kit/payment-gateway-modules/
 */

class PayTR extends PaymentModule
{
    /**
     * @var string Default module name to be displayed in adminarea
     */
    protected $modname = 'PayTR';

    /**
     * @var string Module description
     */
    protected $description = 'PayTR Direkt API - Türkiye\'nin Ödeme Kuruluşu | <a href="?cmd=paytr&action=card_families">Kart Aileleri</a> | <a href="?cmd=paytr&action=refunds">İade Yönetimi</a>';

    /**
     * List of currencies supported by gateway
     * Note: PayTR may require specific currencies to be enabled in merchant account
     * @var array
     */
    protected $supportedCurrencies = ['TRY', 'TL', 'USD', 'EUR', 'GBP', 'RUB'];


    /**
     * Configuration array
     * @var array
     */
    protected $configuration = [
        'Mağaza ID' => [
            'value' => '',
            'type' => 'input',
            'description' => 'PayTR Mağaza Numarası (Mağaza Paneli > Bilgi sayfasından alabilirsiniz)'
        ],
        'Mağaza Anahtarı' => [
            'value' => '',
            'type' => 'input',
            'description' => 'PayTR Mağaza Parolası (Mağaza Paneli > Bilgi sayfasından alabilirsiniz)'
        ],
        'Mağaza Gizli Anahtarı' => [
            'value' => '',
            'type' => 'input',
            'description' => 'PayTR Mağaza Gizli Anahtarı (Mağaza Paneli > Bilgi sayfasından alabilirsiniz)'
        ],
        'Test Modu' => [
            'value' => '1',
            'type' => 'check',
            'description' => 'Test modunu aktif et (Canlı mağazada test işlemi yapmak için)'
        ],
        'Non-3D' => [
            'value' => '0',
            'type' => 'check',
            'description' => '3D Secure olmadan işlem yap (Mağazanızda Non-3D yetkisi açık olmalı)'
        ],
        'Taksit' => [
            'value' => '0',
            'type' => 'check',
            'description' => 'Taksit seçeneğini aktif et'
        ],
        'Maksimum Taksit' => [
            'value' => '',
            'type' => 'select',
            'default' => ['' => 'Maksimum taksit sayısı', '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6', '7' => '7', '8' => '8', '9' => '9', '10' => '10', '11' => '11', '12' => '12'],
            'description' => 'Taksit aktif olduğunda maksimum taksit sayısını seçin'
        ],
        'Kart Aileleri' => [
            'value' => '[]',
            'type' => 'hidden',
            'description' => 'Kart ailesi tanımları (JSON formatında saklanır)'
        ],
        'Hata Ayıklama Modu' => [
            'value' => '1',
            'type' => 'check',
            'description' => 'Hata ayıklama modunu aktif et (Entegrasyon ve test sürecinde mutlaka aktif olmalı)'
        ],
        'Müşteri Dili' => [
            'value' => 'tr',
            'type' => 'select',
            'default' => ['tr' => 'Türkçe', 'en' => 'English'],
            'description' => 'Ödeme sayfası dil seçimi'
        ],
        'Para Birimi Seçimi' => [
            'value' => '1',
            'type' => 'check',
            'description' => 'Müşterinin ödeme sırasında USD veya TL seçmesine izin ver (Sistem döviz kuru kullanılır)'
        ]
    ];

    /**
     * Card families table name
     * @var string
     */
    protected $cardFamiliesTable = 'hb_paytr_card_families';

    /**
     * Refunds table name
     * @var string
     */
    protected $refundsTable = 'hb_paytr_refunds';

    /**
     * Constructor - Set custom callback URL
     */
    public function __construct()
    {
        parent::__construct();

        try {
            // callback_url: server-to-server (PayTR → biz), session gerektirmez
            $url = rtrim(HBConfig::getConfig('InstallURL'), '/') . '/includes/modules/Payment/paytr/callback/callback.php';
            $this->callback_url = Utilities::checkSecureUrl($url);
        } catch (\Throwable $e) {
            // Fallback - will be set later when needed
        }
    }

    /**
     * Install method - creates database tables
     * Called when module is first activated
     */
    public function install()
    {
        $this->upgrade('0');
    }

    /**
     * Upgrade method - handles database migrations
     * @param string $old_version
     */
    public function upgrade($old_version)
    {
        try {
            $db = HBRegistry::db();

            if (version_compare($old_version, '3.0', '<')) {
                $db->exec("
                    CREATE TABLE IF NOT EXISTS `{$this->cardFamiliesTable}` (
                        `id` VARCHAR(50) NOT NULL,
                        `card_family_name` VARCHAR(255) NOT NULL,
                        `type` VARCHAR(50) DEFAULT 'Kredi Kartı',
                        `bin_prefixes` TEXT,
                        `manual_bin` TEXT,
                        `single_payment_pos` VARCHAR(100) DEFAULT 'Otomatik',
                        `installment_payment_pos` VARCHAR(100) DEFAULT 'Otomatik',
                        `show_in_installment_list` TINYINT(1) DEFAULT 1,
                        `status` VARCHAR(20) DEFAULT 'active',
                        `installment_rules` TEXT,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                ");
            }

            if (version_compare($old_version, '5.0', '<')) {
                // Add manual_bin column if not exists
                try {
                    $db->exec("ALTER TABLE `{$this->cardFamiliesTable}` ADD COLUMN `manual_bin` TEXT AFTER `bin_prefixes`");
                } catch (Exception $e) {
                    // Column already exists
                }
            }

            if (version_compare($old_version, '5.1', '<')) {
                // Create refunds table
                $db->exec("
                    CREATE TABLE IF NOT EXISTS `{$this->refundsTable}` (
                        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                        `invoice_id` INT(11) NOT NULL,
                        `merchant_oid` VARCHAR(100) NOT NULL,
                        `transaction_id` VARCHAR(100) NULL,
                        `currency` VARCHAR(10) NOT NULL DEFAULT 'TRY',
                        `original_amount` INT(11) NOT NULL COMMENT 'Original amount in kurus',
                        `requested_amount` INT(11) NOT NULL COMMENT 'Refund amount in kurus',
                        `refunded_amount` INT(11) NOT NULL DEFAULT 0 COMMENT 'Actually refunded in kurus',
                        `status` ENUM('pending','completed','failed','cancelled') NOT NULL DEFAULT 'pending',
                        `refund_type` ENUM('full','partial') NOT NULL DEFAULT 'full',
                        `refund_destination` ENUM('card','balance') NOT NULL DEFAULT 'card',
                        `refund_reason` TEXT NULL,
                        `created_by_admin_id` INT(11) NOT NULL,
                        `approved_by_admin_id` INT(11) NULL,
                        `paytr_response` TEXT NULL,
                        `error_message` TEXT NULL,
                        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        `processed_at` TIMESTAMP NULL,
                        PRIMARY KEY (`id`),
                        INDEX `idx_invoice_id` (`invoice_id`),
                        INDEX `idx_status` (`status`),
                        INDEX `idx_merchant_oid` (`merchant_oid`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                ");
            }

            if (version_compare($old_version, '5.2', '<')) {
                // Allow NULL for created_by_admin_id (client requests have no admin)
                try {
                    $db->exec("ALTER TABLE `{$this->refundsTable}` MODIFY `created_by_admin_id` INT(11) NULL");
                } catch (\Throwable $e) {}
                // Add created_by_client_id column
                try {
                    $db->exec("ALTER TABLE `{$this->refundsTable}` ADD COLUMN `created_by_client_id` INT(11) NULL AFTER `created_by_admin_id`");
                } catch (\Throwable $e) {}
            }
        } catch (Exception $e) {
            // Migration failed - table will be created on first use
        }
    }

    /**
     * Get client IP address
     * @return string
     */
    private function getClientIP()
    {
        if (isset($_SERVER["HTTP_CLIENT_IP"])) {
            $ip = $_SERVER["HTTP_CLIENT_IP"];
        } elseif (isset($_SERVER["HTTP_X_FORWARDED_FOR"])) {
            $ip = $_SERVER["HTTP_X_FORWARDED_FOR"];
        } else {
            $ip = $_SERVER["REMOTE_ADDR"];
        }

        if (strpos($ip, ',') !== false) {
            $ips = explode(',', $ip);
            $ip = trim($ips[0]);
        }

        return $ip;
    }

    /**
     * Generate PayTR token for payment request
     * PayTR Direkt API: hash_str = merchant_id + user_ip + merchant_oid + email + payment_amount + payment_type + installment_count + currency + test_mode + non_3d
     * Token = base64(HMAC-SHA256(hash_str + merchant_salt, merchant_key))
     * payment_amount = integer kuruş (örn. 47003), hash string'de string olarak birleştirilir.
     *
     * @param array $data Payment data (payment_amount integer kuruş)
     * @return string Base64 encoded token
     */
    private function generateToken($data)
    {
        $merchant_key = trim($this->configuration['Mağaza Anahtarı']['value']);
        $merchant_salt = trim($this->configuration['Mağaza Gizli Anahtarı']['value']);

        // PayTR Direct API: hash_str = merchant_id + user_ip + merchant_oid + email + payment_amount + payment_type + installment_count + currency + test_mode + non_3d
        // paytr_token = base64( HMAC-SHA256(hash_str + merchant_salt, merchant_key) )
        // Tüm değerler POST ile birebir aynı string olmalı (boşluk/encoding uyumsuzluğu token hatası verir)
        $hash_str = trim((string)$data['merchant_id']) .
                    trim((string)$data['user_ip']) .
                    trim((string)$data['merchant_oid']) .
                    trim((string)$data['email']) .
                    trim((string)$data['payment_amount']) .
                    trim((string)$data['payment_type']) .
                    trim((string)$data['installment_count']) .
                    trim((string)$data['currency']) .
                    trim((string)$data['test_mode']) .
                    trim((string)$data['non_3d']);

        $token = base64_encode(hash_hmac('sha256', $hash_str . $merchant_salt, $merchant_key, true));

        // DEBUG: Log hash components
        $this->logActivity([
            'output' => [
                'action' => 'TOKEN_DEBUG',
                'hash_str' => $hash_str,
                'merchant_key_length' => strlen($merchant_key),
                'merchant_salt_length' => strlen($merchant_salt),
                'token' => $token,
                'data' => $data
            ],
            'result' => 'debug'
        ]);

        return $token;
    }

    /**
     * Prepare user basket in JSON format
     * PayTR Direct API requires: htmlentities(json_encode([["name","price_string",qty], ...]))
     * Price must be TL string format (e.g. "434.67"), NOT kurus
     * @param float $amount Total amount (used for fallback)
     * @return string htmlentities encoded JSON
     */
    private function prepareUserBasket($amount = null)
    {
        $basketAmount = $amount ?? $this->amount;
        $basket = [];

        try {
            $invoice = Invoice::createInvoice($this->invoice_id);
            $items = $invoice->getInvoiceItems();

            if (!empty($items)) {
                foreach ($items as $item) {
                    $desc = isset($item['description']) ? $item['description'] : '';
                    // "Hesap #XX " onekini kaldir
                    $desc = preg_replace('/^Hesap\s*#\d+\s*/u', '', $desc);
                    if (empty($desc)) {
                        $desc = 'Fatura #' . $this->invoice_id;
                    }
                    $price = isset($item['amount']) ? (float)$item['amount'] : 0;
                    $qty = isset($item['qty']) ? (int)$item['qty'] : 1;
                    $basket[] = [
                        $desc,
                        number_format($price, 2, '.', ''),
                        $qty
                    ];
                }
            }
        } catch (\Throwable $e) {
            // getInvoiceItems basarisiz olursa fallback
        }

        // Kalem bulunamazsa fallback
        if (empty($basket)) {
            $basket = [
                [
                    'Fatura #' . $this->invoice_id,
                    number_format($basketAmount, 2, '.', ''),
                    1
                ]
            ];
        }

        // Direct API: htmlentities(json_encode(...))
        return htmlentities(json_encode($basket, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Call PayTR API via CURL
     * @param array $post_data POST data to send
     * @return array|false Response array or false on error
     */
    private function callPayTRAPI($post_data)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://www.paytr.com/odeme");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POST, 1);
        // http_build_query ile + ve diğer karakterler doğru encode edilir (token bozulmasın)
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data, '', '&', PHP_QUERY_RFC3986));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($error) {
            $this->logActivity([
                'output' => ['error' => 'CURL Error: ' . $error],
                'result' => PaymentModule::PAYMENT_FAILURE
            ]);
            return false;
        }

        return [
            'response' => $response,
            'http_code' => $http_code
        ];
    }

    /**
     * Query PayTR BIN Detail Service
     * Returns card information (bank name, card family, card type etc.)
     * @param string $bin First 6-8 digits of card number
     * @return array|false BIN details or false on error
     */
    public function queryPayTRBin($bin)
    {
        $merchant_id = $this->configuration['Mağaza ID']['value'];
        $merchant_key = $this->configuration['Mağaza Anahtarı']['value'];
        $merchant_salt = $this->configuration['Mağaza Gizli Anahtarı']['value'];

        // BIN should be 6 or 8 digits
        $bin = preg_replace('/\D/', '', $bin);
        $bin = substr($bin, 0, 8); // Max 8 digits

        if (strlen($bin) < 6) {
            return false;
        }

        // Generate token
        $hash_str = $bin . $merchant_id . $merchant_salt;
        $paytr_token = base64_encode(hash_hmac('sha256', $hash_str, $merchant_key, true));

        $post_data = [
            'merchant_id' => $merchant_id,
            'bin_number' => $bin,
            'paytr_token' => $paytr_token
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://www.paytr.com/odeme/api/bin-detail");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return false;
        }

        $result = json_decode($response, true);

        if (!$result || $result['status'] === 'error' || $result['status'] === 'failed') {
            return false;
        }

        // Return standardized result
        // PayTR returns: status, brand (VISA/MASTERCARD), card_type (CREDIT/DEBIT),
        // card_program (BONUS/WORLD/MAXIMUM etc.), issuer (bank name)
        return [
            'status' => 'success',
            'bin' => $bin,
            'brand' => $result['brand'] ?? '',           // VISA, MASTERCARD, TROY etc.
            'card_type' => $result['card_type'] ?? '',   // CREDIT, DEBIT
            'card_family' => $result['card_program'] ?? '', // BONUS, WORLD, MAXIMUM, AXESS etc.
            'bank_name' => $result['issuer'] ?? '',      // Bank name
            'bank_code' => $result['bank_code'] ?? '',   // Bank code
            'raw' => $result
        ];
    }

    /**
     * Process API response from PayTR (for sync_mode)
     * @param array $response API response
     * @return array Processed result
     */
    private function processAPIResponse($response)
    {
        if (!$response) {
            return [
                'success' => false,
                'error' => 'No response from PayTR API'
            ];
        }

        $decoded = json_decode($response['response'], true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            if (isset($decoded['status']) && $decoded['status'] === 'success') {
                return [
                    'success' => true,
                    'data' => $decoded
                ];
            } else {
                return [
                    'success' => false,
                    'error' => isset($decoded['reason']) ? $decoded['reason'] : 'Payment failed',
                    'data' => $decoded
                ];
            }
        }

        return [
            'success' => false,
            'is_3d_redirect' => true,
            'html' => $response['response']
        ];
    }

    // =========================================================================
    // CARD FAMILY MANAGEMENT METHODS
    // =========================================================================

    /**
     * Ensure card families table exists
     */
    private function ensureTableExists()
    {
        static $checked = false;
        if ($checked) return;

        try {
            $db = HBRegistry::db();
            $db->exec("
                CREATE TABLE IF NOT EXISTS `{$this->cardFamiliesTable}` (
                    `id` VARCHAR(50) NOT NULL,
                    `card_family_name` VARCHAR(255) NOT NULL,
                    `type` VARCHAR(50) DEFAULT 'Kredi Kartı',
                    `bin_prefixes` TEXT,
                    `manual_bin` TEXT,
                    `single_payment_pos` VARCHAR(100) DEFAULT 'Otomatik',
                    `installment_payment_pos` VARCHAR(100) DEFAULT 'Otomatik',
                    `show_in_installment_list` TINYINT(1) DEFAULT 1,
                    `status` VARCHAR(20) DEFAULT 'active',
                    `installment_rules` TEXT,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
            $checked = true;
        } catch (Exception $e) {
            // Table creation failed - will be handled later
            $checked = true;
        }
    }

    /**
     * Get all card families from database
     * @return array
     */
    public function getCardFamilies()
    {
        try {
            $this->ensureTableExists();
            $db = HBRegistry::db();

            $stmt = $db->prepare("SELECT * FROM `{$this->cardFamiliesTable}` ORDER BY card_family_name ASC");
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            // Decode installment_rules JSON for each row
            foreach ($rows as &$row) {
                $row['installment_rules'] = json_decode($row['installment_rules'] ?: '[]', true);
                $row['show_in_installment_list'] = (bool)$row['show_in_installment_list'];
            }

            return $rows;
        } catch (PDOException $e) {
            return [];
        }
    }

    /**
     * Get a single card family by ID
     * @param string $id
     * @return array|null
     */
    public function getCardFamily($id)
    {
        try {
            $this->ensureTableExists();
            $db = HBRegistry::db();

            $stmt = $db->prepare("SELECT * FROM `{$this->cardFamiliesTable}` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if ($row) {
                $row['installment_rules'] = json_decode($row['installment_rules'] ?: '[]', true);
                $row['show_in_installment_list'] = (bool)$row['show_in_installment_list'];
                return $row;
            }

            return null;
        } catch (PDOException $e) {
            return null;
        }
    }

    /**
     * Add or update a card family
     * @param array $cardFamily
     * @return bool
     */
    public function saveCardFamily($cardFamily)
    {
        try {
            $this->ensureTableExists();
            $db = HBRegistry::db();

            // Generate ID if not present
            if (empty($cardFamily['id'])) {
                $cardFamily['id'] = 'cf_' . uniqid();
            }

            // Encode installment_rules as JSON
            $installmentRules = isset($cardFamily['installment_rules']) && is_array($cardFamily['installment_rules'])
                ? json_encode($cardFamily['installment_rules'], JSON_UNESCAPED_UNICODE)
                : '[]';

            // Check if exists
            $stmt = $db->prepare("SELECT id FROM `{$this->cardFamiliesTable}` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $cardFamily['id']]);
            $exists = $stmt->fetch();
            $stmt->closeCursor();

            if ($exists) {
                // Update
                $stmt = $db->prepare("
                    UPDATE `{$this->cardFamiliesTable}` SET
                        card_family_name = :card_family_name,
                        type = :type,
                        bin_prefixes = :bin_prefixes,
                        manual_bin = :manual_bin,
                        single_payment_pos = :single_payment_pos,
                        installment_payment_pos = :installment_payment_pos,
                        show_in_installment_list = :show_in_installment_list,
                        status = :status,
                        installment_rules = :installment_rules
                    WHERE id = :id
                ");
            } else {
                // Insert
                $stmt = $db->prepare("
                    INSERT INTO `{$this->cardFamiliesTable}`
                    (id, card_family_name, type, bin_prefixes, manual_bin, single_payment_pos, installment_payment_pos, show_in_installment_list, status, installment_rules)
                    VALUES (:id, :card_family_name, :type, :bin_prefixes, :manual_bin, :single_payment_pos, :installment_payment_pos, :show_in_installment_list, :status, :installment_rules)
                ");
            }

            return $stmt->execute([
                ':id' => $cardFamily['id'],
                ':card_family_name' => $cardFamily['card_family_name'] ?? '',
                ':type' => $cardFamily['type'] ?? 'Kredi Kartı',
                ':bin_prefixes' => $cardFamily['bin_prefixes'] ?? '',
                ':manual_bin' => $cardFamily['manual_bin'] ?? '',
                ':single_payment_pos' => $cardFamily['single_payment_pos'] ?? 'Otomatik',
                ':installment_payment_pos' => $cardFamily['installment_payment_pos'] ?? 'Otomatik',
                ':show_in_installment_list' => !empty($cardFamily['show_in_installment_list']) ? 1 : 0,
                ':status' => $cardFamily['status'] ?? 'active',
                ':installment_rules' => $installmentRules
            ]);
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Delete a card family by ID
     * @param string $id
     * @return bool
     */
    public function deleteCardFamily($id)
    {
        try {
            $this->ensureTableExists();
            $db = HBRegistry::db();

            $stmt = $db->prepare("DELETE FROM `{$this->cardFamiliesTable}` WHERE id = :id");
            return $stmt->execute([':id' => $id]);
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Validate card family data
     * @param array $data
     * @return array ['valid' => bool, 'errors' => array]
     */
    public function validateCardFamily($data)
    {
        $errors = [];

        // Required: card_family_name
        if (empty($data['card_family_name'])) {
            $errors[] = 'Kart ailesi adı zorunludur.';
        } else {
            // Uniqueness check: ayni card_family_name baska kayitta var mi?
            $excludeId = !empty($data['id']) ? $data['id'] : null;
            $existing = $this->getCardFamilies();
            foreach ($existing as $family) {
                if ($family['card_family_name'] === $data['card_family_name']) {
                    if ($excludeId && $family['id'] == $excludeId) {
                        continue;
                    }
                    $errors[] = 'Bu kart ailesi ("' . htmlspecialchars($data['card_family_name']) . '") zaten tanımlı.';
                    break;
                }
            }
        }

        // Validate bin_prefixes (deprecated)
        if (!empty($data['bin_prefixes'])) {
            $bins = array_map('trim', explode(',', $data['bin_prefixes']));
            foreach ($bins as $bin) {
                if (!preg_match('/^\d{6}$/', $bin)) {
                    $errors[] = "Geçersiz BIN prefix: {$bin}. BIN 6 haneli rakam olmalıdır.";
                }
            }
        }

        // Validate manual_bin
        if (!empty($data['manual_bin'])) {
            $entries = array_map('trim', explode(',', $data['manual_bin']));
            foreach ($entries as $entry) {
                if (empty($entry)) continue;

                if (strpos($entry, '-') !== false) {
                    // Range format: 454360-454399
                    if (!preg_match('/^\d{6,8}\s*-\s*\d{6,8}$/', $entry)) {
                        $errors[] = "Geçersiz BIN aralığı: {$entry}. Format: 454360-454399";
                    } else {
                        $parts = array_map('trim', explode('-', $entry, 2));
                        if (intval($parts[0]) > intval($parts[1])) {
                            $errors[] = "BIN aralığında başlangıç değeri bitiş değerinden büyük olamaz: {$entry}";
                        }
                    }
                } else {
                    // Single BIN
                    if (!preg_match('/^\d{6,8}$/', $entry)) {
                        $errors[] = "Geçersiz BIN: {$entry}. BIN 6-8 haneli rakam olmalıdır.";
                    }
                }
            }

            // Check for BIN overlap with other card families
            $excludeId = !empty($data['id']) ? $data['id'] : null;
            $overlaps = $this->checkBinOverlap($data['manual_bin'], $excludeId);
            foreach ($overlaps as $overlap) {
                $errors[] = "BIN çakışması: \"{$overlap['bin']}\" değeri \"{$overlap['conflict_family']}\" kart ailesindeki \"{$overlap['conflict_detail']}\" ile örtüşüyor.";
            }
        }

        // Validate installment rules
        if (!empty($data['installment_rules']) && is_array($data['installment_rules'])) {
            foreach ($data['installment_rules'] as $idx => $rule) {
                $ruleNum = $idx + 1;

                // installment_count must be > 1
                if (empty($rule['installment_count']) || intval($rule['installment_count']) < 2) {
                    $errors[] = "Taksit kuralı #{$ruleNum}: Taksit sayısı 2 veya daha fazla olmalıdır.";
                }

                // commission_rate must be >= 0
                if (!isset($rule['commission_rate']) || floatval($rule['commission_rate']) < 0) {
                    $errors[] = "Taksit kuralı #{$ruleNum}: Komisyon oranı 0 veya daha fazla olmalıdır.";
                }

                // bank_commission_rate must be >= 0 if set
                if (isset($rule['bank_commission_rate']) && $rule['bank_commission_rate'] !== '' && floatval($rule['bank_commission_rate']) < 0) {
                    $errors[] = "Taksit kuralı #{$ruleNum}: Banka komisyonu 0 veya daha fazla olmalıdır.";
                }

                // min_amount <= max_amount when both set
                if (!empty($rule['min_amount']) && !empty($rule['max_amount'])) {
                    if (floatval($rule['min_amount']) > floatval($rule['max_amount'])) {
                        $errors[] = "Taksit kuralı #{$ruleNum}: Minimum tutar maksimum tutardan büyük olamaz.";
                    }
                }

                // start_at <= end_at when both set
                if (!empty($rule['start_at']) && !empty($rule['end_at'])) {
                    if (strtotime($rule['start_at']) > strtotime($rule['end_at'])) {
                        $errors[] = "Taksit kuralı #{$ruleNum}: Başlangıç tarihi bitiş tarihinden sonra olamaz.";
                    }
                }
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    /**
     * Find card family by BIN prefix
     * @param string $bin First 6 digits of card number
     * @return array|null Card family or null if not found
     */
    public function findCardFamilyByBin($bin)
    {
        $families = $this->getCardFamilies();
        $bin = substr(preg_replace('/\D/', '', $bin), 0, 6);

        foreach ($families as $family) {
            // Must be active
            if (isset($family['status']) && $family['status'] !== 'active') {
                continue;
            }

            // Check BIN prefixes
            if (empty($family['bin_prefixes'])) {
                continue;
            }

            $prefixes = array_map('trim', explode(',', $family['bin_prefixes']));
            foreach ($prefixes as $prefix) {
                if ($bin === $prefix || strpos($bin, $prefix) === 0) {
                    return $family;
                }
            }
        }

        return null;
    }

    /**
     * Parse manual BIN definitions string into structured array
     * Supported formats: "454360", "454360-454399", "454360, 552879, 979200-979299"
     * @param string $manualBinStr
     * @return array Array of ['type' => 'single'|'range', 'value' => string, 'start' => int, 'end' => int]
     */
    public function parseManualBins($manualBinStr)
    {
        if (empty($manualBinStr)) {
            return [];
        }

        $entries = array_map('trim', explode(',', $manualBinStr));
        $result = [];

        foreach ($entries as $entry) {
            if (empty($entry)) continue;

            if (strpos($entry, '-') !== false) {
                // Range format: 454360-454399
                $parts = array_map('trim', explode('-', $entry, 2));
                $start = preg_replace('/\D/', '', $parts[0]);
                $end = preg_replace('/\D/', '', $parts[1]);

                if (strlen($start) >= 6 && strlen($end) >= 6) {
                    $result[] = [
                        'type' => 'range',
                        'value' => $entry,
                        'start' => intval($start),
                        'end' => intval($end)
                    ];
                }
            } else {
                // Single BIN: 454360
                $bin = preg_replace('/\D/', '', $entry);
                if (strlen($bin) >= 6) {
                    $result[] = [
                        'type' => 'single',
                        'value' => $bin,
                        'start' => intval($bin),
                        'end' => intval($bin)
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * Check if a BIN matches manual BIN definitions
     * @param string $bin First 6 digits of card number
     * @param string $manualBinStr Manual BIN definitions string
     * @return bool
     */
    public function matchManualBin($bin, $manualBinStr)
    {
        $bin = substr(preg_replace('/\D/', '', $bin), 0, 6);
        if (strlen($bin) < 6) {
            return false;
        }

        $binInt = intval($bin);
        $entries = $this->parseManualBins($manualBinStr);

        foreach ($entries as $entry) {
            if ($binInt >= $entry['start'] && $binInt <= $entry['end']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check for BIN overlap between a manual_bin string and existing card families
     * @param string $manualBinStr Manual BIN definitions to check
     * @param string|null $excludeId Card family ID to exclude (for edits - prevent self-overlap)
     * @return array Array of conflict details
     */
    public function checkBinOverlap($manualBinStr, $excludeId = null)
    {
        $conflicts = [];

        if (empty(trim($manualBinStr))) {
            return $conflicts;
        }

        $newEntries = $this->parseManualBins($manualBinStr);
        if (empty($newEntries)) {
            return $conflicts;
        }

        $families = $this->getCardFamilies();

        foreach ($families as $family) {
            if ($excludeId !== null && $family['id'] === $excludeId) {
                continue;
            }

            if (empty($family['manual_bin'])) {
                continue;
            }

            $existingEntries = $this->parseManualBins($family['manual_bin']);

            foreach ($newEntries as $newEntry) {
                foreach ($existingEntries as $existingEntry) {
                    // Interval intersection: A.start <= B.end AND B.start <= A.end
                    if ($newEntry['start'] <= $existingEntry['end'] && $existingEntry['start'] <= $newEntry['end']) {
                        $conflicts[] = [
                            'bin' => $newEntry['value'],
                            'conflict_family' => $family['card_family_name'],
                            'conflict_family_id' => $family['id'],
                            'conflict_detail' => $existingEntry['value'],
                        ];
                    }
                }
            }
        }

        return $conflicts;
    }

    /**
     * Find card family by manual BIN definitions
     * @param string $bin First 6 digits of card number
     * @return array|null Card family or null if not found
     */
    public function findCardFamilyByManualBin($bin)
    {
        $families = $this->getCardFamilies();
        $bin = substr(preg_replace('/\D/', '', $bin), 0, 6);

        foreach ($families as $family) {
            if (isset($family['status']) && $family['status'] !== 'active') {
                continue;
            }

            if (empty($family['manual_bin'])) {
                continue;
            }

            if ($this->matchManualBin($bin, $family['manual_bin'])) {
                return $family;
            }
        }

        return null;
    }

    // =========================================================================
    // REFUND MANAGEMENT METHODS
    // =========================================================================

    /**
     * Ensure refunds table exists (lazy init)
     */
    private function ensureRefundsTableExists()
    {
        static $checked = false;
        if ($checked) return;

        try {
            $db = HBRegistry::db();
            $db->exec("
                CREATE TABLE IF NOT EXISTS `{$this->refundsTable}` (
                    `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                    `invoice_id` INT(11) NOT NULL,
                    `merchant_oid` VARCHAR(100) NOT NULL,
                    `transaction_id` VARCHAR(100) NULL,
                    `currency` VARCHAR(10) NOT NULL DEFAULT 'TRY',
                    `original_amount` INT(11) NOT NULL COMMENT 'Original amount in kurus',
                    `requested_amount` INT(11) NOT NULL COMMENT 'Refund amount in kurus',
                    `refunded_amount` INT(11) NOT NULL DEFAULT 0 COMMENT 'Actually refunded in kurus',
                    `status` ENUM('pending','completed','failed','cancelled') NOT NULL DEFAULT 'pending',
                    `refund_type` ENUM('full','partial') NOT NULL DEFAULT 'full',
                    `refund_destination` ENUM('card','balance') NOT NULL DEFAULT 'card',
                    `refund_reason` TEXT NULL,
                    `created_by_admin_id` INT(11) NULL,
                    `created_by_client_id` INT(11) NULL,
                    `approved_by_admin_id` INT(11) NULL,
                    `paytr_response` TEXT NULL,
                    `error_message` TEXT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    `processed_at` TIMESTAMP NULL,
                    PRIMARY KEY (`id`),
                    INDEX `idx_invoice_id` (`invoice_id`),
                    INDEX `idx_status` (`status`),
                    INDEX `idx_merchant_oid` (`merchant_oid`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
            $checked = true;
        } catch (\Throwable $e) {
            $checked = true;
        }
    }

    /**
     * Get admin name by ID using EditAdmins model
     * @param int $adminId
     * @return string
     */
    public function getAdminName($adminId)
    {
        try {
            $editadmins = HBLoader::LoadModel('EditAdmins');
            $admin = $editadmins->getAdminDetails($adminId);
            return $admin ? ($admin['name'] ?? 'Admin #' . $adminId) : 'Admin #' . $adminId;
        } catch (\Throwable $e) {
            return 'Admin #' . $adminId;
        }
    }

    /**
     * Get client name by ID from hb_accounts
     * @param int $clientId
     * @return string
     */
    public function getClientName($clientId)
    {
        try {
            $db = HBRegistry::db();
            $stmt = $db->prepare("SELECT firstname, lastname, email FROM hb_accounts WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => intval($clientId)]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if ($row) {
                $name = trim(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? ''));
                return $name !== '' ? $name : ($row['email'] ?? 'Müşteri #' . $clientId);
            }
            return 'Müşteri #' . $clientId;
        } catch (\Throwable $e) {
            return 'Müşteri #' . $clientId;
        }
    }

    /**
     * Check if an invoice already has a pending refund request
     * @param int $invoiceId
     * @return bool
     */
    public function hasPendingRefundForInvoice($invoiceId)
    {
        try {
            $this->ensureRefundsTableExists();
            $db = HBRegistry::db();
            $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM `{$this->refundsTable}` WHERE invoice_id = :invoice_id AND status = 'pending'");
            $stmt->execute([':invoice_id' => intval($invoiceId)]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return intval($row['cnt'] ?? 0) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Create a client-initiated refund request (full refund, card destination)
     * @param array $data Keys: invoice_id, client_id, refund_reason
     * @return int|false Insert ID or false
     */
    public function createClientRefundRequest($data)
    {
        try {
            $this->ensureRefundsTableExists();
            $invoiceId = intval($data['invoice_id']);
            $clientId = intval($data['client_id']);
            $reason = $data['refund_reason'] ?? '';

            // Find the latest refundable PayTR transaction for this invoice
            $transactions = $this->getInvoiceTransactions($invoiceId);
            if (empty($transactions)) {
                return false;
            }

            $tx = $transactions[0]; // most recent
            $merchantOid = $tx['trans_id'];
            $originalAmountKurus = intval(round($tx['amount'] * 100));

            // Calculate max refundable
            $totalRefunded = $this->getTotalRefundedForTransaction($merchantOid);
            $maxRefundable = $originalAmountKurus - $totalRefunded;

            if ($maxRefundable <= 0) {
                return false;
            }

            $db = HBRegistry::db();
            $stmt = $db->prepare("
                INSERT INTO `{$this->refundsTable}`
                (invoice_id, merchant_oid, transaction_id, currency, original_amount,
                 requested_amount, status, refund_type, refund_destination,
                 refund_reason, created_by_admin_id, created_by_client_id)
                VALUES
                (:invoice_id, :merchant_oid, :transaction_id, :currency, :original_amount,
                 :requested_amount, 'pending', 'full', 'card',
                 :refund_reason, NULL, :created_by_client_id)
            ");

            // Determine currency from invoice
            $invoice = Invoice::createInvoice($invoiceId);
            $currency = $invoice->getCurrency() ?: 'TRY';

            $stmt->execute([
                ':invoice_id' => $invoiceId,
                ':merchant_oid' => $merchantOid,
                ':transaction_id' => $tx['id'] ?? null,
                ':currency' => $currency,
                ':original_amount' => $originalAmountKurus,
                ':requested_amount' => $maxRefundable,
                ':refund_reason' => $reason,
                ':created_by_client_id' => $clientId,
            ]);

            return intval($db->lastInsertId());
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Get all refunds with optional status filter
     * @param string|null $status Filter by status
     * @return array
     */
    public function getRefunds($status = null)
    {
        try {
            $this->ensureRefundsTableExists();
            $db = HBRegistry::db();

            $sql = "SELECT * FROM `{$this->refundsTable}`";
            $params = [];

            if ($status !== null && $status !== 'all') {
                $sql .= " WHERE status = :status";
                $params[':status'] = $status;
            }

            $sql .= " ORDER BY created_at DESC";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Get a single refund by ID
     * @param int $id
     * @return array|null
     */
    public function getRefund($id)
    {
        try {
            $this->ensureRefundsTableExists();
            $db = HBRegistry::db();
            $stmt = $db->prepare("SELECT * FROM `{$this->refundsTable}` WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => intval($id)]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Create a refund record (status = pending)
     * @param array $data Refund data
     * @return int|false Insert ID or false
     */
    public function createRefundRecord($data)
    {
        try {
            $this->ensureRefundsTableExists();
            $db = HBRegistry::db();
            $stmt = $db->prepare("
                INSERT INTO `{$this->refundsTable}`
                (invoice_id, merchant_oid, transaction_id, currency, original_amount,
                 requested_amount, status, refund_type, refund_destination,
                 refund_reason, created_by_admin_id)
                VALUES
                (:invoice_id, :merchant_oid, :transaction_id, :currency, :original_amount,
                 :requested_amount, 'pending', :refund_type, :refund_destination,
                 :refund_reason, :created_by_admin_id)
            ");

            $stmt->execute([
                ':invoice_id' => intval($data['invoice_id']),
                ':merchant_oid' => $data['merchant_oid'],
                ':transaction_id' => $data['transaction_id'] ?? null,
                ':currency' => $data['currency'] ?? 'TRY',
                ':original_amount' => intval($data['original_amount']),
                ':requested_amount' => intval($data['requested_amount']),
                ':refund_type' => $data['refund_type'] ?? 'full',
                ':refund_destination' => $data['refund_destination'] ?? 'card',
                ':refund_reason' => $data['refund_reason'] ?? null,
                ':created_by_admin_id' => intval($data['created_by_admin_id']),
            ]);

            return intval($db->lastInsertId());
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Update refund record status and extra fields
     * @param int $id Refund ID
     * @param string $status New status
     * @param array $extra Extra fields to update
     * @return bool
     */
    public function updateRefundRecord($id, $status, $extra = [])
    {
        try {
            $db = HBRegistry::db();

            $sets = ['status = :status'];
            $params = [':id' => intval($id), ':status' => $status];

            if (isset($extra['refunded_amount'])) {
                $sets[] = 'refunded_amount = :refunded_amount';
                $params[':refunded_amount'] = intval($extra['refunded_amount']);
            }
            if (isset($extra['paytr_response'])) {
                $sets[] = 'paytr_response = :paytr_response';
                $params[':paytr_response'] = $extra['paytr_response'];
            }
            if (isset($extra['error_message'])) {
                $sets[] = 'error_message = :error_message';
                $params[':error_message'] = $extra['error_message'];
            }
            if (isset($extra['approved_by_admin_id'])) {
                $sets[] = 'approved_by_admin_id = :approved_by_admin_id';
                $params[':approved_by_admin_id'] = intval($extra['approved_by_admin_id']);
            }
            if ($status === 'completed' || $status === 'failed') {
                $sets[] = 'processed_at = NOW()';
            }

            $sql = "UPDATE `{$this->refundsTable}` SET " . implode(', ', $sets) . " WHERE id = :id";
            $stmt = $db->prepare($sql);
            return $stmt->execute($params);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Process refund to card via PayTR API
     * @param int $refundRecordId Refund record ID
     * @param int $approverAdminId Admin ID who processes
     * @return bool
     */
    public function processRefundToCard($refundRecordId, $approverAdminId)
    {
        $record = $this->getRefund($refundRecordId);
        if (!$record || $record['status'] !== 'pending') {
            return false;
        }

        $merchant_id = trim($this->configuration['Mağaza ID']['value']);
        $merchant_key = trim($this->configuration['Mağaza Anahtarı']['value']);
        $merchant_salt = trim($this->configuration['Mağaza Gizli Anahtarı']['value']);

        $merchant_oid = $record['merchant_oid'];
        $refund_amount = intval($record['requested_amount']);

        // PayTR refund hash: merchant_id + merchant_oid + return_amount + merchant_salt
        $hash_str = $merchant_id . $merchant_oid . $refund_amount . $merchant_salt;
        $token = base64_encode(hash_hmac('sha256', $hash_str, $merchant_key, true));

        $post_data = [
            'merchant_id' => $merchant_id,
            'merchant_oid' => $merchant_oid,
            'return_amount' => $refund_amount,
            'paytr_token' => $token
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://www.paytr.com/odeme/iade");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            $this->updateRefundRecord($refundRecordId, 'failed', [
                'error_message' => 'CURL Error: ' . $error,
                'approved_by_admin_id' => $approverAdminId,
            ]);
            $this->logActivity([
                'output' => ['error' => 'Refund CURL Error', 'curl_error' => $error, 'refund_id' => $refundRecordId],
                'result' => PaymentModule::PAYMENT_FAILURE
            ]);
            return false;
        }

        $result = json_decode($response, true);

        if ($result && isset($result['status']) && $result['status'] == 'success') {
            $this->updateRefundRecord($refundRecordId, 'completed', [
                'refunded_amount' => $refund_amount,
                'paytr_response' => json_encode($result, JSON_UNESCAPED_UNICODE),
                'approved_by_admin_id' => $approverAdminId,
            ]);

            // Look up HB transaction for addRefund
            $q = HBRegistry::db()->prepare("SELECT id FROM hb_transactions WHERE trans_id = ? LIMIT 1");
            $q->execute([$record['merchant_oid']]);
            $trans_id = $q->fetch(PDO::FETCH_COLUMN);
            $q->closeCursor();

            if ($trans_id) {
                $amountDecimal = $refund_amount / 100;
                $this->addRefund([
                    'target_transaction_id' => $trans_id,
                    'transaction_id' => 'REFUND-' . $record['merchant_oid'] . '-' . $refundRecordId,
                    'amount' => $amountDecimal
                ]);
            }

            $this->logActivity([
                'output' => ['result' => 'Refund to card successful', 'refund_id' => $refundRecordId, 'amount_kurus' => $refund_amount],
                'result' => PaymentModule::PAYMENT_SUCCESS
            ]);
            return true;
        }

        $errorMsg = $result['err_msg'] ?? ($result['reason'] ?? 'Bilinmeyen hata');
        $this->updateRefundRecord($refundRecordId, 'failed', [
            'error_message' => $errorMsg,
            'paytr_response' => json_encode($result, JSON_UNESCAPED_UNICODE),
            'approved_by_admin_id' => $approverAdminId,
        ]);

        $this->logActivity([
            'output' => ['error' => 'Refund to card failed', 'refund_id' => $refundRecordId, 'response' => $result],
            'result' => PaymentModule::PAYMENT_FAILURE
        ]);
        return false;
    }

    /**
     * Process refund to client balance (credit)
     * Uses addRefund() which increases client credit via HostBill
     * @param int $refundRecordId Refund record ID
     * @param int $approverAdminId Admin ID who processes
     * @return bool
     */
    public function processRefundToBalance($refundRecordId, $approverAdminId)
    {
        $record = $this->getRefund($refundRecordId);
        if (!$record || $record['status'] !== 'pending') {
            return false;
        }

        try {
            $amountDecimal = $record['requested_amount'] / 100;

            // Look up HB transaction for addRefund
            $q = HBRegistry::db()->prepare("SELECT id FROM hb_transactions WHERE trans_id = ? LIMIT 1");
            $q->execute([$record['merchant_oid']]);
            $trans_id = $q->fetch(PDO::FETCH_COLUMN);
            $q->closeCursor();

            if (!$trans_id) {
                $this->updateRefundRecord($refundRecordId, 'failed', [
                    'error_message' => 'Orijinal işlem bulunamadı: ' . $record['merchant_oid'],
                    'approved_by_admin_id' => $approverAdminId,
                ]);
                return false;
            }

            // addRefund creates a refund transaction in HostBill
            // This credits the invoice and excess becomes client credit
            $this->addRefund([
                'target_transaction_id' => $trans_id,
                'transaction_id' => 'REFUND-BAL-' . $record['merchant_oid'] . '-' . $refundRecordId,
                'amount' => $amountDecimal
            ]);

            $this->updateRefundRecord($refundRecordId, 'completed', [
                'refunded_amount' => $record['requested_amount'],
                'paytr_response' => json_encode(['method' => 'balance_credit', 'amount' => $amountDecimal]),
                'approved_by_admin_id' => $approverAdminId,
            ]);

            $this->logActivity([
                'output' => [
                    'result' => 'Balance refund successful',
                    'refund_id' => $refundRecordId,
                    'amount' => $amountDecimal
                ],
                'result' => PaymentModule::PAYMENT_SUCCESS
            ]);
            return true;
        } catch (\Throwable $e) {
            $this->updateRefundRecord($refundRecordId, 'failed', [
                'error_message' => 'Exception: ' . $e->getMessage(),
                'approved_by_admin_id' => $approverAdminId,
            ]);
            return false;
        }
    }

    /**
     * Get PayTR transactions for an invoice
     * @param int $invoiceId
     * @return array
     */
    public function getInvoiceTransactions($invoiceId)
    {
        try {
            $db = HBRegistry::db();
            $stmt = $db->prepare("
                SELECT t.id, t.trans_id, t.invoice_id, t.amount_in as amount,
                       t.fee, t.description, t.date
                FROM hb_transactions t
                WHERE t.invoice_id = :invoice_id
                AND t.amount_in > 0
                AND t.gateway = 'paytr'
                ORDER BY t.date DESC
            ");
            $stmt->execute([':invoice_id' => intval($invoiceId)]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Get total already refunded amount for a transaction (in kurus)
     * @param string $merchantOid merchant_oid
     * @return int Amount in kurus
     */
    public function getTotalRefundedForTransaction($merchantOid)
    {
        try {
            $this->ensureRefundsTableExists();
            $db = HBRegistry::db();
            $stmt = $db->prepare("
                SELECT COALESCE(SUM(refunded_amount), 0) as total_refunded
                FROM `{$this->refundsTable}`
                WHERE merchant_oid = :merchant_oid
                AND status = 'completed'
            ");
            $stmt->execute([':merchant_oid' => $merchantOid]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return intval($result['total_refunded'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Update refund destination for a pending refund
     * @param int $id Refund ID
     * @param string $destination 'card' or 'balance'
     * @return bool
     */
    public function updateRefundDestination($id, $destination)
    {
        if (!in_array($destination, ['card', 'balance'])) {
            return false;
        }

        try {
            $db = HBRegistry::db();
            $stmt = $db->prepare("
                UPDATE `{$this->refundsTable}`
                SET refund_destination = :destination
                WHERE id = :id AND status = 'pending'
            ");
            return $stmt->execute([':destination' => $destination, ':id' => intval($id)]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    // =========================================================================
    // INSTALLMENT METHODS
    // =========================================================================

    /**
     * Get applicable installment rules for a card family
     * Filters by date range and amount range
     * @param array $cardFamily
     * @param float $amount Invoice amount
     * @return array Filtered installment rules
     */
    public function getApplicableInstallmentRules($cardFamily, $amount)
    {
        if (empty($cardFamily['installment_rules']) || !is_array($cardFamily['installment_rules'])) {
            return [];
        }

        // Check if card family should show in installment list
        if (isset($cardFamily['show_in_installment_list']) && !$cardFamily['show_in_installment_list']) {
            return [];
        }

        $now = time();
        $applicableRules = [];

        foreach ($cardFamily['installment_rules'] as $rule) {
            // Check date range
            if (!empty($rule['start_at'])) {
                $startTime = strtotime($rule['start_at']);
                if ($startTime && $now < $startTime) {
                    continue;
                }
            }

            if (!empty($rule['end_at'])) {
                $endTime = strtotime($rule['end_at']);
                if ($endTime && $now > $endTime) {
                    continue;
                }
            }

            // Check amount range
            if (!empty($rule['min_amount']) && $amount < floatval($rule['min_amount'])) {
                continue;
            }

            if (!empty($rule['max_amount']) && $amount > floatval($rule['max_amount'])) {
                continue;
            }

            $applicableRules[] = $rule;
        }

        return $applicableRules;
    }

    /**
     * Calculate installment options for a given BIN and amount
     * Uses Card Family system
     * @param string $bin First 6 digits of card number
     * @param float $baseAmount Base invoice amount
     * @param string $currency Currency code
     * @return array Installment options
     */
    public function calculateInstallments($bin, $baseAmount, $currency)
    {
        $installmentEnabled = $this->configuration['Taksit']['value'] == '1';
        $maxInstallment = (int)$this->configuration['Maksimum Taksit']['value'];

        $result = [
            'single_payment' => [
                'count' => 1,
                'label' => 'Tek Çekim',
                'commission_rate' => 0,
                'bank_commission_rate' => 0,
                'total' => $baseAmount,
                'per_installment' => $baseAmount
            ],
            'installments' => [],
            'card_family_name' => null,
            'card_family_id' => null,
            'bin_prefix' => $bin,
            'installments_enabled' => $installmentEnabled
        ];

        if (!$installmentEnabled || empty($bin)) {
            return $result;
        }

        // Find card family by BIN - priority order:
        // 1) Manual BIN definitions
        // 2) Legacy bin_prefixes field
        // 3) PayTR BIN service (card_family_name match)
        $cardFamily = $this->findCardFamilyByManualBin($bin);

        if (!$cardFamily) {
            $cardFamily = $this->findCardFamilyByBin($bin);
        }

        if (!$cardFamily) {
            // Query PayTR BIN service and match by card_family_name
            $binData = $this->queryPayTRBin($bin);
            if ($binData && $binData['status'] === 'success') {
                $result['brand'] = $binData['brand'] ?? '';
                $result['bank_name'] = $binData['bank_name'] ?? '';

                $cardType = strtolower($binData['card_type'] ?? '');
                $result['card_type'] = (strpos($cardType, 'debit') !== false) ? 'debit' : 'credit';

                // Map card_program to normalized name
                $cardFamilyMap = [
                    'BONUS' => 'bonus', 'WORLD' => 'world', 'MAXIMUM' => 'maximum',
                    'AXESS' => 'axess', 'PARAF' => 'paraf', 'CARDFINANS' => 'cardfinans',
                    'CARD FINANS' => 'cardfinans', 'ADVANTAGE' => 'advantage', 'COMBO' => 'combo',
                    'SAGLAMKART' => 'saglamkart', 'WINGS' => 'wings',
                    'MILES&SMILES' => 'miles_smiles', 'MILES & SMILES' => 'miles_smiles',
                    'BANKKART' => 'bankkart', 'BANKKART COMBO' => 'combo', 'NONE' => 'none',
                ];
                $cardProgram = $binData['card_family'] ?? '';
                $cardProgramUpper = strtoupper(trim($cardProgram));
                $normalizedName = $cardFamilyMap[$cardProgramUpper] ?? strtolower(preg_replace('/[^a-z0-9]/i', '', $cardProgram));

                if (!empty($normalizedName)) {
                    // Find matching card family in DB by normalized name
                    $families = $this->getCardFamilies();
                    foreach ($families as $family) {
                        if (isset($family['status']) && $family['status'] !== 'active') continue;
                        if (strtolower($family['card_family_name']) === $normalizedName) {
                            $cardFamily = $family;
                            break;
                        }
                    }

                    // Set display info even if no DB match
                    $result['card_family_name'] = $normalizedName;
                    $result['display_name'] = trim(($binData['bank_name'] ?? '') . ' ' . $cardProgram);
                    $result['paytr_card_type'] = $normalizedName;
                }
            }
        }

        if (!$cardFamily) {
            return $result;
        }

        $result['card_family_name'] = $cardFamily['card_family_name'];
        $result['card_family_id'] = $cardFamily['id'];
        $result['card_type'] = isset($cardFamily['type']) ? $cardFamily['type'] : 'Kredi Kartı';

        // Get applicable installment rules
        $rules = $this->getApplicableInstallmentRules($cardFamily, $baseAmount);

        foreach ($rules as $rule) {
            $count = intval($rule['installment_count']);

            // Skip if exceeds maximum allowed
            if ($maxInstallment > 0 && $count > $maxInstallment) {
                continue;
            }

            $commissionRate = floatval($rule['commission_rate']);
            $bankCommissionRate = isset($rule['bank_commission_rate']) ? floatval($rule['bank_commission_rate']) : 0;

            // Calculate total with commission
            $totalWithCommission = $baseAmount * (1 + ($commissionRate / 100));
            $perInstallment = $totalWithCommission / $count;

            // Round to 2 decimals (TRY rules)
            $totalWithCommission = round($totalWithCommission, 2);
            $perInstallment = round($perInstallment, 2);

            // Handle rounding difference
            $calculatedTotal = $perInstallment * $count;
            $diff = round($totalWithCommission - $calculatedTotal, 2);

            $result['installments'][] = [
                'count' => $count,
                'label' => $count . ' Taksit',
                'commission_rate' => $commissionRate,
                'bank_commission_rate' => $bankCommissionRate,
                'total' => $totalWithCommission,
                'per_installment' => $perInstallment,
                'last_installment_adjustment' => $diff,
                'min_amount' => isset($rule['min_amount']) ? floatval($rule['min_amount']) : null,
                'max_amount' => isset($rule['max_amount']) ? floatval($rule['max_amount']) : null
            ];
        }

        // Sort by installment count
        usort($result['installments'], function($a, $b) {
            return $a['count'] - $b['count'];
        });

        return $result;
    }

    /**
     * Migrate old bank definitions to new card family format
     * Call this when upgrading from v2 to v3
     * @return bool
     */
    public function migrateOldBankDefinitions()
    {
        // Check for old format in 'Banka Tanımları' configuration
        if (!isset($this->configuration['Banka Tanımları'])) {
            return true;
        }

        $oldDefs = $this->configuration['Banka Tanımları']['value'];
        if (empty($oldDefs)) {
            return true;
        }

        $oldBanks = json_decode($oldDefs, true);
        if (!is_array($oldBanks) || empty($oldBanks)) {
            return true;
        }

        // Don't migrate if we already have card families
        $existingFamilies = $this->getCardFamilies();
        if (!empty($existingFamilies)) {
            return true;
        }

        $newFamilies = [];

        foreach ($oldBanks as $bank) {
            $installmentRules = [];

            // Parse old installments and commissions
            if (!empty($bank['installments'])) {
                $installments = array_map('intval', array_map('trim', explode(',', $bank['installments'])));
                $commissions = is_array($bank['commissions']) ? $bank['commissions'] : json_decode($bank['commissions'], true);

                foreach ($installments as $count) {
                    $commissionRate = isset($commissions[$count]) ? floatval($commissions[$count]) : 0;
                    $installmentRules[] = [
                        'installment_count' => $count,
                        'commission_rate' => $commissionRate,
                        'bank_commission_rate' => 0,
                        'min_amount' => '',
                        'max_amount' => '',
                        'start_at' => '',
                        'end_at' => ''
                    ];
                }
            }

            $newFamilies[] = [
                'id' => 'cf_' . uniqid(),
                'card_family_name' => $bank['bank_name'],
                'type' => 'Kredi Kartı',
                'bin_prefixes' => $bank['bin_prefixes'],
                'single_payment_pos' => 'Otomatik',
                'installment_payment_pos' => 'Otomatik',
                'show_in_installment_list' => true,
                'status' => 'active',
                'installment_rules' => $installmentRules
            ];
        }

        if (!empty($newFamilies)) {
            // Save each card family individually
            foreach ($newFamilies as $family) {
                $this->saveCardFamily($family);
            }
        }

        return true;
    }

    // =========================================================================
    // PAYMENT FORM AND PROCESSING
    // =========================================================================

    /**
     * Get exchange rate for USD/TL conversion from HostBill system
     * @return float|null Exchange rate or null if not available
     */
    private function getExchangeRate()
    {
        // Try to get from HostBill database (hb_currencies table)
        try {
            $db = HBRegistry::db();

            // Get TRY and USD rates from hb_currencies table
            $stmt = $db->prepare("SELECT code, rate FROM hb_currencies WHERE code IN ('TRY', 'TL', 'USD')");
            $stmt->execute();
            $currencies = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $stmt->closeCursor();

            $tryRate = isset($currencies['TRY']) ? floatval($currencies['TRY']) : (isset($currencies['TL']) ? floatval($currencies['TL']) : 0);
            $usdRate = isset($currencies['USD']) ? floatval($currencies['USD']) : 0;

            if ($tryRate > 0 && $usdRate > 0) {
                return $tryRate / $usdRate;
            }
        } catch (Exception $e) {
            // Database query failed
        }

        // Fallback: Try HostBill Currency class
        try {
            if (class_exists('Currency')) {
                $currencyObj = Currency::getInstance();
                if ($currencyObj && method_exists($currencyObj, 'getCurrencyRate')) {
                    $tryRate = $currencyObj->getCurrencyRate('TRY');
                    $usdRate = $currencyObj->getCurrencyRate('USD');
                    if ($tryRate > 0 && $usdRate > 0) {
                        return $tryRate / $usdRate;
                    }
                }
            }
        } catch (Exception $e) {
            // Currency class not available or error
        }

        return null;
    }

    /**
     * Convert amount between currencies
     * @param float $amount Amount to convert
     * @param string $fromCurrency Source currency (USD or TRY/TL)
     * @param string $toCurrency Target currency (USD or TRY/TL)
     * @return float|null Converted amount or null if conversion not possible
     */
    private function convertCurrency($amount, $fromCurrency, $toCurrency)
    {
        // Normalize currency codes
        $fromCurrency = ($fromCurrency === 'TL') ? 'TRY' : strtoupper($fromCurrency);
        $toCurrency = ($toCurrency === 'TL') ? 'TRY' : strtoupper($toCurrency);

        if ($fromCurrency === $toCurrency) {
            return $amount;
        }

        $rate = $this->getExchangeRate();
        if (!$rate) {
            return null;
        }

        if ($fromCurrency === 'USD' && $toCurrency === 'TRY') {
            return round($amount * $rate, 2);
        } elseif ($fromCurrency === 'TRY' && $toCurrency === 'USD') {
            return round($amount / $rate, 2);
        }

        return null;
    }

    /**
     * Return HTML code for custom card form
     * @return string HTML form
     */
    public function drawForm()
    {
        // Auto-migrate old bank definitions if needed
        $this->migrateOldBankDefinitions();

        $currency = $this->getCurrency();
        $amount = number_format($this->amount, 2, '.', '');
        $installmentEnabled = $this->configuration['Taksit']['value'] == '1' ? 1 : 0;
        $maxInstallment = (int)$this->configuration['Maksimum Taksit']['value'];
        $currencySelectionEnabled = $this->configuration['Para Birimi Seçimi']['value'] == '1' ? 1 : 0;

        // Calculate alternate currency amount
        $alternateCurrency = '';
        $alternateAmount = '';
        $exchangeRate = 0;

        if ($currencySelectionEnabled) {
            $exchangeRate = $this->getExchangeRate();
            if ($exchangeRate) {
                $normalizedCurrency = ($currency === 'TL') ? 'TRY' : strtoupper($currency);

                if ($normalizedCurrency === 'USD') {
                    $alternateCurrency = 'TL';
                    $alternateAmount = number_format($this->amount * $exchangeRate, 2, '.', '');
                } elseif ($normalizedCurrency === 'TRY' || $normalizedCurrency === 'TL') {
                    $alternateCurrency = 'USD';
                    $alternateAmount = number_format($this->amount / $exchangeRate, 2, '.', '');
                }
            }
        }

        // Build form action URL - relative path (aynı protocol + session korunur)
        $formAction = '?cmd=paytr&action=pay&invoice_id=' . $this->invoice_id;

        // Prepare currency data for JavaScript
        $currencyData = json_encode([
            'enabled' => $currencySelectionEnabled && !empty($alternateCurrency),
            'primary' => [
                'code' => $currency,
                'amount' => floatval($amount)
            ],
            'alternate' => [
                'code' => $alternateCurrency,
                'amount' => floatval($alternateAmount)
            ],
            'exchangeRate' => $exchangeRate
        ], JSON_UNESCAPED_UNICODE);

        $html = <<<HTML
<style>
/* PayTR Card Form Styles */
.paytr-card-form {
    max-width: 520px;
    margin: 0 auto;
}

.paytr-card-form .form-section {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 20px;
    margin-bottom: 15px;
}

.paytr-card-form .form-section.installment-section {
    background: #f5f5f5;
}

.paytr-card-form .section-title {
    font-size: 15px;
    font-weight: 600;
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 1px solid #eee;
}

.paytr-card-form .form-group {
    margin-bottom: 15px;
}

.paytr-card-form .form-group:last-child {
    margin-bottom: 0;
}

.paytr-card-form label {
    display: block;
    font-size: 13px;
    font-weight: 500;
    margin-bottom: 5px;
}

.paytr-card-form .form-control {
    width: 100%;
    padding: 8px 12px;
    font-size: 14px;
    border: 1px solid #ccc;
    border-radius: 4px;
    background: #fff;
    box-sizing: border-box;
}

.paytr-card-form .form-control:focus {
    outline: none;
    border-color: #66afe9;
    box-shadow: inset 0 1px 1px rgba(0,0,0,.075), 0 0 8px rgba(102,175,233,.6);
}

.paytr-card-form .form-control.error {
    border-color: #a94442;
}

.paytr-card-form .form-row {
    display: flex;
    gap: 12px;
}

.paytr-card-form .form-row .form-group {
    flex: 1;
}

.paytr-card-form .error-message {
    color: #a94442;
    font-size: 12px;
    margin-top: 4px;
    display: none;
}

.paytr-card-form .error-message.visible {
    display: block;
}

.paytr-card-form .card-type-indicator {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 24px;
}

.paytr-card-form .card-number-wrapper {
    position: relative;
}

.paytr-card-form .installment-options {
    margin-top: 10px;
}

.paytr-card-form .installment-option {
    display: flex;
    align-items: center;
    padding: 10px 12px;
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 8px;
    cursor: pointer;
}

.paytr-card-form .installment-option:hover {
    border-color: #66afe9;
    background: #f9f9f9;
}

.paytr-card-form .installment-option.selected {
    border-color: #3c763d;
    background: #dff0d8;
}

.paytr-card-form .installment-option input[type="radio"] {
    margin-right: 10px;
    flex-shrink: 0;
}

.paytr-card-form .installment-info {
    flex: 1;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.paytr-card-form .installment-label {
    font-weight: 500;
}

.paytr-card-form .installment-details {
    text-align: right;
}

.paytr-card-form .installment-per-month {
    font-size: 14px;
    font-weight: 600;
}

.paytr-card-form .installment-total {
    font-size: 12px;
    color: #777;
    margin-top: 2px;
}

.paytr-card-form .installment-commission {
    font-size: 11px;
    color: #999;
}

.paytr-card-form .card-family-info {
    font-size: 13px;
    color: #555;
    margin-bottom: 10px;
    padding: 8px 12px;
    background: #d9edf7;
    border: 1px solid #bce8f1;
    border-radius: 4px;
    display: none;
}

.paytr-card-form .card-family-info.visible {
    display: block;
}

.paytr-card-form .card-family-name {
    font-weight: 600;
}

.paytr-card-form .card-family-type {
    font-size: 12px;
    color: #777;
    margin-left: 8px;
}

.paytr-card-form .submit-section {
    margin-top: 15px;
}

.paytr-card-form .submit-btn {
    width: 100%;
    padding: 12px 20px;
    font-size: 15px;
    font-weight: 600;
    color: #fff;
    background-color: #337ab7;
    border: 1px solid #2e6da4;
    border-radius: 4px;
    cursor: pointer;
}

.paytr-card-form .submit-btn:hover {
    background-color: #286090;
    border-color: #204d74;
}

.paytr-card-form .submit-btn:disabled {
    background-color: #ccc;
    border-color: #ccc;
    cursor: not-allowed;
}

.paytr-card-form .amount-display {
    text-align: center;
    padding: 15px;
    background: #f5f5f5;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 15px;
}

.paytr-card-form .amount-label {
    font-size: 13px;
    color: #777;
}

.paytr-card-form .amount-value {
    font-size: 26px;
    font-weight: 700;
}

.paytr-card-form .loading-spinner {
    display: inline-block;
    width: 16px;
    height: 16px;
    border: 2px solid #ddd;
    border-top-color: #337ab7;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
    margin-left: 8px;
    vertical-align: middle;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

.paytr-card-form .no-installments-msg {
    padding: 12px;
    background: #fcf8e3;
    border: 1px solid #faebcc;
    border-radius: 4px;
    color: #8a6d3b;
    font-size: 13px;
    text-align: center;
}

.paytr-card-form .installment-loading {
    text-align: center;
    padding: 15px;
    color: #777;
}

/* Currency Selection */
.paytr-card-form .currency-selector {
    display: flex;
    justify-content: center;
    gap: 10px;
    margin-bottom: 10px;
}

.paytr-card-form .currency-option {
    display: flex;
    align-items: center;
    padding: 8px 16px;
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 4px;
    cursor: pointer;
    min-width: 120px;
    justify-content: center;
}

.paytr-card-form .currency-option:hover {
    border-color: #66afe9;
    background: #f9f9f9;
}

.paytr-card-form .currency-option.selected {
    border-color: #3c763d;
    background: #dff0d8;
}

.paytr-card-form .currency-option input[type="radio"] {
    margin-right: 8px;
}

.paytr-card-form .currency-option .currency-label {
    font-weight: 600;
}

.paytr-card-form .currency-option .currency-amount {
    font-size: 13px;
    color: #777;
    margin-left: 8px;
}

.paytr-card-form .exchange-rate-info {
    text-align: center;
    font-size: 12px;
    color: #999;
    margin-top: 8px;
}
</style>

<div class="paytr-card-form">
    <form id="paytr-payment-form" method="POST" action="{$formAction}">
        <input type="hidden" name="paytr_submit" value="1">
        <input type="hidden" name="invoice_id" value="{$this->invoice_id}">
        <input type="hidden" name="original_amount" id="original_amount" value="{$amount}">
        <input type="hidden" name="original_currency" id="original_currency" value="{$currency}">
        <input type="hidden" name="base_amount" id="base_amount" value="{$amount}">
        <input type="hidden" name="final_amount" id="final_amount" value="{$amount}">
        <input type="hidden" name="commission_rate" id="commission_rate" value="0">
        <input type="hidden" name="bank_commission_rate" id="bank_commission_rate" value="0">
        <input type="hidden" name="card_family_id" id="card_family_id" value="">
        <input type="hidden" name="card_family_name" id="card_family_name" value="">
        <input type="hidden" name="card_type" id="card_type" value="credit">
        <input type="hidden" name="bin_prefix" id="bin_prefix" value="">
        <input type="hidden" name="currency" id="selected_currency" value="{$currency}">
        <input type="hidden" name="exchange_rate" id="exchange_rate" value="{$exchangeRate}">

        <div class="amount-display">
            <div class="amount-label">Ödenecek Tutar</div>
            <div id="currency-selector-container"></div>
            <div class="amount-value" id="display-amount">{$amount} {$currency}</div>
            <div class="exchange-rate-info" id="exchange-rate-info" style="display:none;"></div>
        </div>

        <div class="form-section">
            <div class="section-title">Kart Bilgileri</div>

            <div class="form-group">
                <label for="cc_owner">Kart Sahibi</label>
                <input type="text" class="form-control" id="cc_owner" name="cc_owner"
                       placeholder="Ad Soyad" autocomplete="cc-name" required>
                <div class="error-message" id="cc_owner_error">Lütfen kart sahibinin adını girin</div>
            </div>

            <div class="form-group">
                <label for="card_number">Kart Numarası</label>
                <div class="card-number-wrapper">
                    <input type="text" class="form-control" id="card_number" name="card_number_display"
                           placeholder="0000 0000 0000 0000" autocomplete="cc-number"
                           maxlength="19" required>
                    <input type="hidden" name="card_number" id="card_number_raw">
                    <span class="card-type-indicator" id="card-type-icon"></span>
                </div>
                <div class="error-message" id="card_number_error">Geçersiz kart numarası</div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="expiry_date">Son Kullanma Tarihi</label>
                    <input type="text" class="form-control" id="expiry_date" name="expiry_date"
                           placeholder="AA/YY" autocomplete="cc-exp" maxlength="5" required>
                    <div class="error-message" id="expiry_error">Geçersiz tarih</div>
                </div>
                <div class="form-group">
                    <label for="cvv">CVV</label>
                    <input type="text" class="form-control" id="cvv" name="cvv"
                           placeholder="000" autocomplete="cc-csc" maxlength="4" required>
                    <div class="error-message" id="cvv_error">Geçersiz CVV</div>
                </div>
            </div>
        </div>
HTML;

        // Add installment section if enabled
        if ($installmentEnabled) {
            $html .= <<<HTML

        <div class="form-section installment-section">
            <div class="section-title">Taksit Seçenekleri</div>
            <div class="card-family-info" id="card-family-info">
                <span class="card-family-name" id="card-family-display"></span>
                <span class="card-family-type" id="card-type-display"></span>
            </div>
            <div class="installment-options" id="installment-options">
                <div class="installment-option selected" data-count="1">
                    <input type="radio" name="installment" value="1" id="inst_1" checked
                           data-total="{$amount}" data-commission="0" data-bank-commission="0">
                    <div class="installment-info">
                        <span class="installment-label">Tek Çekim</span>
                        <div class="installment-details">
                            <div class="installment-per-month">{$amount} {$currency}</div>
                        </div>
                    </div>
                </div>
                <div id="installment-list"></div>
                <div class="no-installments-msg" id="no-installments" style="display:none;">
                    Kart numaranızı girdikten sonra taksit seçenekleri görüntülenecektir.
                </div>
                <div class="installment-loading" id="installment-loading" style="display:none;">
                    <span class="loading-spinner"></span> Taksit seçenekleri yükleniyor...
                </div>
            </div>
        </div>
HTML;
        } else {
            $html .= '<input type="hidden" name="installment" value="1">';
        }

        $html .= <<<HTML

        <div class="submit-section">
            <button type="submit" class="submit-btn" id="submit-btn">
                Devam Et
            </button>
        </div>
    </form>
</div>

<script>
(function() {
    var originalAmount = parseFloat(document.getElementById('original_amount').value);
    var originalCurrency = document.getElementById('original_currency').value;
    var baseAmount = parseFloat(document.getElementById('base_amount').value);
    var currency = '{$currency}';
    var installmentEnabled = {$installmentEnabled} === 1;
    var currencyData = {$currencyData};
    var binLookupTimeout = null;
    var lastBin = '';

    console.log('PayTR: Form initialized', {baseAmount: baseAmount, currency: currency, installmentEnabled: installmentEnabled});
    console.log('PayTR: Currency selection data:', currencyData);

    // Initialize currency selector if enabled
    if (currencyData.enabled) {
        initCurrencySelector();
    }

    function initCurrencySelector() {
        var container = document.getElementById('currency-selector-container');
        var exchangeRateInfo = document.getElementById('exchange-rate-info');

        var html = '<div class="currency-selector">';

        // Primary currency option
        html += '<label class="currency-option selected" data-currency="' + currencyData.primary.code + '" data-amount="' + currencyData.primary.amount + '">';
        html += '<input type="radio" name="currency_selection" value="' + currencyData.primary.code + '" checked>';
        html += '<span class="currency-label">' + currencyData.primary.code + '</span>';
        html += '<span class="currency-amount">' + currencyData.primary.amount.toFixed(2) + '</span>';
        html += '</label>';

        // Alternate currency option
        html += '<label class="currency-option" data-currency="' + currencyData.alternate.code + '" data-amount="' + currencyData.alternate.amount + '">';
        html += '<input type="radio" name="currency_selection" value="' + currencyData.alternate.code + '">';
        html += '<span class="currency-label">' + currencyData.alternate.code + '</span>';
        html += '<span class="currency-amount">' + currencyData.alternate.amount.toFixed(2) + '</span>';
        html += '</label>';

        html += '</div>';

        container.innerHTML = html;

        // Show exchange rate info
        if (currencyData.exchangeRate > 0) {
            exchangeRateInfo.textContent = '1 USD = ' + currencyData.exchangeRate.toFixed(4) + ' TL';
            exchangeRateInfo.style.display = 'block';
        }

        // Add event listeners
        var options = container.querySelectorAll('.currency-option');
        options.forEach(function(option) {
            option.addEventListener('click', function() {
                selectCurrency(this);
            });
        });
    }

    function selectCurrency(optionEl) {
        // Update selected state
        document.querySelectorAll('.currency-option').forEach(function(el) {
            el.classList.remove('selected');
        });
        optionEl.classList.add('selected');

        // Check radio
        var radio = optionEl.querySelector('input[type="radio"]');
        radio.checked = true;

        // Get selected currency and amount
        var selectedCurrency = optionEl.dataset.currency;
        var selectedAmount = parseFloat(optionEl.dataset.amount);

        // Update hidden fields
        document.getElementById('selected_currency').value = selectedCurrency;
        document.getElementById('base_amount').value = selectedAmount.toFixed(2);

        // Update baseAmount for installment calculations
        baseAmount = selectedAmount;
        currency = selectedCurrency;

        // Update display
        updateAmountDisplay(selectedAmount, selectedCurrency);

        // Reset installment selection to single payment
        resetInstallmentSelection();

        // Recalculate installments if BIN is entered
        var currentBin = document.getElementById('bin_prefix').value;
        if (currentBin && currentBin.length >= 6) {
            lookupInstallments(currentBin);
        }

        console.log('PayTR: Currency changed to', selectedCurrency, 'Amount:', selectedAmount);
    }

    function updateAmountDisplay(amount, curr) {
        var displayEl = document.getElementById('display-amount');
        var finalAmountEl = document.getElementById('final_amount');

        displayEl.textContent = amount.toFixed(2) + ' ' + curr;
        finalAmountEl.value = amount.toFixed(2);
    }

    function resetInstallmentSelection() {
        // Select single payment option and update its values
        var singlePaymentOption = document.querySelector('.installment-option[data-count="1"]');
        if (singlePaymentOption) {
            document.querySelectorAll('.installment-option').forEach(function(el) {
                el.classList.remove('selected');
            });
            singlePaymentOption.classList.add('selected');

            var radio = singlePaymentOption.querySelector('input[type="radio"]');
            if (radio) {
                radio.checked = true;
                radio.dataset.total = baseAmount;
            }

            // Update the display text for single payment
            var perMonthEl = singlePaymentOption.querySelector('.installment-per-month');
            if (perMonthEl) {
                perMonthEl.textContent = baseAmount.toFixed(2) + ' ' + currency;
            }
        }

        // Clear installment list
        var installmentList = document.getElementById('installment-list');
        if (installmentList) {
            installmentList.innerHTML = '';
        }

        // Show no installments message
        var noInstallmentsEl = document.getElementById('no-installments');
        if (noInstallmentsEl) {
            noInstallmentsEl.style.display = 'block';
            noInstallmentsEl.textContent = 'Kart numaranızı girdikten sonra taksit seçenekleri görüntülenecektir.';
        }

        // Reset commission
        document.getElementById('commission_rate').value = '0';
        document.getElementById('bank_commission_rate').value = '0';

        // Update final amount
        document.getElementById('final_amount').value = baseAmount.toFixed(2);
    }

    // Card number formatting
    var cardNumberInput = document.getElementById('card_number');
    var cardNumberRaw = document.getElementById('card_number_raw');
    var cardTypeIcon = document.getElementById('card-type-icon');

    cardNumberInput.addEventListener('input', function(e) {
        var value = e.target.value.replace(/\D/g, '');
        var formatted = '';

        for (var i = 0; i < value.length && i < 16; i++) {
            if (i > 0 && i % 4 === 0) {
                formatted += ' ';
            }
            formatted += value[i];
        }

        e.target.value = formatted;
        cardNumberRaw.value = value;

        detectCardType(value);

        // BIN lookup for installments
        if (installmentEnabled && value.length >= 6) {
            var bin = value.substring(0, 6);
            if (bin !== lastBin) {
                lastBin = bin;
                document.getElementById('bin_prefix').value = bin;
                clearTimeout(binLookupTimeout);
                showLoading();
                binLookupTimeout = setTimeout(function() {
                    lookupInstallments(bin);
                }, 400);
            }
        }

        validateCardNumber(value);
    });

    function detectCardType(number) {
        var types = {
            visa: /^4/,
            mastercard: /^5[1-5]/,
            amex: /^3[47]/,
            troy: /^9792/
        };

        var icons = {
            visa: '💳',
            mastercard: '💳',
            amex: '💳',
            troy: '💳'
        };

        var detected = '';
        for (var type in types) {
            if (types[type].test(number)) {
                detected = type;
                break;
            }
        }

        cardTypeIcon.textContent = detected ? icons[detected] : '';
    }

    function validateCardNumber(number) {
        var errorEl = document.getElementById('card_number_error');
        var input = document.getElementById('card_number');

        if (number.length < 15) {
            input.classList.remove('error');
            errorEl.classList.remove('visible');
            return false;
        }

        var sum = 0;
        var isEven = false;

        for (var i = number.length - 1; i >= 0; i--) {
            var digit = parseInt(number[i], 10);

            if (isEven) {
                digit *= 2;
                if (digit > 9) digit -= 9;
            }

            sum += digit;
            isEven = !isEven;
        }

        var valid = (sum % 10 === 0);

        if (!valid) {
            input.classList.add('error');
            errorEl.classList.add('visible');
        } else {
            input.classList.remove('error');
            errorEl.classList.remove('visible');
        }

        return valid;
    }

    // Expiry date formatting
    var expiryInput = document.getElementById('expiry_date');
    expiryInput.addEventListener('input', function(e) {
        var value = e.target.value.replace(/\D/g, '');

        if (value.length >= 2) {
            value = value.substring(0, 2) + '/' + value.substring(2, 4);
        }

        e.target.value = value;
        validateExpiry(value);
    });

    function validateExpiry(value) {
        var errorEl = document.getElementById('expiry_error');
        var input = document.getElementById('expiry_date');

        if (value.length < 5) {
            input.classList.remove('error');
            errorEl.classList.remove('visible');
            return false;
        }

        var parts = value.split('/');
        var month = parseInt(parts[0], 10);
        var year = parseInt('20' + parts[1], 10);
        var now = new Date();
        var currentYear = now.getFullYear();
        var currentMonth = now.getMonth() + 1;

        var valid = month >= 1 && month <= 12 &&
                    year >= currentYear &&
                    (year > currentYear || month >= currentMonth);

        if (!valid) {
            input.classList.add('error');
            errorEl.classList.add('visible');
        } else {
            input.classList.remove('error');
            errorEl.classList.remove('visible');
        }

        return valid;
    }

    // CVV validation
    var cvvInput = document.getElementById('cvv');
    cvvInput.addEventListener('input', function(e) {
        e.target.value = e.target.value.replace(/\D/g, '').substring(0, 4);
        validateCVV(e.target.value);
    });

    function validateCVV(value) {
        var errorEl = document.getElementById('cvv_error');
        var input = document.getElementById('cvv');
        var valid = value.length >= 3 && value.length <= 4;

        if (value.length > 0 && !valid) {
            input.classList.add('error');
            errorEl.classList.add('visible');
        } else {
            input.classList.remove('error');
            errorEl.classList.remove('visible');
        }

        return valid;
    }

    function showLoading() {
        var loadingEl = document.getElementById('installment-loading');
        if (loadingEl) loadingEl.style.display = 'block';
    }

    function hideLoading() {
        var loadingEl = document.getElementById('installment-loading');
        if (loadingEl) loadingEl.style.display = 'none';
    }

    // Installment lookup using AJAX - queries PayTR BIN service
    function lookupInstallments(bin) {
        console.log('PayTR: Looking up BIN via AJAX:', bin, 'Amount:', baseAmount);

        showLoading();

        var xhr = new XMLHttpRequest();
        xhr.open('POST', '?cmd=paytr&action=getInstallments', true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

        xhr.onreadystatechange = function() {
            if (xhr.readyState === 4) {
                hideLoading();

                if (xhr.status === 200) {
                    try {
                        var response = JSON.parse(xhr.responseText);
                        console.log('PayTR: BIN lookup response:', response);

                        if (response.success && response.data) {
                            renderInstallments(response.data);
                        } else {
                            console.log('PayTR: BIN lookup failed:', response.error);
                            renderInstallments({
                                card_family_name: null,
                                installments: []
                            });
                        }
                    } catch (e) {
                        console.error('PayTR: JSON parse error:', e);
                        renderInstallments({
                            card_family_name: null,
                            installments: []
                        });
                    }
                } else {
                    console.error('PayTR: AJAX error:', xhr.status);
                    renderInstallments({
                        card_family_name: null,
                        installments: []
                    });
                }
            }
        };

        xhr.send('bin=' + encodeURIComponent(bin) + '&base_amount=' + encodeURIComponent(baseAmount) + '&currency=' + encodeURIComponent(currency));
    }

    // Render installment options
    function renderInstallments(data) {
        var listEl = document.getElementById('installment-list');
        var cardFamilyInfoEl = document.getElementById('card-family-info');
        var cardFamilyDisplayEl = document.getElementById('card-family-display');
        var cardTypeDisplayEl = document.getElementById('card-type-display');
        var noInstallmentsEl = document.getElementById('no-installments');

        if (listEl) listEl.innerHTML = '';

        // Update hidden fields
        document.getElementById('card_family_id').value = data.card_family_id || '';
        document.getElementById('card_family_name').value = data.card_family_name || '';

        // Use paytr_card_type from BIN service, fallback to card_type
        var paytrCardType = data.paytr_card_type || data.card_type || 'credit';
        document.getElementById('card_type').value = paytrCardType;

        // Show card family info (display_name includes bank + card program)
        // Hide when card_family_name is "none" (no specific card program)
        var displayName = data.display_name || data.card_family_name;
        if (displayName && displayName !== 'none' && cardFamilyInfoEl) {
            cardFamilyDisplayEl.textContent = displayName;
            // Show brand (VISA/MASTERCARD) if available
            var typeInfo = '';
            if (data.brand) typeInfo += data.brand;
            if (data.card_type) {
                if (typeInfo) typeInfo += ' - ';
                typeInfo += (data.card_type === 'debit' ? 'Banka Kartı' : 'Kredi Kartı');
            }
            cardTypeDisplayEl.textContent = typeInfo ? '(' + typeInfo + ')' : '';
            cardFamilyInfoEl.classList.add('visible');
        } else if (cardFamilyInfoEl) {
            cardFamilyInfoEl.classList.remove('visible');
        }

        if (data.installments && data.installments.length > 0) {
            noInstallmentsEl.style.display = 'none';

            data.installments.forEach(function(inst) {
                var optionHtml = '<div class="installment-option" data-count="' + inst.count + '">' +
                    '<input type="radio" name="installment" value="' + inst.count + '" ' +
                    'data-total="' + inst.total + '" data-commission="' + inst.commission_rate + '" ' +
                    'data-bank-commission="' + (inst.bank_commission_rate || 0) + '" ' +
                    'id="inst_' + inst.count + '">' +
                    '<div class="installment-info">' +
                    '<span class="installment-label">' + inst.label + '</span>' +
                    '<div class="installment-details">' +
                    '<div class="installment-per-month">' + inst.per_installment.toFixed(2) + ' ' + currency + '/ay</div>' +
                    '<div class="installment-total">Toplam: ' + inst.total.toFixed(2) + ' ' + currency + '</div>';

                if (inst.commission_rate > 0) {
                    optionHtml += '<div class="installment-commission">+%' + inst.commission_rate + ' komisyon</div>';
                }

                optionHtml += '</div></div></div>';

                listEl.innerHTML += optionHtml;
            });

            // Add click handlers
            var options = listEl.querySelectorAll('.installment-option');
            options.forEach(function(option) {
                option.addEventListener('click', function() {
                    selectInstallment(this);
                });
            });
        } else {
            noInstallmentsEl.style.display = 'block';
            noInstallmentsEl.textContent = 'Bu kart için taksit seçeneği bulunmamaktadır.';
        }
    }

    // Select installment option
    function selectInstallment(optionEl) {
        document.querySelectorAll('.installment-option').forEach(function(el) {
            el.classList.remove('selected');
        });

        optionEl.classList.add('selected');

        var radio = optionEl.querySelector('input[type="radio"]');
        radio.checked = true;

        var total = parseFloat(radio.dataset.total || baseAmount);
        var commission = parseFloat(radio.dataset.commission || 0);
        var bankCommission = parseFloat(radio.dataset.bankCommission || 0);

        document.getElementById('final_amount').value = total.toFixed(2);
        document.getElementById('commission_rate').value = commission;
        document.getElementById('bank_commission_rate').value = bankCommission;
        document.getElementById('display-amount').textContent = total.toFixed(2) + ' ' + currency;
    }

    // Handle single payment selection
    var singlePaymentOption = document.querySelector('.installment-option');
    if (singlePaymentOption) {
        singlePaymentOption.addEventListener('click', function() {
            selectInstallment(this);
        });
    }

    // Form validation on submit
    document.getElementById('paytr-payment-form').addEventListener('submit', function(e) {
        console.log('PayTR: Form submit triggered');

        var cardNumber = cardNumberRaw.value;
        var expiry = expiryInput.value;
        var cvv = cvvInput.value;
        var ccOwner = document.getElementById('cc_owner').value;

        console.log('PayTR: Form values:', {
            ccOwner: ccOwner ? ccOwner.length + ' chars' : 'empty',
            cardNumber: cardNumber ? cardNumber.length + ' digits' : 'empty',
            expiry: expiry,
            cvv: cvv ? cvv.length + ' digits' : 'empty'
        });

        var valid = true;

        if (!ccOwner || ccOwner.length < 3) {
            document.getElementById('cc_owner').classList.add('error');
            document.getElementById('cc_owner_error').classList.add('visible');
            valid = false;
            console.log('PayTR: CC owner validation failed');
        }

        if (!validateCardNumber(cardNumber)) {
            valid = false;
            console.log('PayTR: Card number validation failed');
        }
        if (!validateExpiry(expiry)) {
            valid = false;
            console.log('PayTR: Expiry validation failed');
        }
        if (!validateCVV(cvv)) {
            valid = false;
            console.log('PayTR: CVV validation failed');
        }

        console.log('PayTR: Validation result:', valid);

        if (!valid) {
            console.log('PayTR: Preventing form submit due to validation errors');
            e.preventDefault();
            return false;
        }

        console.log('PayTR: Form validation passed, submitting...');
        console.log('PayTR: Form action:', e.target.action);

        document.getElementById('submit-btn').disabled = true;
        document.getElementById('submit-btn').innerHTML = 'İşleniyor... <span class="loading-spinner"></span>';
    });

    // Remove error on input focus
    document.querySelectorAll('.form-control').forEach(function(input) {
        input.addEventListener('focus', function() {
            this.classList.remove('error');
            var errorEl = this.parentNode.querySelector('.error-message');
            if (errorEl) errorEl.classList.remove('visible');
        });
    });
})();
</script>
HTML;

        return $html;
    }

    /**
     * Capture payment using card details from custom form
     * @param array $ccdetails Card details (not used - we use POST data)
     * @return bool True on success, false on failure
     */
    public function capture($ccdetails = [])
    {
        if (!isset($_POST['paytr_submit'])) {
            return false;
        }

        $merchant_id = $this->configuration['Mağaza ID']['value'];
        $test_mode = $this->configuration['Test Modu']['value'] == '1' ? '1' : '0';
        $non_3d = $this->configuration['Non-3D']['value'] == '1' ? '1' : '0';
        $debug_on = $this->configuration['Hata Ayıklama Modu']['value'] == '1' ? '1' : '0';
        $installment_enabled = $this->configuration['Taksit']['value'];

        // Normalize client_lang - PayTR only accepts 'tr' or 'en'
        $client_lang_config = $this->configuration['Müşteri Dili']['value'];
        $client_lang = (stripos($client_lang_config, 'tr') !== false || stripos($client_lang_config, 'türk') !== false) ? 'tr' : 'en';

        // Get card details from POST
        $cc_owner = isset($_POST['cc_owner']) ? trim($_POST['cc_owner']) : '';
        $card_number = isset($_POST['card_number']) ? preg_replace('/\D/', '', $_POST['card_number']) : '';
        $expiry_date = isset($_POST['expiry_date']) ? $_POST['expiry_date'] : '';
        $cvv = isset($_POST['cvv']) ? $_POST['cvv'] : '';

        // Parse expiry date (MM/YY format)
        $expiry_parts = explode('/', $expiry_date);
        $expiry_month = isset($expiry_parts[0]) ? str_pad($expiry_parts[0], 2, '0', STR_PAD_LEFT) : '';
        $expiry_year = isset($expiry_parts[1]) ? $expiry_parts[1] : '';

        if (empty($cc_owner) || empty($card_number) || empty($expiry_month) || empty($expiry_year) || empty($cvv)) {
            $this->addError('Lütfen tüm kart bilgilerini doldurun.');
            return false;
        }

        $user_ip = $this->getClientIP();
        // merchant_oid: alfanumerik olmali, ozel karakter iceremez
        $merchant_oid = 'HB' . $this->invoice_id . 'T' . time();

        // Payment details
        $email = $this->client['email'];
        $base_amount = floatval($_POST['base_amount']);
        $final_amount = floatval($_POST['final_amount']);
        $commission_rate = floatval($_POST['commission_rate']);
        $bank_commission_rate = isset($_POST['bank_commission_rate']) ? floatval($_POST['bank_commission_rate']) : 0;
        $card_family_id = isset($_POST['card_family_id']) ? $_POST['card_family_id'] : '';
        $card_family_name = isset($_POST['card_family_name']) ? $_POST['card_family_name'] : '';
        $bin_prefix = isset($_POST['bin_prefix']) ? $_POST['bin_prefix'] : substr($card_number, 0, 6);

        // Get currency - use selected currency from form if provided, otherwise use invoice currency
        $original_currency = $this->getCurrency();
        $selected_currency = isset($_POST['currency']) ? strtoupper(trim($_POST['currency'])) : $original_currency;
        $exchange_rate = isset($_POST['exchange_rate']) ? floatval($_POST['exchange_rate']) : 0;

        // Normalize currency codes
        $currency = $selected_currency;
        if ($currency === 'TRY') {
            $currency = 'TL';
        }

        // Validate currency - PayTR may not support all currencies
        $paytrSupportedCurrencies = ['TL', 'TRY', 'USD', 'EUR', 'GBP', 'RUB'];
        if (!in_array($currency, $paytrSupportedCurrencies)) {
            $this->addError('Bu para birimi PayTR tarafından desteklenmiyor: ' . $currency);
            return false;
        }

        $payment_type = 'card';

        // Determine installment count (card_type çözümlemesinden ÖNCE belirlenmeli)
        $installment_count = 0;
        if ($installment_enabled && isset($_POST['installment']) && $_POST['installment'] > 1) {
            $installment_count = (int)$_POST['installment'];
        }

        // PayTR card_type for installments: bonus, advantage, axess, combo, cardfinans, maximum, paraf, world, saglamkart
        // Map card family name to PayTR card_type (values are already normalized from frontend)
        $card_type = '';
        $card_type_map = [
            'bonus' => 'bonus',
            'advantage' => 'advantage',
            'axess' => 'axess',
            'combo' => 'combo',
            'cardfinans' => 'cardfinans',
            'maximum' => 'maximum',
            'paraf' => 'paraf',
            'world' => 'world',
            'saglamkart' => 'saglamkart',
            'bankkart' => 'combo',
            'miles_smiles' => 'axess',
            'wings' => 'wings',
        ];
        if (!empty($card_family_name) && $card_family_name !== 'none') {
            $card_family_lower = strtolower(trim($card_family_name));
            $card_type = isset($card_type_map[$card_family_lower]) ? $card_type_map[$card_family_lower] : '';
        }

        // Taksitli ödemede card_type boşsa, PayTR BIN servisinden gerçek kart programını sorgula
        if (empty($card_type) && $installment_count > 0) {
            $binData = $this->queryPayTRBin($bin_prefix);
            if ($binData && !empty($binData['card_family'])) {
                $binCardProgram = strtolower(trim($binData['card_family']));
                if ($binCardProgram !== 'none' && isset($card_type_map[$binCardProgram])) {
                    $card_type = $card_type_map[$binCardProgram];
                }
            }
        }

        $user_basket = $this->prepareUserBasket($final_amount);

        // Set return URLs - use HostBill base URL (same protocol as site)
        $merchant_ok_url = $this->return_url;
        $merchant_fail_url = $this->return_url;

        if (empty($merchant_ok_url)) {
            $base_url = rtrim(HBConfig::getConfig('InstallURL'), '/');
            $merchant_ok_url = $base_url . '/?cmd=clientarea&action=invoice&id=' . $this->invoice_id;
            $merchant_fail_url = $merchant_ok_url;
        }

        // Generate token
        // PayTR Direkt API: payment_amount TL (decimal) formatında olmalı, örn. "435.65"
        // Hash ve POST'ta aynı değer kullanılır
        // NOT: iFrame API kuruş (integer) kullanır, ancak Direct API TL (double) bekler!
        $payment_amount = number_format($final_amount, 2, '.', '');

        // Determine installment_count for hash and POST
        // Tek çekim için "0", taksitli ödeme için taksit sayısı
        if ($installment_count == 0) {
            $no_installment = '0';
            $max_installment = '0';
            $installment_count_for_post = '0';
        } else {
            $no_installment = '0';
            $max_installment = (string)$installment_count;
            $installment_count_for_post = (string)$installment_count;
        }

        // PayTR Direct API token data - hash'te kullanılacak değerler POST ile birebir aynı olmalı
        $token_data = [
            'merchant_id' => (string)trim($merchant_id),
            'user_ip' => (string)trim($user_ip),
            'merchant_oid' => (string)trim($merchant_oid),
            'email' => (string)trim($email),
            'payment_amount' => (string)$payment_amount,
            'payment_type' => $payment_type,
            'installment_count' => $installment_count_for_post,
            'currency' => (string)trim($currency),
            'test_mode' => (string)$test_mode,
            'non_3d' => (string)$non_3d
        ];

        $paytr_token = $this->generateToken($token_data);

        // Hash string'i manuel oluştur ve logla (debug için)
        $debug_hash_str = $token_data['merchant_id'] . $token_data['user_ip'] . $token_data['merchant_oid'] .
                          $token_data['email'] . $token_data['payment_amount'] . $token_data['payment_type'] .
                          $token_data['installment_count'] . $token_data['currency'] . $token_data['test_mode'] .
                          $token_data['non_3d'];

        $this->logActivity([
            'output' => [
                'action' => 'CAPTURE_DEBUG',
                'hash_str' => $debug_hash_str,
                'token_data' => $token_data,
                'generated_token' => $paytr_token
            ],
            'result' => 'debug'
        ]);

        // POST değerleri hash'te kullanılan string ile birebir aynı olmalı (PayTR token doğrulaması)
        $post_data = [
            'merchant_id' => (string)trim($merchant_id),
            'user_ip' => (string)trim($user_ip),
            'merchant_oid' => (string)trim($merchant_oid),
            'email' => (string)trim($email),
            'payment_type' => $payment_type,
            'payment_amount' => (string)$payment_amount,
            'currency' => (string)trim($currency),
            'test_mode' => (string)$test_mode,
            'non_3d' => (string)$non_3d,
            'merchant_ok_url' => $merchant_ok_url,
            'merchant_fail_url' => $merchant_fail_url,
            'user_name' => $this->client['firstname'] . ' ' . $this->client['lastname'],
            'user_address' => $this->client['address1'],
            'user_phone' => $this->client['phonenumber'],
            'user_basket' => $user_basket,
            'debug_on' => $debug_on,
            'client_lang' => $client_lang,
            'lang' => $client_lang,
            'paytr_token' => $paytr_token,
            'cc_owner' => $cc_owner,
            'card_number' => $card_number,
            'expiry_month' => $expiry_month,
            'expiry_year' => $expiry_year,
            'cvv' => $cvv
        ];

        // installment_count - boş string tek çekim için, sayı taksitli ödemeler için
        $post_data['installment_count'] = $installment_count_for_post;
        $post_data['no_installment'] = $no_installment;
        $post_data['max_installment'] = $max_installment;

        // Add card_type for installment payments (required by PayTR)
        if ($installment_count > 0) {
            if (empty($card_type)) {
                $this->addError('Bu kart ile taksitli ödeme yapılamıyor. Kart programı belirlenemedi. Lütfen tek çekim seçeneğini deneyin.');
                return false;
            }
            $post_data['card_type'] = $card_type;
        }

        // Add sync_mode for Non-3D
        if ($non_3d == '1') {
            $post_data['sync_mode'] = '1';
        }

        // Store payment info in session for callback
        $_SESSION['paytr_payment_info'] = [
            'merchant_oid' => $merchant_oid,
            'base_amount' => $base_amount,
            'final_amount' => $final_amount,
            'commission_rate' => $commission_rate,
            'bank_commission_rate' => $bank_commission_rate,
            'installment_count' => $installment_count,
            'card_family_id' => $card_family_id,
            'card_family_name' => $card_family_name,
            'bin_prefix' => $bin_prefix,
            'original_currency' => $original_currency,
            'selected_currency' => $selected_currency,
            'exchange_rate' => $exchange_rate
        ];

        // Log request (without sensitive card data)
        $log_data = $post_data;
        $log_data['card_number'] = 'XXXX-XXXX-XXXX-' . substr($card_number, -4);
        $log_data['cvv'] = '***';
        $log_data['paytr_token'] = '[HIDDEN]';

        $this->logActivity([
            'output' => [
                'request' => $log_data,
                'installment_info' => [
                    'count' => $installment_count,
                    'commission_rate' => $commission_rate,
                    'bank_commission_rate' => $bank_commission_rate,
                    'base_amount' => $base_amount,
                    'final_amount' => $final_amount,
                    'card_family_name' => $card_family_name,
                    'bin_prefix' => $bin_prefix
                ],
                'currency_info' => [
                    'original_currency' => $original_currency,
                    'selected_currency' => $selected_currency,
                    'exchange_rate' => $exchange_rate
                ]
            ],
            'result' => PaymentModule::PAYMENT_PENDING
        ]);

        // For Non-3D with sync_mode
        if ($non_3d == '1') {
            $response = $this->callPayTRAPI($post_data);
            $result = $this->processAPIResponse($response);

            if ($result['success']) {
                $fee = ($final_amount * $commission_rate) / 100;

                $description = 'PayTR Payment (Non-3D) - Order: ' . $merchant_oid;
                if ($card_family_name) {
                    $description .= ' - ' . $card_family_name;
                }
                if ($installment_count > 1) {
                    $description .= ' - ' . $installment_count . ' Taksit';
                }
                if ($commission_rate > 0) {
                    $description .= ' - Komisyon: %' . $commission_rate;
                }

                $this->addTransaction([
                    'invoice_id' => $this->invoice_id,
                    'transaction_id' => $merchant_oid,
                    'in' => $final_amount,
                    'fee' => $fee,
                    'description' => $description
                ]);

                $this->logActivity([
                    'output' => ['result' => 'Payment successful (Non-3D)', 'response' => $result],
                    'result' => PaymentModule::PAYMENT_SUCCESS
                ]);

                return true;
            } elseif (isset($result['is_3d_redirect']) && $result['is_3d_redirect']) {
                $errorMsg = 'Non-3D işlem talep edildi ancak PayTR 3D yönlendirmesi döndürdü.';
                $this->addError($errorMsg);
                $this->logActivity([
                    'output' => ['error' => $errorMsg],
                    'result' => PaymentModule::PAYMENT_FAILURE
                ]);
                return false;
            } else {
                $errorMsg = isset($result['error']) ? $result['error'] : 'Ödeme işlemi başarısız oldu.';
                $this->addError($errorMsg);
                $this->logActivity([
                    'output' => ['error' => $errorMsg, 'response' => $result],
                    'result' => PaymentModule::PAYMENT_FAILURE
                ]);
                return false;
            }
        }

        // For 3D transactions
        $post_url = "https://www.paytr.com/odeme";

        $form = '<!DOCTYPE html><html><head><meta charset="UTF-8">';
        $form .= '<title>PayTR Ödeme Yönlendirmesi</title>';
        $form .= '<style>body{font-family:Arial,sans-serif;display:flex;justify-content:center;align-items:center;min-height:100vh;margin:0;background:#f5f5f5;}';
        $form .= '.loading{text-align:center;}.spinner{border:4px solid #f3f3f3;border-top:4px solid #3498db;border-radius:50%;width:40px;height:40px;animation:spin 1s linear infinite;margin:0 auto 20px;}';
        $form .= '@keyframes spin{0%{transform:rotate(0deg);}100%{transform:rotate(360deg);}}</style></head><body>';
        $form .= '<div class="loading"><div class="spinner"></div><p>Ödeme sayfasına yönlendiriliyorsunuz...</p></div>';
        $form .= '<form id="paytr_3d_form" action="' . htmlspecialchars($post_url) . '" method="post">';

        foreach ($post_data as $key => $value) {
            if ($key !== 'sync_mode') {
                $form .= '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars($value) . '">';
            }
        }

        $form .= '</form>';
        $form .= '<script type="text/javascript">';
        $form .= 'setTimeout(function() { document.getElementById("paytr_3d_form").submit(); }, 100);';
        $form .= '</script>';
        $form .= '<noscript><p>JavaScript devre dışı. Lütfen aşağıdaki butona tıklayın.</p>';
        $form .= '<input type="submit" value="Ödemeye Devam Et"></noscript>';
        $form .= '</body></html>';

        echo $form;
        exit;
    }

    /**
     * Process callback from gateway
     * @return void
     */
    public function callback()
    {
        $post = $_POST;

        $merchant_key = $this->configuration['Mağaza Anahtarı']['value'];
        $merchant_salt = $this->configuration['Mağaza Gizli Anahtarı']['value'];

        // Verify hash
        $hash = base64_encode(hash_hmac('sha256', $post['merchant_oid'] . $merchant_salt . $post['status'] . $post['total_amount'], $merchant_key, true));

        if ($hash != $post['hash']) {
            $this->logActivity([
                'result' => PaymentModule::PAYMENT_FAILURE,
                'output' => ['error' => 'PAYTR notification failed: bad hash', 'post_data' => $post]
            ]);
            die('PAYTR notification failed: bad hash');
        }

        // Extract invoice ID from merchant_oid
        // Supports both new format (HB-{id}-{ts}) and legacy format (HB{id}T{ts})
        $merchant_oid = $post['merchant_oid'];
        if (preg_match('/^HB-(\d+)-\d+$/', $merchant_oid, $matches)) {
            $invoice_id = intval($matches[1]);
        } elseif (preg_match('/^HB(\d+)T\d+$/', $merchant_oid, $matches)) {
            $invoice_id = intval($matches[1]);
        } else {
            $this->logActivity([
                'result' => PaymentModule::PAYMENT_FAILURE,
                'output' => ['error' => 'Invalid merchant_oid format', 'merchant_oid' => $merchant_oid, 'post_data' => $post]
            ]);
            die('Invalid merchant_oid format');
        }

        // Check if transaction already exists
        if (!$this->draftTransaction($post['merchant_oid'])) {
            echo "OK";
            exit;
        }

        if ($post['status'] == 'success') {
            $total_amount = floatval($post['total_amount']) / 100;

            // Get payment info from session
            $installment_count = 1;
            $commission_rate = 0;
            $bank_commission_rate = 0;
            $base_amount = $total_amount;
            $card_family_name = '';
            $bin_prefix = '';

            if (isset($_SESSION['paytr_payment_info']) &&
                $_SESSION['paytr_payment_info']['merchant_oid'] === $post['merchant_oid']) {
                $payment_info = $_SESSION['paytr_payment_info'];
                $installment_count = $payment_info['installment_count'];
                $commission_rate = $payment_info['commission_rate'];
                $bank_commission_rate = isset($payment_info['bank_commission_rate']) ? $payment_info['bank_commission_rate'] : 0;
                $base_amount = $payment_info['base_amount'];
                $card_family_name = isset($payment_info['card_family_name']) ? $payment_info['card_family_name'] : '';
                $bin_prefix = isset($payment_info['bin_prefix']) ? $payment_info['bin_prefix'] : '';
                unset($_SESSION['paytr_payment_info']);
            }

            $fee = ($total_amount * $commission_rate) / 100;

            $description = 'PayTR Payment (3D) - Order: ' . $post['merchant_oid'];
            if ($card_family_name) {
                $description .= ' - ' . $card_family_name;
            }
            if ($installment_count > 1) {
                $description .= ' - ' . $installment_count . ' Taksit';
            }
            if ($commission_rate > 0) {
                $description .= ' - Komisyon: %' . $commission_rate;
            }

            $this->addTransaction([
                'invoice_id' => $invoice_id,
                'transaction_id' => $post['merchant_oid'],
                'in' => $total_amount,
                'fee' => $fee,
                'description' => $description
            ]);

            $this->logActivity([
                'result' => PaymentModule::PAYMENT_SUCCESS,
                'output' => array_merge($post, [
                    'installment_count' => $installment_count,
                    'commission_rate' => $commission_rate,
                    'bank_commission_rate' => $bank_commission_rate,
                    'base_amount' => $base_amount,
                    'final_amount' => $total_amount,
                    'card_family_name' => $card_family_name,
                    'bin_prefix' => $bin_prefix
                ])
            ]);
        } else {
            $this->logActivity([
                'result' => PaymentModule::PAYMENT_FAILURE,
                'output' => [
                    'merchant_oid' => $post['merchant_oid'],
                    'status' => $post['status'],
                    'failed_reason_code' => isset($post['failed_reason_code']) ? $post['failed_reason_code'] : '',
                    'failed_reason_msg' => isset($post['failed_reason_msg']) ? $post['failed_reason_msg'] : '',
                    'full_post' => $post
                ]
            ]);
        }

        echo "OK";
        exit;
    }

    /**
     * Refund a transaction
     * @param string $transaction_number
     * @param decimal $amount
     * @return boolean
     */
    public function refund($transaction_number, $amount)
    {
        $q = $this->db->prepare("SELECT id FROM hb_transactions WHERE trans_id = ? LIMIT 1");
        $q->execute([$transaction_number]);
        $trans_id = $q->fetch(PDO::FETCH_COLUMN);
        $q->closeCursor();

        if (!$trans_id) {
            return false;
        }

        $merchant_id = $this->configuration['Mağaza ID']['value'];
        $merchant_key = $this->configuration['Mağaza Anahtarı']['value'];
        $merchant_salt = $this->configuration['Mağaza Gizli Anahtarı']['value'];

        $merchant_oid = $transaction_number;
        $refund_amount = intval($amount * 100);

        $hash_str = $merchant_id . $merchant_oid . $refund_amount . $merchant_salt;
        $token = base64_encode(hash_hmac('sha256', $hash_str, $merchant_key, true));

        $post_data = [
            'merchant_id' => $merchant_id,
            'merchant_oid' => $merchant_oid,
            'return_amount' => $refund_amount,
            'paytr_token' => $token
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://www.paytr.com/odeme/iade");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            $this->logActivity([
                'output' => ['error' => 'CURL Error: ' . $error],
                'result' => PaymentModule::PAYMENT_FAILURE
            ]);
            return false;
        }

        $result = json_decode($response, true);

        if ($result && $result['status'] == 'success') {
            $this->logActivity([
                'output' => ['result' => 'Refund successful', 'response' => $result],
                'result' => PaymentModule::PAYMENT_SUCCESS
            ]);

            return $this->addRefund([
                'target_transaction_id' => $trans_id,
                'transaction_id' => 'REFUND-' . $transaction_number,
                'amount' => $amount
            ]);
        }

        $this->logActivity([
            'output' => ['error' => 'Refund failed', 'response' => $result],
            'result' => PaymentModule::PAYMENT_FAILURE
        ]);

        return false;
    }
}
