<div class="paytr-refunds" style="padding-left: 30px; padding-right: 30px">
    <div class="page-header">
        <h3>
            <i class="fa fa-undo"></i> İade Yönetimi
        </h3>
        <a href="?cmd=paytr&action=create_refund&security_token={$security_token}" class="btn btn-success">
            <i class="fa fa-plus"></i> Yeni İade
        </a>
    </div>

    {* Status Tabs *}
    <ul class="nav nav-tabs refund-tabs">
        <li class="{if $current_status == 'all'}active{/if}">
            <a href="?cmd=paytr&action=refunds&status=all">
                Tümü <span class="badge">{$counts.all}</span>
            </a>
        </li>
        <li class="{if $current_status == 'pending'}active{/if}">
            <a href="?cmd=paytr&action=refunds&status=pending">
                Bekleyen <span class="badge badge-warning">{$counts.pending}</span>
            </a>
        </li>
        <li class="{if $current_status == 'completed'}active{/if}">
            <a href="?cmd=paytr&action=refunds&status=completed">
                Tamamlanan <span class="badge badge-success">{$counts.completed}</span>
            </a>
        </li>
        <li class="{if $current_status == 'failed'}active{/if}">
            <a href="?cmd=paytr&action=refunds&status=failed">
                Başarısız <span class="badge badge-danger">{$counts.failed}</span>
            </a>
        </li>
        <li class="{if $current_status == 'cancelled'}active{/if}">
            <a href="?cmd=paytr&action=refunds&status=cancelled">
                İptal <span class="badge badge-default">{$counts.cancelled}</span>
            </a>
        </li>
    </ul>

    {if $refunds && count($refunds) > 0}
    <table class="table table-striped table-hover refund-table">
        <thead>
            <tr>
                <th width="5%">ID</th>
                <th width="8%">Fatura</th>
                <th width="15%">İşlem No</th>
                <th width="10%">Tutar</th>
                <th width="7%">Tip</th>
                <th width="7%">Hedef</th>
                <th width="8%">Durum</th>
                <th width="12%">Başlatan</th>
                {if $current_status == 'completed' || $current_status == 'all'}
                <th width="12%">Onaylayan</th>
                {/if}
                <th width="10%">Tarih</th>
                <th width="10%">İşlemler</th>
            </tr>
        </thead>
        <tbody>
            {foreach from=$refunds item=refund}
            <tr>
                <td>#{$refund.id}</td>
                <td>
                    <a href="?cmd=invoices&action=invoice&id={$refund.invoice_id}" target="_blank">
                        #{$refund.invoice_id}
                    </a>
                </td>
                <td>
                    <small class="text-muted" title="{$refund.merchant_oid|escape}">{$refund.merchant_oid|truncate:25:"..."|escape}</small>
                </td>
                <td>
                    <strong>{math equation="x/100" x=$refund.requested_amount format="%.2f"} TL</strong>
                    {if $refund.refund_type == 'partial'}
                        <br><small class="text-muted">/ {math equation="x/100" x=$refund.original_amount format="%.2f"} TL</small>
                    {/if}
                </td>
                <td>
                    {if $refund.refund_type == 'full'}
                        <span class="label label-info">Tam</span>
                    {else}
                        <span class="label label-default">Kısmi</span>
                    {/if}
                </td>
                <td>
                    {if $refund.refund_destination == 'card'}
                        <span title="Karta İade"><i class="fa fa-credit-card"></i> Kart</span>
                    {else}
                        <span title="Bakiyeye İade"><i class="fa fa-money"></i> Bakiye</span>
                    {/if}
                </td>
                <td>
                    {if $refund.status == 'pending'}
                        <span class="label label-warning">Bekleyen</span>
                    {elseif $refund.status == 'completed'}
                        <span class="label label-success">Tamamlandı</span>
                    {elseif $refund.status == 'failed'}
                        <span class="label label-danger">Başarısız</span>
                    {elseif $refund.status == 'cancelled'}
                        <span class="label label-default">İptal</span>
                    {/if}
                </td>
                <td>
                    {if $refund.created_by_client_id}
                        <span class="label label-info" style="font-size:10px">Müşteri</span>
                        <strong>{$refund.created_by_name|escape}</strong>
                    {else}
                        <strong>{$refund.created_by_name|escape}</strong>
                    {/if}
                    <br><small class="text-muted">{$refund.created_at|date_format:"%d.%m.%Y %H:%M"}</small>
                </td>
                {if $current_status == 'completed' || $current_status == 'all'}
                <td>
                    {if $refund.approved_by_name}
                        <strong>{$refund.approved_by_name|escape}</strong>
                        {if $refund.processed_at}
                            <br><small class="text-muted">{$refund.processed_at|date_format:"%d.%m.%Y %H:%M"}</small>
                        {/if}
                    {else}
                        <span class="text-muted">-</span>
                    {/if}
                </td>
                {/if}
                <td>
                    <small>{$refund.created_at|date_format:"%d.%m.%Y"}</small>
                </td>
                <td>
                    <div class="btn-group btn-group-sm">
                        {if $refund.status == 'pending'}
                            <a href="?cmd=paytr&action=process_refund&id={$refund.id}&security_token={$security_token}"
                               class="btn btn-success btn-sm"
                               onclick="return confirm('Bu iadeyi onaylamak istediğinizden emin misiniz?');"
                               title="Onayla">
                                <i class="fa fa-check"></i>
                            </a>
                            <a href="?cmd=paytr&action=cancel_refund&id={$refund.id}&security_token={$security_token}"
                               class="btn btn-danger btn-sm"
                               onclick="return confirm('Bu iadeyi iptal etmek istediğinizden emin misiniz?');"
                               title="İptal Et">
                                <i class="fa fa-times"></i>
                            </a>
                        {/if}
                        <a href="?cmd=paytr&action=view_refund&id={$refund.id}&security_token={$security_token}"
                           class="btn btn-primary btn-sm" title="Detay">
                            <i class="fa fa-eye"></i>
                        </a>
                    </div>
                </td>
            </tr>
            {/foreach}
        </tbody>
    </table>
    {else}
    <div class="alert alert-info" style="margin-top: 15px;">
        <i class="fa fa-info-circle"></i>
        {if $current_status == 'all'}
            Henüz iade kaydı bulunmuyor.
        {elseif $current_status == 'pending'}
            Bekleyen iade bulunmuyor.
        {elseif $current_status == 'completed'}
            Tamamlanan iade bulunmuyor.
        {elseif $current_status == 'failed'}
            Başarısız iade bulunmuyor.
        {else}
            Bu durumda iade bulunmuyor.
        {/if}
    </div>
    {/if}
</div>

{literal}
<style>
.paytr-refunds .page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 1px solid #eee;
}
.paytr-refunds .page-header h3 { margin: 0; }
.paytr-refunds .refund-tabs { margin-bottom: 15px; }
.paytr-refunds .refund-table td { vertical-align: middle; }
</style>
{/literal}
