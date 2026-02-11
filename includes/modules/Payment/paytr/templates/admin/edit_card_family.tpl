<link rel="stylesheet" href="{$moduleurl}css/edit_card_family.css">

<div class="paytr-edit-card-family">
    <div class="page-header">
        <h3>
            <i class="fa fa-credit-card"></i>
            {if $is_edit}Kart Ailesi Düzenle{else}Yeni Kart Ailesi Ekle{/if}
        </h3>
        <a href="?cmd=paytr&action=card_families" class="btn btn-default">
            <i class="fa fa-arrow-left"></i> Geri Dön
        </a>
    </div>

    {if $success}
    <div class="alert alert-success">
        <i class="fa fa-check-circle"></i>
        Kart ailesi başarıyla kaydedildi.
    </div>
    {/if}

    {if $errors && count($errors) > 0}
    <div class="alert alert-danger">
        <i class="fa fa-exclamation-circle"></i>
        <strong>Hata:</strong>
        <ul>
            {foreach from=$errors item=error}
            <li>{$error|escape}</li>
            {/foreach}
        </ul>
    </div>
    {/if}

    <form method="post" action="?cmd=paytr&action=edit_card_family&security_token={$security_token}" id="card-family-form">
        <input type="hidden" name="id" value="{$card_family.id|escape}">
        <input type="hidden" name="save_card_family" value="1">

        <div class="panel panel-default">
            <div class="panel-heading">
                <h4 class="panel-title">
                    <i class="fa fa-info-circle"></i> Temel Bilgiler
                </h4>
            </div>
            <div class="panel-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="card_family_name">Kart Ailesi (PayTR) <span class="required">*</span></label>
                            <select class="form-control" id="card_family_name" name="card_family_name" required>
                                <option value="">-- Seçiniz --</option>
                                {foreach from=$paytr_card_families key=value item=label}
                                <option value="{$value|escape}" {if $card_family.card_family_name == $value}selected{/if}>
                                    {$label|escape}
                                </option>
                                {/foreach}
                            </select>
                            <small class="help-block">PayTR BIN sorgulama servisi ile eşleştirilecek kart ailesi</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="type">Kart Tipi <span class="required">*</span></label>
                            <select class="form-control" id="type" name="type" required>
                                {foreach from=$card_types key=value item=label}
                                <option value="{$value|escape}" {if $card_family.type == $value}selected{/if}>
                                    {$label|escape}
                                </option>
                                {/foreach}
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label for="manual_bin">Manuel BIN Tanımları</label>
                            <textarea class="form-control" id="manual_bin" name="manual_bin" rows="3"
                                      placeholder="Örn: 454360, 552879, 979200-979299">{$card_family.manual_bin|escape}</textarea>
                            <small class="help-block">
                                Desteklenen formatlar: Tekil BIN (<code>454360</code>), Aralık (<code>454360-454399</code>), Çoklu (<code>454360, 552879, 979200-979299</code>).
                                Manuel BIN tanımı, PayTR BIN servisinden önce kontrol edilir.
                            </small>
                        </div>
                    </div>
                </div>

                <div class="alert alert-info" style="margin-bottom: 15px;">
                    <i class="fa fa-info-circle"></i>
                    <strong>Not:</strong> Kart ailesi eşleştirme önceliği: 1) Manuel BIN tanımları, 2) PayTR BIN sorgulama servisi.
                    Manuel BIN tanımlıysa, PayTR servisine sorgu yapılmadan doğrudan bu kart ailesi kullanılır.
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="single_payment_pos">Tek Çekim POS</label>
                            <select class="form-control" id="single_payment_pos" name="single_payment_pos">
                                {foreach from=$pos_options key=value item=label}
                                <option value="{$value|escape}" {if $card_family.single_payment_pos == $value}selected{/if}>
                                    {$label|escape}
                                </option>
                                {/foreach}
                            </select>
                            <small class="help-block">Tek çekim ödemeleri için kullanılacak POS</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="installment_payment_pos">Taksitli POS</label>
                            <select class="form-control" id="installment_payment_pos" name="installment_payment_pos">
                                {foreach from=$pos_options key=value item=label}
                                <option value="{$value|escape}" {if $card_family.installment_payment_pos == $value}selected{/if}>
                                    {$label|escape}
                                </option>
                                {/foreach}
                            </select>
                            <small class="help-block">Taksitli ödemeler için kullanılacak POS</small>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="status">Durum</label>
                            <select class="form-control" id="status" name="status">
                                <option value="active" {if $card_family.status == 'active'}selected{/if}>Aktif</option>
                                <option value="inactive" {if $card_family.status == 'inactive'}selected{/if}>Pasif</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <div class="checkbox">
                                <label>
                                    <input type="checkbox" name="show_in_installment_list" value="1"
                                           {if $card_family.show_in_installment_list}checked{/if}>
                                    Taksit listesinde göster
                                </label>
                            </div>
                            <small class="help-block">Müşteriye taksit seçenekleri gösterilsin mi?</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading">
                <h4 class="panel-title">
                    <i class="fa fa-list-ol"></i> Taksit Kuralları
                </h4>
            </div>
            <div class="panel-body">
                <p class="text-muted">
                    <i class="fa fa-info-circle"></i>
                    Aşağıdaki tabloda bu kart ailesi için geçerli taksit seçeneklerini tanımlayın.
                    Her satır bir taksit seçeneğini temsil eder.
                </p>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped" id="installment-rules-table">
                        <thead>
                            <tr>
                                <th width="10%">Taksit Sayısı <span class="required">*</span></th>
                                <th width="12%">Komisyon Oranı (%)</th>
                                <th width="12%">Banka Kom. (%)</th>
                                <th width="12%">Min. Tutar</th>
                                <th width="12%">Max. Tutar</th>
                                <th width="14%">Başlangıç Tarihi</th>
                                <th width="14%">Bitiş Tarihi</th>
                                <th width="5%"></th>
                            </tr>
                        </thead>
                        <tbody id="installment-rules-body">
                            {if $card_family.installment_rules && count($card_family.installment_rules) > 0}
                                {foreach from=$card_family.installment_rules item=rule key=idx}
                                <tr class="installment-rule-row">
                                    <td>
                                        <input type="number" class="form-control input-sm" name="installment_count[]"
                                               value="{$rule.installment_count|escape}" min="1" max="36" required>
                                    </td>
                                    <td>
                                        <input type="number" class="form-control input-sm" name="commission_rate[]"
                                               value="{$rule.commission_rate|escape}" min="0" max="100" step="0.01">
                                    </td>
                                    <td>
                                        <input type="number" class="form-control input-sm" name="bank_commission_rate[]"
                                               value="{$rule.bank_commission_rate|escape}" min="0" max="100" step="0.01">
                                    </td>
                                    <td>
                                        <input type="number" class="form-control input-sm" name="min_amount[]"
                                               value="{$rule.min_amount|escape}" min="0" step="0.01">
                                    </td>
                                    <td>
                                        <input type="number" class="form-control input-sm" name="max_amount[]"
                                               value="{$rule.max_amount|escape}" min="0" step="0.01">
                                    </td>
                                    <td>
                                        <input type="date" class="form-control input-sm" name="start_at[]"
                                               value="{$rule.start_at|escape}">
                                    </td>
                                    <td>
                                        <input type="date" class="form-control input-sm" name="end_at[]"
                                               value="{$rule.end_at|escape}">
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-danger btn-sm remove-rule-btn" title="Sil">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                {/foreach}
                            {/if}
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="8">
                                    <button type="button" class="btn btn-success btn-sm" id="add-rule-btn">
                                        <i class="fa fa-plus"></i> Taksit Kuralı Ekle
                                    </button>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="alert alert-info">
                    <strong>Alan Açıklamaları:</strong>
                    <ul class="list-unstyled" style="margin-bottom: 0;">
                        <li><strong>Taksit Sayısı:</strong> Kaç taksit yapılacağı (1 = tek çekim)</li>
                        <li><strong>Komisyon Oranı:</strong> Müşteriye yansıtılacak komisyon yüzdesi</li>
                        <li><strong>Banka Komisyon:</strong> Bankanın sizden keseceği komisyon yüzdesi (bilgi amaçlı)</li>
                        <li><strong>Min/Max Tutar:</strong> Bu taksit seçeneğinin geçerli olduğu tutar aralığı (boş = sınırsız)</li>
                        <li><strong>Başlangıç/Bitiş Tarihi:</strong> Kampanya dönemi (boş = süresiz geçerli)</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary btn-lg">
                <i class="fa fa-save"></i> Kaydet
            </button>
            <a href="?cmd=paytr&action=card_families" class="btn btn-default btn-lg">
                <i class="fa fa-times"></i> İptal
            </a>
        </div>
    </form>
</div>

<template id="installment-rule-template">
    <tr class="installment-rule-row">
        <td>
            <input type="number" class="form-control input-sm" name="installment_count[]"
                   value="" min="1" max="36" required>
        </td>
        <td>
            <input type="number" class="form-control input-sm" name="commission_rate[]"
                   value="0" min="0" max="100" step="0.01">
        </td>
        <td>
            <input type="number" class="form-control input-sm" name="bank_commission_rate[]"
                   value="0" min="0" max="100" step="0.01">
        </td>
        <td>
            <input type="number" class="form-control input-sm" name="min_amount[]"
                   value="" min="0" step="0.01">
        </td>
        <td>
            <input type="number" class="form-control input-sm" name="max_amount[]"
                   value="" min="0" step="0.01">
        </td>
        <td>
            <input type="date" class="form-control input-sm" name="start_at[]" value="">
        </td>
        <td>
            <input type="date" class="form-control input-sm" name="end_at[]" value="">
        </td>
        <td>
            <button type="button" class="btn btn-danger btn-sm remove-rule-btn" title="Sil">
                <i class="fa fa-trash"></i>
            </button>
        </td>
    </tr>
</template>

{literal}
<script>
document.addEventListener('DOMContentLoaded', function() {
    var tableBody = document.getElementById('installment-rules-body');
    var addBtn = document.getElementById('add-rule-btn');
    var template = document.getElementById('installment-rule-template');

    // Add new rule
    addBtn.addEventListener('click', function() {
        var newRow = template.content.cloneNode(true);
        tableBody.appendChild(newRow);
        bindRemoveButtons();
    });

    // Remove rule
    function bindRemoveButtons() {
        var removeButtons = document.querySelectorAll('.remove-rule-btn');
        removeButtons.forEach(function(btn) {
            btn.onclick = function() {
                if (confirm('Bu taksit kuralını silmek istediğinizden emin misiniz?')) {
                    this.closest('tr').remove();
                }
            };
        });
    }

    bindRemoveButtons();

    // Form validation
    document.getElementById('card-family-form').addEventListener('submit', function(e) {
        var cardFamilyName = document.getElementById('card_family_name').value;
        if (!cardFamilyName) {
            alert('Lütfen bir kart ailesi seçiniz.');
            e.preventDefault();
            return false;
        }
        return true;
    });
});
</script>
{/literal}
