<?php
/**
 * PayTR AJAX Endpoint for BIN Query and Installment Calculation
 * Uses PayTR BIN Detail Service for card information
 */

// Start output buffering
ob_start();

// Error handling
set_error_handler(function($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function($e) {
    ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
    exit;
});

error_reporting(E_ALL);
ini_set('display_errors', 0);

header('Content-Type: application/json; charset=utf-8');

// Only POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ob_end_clean();
    echo json_encode(['success' => false, 'error' => 'POST required']);
    exit;
}

// Get parameters
$bin = isset($_POST['bin']) ? preg_replace('/\D/', '', $_POST['bin']) : '';
$baseAmount = isset($_POST['base_amount']) ? floatval($_POST['base_amount']) : 0;
$currency = isset($_POST['currency']) ? strtoupper(trim($_POST['currency'])) : 'TRY';

if (strlen($bin) < 6) {
    ob_end_clean();
    echo json_encode(['success' => false, 'error' => 'BIN must be at least 6 digits']);
    exit;
}

if ($baseAmount <= 0) {
    ob_end_clean();
    echo json_encode(['success' => false, 'error' => 'Invalid amount']);
    exit;
}

try {
    // Get database credentials from HostBill config
    $configPath = __DIR__ . '/../../../../../includes/config.php';
    if (!file_exists($configPath)) {
        $configPath = __DIR__ . '/../../../../../hbf/config.php';
    }

    if (!file_exists($configPath)) {
        throw new Exception('Config file not found');
    }

    require_once $configPath;

    // Connect to database
    $dsn = "mysql:host=" . C_DBHOST . ";dbname=" . C_DBNAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, C_DBUSER, C_DBPASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);

    // Get module config
    $stmt = $pdo->prepare("SELECT setting, value FROM hb_modules_configuration WHERE module_name = ?");
    $stmt->execute(['paytr']);
    $configRows = $stmt->fetchAll();

    $config = [];
    foreach ($configRows as $row) {
        $config[$row['setting']] = $row['value'];
    }

    $merchantId = $config['Mağaza ID'] ?? '';
    $merchantKey = $config['Mağaza Anahtarı'] ?? '';
    $merchantSalt = $config['Mağaza Gizli Anahtarı'] ?? '';
    $installmentEnabled = ($config['Taksit'] ?? '0') == '1';
    $maxInstallment = intval($config['Maksimum Taksit'] ?? 0);

    // Prepare default result
    $result = [
        'single_payment' => [
            'count' => 1,
            'label' => 'Tek Çekim',
            'commission_rate' => 0,
            'total' => $baseAmount,
            'per_installment' => $baseAmount
        ],
        'installments' => [],
        'card_family_name' => null,
        'card_family_id' => null,
        'card_type' => 'credit',
        'brand' => null,
        'bank_name' => null,
        'bin_prefix' => substr($bin, 0, 6),
        'installments_enabled' => $installmentEnabled
    ];

    // 1) Manuel BIN kontrolü (PayTR BIN servisinden ÖNCE)
    $manualBinMatched = false;
    $binPrefix6 = substr(preg_replace('/\D/', '', $bin), 0, 6);

    if (strlen($binPrefix6) >= 6) {
        $stmt = $pdo->prepare("SELECT * FROM hb_paytr_card_families WHERE status = 'active' AND manual_bin IS NOT NULL AND manual_bin != ''");
        $stmt->execute();
        $familiesWithManualBin = $stmt->fetchAll();

        foreach ($familiesWithManualBin as $family) {
            $binInt = intval($binPrefix6);
            $entries = array_map('trim', explode(',', $family['manual_bin']));

            foreach ($entries as $entry) {
                if (empty($entry)) continue;

                $matched = false;
                if (strpos($entry, '-') !== false) {
                    $parts = array_map('trim', explode('-', $entry, 2));
                    $start = intval(preg_replace('/\D/', '', $parts[0]));
                    $end = intval(preg_replace('/\D/', '', $parts[1]));
                    if ($binInt >= $start && $binInt <= $end) {
                        $matched = true;
                    }
                } else {
                    $singleBin = intval(preg_replace('/\D/', '', $entry));
                    if ($binInt === $singleBin) {
                        $matched = true;
                    }
                }

                if ($matched) {
                    $result['card_family_name'] = $family['card_family_name'];
                    $result['card_family_id'] = $family['id'];
                    $result['display_name'] = $family['card_family_name'] . ' (Manuel BIN)';
                    $manualBinMatched = true;
                    break 2;
                }
            }
        }
    }

    // 2) PayTR BIN Service (sadece manuel BIN eşleşmezse)
    if (!$manualBinMatched && !empty($merchantId) && !empty($merchantKey) && !empty($merchantSalt)) {
        $binNumber = substr($bin, 0, 8); // Use up to 8 digits for better accuracy

        $hash_str = $binNumber . $merchantId . $merchantSalt;
        $paytr_token = base64_encode(hash_hmac('sha256', $hash_str, $merchantKey, true));

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://www.paytr.com/odeme/api/bin-detail");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, [
            'merchant_id' => $merchantId,
            'bin_number' => $binNumber,
            'paytr_token' => $paytr_token
        ]);
        curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

        $binResponse = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if (!$curlError && $binResponse) {
            $binData = json_decode($binResponse, true);

            if ($binData && isset($binData['status']) && $binData['status'] === 'success') {
                // PayTR returns: brand, card_type, card_program, issuer, bank_code
                $result['brand'] = $binData['brand'] ?? '';           // VISA, MASTERCARD, TROY
                $result['bank_name'] = $binData['issuer'] ?? '';      // Bank name
                $result['bank_code'] = $binData['bank_code'] ?? '';   // Bank code

                // card_type: CREDIT CARD, DEBIT CARD
                $cardType = strtolower($binData['card_type'] ?? '');
                if (strpos($cardType, 'debit') !== false) {
                    $result['card_type'] = 'debit';
                } else {
                    $result['card_type'] = 'credit';
                }

                // card_program: BONUS, WORLD, MAXIMUM, AXESS, PARAF, CARDFINANS, ADVANTAGE etc.
                $cardProgram = $binData['card_program'] ?? '';

                // Map card_program to normalized card family name (lowercase)
                $cardFamilyMap = [
                    'BONUS' => 'bonus',
                    'WORLD' => 'world',
                    'MAXIMUM' => 'maximum',
                    'AXESS' => 'axess',
                    'PARAF' => 'paraf',
                    'CARDFINANS' => 'cardfinans',
                    'CARD FINANS' => 'cardfinans',
                    'ADVANTAGE' => 'advantage',
                    'COMBO' => 'combo',
                    'SAGLAMKART' => 'saglamkart',
                    'WINGS' => 'wings',
                    'MILES&SMILES' => 'miles_smiles',
                    'MILES & SMILES' => 'miles_smiles',
                    'BANKKART' => 'bankkart',
                    'BANKKART COMBO' => 'combo',
                    'NONE' => 'none',
                ];

                $cardProgramUpper = strtoupper(trim($cardProgram));
                $normalizedCardFamily = $cardFamilyMap[$cardProgramUpper] ?? strtolower(preg_replace('/[^a-z0-9]/i', '', $cardProgram));

                $result['card_family_name'] = $normalizedCardFamily;
                $result['card_family_original'] = $cardProgram; // Original value from PayTR
                $result['paytr_card_type'] = $normalizedCardFamily;

                // Display name: Bank + Card Program
                if (!empty($result['bank_name']) && !empty($cardProgram)) {
                    $result['display_name'] = $result['bank_name'] . ' ' . $cardProgram;
                } elseif (!empty($result['bank_name'])) {
                    $result['display_name'] = $result['bank_name'];
                } elseif (!empty($cardProgram)) {
                    $result['display_name'] = $cardProgram;
                }
            }
        }
    }

    // If installments enabled and we have card info, get installment rates
    if ($installmentEnabled && !empty($result['card_family_name'])) {
        $matchedFamily = null;

        // If card_family_id is already set (from manual BIN match), use it directly
        if (!empty($result['card_family_id'])) {
            $stmt = $pdo->prepare("SELECT * FROM hb_paytr_card_families WHERE status = 'active' AND id = ?");
            $stmt->execute([$result['card_family_id']]);
            $matchedFamily = $stmt->fetch();
        }

        // Fallback: match by card_family_name (for PayTR BIN service results)
        if (!$matchedFamily) {
            $stmt = $pdo->prepare("SELECT * FROM hb_paytr_card_families WHERE status = 'active' AND card_family_name = ?");
            $stmt->execute([$result['card_family_name']]);
            $matchedFamily = $stmt->fetch();
        }

        if ($matchedFamily) {
            $result['card_family_id'] = $matchedFamily['id'];

            // Parse installment rules
            $rules = json_decode($matchedFamily['installment_rules'] ?? '[]', true);
            if (is_array($rules)) {
                $now = date('Y-m-d');

                foreach ($rules as $rule) {
                    $count = intval($rule['installment_count'] ?? 0);
                    if ($count < 2) continue;

                    // Check max installment limit
                    if ($maxInstallment > 0 && $count > $maxInstallment) continue;

                    // Check date range
                    if (!empty($rule['start_at']) && $rule['start_at'] > $now) continue;
                    if (!empty($rule['end_at']) && $rule['end_at'] < $now) continue;

                    // Check amount range
                    if (!empty($rule['min_amount']) && $baseAmount < floatval($rule['min_amount'])) continue;
                    if (!empty($rule['max_amount']) && $baseAmount > floatval($rule['max_amount'])) continue;

                    $commissionRate = floatval($rule['commission_rate'] ?? 0);
                    $totalWithCommission = $baseAmount * (1 + ($commissionRate / 100));
                    $perInstallment = round($totalWithCommission / $count, 2);

                    $result['installments'][] = [
                        'count' => $count,
                        'label' => $count . ' Taksit',
                        'commission_rate' => $commissionRate,
                        'total' => round($totalWithCommission, 2),
                        'per_installment' => $perInstallment
                    ];
                }

                // Sort by count
                usort($result['installments'], function($a, $b) {
                    return $a['count'] - $b['count'];
                });
            }
        }
    }

    ob_end_clean();
    echo json_encode(['success' => true, 'data' => $result]);

} catch (Exception $e) {
    ob_end_clean();
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
}
