<link rel="stylesheet" href="{$moduleurl}css/card_families.css">

<div class="paytr-card-families">
    <div class="page-header">
        <h3>
            <i class="fa fa-credit-card"></i> Kart Aileleri
        </h3>
        <a href="?cmd=paytr&action=edit_card_family&security_token={$security_token}" class="btn btn-success">
            <i class="fa fa-plus"></i> Yeni Kart Ailesi Ekle
        </a>
    </div>

    {if $card_families && count($card_families) > 0}
    <table class="table table-striped table-hover">
        <thead>
            <tr>
                <th width="30%">Kart Ailesi Adı</th>
                <th width="15%">Tip</th>
                <th width="15%">Tek Çekim POS</th>
                <th width="15%">Taksitli POS</th>
                <th width="10%">Durum</th>
                <th width="15%">İşlemler</th>
            </tr>
        </thead>
        <tbody>
            {foreach from=$card_families item=family}
            <tr class="{if $family.status == 'inactive'}text-muted{/if}">
                <td>
                    <strong>{$family.card_family_name|escape}</strong>
                    {if $family.show_in_installment_list}
                        <span class="label label-info" title="Taksit listesinde gösteriliyor">
                            <i class="fa fa-list"></i>
                        </span>
                    {/if}
                    {if $family.manual_bin}
                        <br><small class="text-muted" title="{$family.manual_bin|escape}">
                            <i class="fa fa-barcode"></i> Manuel BIN: {$family.manual_bin|escape|truncate:50:"..."}
                        </small>
                    {/if}
                </td>
                <td>{$family.type|escape}</td>
                <td>{$family.single_payment_pos|escape}</td>
                <td>{$family.installment_payment_pos|escape}</td>
                <td>
                    {if $family.status == 'active'}
                        <span class="label label-success">Aktif</span>
                    {else}
                        <span class="label label-default">Pasif</span>
                    {/if}
                </td>
                <td>
                    <div class="btn-group btn-group-sm">
                        <a href="?cmd=paytr&action=edit_card_family&id={$family.id|escape}&security_token={$security_token}"
                           class="btn btn-primary btn-sm" title="Düzenle">
                            <i class="fa fa-edit"></i>
                        </a>
                        <a href="?cmd=paytr&action=card_families&delete={$family.id|escape}&security_token={$security_token}"
                           class="btn btn-danger btn-sm"
                           onclick="return confirm('Bu kart ailesini silmek istediğinizden emin misiniz?');"
                           title="Sil">
                            <i class="fa fa-trash"></i>
                        </a>
                    </div>
                </td>
            </tr>
            {if $family.installment_rules && count($family.installment_rules) > 0}
            <tr class="installment-rules-row {if $family.status == 'inactive'}text-muted{/if}">
                <td colspan="6">
                    <div class="installment-rules-summary">
                        <small>
                            <strong>Taksit Seçenekleri:</strong>
                            {foreach from=$family.installment_rules item=rule name=rules}
                                <span class="rule-badge">
                                    {$rule.installment_count} Taksit
                                    {if $rule.commission_rate > 0}(+%{$rule.commission_rate}){/if}
                                </span>
                                {if !$smarty.foreach.rules.last}, {/if}
                            {/foreach}
                        </small>
                    </div>
                </td>
            </tr>
            {/if}
            {/foreach}
        </tbody>
    </table>
    {else}
    <div class="alert alert-info">
        <i class="fa fa-info-circle"></i>
        Henüz tanımlanmış kart ailesi bulunmuyor.
        <a href="?cmd=paytr&action=edit_card_family&security_token={$security_token}">Yeni bir kart ailesi ekleyin</a>.
    </div>
    {/if}
</div>

{literal}
{/literal}
