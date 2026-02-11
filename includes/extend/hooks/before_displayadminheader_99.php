<?php
/**
 * Hook: PayTR Admin Panel JavaScript Enhancements
 *
 * 1. Add "İade Yönetimi" link to Invoices sidebar
 * 2. PayTR module - Maksimum Taksit dependency on Taksit checkbox
 *
 * File location: includes/extend/hooks/before_displayadminheader_99.php
 *
 * @package HostBill
 * @subpackage Extend
 * @version 1.0.0
 * @author Özkan Kutuk <ozkan@edsoft.net>
 * @copyright 2026 Özkan Kutuk
 * @license MIT
 */
?>
<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(function() {
        var currentUrl = window.location.href;

        // ============================================
        // 1. İade Yönetimi menu item for Invoices pages
        // ============================================
        if (currentUrl.indexOf('cmd=invoices') !== -1) {
            if (!document.querySelector('a[href*="cmd=paytr&action=refunds"]')) {
                var leftNav = document.querySelector('td.leftNav');

                if (leftNav) {
                    var menuItem = document.createElement('a');
                    menuItem.href = '?cmd=paytr&action=refunds';
                    menuItem.className = 'tstyled';
                    menuItem.textContent = 'İade Yönetimi';

                    leftNav.appendChild(menuItem);
                }
            }
        }

        // ============================================
        // 2. PayTR module - Taksit/Maksimum Taksit dependency
        // ============================================
        if (currentUrl.indexOf('cmd=gateways') !== -1) {
            var taksitCheckbox = null;
            var maxTaksitSelect = null;
            var maxTaksitRow = null;

            var allTds = document.querySelectorAll('td');
            for (var i = 0; i < allTds.length; i++) {
                var td = allTds[i];
                var text = td.textContent.trim();

                if (text === 'Taksit:') {
                    var row = td.parentElement;
                    if (row) {
                        taksitCheckbox = row.querySelector('input[type="checkbox"]');
                    }
                }
                if (text === 'Maksimum Taksit:') {
                    maxTaksitRow = td.parentElement;
                    if (maxTaksitRow) {
                        maxTaksitSelect = maxTaksitRow.querySelector('select');
                    }
                }
            }

            function toggleMaxTaksit() {
                if (taksitCheckbox && maxTaksitSelect) {
                    if (taksitCheckbox.checked) {
                        maxTaksitSelect.disabled = false;
                        if (maxTaksitRow) maxTaksitRow.style.opacity = '1';
                    } else {
                        maxTaksitSelect.disabled = true;
                        if (maxTaksitRow) maxTaksitRow.style.opacity = '0.5';
                    }
                }
            }

            toggleMaxTaksit();

            if (taksitCheckbox) {
                taksitCheckbox.addEventListener('change', toggleMaxTaksit);
            }
        }
    }, 100);
});
</script>
