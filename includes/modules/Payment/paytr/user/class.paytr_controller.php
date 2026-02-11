<?php

/**
 * PayTR User Controller
 *
 * Handles payment form submission and processing for PayTR Direct API.
 * Routes:
 *   - ?cmd=paytr&action=pay&invoice_id={id} - Process payment
 *   - ?cmd=paytr&action=getInstallments - AJAX endpoint for installment lookup
 */
class paytr_controller extends HBController
{
    /**
     * @var PayTR
     */
    var $module;

    /**
     * @var UserAuthorization
     */
    var $authorization;

    /**
     * @var Language
     */
    var $language;

    /**
     * Process payment submission
     * Called when user submits the payment form
     *
     * URL: ?cmd=paytr&action=pay&invoice_id={invoice_id}
     *
     * @param array $params Request parameters
     * @return void
     */
    public function pay($params)
    {
        // Check if customer is logged in
        if (!$this->authorization->get_login_status()) {
            Utilities::redirect('?cmd=root');
            return;
        }

        // Validate invoice_id
        if (!isset($params['invoice_id']) || empty($params['invoice_id'])) {
            Utilities::redirect('?cmd=clientarea');
            return;
        }

        $params['invoice_id'] = Registrator::sanitize($params['invoice_id']);
        $client_id = $this->authorization->get_id();

        // Load invoice
        $invoice = Invoice::createInvoice($params['invoice_id']);

        // Verify invoice belongs to logged in customer
        if ($invoice->getInvoiceId() != $params['invoice_id'] || $invoice->getClientId() != $client_id) {
            Utilities::redirect('?cmd=root');
            return;
        }

        // Set up module with invoice data
        $this->module->setInvoice((int)$params['invoice_id']);
        $this->module->setAmount($invoice->getTransactionsBalance());
        $this->module->setCurrency($invoice->getCurrency());
        $this->module->setClient(Client::load($client_id)->contact_billing());

        // Process payment using capture method
        $result = $this->module->capture();

        if ($result === true) {
            // Payment successful, redirect to invoice
            Utilities::redirect('?cmd=clientarea&action=invoice&id=' . $params['invoice_id']);
        } else {
            // Payment failed or was redirected (3D)
            // If capture() echoed content and exited, we won't reach here
            // This handles the case where payment failed
            Utilities::redirect('?cmd=clientarea&action=invoice&id=' . $params['invoice_id']);
        }
    }

    /**
     * AJAX endpoint for installment lookup based on BIN
     *
     * URL: ?cmd=paytr&action=getInstallments
     * POST params: bin, base_amount, currency
     *
     * @param array $params Request parameters
     * @return void
     */
    public function getInstallments($params)
    {
        header('Content-Type: application/json; charset=utf-8');

        $bin = isset($_POST['bin']) ? preg_replace('/\D/', '', $_POST['bin']) : '';
        $baseAmount = isset($_POST['base_amount']) ? floatval($_POST['base_amount']) : 0;
        $currency = isset($_POST['currency']) ? strtoupper(trim($_POST['currency'])) : 'TRY';

        if (strlen($bin) < 6 || $baseAmount <= 0) {
            echo json_encode([
                'success' => false,
                'error' => 'Invalid parameters'
            ]);
            exit;
        }

        $result = $this->module->calculateInstallments($bin, $baseAmount, $currency);

        echo json_encode([
            'success' => true,
            'data' => $result
        ]);
        exit;
    }

    /**
     * Client refund request
     *
     * URL: ?cmd=paytr&action=request_refund&invoice_id={invoice_id}
     * GET → show form, POST → create request
     *
     * @param array $params Request parameters
     * @return void
     */
    public function request_refund($params)
    {
        // Check login
        if (!$this->authorization->get_login_status()) {
            Utilities::redirect('?cmd=root');
            return;
        }

        // Validate invoice_id
        if (!isset($params['invoice_id']) || empty($params['invoice_id'])) {
            Utilities::redirect('?cmd=clientarea');
            return;
        }

        $invoiceId = intval(Registrator::sanitize($params['invoice_id']));
        $clientId = $this->authorization->get_id();

        // Load invoice and verify ownership
        $invoice = Invoice::createInvoice($invoiceId);
        if ($invoice->getInvoiceId() != $invoiceId || $invoice->getClientId() != $clientId) {
            Utilities::redirect('?cmd=clientarea');
            return;
        }

        // Check if PayTR transactions exist
        $transactions = $this->module->getInvoiceTransactions($invoiceId);
        if (empty($transactions)) {
            Utilities::redirect('?cmd=clientarea&action=invoice&id=' . $invoiceId);
            return;
        }

        // Check for existing pending refund
        if ($this->module->hasPendingRefundForInvoice($invoiceId)) {
            Utilities::redirect('?cmd=clientarea&action=invoice&id=' . $invoiceId);
            return;
        }

        $error = '';

        // Handle POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $refundReason = isset($_POST['refund_reason']) ? trim($_POST['refund_reason']) : '';

            if (mb_strlen($refundReason) < 10) {
                $error = 'İade sebebi en az 10 karakter olmalıdır.';
            } else {
                $result = $this->module->createClientRefundRequest([
                    'invoice_id' => $invoiceId,
                    'client_id' => $clientId,
                    'refund_reason' => $refundReason,
                ]);

                if ($result !== false) {
                    Utilities::redirect('?cmd=clientarea&action=invoice&id=' . $invoiceId);
                    return;
                }
                $error = 'İade talebi oluşturulamadı. Lütfen daha sonra tekrar deneyin.';
            }
        }

        $this->renderRefundRequestForm($invoiceId, $error);
    }

    /**
     * Render the refund request form (inline HTML)
     *
     * @param int $invoiceId
     * @param string $error
     * @return void
     */
    private function renderRefundRequestForm($invoiceId, $error = '')
    {
        $refundReason = isset($_POST['refund_reason']) ? htmlspecialchars($_POST['refund_reason'], ENT_QUOTES, 'UTF-8') : '';
        $invoiceUrl = '?cmd=clientarea&action=invoice&id=' . intval($invoiceId);
        $formAction = '?cmd=paytr&action=request_refund&invoice_id=' . intval($invoiceId);

        $errorHtml = '';
        if ($error !== '') {
            $errorHtml = '<div class="alert alert-danger" style="margin-bottom:15px">' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</div>';
        }

        echo <<<HTML
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>İade Talebi - Fatura #{$invoiceId}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f5; padding: 20px; color: #333; }
        .container { max-width: 560px; margin: 40px auto; background: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,.08); padding: 30px; }
        h2 { font-size: 20px; margin-bottom: 5px; color: #222; }
        .subtitle { color: #666; font-size: 14px; margin-bottom: 20px; }
        .alert { padding: 12px 15px; border-radius: 5px; font-size: 14px; }
        .alert-danger { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .alert-info { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }
        .form-group { margin-bottom: 18px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 14px; }
        textarea { width: 100%; border: 1px solid #d1d5db; border-radius: 6px; padding: 10px 12px; font-size: 14px; resize: vertical; min-height: 100px; font-family: inherit; }
        textarea:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,.1); }
        .hint { font-size: 12px; color: #888; margin-top: 4px; }
        .btn-group { display: flex; gap: 10px; margin-top: 20px; }
        .btn { display: inline-block; padding: 10px 22px; border-radius: 6px; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; border: none; text-align: center; }
        .btn-primary { background: #3b82f6; color: #fff; }
        .btn-primary:hover { background: #2563eb; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }
    </style>
</head>
<body>
    <div class="container">
        <h2>İade Talebi</h2>
        <p class="subtitle">Fatura #{$invoiceId}</p>
        {$errorHtml}
        <div class="alert alert-info" style="margin-bottom:20px">
            Talebiniz yönetim tarafından incelendikten sonra sonuçlandırılacaktır.
        </div>
        <form method="POST" action="{$formAction}">
            <div class="form-group">
                <label for="refund_reason">İade Sebebi</label>
                <textarea id="refund_reason" name="refund_reason" required minlength="10" placeholder="Lütfen iade talebinizin sebebini açıklayın...">{$refundReason}</textarea>
                <div class="hint">En az 10 karakter giriniz.</div>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary">Talep Gönder</button>
                <a href="{$invoiceUrl}" class="btn btn-secondary">İptal</a>
            </div>
        </form>
    </div>
</body>
</html>
HTML;
        exit;
    }
}
