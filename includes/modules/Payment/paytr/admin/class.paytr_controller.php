<?php

/**
 * PayTR Admin Controller
 *
 * Handles Card Family (Kart Ailesi) management in admin panel.
 * Routes:
 *   - ?cmd=paytr&action=card_families - List all card families
 *   - ?cmd=paytr&action=edit_card_family&id={id} - Edit card family
 *   - ?cmd=paytr&action=delete_card_family&id={id} - Delete card family
 */
class paytr_controller extends HBController
{
    /**
     * @var PayTR
     */
    var $module;

    /**
     * @var AdminAuthorization
     */
    var $authorization;

    /**
     * @var Smarty
     */
    var $template;

    /**
     * Called before any action
     * @param array $params
     */
    public function beforeCall($params)
    {
        $modDir = strtolower($this->module->getModuleDirName());

        // Set template directory
        $this->template->module_template_dir = APPDIR_MODULES . 'Payment' . DS . $modDir . DS . 'templates' . DS . 'admin';

        // Set module URL for assets
        $moduleUrl = Utilities::checkSecureURL(
            HBConfig::getConfig('InstallURL') . 'includes/modules/Payment/' . $modDir . '/templates/admin/'
        );
        $this->template->assign('moduleurl', $moduleUrl);
        $this->template->assign('security_token', $params['security_token']);
    }

    /**
     * Default action - redirect to card families list
     * @param array $params
     */
    public function _default($params)
    {
        Utilities::redirect('?cmd=paytr&action=card_families');
    }

    /**
     * List all card families
     * @param array $params
     */
    public function card_families($params)
    {
        $this->template->showtpl = 'card_families';

        // Handle delete action
        if (isset($params['delete']) && !empty($params['delete'])) {
            if ($params['token_valid']) {
                $this->module->deleteCardFamily($params['delete']);
                Utilities::redirect('?cmd=paytr&action=card_families');
            }
        }

        $cardFamilies = $this->module->getCardFamilies();
        $this->template->assign('card_families', $cardFamilies);
    }

    /**
     * Edit or create a card family
     * @param array $params
     */
    public function edit_card_family($params)
    {
        $this->template->showtpl = 'edit_card_family';

        $cardFamily = null;
        $errors = [];
        $success = false;

        // Load existing card family if editing
        if (!empty($params['id'])) {
            $cardFamily = $this->module->getCardFamily($params['id']);
        }

        // Handle form submission
        if ($params['token_valid'] && isset($_POST['save_card_family'])) {
            // Build card family data from POST
            // Note: bin_prefixes no longer needed - PayTR BIN service is used instead
            $cardFamilyData = [
                'id' => isset($_POST['id']) ? $_POST['id'] : '',
                'card_family_name' => isset($_POST['card_family_name']) ? trim($_POST['card_family_name']) : '',
                'type' => isset($_POST['type']) ? $_POST['type'] : 'Kredi Kartı',
                'bin_prefixes' => '', // Deprecated - using PayTR BIN service
                'manual_bin' => isset($_POST['manual_bin']) ? trim($_POST['manual_bin']) : '',
                'single_payment_pos' => isset($_POST['single_payment_pos']) ? $_POST['single_payment_pos'] : 'Otomatik',
                'installment_payment_pos' => isset($_POST['installment_payment_pos']) ? $_POST['installment_payment_pos'] : 'Otomatik',
                'show_in_installment_list' => isset($_POST['show_in_installment_list']) && $_POST['show_in_installment_list'] == '1',
                'status' => isset($_POST['status']) ? $_POST['status'] : 'active',
                'installment_rules' => []
            ];

            // Parse installment rules from POST
            if (isset($_POST['installment_count']) && is_array($_POST['installment_count'])) {
                foreach ($_POST['installment_count'] as $idx => $count) {
                    if (empty($count)) continue;

                    $cardFamilyData['installment_rules'][] = [
                        'installment_count' => intval($count),
                        'commission_rate' => isset($_POST['commission_rate'][$idx]) ? floatval($_POST['commission_rate'][$idx]) : 0,
                        'bank_commission_rate' => isset($_POST['bank_commission_rate'][$idx]) ? floatval($_POST['bank_commission_rate'][$idx]) : 0,
                        'min_amount' => isset($_POST['min_amount'][$idx]) ? $_POST['min_amount'][$idx] : '',
                        'max_amount' => isset($_POST['max_amount'][$idx]) ? $_POST['max_amount'][$idx] : '',
                        'start_at' => isset($_POST['start_at'][$idx]) ? $_POST['start_at'][$idx] : '',
                        'end_at' => isset($_POST['end_at'][$idx]) ? $_POST['end_at'][$idx] : ''
                    ];
                }
            }

            // Validate
            $validation = $this->module->validateCardFamily($cardFamilyData);

            if ($validation['valid']) {
                // Save card family (saves directly to database)
                $this->module->saveCardFamily($cardFamilyData);

                $success = true;
                $cardFamily = $cardFamilyData;
            } else {
                $errors = $validation['errors'];
                $cardFamily = $cardFamilyData;
            }
        }

        // Set default values for new card family
        if (!$cardFamily) {
            $cardFamily = [
                'id' => '',
                'card_family_name' => '',
                'type' => 'Kredi Kartı',
                'manual_bin' => '',
                'single_payment_pos' => 'Otomatik',
                'installment_payment_pos' => 'Otomatik',
                'show_in_installment_list' => true,
                'status' => 'active',
                'installment_rules' => []
            ];
        }

        // Card types for dropdown
        $cardTypes = [
            'Kredi Kartı' => 'Kredi Kartı',
            'Banka Kartı' => 'Banka Kartı',
            'Ön Ödemeli Kart' => 'Ön Ödemeli Kart'
        ];

        // PayTR supported card families (from BIN service documentation)
        $paytrCardFamilies = [
            'axess' => 'Axess (Akbank)',
            'bonus' => 'Bonus (Garanti BBVA)',
            'cardfinans' => 'CardFinans (QNB Finansbank)',
            'combo' => 'Combo (Halkbank)',
            'world' => 'World (Yapı Kredi)',
            'paraf' => 'Paraf (Halkbank)',
            'advantage' => 'Advantage (HSBC)',
            'maximum' => 'Maximum (İş Bankası)',
            'saglamkart' => 'Sağlam Kart (Kuveyt Türk)',
            'miles_smiles' => 'Miles & Smiles (Garanti BBVA)',
            'wings' => 'Wings (Akbank)',
            'bankkart' => 'Bankkart (Ziraat Bankası)',
            'none' => 'Diğer (Program ortaklığı yok)'
        ];

        // POS options for dropdown
        $posOptions = [
            'Otomatik' => 'Otomatik'
        ];

        $this->template->assign('card_family', $cardFamily);
        $this->template->assign('card_types', $cardTypes);
        $this->template->assign('paytr_card_families', $paytrCardFamilies);
        $this->template->assign('pos_options', $posOptions);
        $this->template->assign('errors', $errors);
        $this->template->assign('success', $success);
        $this->template->assign('is_edit', !empty($cardFamily['id']));
    }

    /**
     * Delete a card family
     * @param array $params
     */
    public function delete_card_family($params)
    {
        if ($params['token_valid'] && !empty($params['id'])) {
            $this->module->deleteCardFamily($params['id']);
        }

        Utilities::redirect('?cmd=paytr&action=card_families');
    }

    /**
     * AJAX: Get card family data
     * @param array $params
     */
    public function ajax_get_card_family($params)
    {
        header('Content-Type: application/json; charset=utf-8');

        if (empty($params['id'])) {
            echo json_encode(['success' => false, 'error' => 'ID required']);
            exit;
        }

        $cardFamily = $this->module->getCardFamily($params['id']);

        if ($cardFamily) {
            echo json_encode(['success' => true, 'data' => $cardFamily]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Card family not found']);
        }
        exit;
    }

    // =========================================================================
    // REFUND MANAGEMENT ACTIONS
    // =========================================================================

    /**
     * List refunds with tab filtering
     * @param array $params
     */
    public function refunds($params)
    {
        $this->template->showtpl = 'refunds';

        $statusFilter = isset($params['status']) ? $params['status'] : 'all';

        $refunds = $this->module->getRefunds($statusFilter === 'all' ? null : $statusFilter);

        // Resolve creator and approver names
        $adminCache = [];
        $clientCache = [];
        foreach ($refunds as &$refund) {
            // Created by: client or admin
            if (!empty($refund['created_by_client_id'])) {
                $ccid = $refund['created_by_client_id'];
                if (!isset($clientCache[$ccid])) {
                    $clientCache[$ccid] = $this->module->getClientName($ccid);
                }
                $refund['created_by_name'] = $clientCache[$ccid];
            } else {
                $cid = $refund['created_by_admin_id'];
                if (!isset($adminCache[$cid])) {
                    $adminCache[$cid] = $this->module->getAdminName($cid);
                }
                $refund['created_by_name'] = $adminCache[$cid];
            }

            // Approved by
            if (!empty($refund['approved_by_admin_id'])) {
                $aid = $refund['approved_by_admin_id'];
                if (!isset($adminCache[$aid])) {
                    $adminCache[$aid] = $this->module->getAdminName($aid);
                }
                $refund['approved_by_name'] = $adminCache[$aid];
            } else {
                $refund['approved_by_name'] = '';
            }
        }
        unset($refund);

        // Get counts for tabs
        $allRefunds = $this->module->getRefunds();
        $counts = ['all' => count($allRefunds), 'pending' => 0, 'completed' => 0, 'failed' => 0, 'cancelled' => 0];
        foreach ($allRefunds as $r) {
            if (isset($counts[$r['status']])) {
                $counts[$r['status']]++;
            }
        }

        $this->template->assign('refunds', $refunds);
        $this->template->assign('current_status', $statusFilter);
        $this->template->assign('counts', $counts);
    }

    /**
     * Create refund form and handler
     * @param array $params
     */
    public function create_refund($params)
    {
        $this->template->showtpl = 'create_refund';

        $errors = [];
        $transactions = [];
        $invoiceId = isset($params['invoice_id']) ? intval($params['invoice_id']) : 0;

        // If invoice_id provided, load its PayTR transactions
        if ($invoiceId > 0) {
            $transactions = $this->module->getInvoiceTransactions($invoiceId);
            // Enrich with refund info
            foreach ($transactions as &$tx) {
                $alreadyRefunded = $this->module->getTotalRefundedForTransaction($tx['trans_id']);
                $tx['already_refunded'] = $alreadyRefunded / 100;
                $tx['max_refundable'] = floatval($tx['amount']) - ($alreadyRefunded / 100);
            }
            unset($tx);
        }

        // Handle form submission
        if ($params['token_valid'] && isset($_POST['submit_refund'])) {
            $postMerchantOid = isset($_POST['merchant_oid']) ? trim($_POST['merchant_oid']) : '';
            $refundAmount = isset($_POST['refund_amount']) ? floatval($_POST['refund_amount']) : 0;
            $refundType = isset($_POST['refund_type']) ? $_POST['refund_type'] : 'full';
            $refundDestination = isset($_POST['refund_destination']) ? $_POST['refund_destination'] : 'card';
            $refundReason = isset($_POST['refund_reason']) ? trim($_POST['refund_reason']) : '';
            $postInvoiceId = isset($_POST['invoice_id']) ? intval($_POST['invoice_id']) : $invoiceId;

            // Validate
            if (empty($postMerchantOid)) {
                $errors[] = 'İşlem seçimi zorunludur.';
            }

            if ($refundAmount <= 0) {
                $errors[] = 'İade tutarı 0\'dan büyük olmalıdır.';
            }

            if (!in_array($refundType, ['full', 'partial'])) {
                $errors[] = 'Geçersiz iade tipi.';
            }

            if (!in_array($refundDestination, ['card', 'balance'])) {
                $errors[] = 'Geçersiz iade hedefi.';
            }

            // Find the original transaction
            $origTx = null;
            if (!empty($postMerchantOid)) {
                $txList = $this->module->getInvoiceTransactions($postInvoiceId);
                foreach ($txList as $t) {
                    if ($t['trans_id'] === $postMerchantOid) {
                        $origTx = $t;
                        break;
                    }
                }

                if (!$origTx) {
                    $errors[] = 'Seçilen işlem bulunamadı.';
                } else {
                    $alreadyRefunded = $this->module->getTotalRefundedForTransaction($postMerchantOid);
                    $maxRefundable = floatval($origTx['amount']) - ($alreadyRefunded / 100);

                    if ($refundAmount > $maxRefundable + 0.01) {
                        $errors[] = "İade tutarı maksimum iade edilebilir tutarı (" . number_format($maxRefundable, 2, '.', '') . " TL) aşamaz.";
                    }
                }
            }

            if (empty($errors) && $origTx) {
                $adminId = $this->authorization->get_id();

                $refundId = $this->module->createRefundRecord([
                    'invoice_id' => $postInvoiceId,
                    'merchant_oid' => $postMerchantOid,
                    'transaction_id' => $origTx['trans_id'] ?? null,
                    'currency' => 'TRY',
                    'original_amount' => intval(floatval($origTx['amount']) * 100),
                    'requested_amount' => intval($refundAmount * 100),
                    'refund_type' => $refundType,
                    'refund_destination' => $refundDestination,
                    'refund_reason' => $refundReason,
                    'created_by_admin_id' => $adminId,
                ]);

                if ($refundId) {
                    Utilities::redirect('?cmd=paytr&action=refunds&status=pending');
                    return;
                } else {
                    $errors[] = 'İade kaydı oluşturulamadı.';
                }
            }
        }

        $this->template->assign('invoice_id', $invoiceId);
        $this->template->assign('transactions', $transactions);
        $this->template->assign('errors', $errors);
    }

    /**
     * Process (approve) a pending refund
     * @param array $params
     */
    public function process_refund($params)
    {
        if (!$params['token_valid'] || empty($params['id'])) {
            Utilities::redirect('?cmd=paytr&action=refunds');
            return;
        }

        $refundId = intval($params['id']);
        $record = $this->module->getRefund($refundId);

        if (!$record || $record['status'] !== 'pending') {
            Utilities::redirect('?cmd=paytr&action=refunds');
            return;
        }

        $adminId = $this->authorization->get_id();

        if ($record['refund_destination'] === 'balance') {
            $result = $this->module->processRefundToBalance($refundId, $adminId);
        } else {
            $result = $this->module->processRefundToCard($refundId, $adminId);
        }

        if ($result) {
            Utilities::redirect('?cmd=paytr&action=refunds&status=completed');
        } else {
            Utilities::redirect('?cmd=paytr&action=refunds&status=failed');
        }
    }

    /**
     * Cancel a pending refund
     * @param array $params
     */
    public function cancel_refund($params)
    {
        if (!$params['token_valid'] || empty($params['id'])) {
            Utilities::redirect('?cmd=paytr&action=refunds');
            return;
        }

        $refundId = intval($params['id']);
        $record = $this->module->getRefund($refundId);

        if ($record && $record['status'] === 'pending') {
            $adminId = $this->authorization->get_id();
            $this->module->updateRefundRecord($refundId, 'cancelled', [
                'approved_by_admin_id' => $adminId,
                'error_message' => 'Admin tarafından iptal edildi',
            ]);
        }

        Utilities::redirect('?cmd=paytr&action=refunds');
    }

    /**
     * View refund detail
     * @param array $params
     */
    public function view_refund($params)
    {
        $this->template->showtpl = 'view_refund';

        $refundId = isset($params['id']) ? intval($params['id']) : 0;
        $refund = $this->module->getRefund($refundId);

        if (!$refund) {
            Utilities::redirect('?cmd=paytr&action=refunds');
            return;
        }

        // Resolve creator name: client or admin
        if (!empty($refund['created_by_client_id'])) {
            $refund['created_by_name'] = $this->module->getClientName($refund['created_by_client_id']);
        } else {
            $refund['created_by_name'] = $this->module->getAdminName($refund['created_by_admin_id']);
        }
        if (!empty($refund['approved_by_admin_id'])) {
            $refund['approved_by_name'] = $this->module->getAdminName($refund['approved_by_admin_id']);
        } else {
            $refund['approved_by_name'] = '';
        }

        $this->template->assign('refund', $refund);
    }

    /**
     * AJAX: Update refund destination (pending only)
     * @param array $params
     */
    public function update_refund_destination($params)
    {
        header('Content-Type: application/json; charset=utf-8');

        if (!$params['token_valid'] || empty($params['id'])) {
            echo json_encode(['success' => false, 'error' => 'Geçersiz istek']);
            exit;
        }

        $destination = isset($_POST['destination']) ? $_POST['destination'] : '';
        $result = $this->module->updateRefundDestination(intval($params['id']), $destination);

        echo json_encode(['success' => $result]);
        exit;
    }
}
