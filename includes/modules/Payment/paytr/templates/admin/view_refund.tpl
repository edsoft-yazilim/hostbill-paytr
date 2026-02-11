<div class="paytr-view-refund">
    <div class="page-header">
        <h3>
            <i class="fa fa-undo"></i> İade Detayı #{$refund.id}
        </h3>
        <a href="?cmd=paytr&action=refunds" class="btn btn-default">
            <i class="fa fa-arrow-left"></i> Geri
        </a>
    </div>

    {* Status Banner *}
    <div class="alert {if $refund.status == 'pending'}alert-warning{elseif $refund.status == 'completed'}alert-success{elseif $refund.status == 'failed'}alert-danger{else}alert-info{/if}">
        <strong>Durum:</strong>
        {if $refund.status == 'pending'}Bekleyen
        {elseif $refund.status == 'completed'}Tamamlandı
        {elseif $refund.status == 'failed'}Başarısız
        {elseif $refund.status == 'cancelled'}İptal Edildi
        {/if}
        {if $refund.status == 'pending'}
            <div class="pull-right">
                <a href="?cmd=paytr&action=process_refund&id={$refund.id}&security_token={$security_token}"
                   class="btn btn-success btn-sm"
                   onclick="return confirm('Bu iadeyi onaylamak istediğinizden emin misiniz?');">
                    <i class="fa fa-check"></i> Onayla
                </a>
                <a href="?cmd=paytr&action=cancel_refund&id={$refund.id}&security_token={$security_token}"
                   class="btn btn-danger btn-sm"
                   onclick="return confirm('Bu iadeyi iptal etmek istediğinizden emin misiniz?');">
                    <i class="fa fa-times"></i> İptal Et
                </a>
            </div>
        {/if}
    </div>

    <div class="row">
        {* Left Column: Refund Details *}
        <div class="col-md-6">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h4 class="panel-title"><i class="fa fa-info-circle"></i> İade Bilgileri</h4>
                </div>
                <div class="panel-body">
                    <table class="table table-condensed detail-table">
                        <tr>
                            <td class="dt-label">İade ID</td>
                            <td>#{$refund.id}</td>
                        </tr>
                        <tr>
                            <td class="dt-label">Fatura No</td>
                            <td>
                                <a href="?cmd=invoices&action=invoice&id={$refund.invoice_id}" target="_blank">
                                    #{$refund.invoice_id}
                                </a>
                            </td>
                        </tr>
                        <tr>
                            <td class="dt-label">İşlem No</td>
                            <td><code>{$refund.merchant_oid|escape}</code></td>
                        </tr>
                        {if $refund.transaction_id}
                        <tr>
                            <td class="dt-label">Transaction ID</td>
                            <td><code>{$refund.transaction_id|escape}</code></td>
                        </tr>
                        {/if}
                        <tr>
                            <td class="dt-label">Para Birimi</td>
                            <td>{$refund.currency|escape}</td>
                        </tr>
                        <tr>
                            <td class="dt-label">Orijinal Tutar</td>
                            <td>{math equation="x/100" x=$refund.original_amount format="%.2f"} TL</td>
                        </tr>
                        <tr>
                            <td class="dt-label">Talep Edilen</td>
                            <td><strong>{math equation="x/100" x=$refund.requested_amount format="%.2f"} TL</strong></td>
                        </tr>
                        <tr>
                            <td class="dt-label">İade Edilen</td>
                            <td>
                                {if $refund.refunded_amount > 0}
                                    <span class="text-success">{math equation="x/100" x=$refund.refunded_amount format="%.2f"} TL</span>
                                {else}
                                    <span class="text-muted">-</span>
                                {/if}
                            </td>
                        </tr>
                        <tr>
                            <td class="dt-label">İade Tipi</td>
                            <td>
                                {if $refund.refund_type == 'full'}
                                    <span class="label label-info">Tam İade</span>
                                {else}
                                    <span class="label label-default">Kısmi İade</span>
                                {/if}
                            </td>
                        </tr>
                        <tr>
                            <td class="dt-label">İade Hedefi</td>
                            <td>
                                {if $refund.refund_destination == 'card'}
                                    <i class="fa fa-credit-card"></i> Karta İade
                                {else}
                                    <i class="fa fa-money"></i> Bakiyeye İade
                                {/if}
                            </td>
                        </tr>
                        {if $refund.refund_reason}
                        <tr>
                            <td class="dt-label">Sebep</td>
                            <td>{$refund.refund_reason|escape|nl2br}</td>
                        </tr>
                        {/if}
                    </table>
                </div>
            </div>
        </div>

        {* Right Column: Audit Trail *}
        <div class="col-md-6">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h4 class="panel-title"><i class="fa fa-history"></i> Denetim İzi</h4>
                </div>
                <div class="panel-body">
                    <table class="table table-condensed detail-table">
                        <tr>
                            <td class="dt-label">Başlatan</td>
                            <td>
                                {if $refund.created_by_client_id}
                                    <span class="label label-info">Müşteri Talebi</span>
                                    <strong>{$refund.created_by_name|escape}</strong>
                                    <small class="text-muted">(Müşteri ID: {$refund.created_by_client_id})</small>
                                {else}
                                    <strong>{$refund.created_by_name|escape}</strong>
                                    <small class="text-muted">(Admin ID: {$refund.created_by_admin_id})</small>
                                {/if}
                            </td>
                        </tr>
                        <tr>
                            <td class="dt-label">Oluşturma Tarihi</td>
                            <td>{$refund.created_at|date_format:"%d.%m.%Y %H:%M:%S"}</td>
                        </tr>
                        <tr>
                            <td class="dt-label">Onaylayan</td>
                            <td>
                                {if $refund.approved_by_name}
                                    <strong>{$refund.approved_by_name|escape}</strong>
                                    <small class="text-muted">(ID: {$refund.approved_by_admin_id})</small>
                                {else}
                                    <span class="text-muted">-</span>
                                {/if}
                            </td>
                        </tr>
                        <tr>
                            <td class="dt-label">İşlem Tarihi</td>
                            <td>
                                {if $refund.processed_at}
                                    {$refund.processed_at|date_format:"%d.%m.%Y %H:%M:%S"}
                                {else}
                                    <span class="text-muted">-</span>
                                {/if}
                            </td>
                        </tr>
                        <tr>
                            <td class="dt-label">Son Güncelleme</td>
                            <td>{$refund.updated_at|date_format:"%d.%m.%Y %H:%M:%S"}</td>
                        </tr>
                    </table>
                </div>
            </div>

            {* Error Message Panel *}
            {if $refund.error_message}
            <div class="panel panel-danger">
                <div class="panel-heading">
                    <h4 class="panel-title"><i class="fa fa-exclamation-triangle"></i> Hata Mesajı</h4>
                </div>
                <div class="panel-body">
                    <pre style="white-space: pre-wrap; word-break: break-all; background: #fff3f3; border-color: #f5c6cb; padding: 10px;">{$refund.error_message|escape}</pre>
                </div>
            </div>
            {/if}

            {* PayTR Response Panel *}
            {if $refund.paytr_response}
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h4 class="panel-title"><i class="fa fa-code"></i> PayTR Yanıtı</h4>
                </div>
                <div class="panel-body">
                    <pre style="white-space: pre-wrap; word-break: break-all; background: #f8f9fa; padding: 10px; font-size: 12px; max-height: 300px; overflow-y: auto;">{$refund.paytr_response|escape}</pre>
                </div>
            </div>
            {/if}
        </div>
    </div>
</div>

{literal}
<style>
.paytr-view-refund .page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 1px solid #eee;
}
.paytr-view-refund .page-header h3 { margin: 0; }
.paytr-view-refund .detail-table td { padding: 8px 10px; }
.paytr-view-refund .dt-label { font-weight: 600; color: #555; width: 40%; }
</style>
{/literal}
