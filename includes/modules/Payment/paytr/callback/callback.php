<?php
/**
 * PayTR Callback Handler
 *
 * This callback file is used for PayTR payment notifications.
 * PayTR requires a clean callback URL without special characters.
 *
 * Usage: Set this URL in PayTR Mağaza Paneli > Ayarlar > Bildirim URL
 * Example: https://yourdomain.com/includes/modules/Payment/paytr/callback/callback.php
 */

error_reporting(0);

// Tell HostBill to trigger callback method of paytr module
$_GET['cmd'] = 'callback';
$_GET['module'] = 'paytr';

// Initialize HostBill session
session_name('SESSID' . substr(md5($_SERVER["SERVER_NAME"]), -4));
session_start();

// Bootstrap HostBill
include(__DIR__ . '/../../../../../hbf/bootstrap.php');

// Initialize FrontController to handle callback
FrontController::init('module');
