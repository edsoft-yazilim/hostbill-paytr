<div class="paytr-create-refund">
    <div class="page-header">
        <h3>
            <i class="fa fa-undo"></i> Yeni İade Oluştur
        </h3>
        <a href="?cmd=paytr&action=refunds" class="btn btn-default">
            <i class="fa fa-arrow-left"></i> Geri
        </a>
    </div>

    {if $errors && count($errors) > 0}
    <div class="alert alert-danger">
        <i class="fa fa-exclamation-triangle"></i> <strong>Hatalar:</strong>
        <ul style="margin: 5px 0 0 0; padding-left: 20px;">
            {foreach from=$errors item=error}
                <li>{$error}</li>
            {/foreach}
        </ul>
    </div>
    {/if}

    <form method="post" action="?cmd=paytr&action=create_refund&security_token={$security_token}" id="refundForm">
        <input type="hidden" name="submit_refund" value="1">

        {* Panel 1: İşlem Seçimi *}
        <div class="panel panel-default">
            <div class="panel-heading">
                <h4 class="panel-title"><i class="fa fa-search"></i> İşlem Seçimi</h4>
            </div>
            <div class="panel-body">
                <div class="form-group">
                    <label>Fatura No</label>
                    <div class="input-group" style="max-width: 300px;">
                        <input type="number" name="invoice_id" id="invoice_id" class="form-control"
                               value="{$invoice_id}" placeholder="Fatura numarası girin" min="1">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-primary" id="loadTransactions">
                                <i class="fa fa-search"></i> Ara
                            </button>
                        </span>
                    </div>
                </div>

                {if $transactions && count($transactions) > 0}
                <div class="form-group">
                    <label>İşlem Seçin</label>
                    <table class="table table-bordered table-sm" id="transactionsTable">
                        <thead>
                            <tr>
                                <th width="5%"></th>
                                <th>İşlem No</th>
                                <th>Tutar</th>
                                <th>İade Edilmiş</th>
                                <th>İade Edilebilir</th>
                                <th>Tarih</th>
                            </tr>
                        </thead>
                        <tbody>
                            {foreach from=$transactions item=tx}
                            <tr class="{if $tx.max_refundable <= 0}text-muted{/if}">
                                <td>
                                    {if $tx.max_refundable > 0}
                                    <input type="radio" name="merchant_oid" value="{$tx.trans_id|escape}"
                                           data-amount="{$tx.amount}" data-max-refundable="{$tx.max_refundable}"
                                           data-already-refunded="{$tx.already_refunded}">
                                    {else}
                                    <i class="fa fa-ban text-muted" title="Tamamı iade edilmiş"></i>
                                    {/if}
                                </td>
                                <td><small>{$tx.trans_id|escape}</small></td>
                                <td><strong>{$tx.amount|string_format:"%.2f"} TL</strong></td>
                                <td>
                                    {if $tx.already_refunded > 0}
                                        <span class="text-warning">{$tx.already_refunded|string_format:"%.2f"} TL</span>
                                    {else}
                                        <span class="text-muted">-</span>
                                    {/if}
                                </td>
                                <td>
                                    {if $tx.max_refundable > 0}
                                        <strong class="text-success">{$tx.max_refundable|string_format:"%.2f"} TL</strong>
                                    {else}
                                        <span class="text-muted">0.00 TL</span>
                                    {/if}
                                </td>
                                <td><small>{$tx.date}</small></td>
                            </tr>
                            {/foreach}
                        </tbody>
                    </table>
                </div>
                {elseif $invoice_id > 0}
                <div class="alert alert-warning">
                    <i class="fa fa-exclamation-triangle"></i> Bu fatura için PayTR işlemi bulunamadı.
                </div>
                {/if}
            </div>
        </div>

        {* Panel 2: İade Detayları *}
        <div class="panel panel-default" id="refundDetailsPanel" {if !$transactions || count($transactions) == 0}style="display:none"{/if}>
            <div class="panel-heading">
                <h4 class="panel-title"><i class="fa fa-cog"></i> İade Detayları</h4>
            </div>
            <div class="panel-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>İade Tipi</label>
                            <div>
                                <label class="radio-inline">
                                    <input type="radio" name="refund_type" value="full" checked> Tam İade
                                </label>
                                <label class="radio-inline">
                                    <input type="radio" name="refund_type" value="partial"> Kısmi İade
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>İade Tutarı (TL)</label>
                            <input type="number" name="refund_amount" id="refund_amount" class="form-control"
                                   step="0.01" min="0.01" placeholder="0.00" style="max-width: 200px;" readonly>
                            <small class="text-muted" id="maxRefundableInfo"></small>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>İade Hedefi</label>
                            <div>
                                <label class="radio-inline">
                                    <input type="radio" name="refund_destination" value="card" checked>
                                    <i class="fa fa-credit-card"></i> Karta İade
                                </label>
                                <label class="radio-inline">
                                    <input type="radio" name="refund_destination" value="balance">
                                    <i class="fa fa-money"></i> Bakiyeye İade
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>İade Sebebi (opsiyonel)</label>
                            <textarea name="refund_reason" class="form-control" rows="2"
                                      placeholder="İade sebebini yazın..."></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-success btn-lg" id="submitBtn" disabled>
                <i class="fa fa-check"></i> İade Kaydı Oluştur
            </button>
            <a href="?cmd=paytr&action=refunds" class="btn btn-default btn-lg">İptal</a>
        </div>
    </form>
</div>

{literal}
<style>
.paytr-create-refund .page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 1px solid #eee;
}
.paytr-create-refund .page-header h3 { margin: 0; }
.paytr-create-refund .form-actions { margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee; }
</style>
{/literal}

{literal}
<script>
document.addEventListener('DOMContentLoaded', function() {
    var maxRefundable = 0;

    // Load transactions button
    document.getElementById('loadTransactions').addEventListener('click', function() {
        var invoiceId = document.getElementById('invoice_id').value;
        if (invoiceId > 0) {
            window.location.href = '?cmd=paytr&action=create_refund&invoice_id=' + invoiceId + '&security_token=' + '{/literal}{$security_token}{literal}';
        }
    });

    // Transaction selection
    var radios = document.querySelectorAll('input[name="merchant_oid"]');
    radios.forEach(function(radio) {
        radio.addEventListener('change', function() {
            maxRefundable = parseFloat(this.dataset.maxRefundable);
            var amount = parseFloat(this.dataset.amount);
            var alreadyRefunded = parseFloat(this.dataset.alreadyRefunded);

            document.getElementById('refundDetailsPanel').style.display = 'block';
            document.getElementById('submitBtn').disabled = false;

            // Update info text
            document.getElementById('maxRefundableInfo').textContent =
                'Maks: ' + maxRefundable.toFixed(2) + ' TL (Toplam: ' + amount.toFixed(2) + ' TL, İade edilmiş: ' + alreadyRefunded.toFixed(2) + ' TL)';

            // Set amount based on refund type
            updateAmount();
        });
    });

    // Refund type change
    var typeRadios = document.querySelectorAll('input[name="refund_type"]');
    typeRadios.forEach(function(radio) {
        radio.addEventListener('change', updateAmount);
    });

    function updateAmount() {
        var isFull = document.querySelector('input[name="refund_type"]:checked').value === 'full';
        var amountField = document.getElementById('refund_amount');

        if (isFull) {
            amountField.value = maxRefundable.toFixed(2);
            amountField.readOnly = true;
        } else {
            amountField.readOnly = false;
            amountField.max = maxRefundable;
            if (parseFloat(amountField.value) > maxRefundable) {
                amountField.value = maxRefundable.toFixed(2);
            }
        }
    }

    // Amount validation on submit
    document.getElementById('refundForm').addEventListener('submit', function(e) {
        var amount = parseFloat(document.getElementById('refund_amount').value);
        if (amount <= 0) {
            e.preventDefault();
            alert('İade tutarı 0\'dan büyük olmalıdır.');
            return false;
        }
        if (amount > maxRefundable + 0.01) {
            e.preventDefault();
            alert('İade tutarı maksimum iade edilebilir tutarı aşamaz: ' + maxRefundable.toFixed(2) + ' TL');
            return false;
        }
        return confirm('İade kaydını oluşturmak istediğinizden emin misiniz?');
    });
});
</script>
{/literal}
