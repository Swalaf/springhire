<?php
// SpringHire - Paystack Webhook Handler
// Powered by Spring Dispatch
// Paystack sends charge.success events here. Must be configured in Paystack dashboard.

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

// Verify Paystack signature if secret key is set
$paystack_secret = function_exists('paystack_secret_key') ? paystack_secret_key() : (defined('PAYSTACK_SECRET_KEY') ? PAYSTACK_SECRET_KEY : '');
if ($paystack_secret) {
    $input = @file_get_contents('php://input');
    $signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
    if (hash_hmac('sha512', $input, $paystack_secret) !== $signature) {
        http_response_code(400);
        exit('Invalid signature');
    }
    $event = json_decode($input, true);
} else {
    $event = json_decode(file_get_contents('php://input'), true);
}

if (empty($event['event']) || $event['event'] !== 'charge.success' || empty($event['data'])) {
    http_response_code(200);
    exit('Ignored');
}

$data = $event['data'];
$reference = $data['reference'] ?? '';
$status = $data['status'] ?? '';
$amount = ($data['amount'] ?? 0) / 100; // kobo to naira
$metadata = $data['metadata'] ?? [];

if ($status !== 'success' || !$reference || !$conn) {
    http_response_code(200);
    exit('OK');
}

$safe_ref = $reference;
$safe_ps = !empty($data['reference']) ? $data['reference'] : $reference;
$safe_amount = (float)$amount;

// Prevent duplicate processing
$check = false;
$stmt = mysqli_prepare($conn, "SELECT id FROM employer_payments WHERE payment_ref=? AND payment_status IN ('paid','unlocked') LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $safe_ref);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $check = ($res && mysqli_num_rows($res) > 0);
    mysqli_stmt_close($stmt);
}
if ($check) {
    http_response_code(200);
    exit('Already processed');
}

$check2 = false;
$stmt = mysqli_prepare($conn, "SELECT id FROM contact_unlocks WHERE payment_ref=? AND payment_status IN ('paid','unlocked') LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $safe_ref);
    mysqli_stmt_execute($stmt);
    $res2 = mysqli_stmt_get_result($stmt);
    $check2 = ($res2 && mysqli_num_rows($res2) > 0);
    mysqli_stmt_close($stmt);
}
if ($check2) {
    http_response_code(200);
    exit('Already processed');
}

// Mark payment records
$stmt = mysqli_prepare($conn, "UPDATE employer_payments SET payment_status='paid', paystack_ref=?, amount=? WHERE payment_ref=? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'sss', $safe_ps, $safe_amount, $safe_ref);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}
$stmt = mysqli_prepare($conn, "UPDATE employer_payments SET payment_status='unlocked' WHERE payment_ref=? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $safe_ref);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}
$stmt = mysqli_prepare($conn, "UPDATE contact_unlocks SET payment_status='paid', paystack_ref=?, amount=? WHERE payment_ref=? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'sss', $safe_ps, $safe_amount, $safe_ref);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}
$stmt = mysqli_prepare($conn, "UPDATE contact_unlocks SET payment_status='unlocked' WHERE payment_ref=? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $safe_ref);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

// Apply plan benefits
$plan_r = null;
$stmt = mysqli_prepare($conn, "SELECT id, employer_id, plan FROM employer_payments WHERE payment_ref=? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $safe_ref);
    mysqli_stmt_execute($stmt);
    $plan_res = mysqli_stmt_get_result($stmt);
    if ($plan_res && $plan_r = mysqli_fetch_assoc($plan_res)) {
        if ($plan_r['plan'] === 'unlimited') {
            $eid = (int)$plan_r['employer_id'];
            $stmt2 = mysqli_prepare($conn, "UPDATE employers SET plan='unlimited', verified_employer=1, subscription_status='ACTIVE', subscription_type='UNLIMITED_MONTHLY', expiry_date=DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id=?");
            if ($stmt2) {
                mysqli_stmt_bind_param($stmt2, 'i', $eid);
                mysqli_stmt_execute($stmt2);
                mysqli_stmt_close($stmt2);
            }
            $emp_q = null;
            $stmt2 = mysqli_prepare($conn, "SELECT email, company_name FROM employers WHERE id=? LIMIT 1");
            if ($stmt2) {
                mysqli_stmt_bind_param($stmt2, 'i', $eid);
                mysqli_stmt_execute($stmt2);
                $emp_q = mysqli_stmt_get_result($stmt2);
                if ($emp_q && ($emp = mysqli_fetch_assoc($emp_q))) {
                    send_plan_upgraded_email($emp['email'], $emp['company_name'], 'unlimited');
                }
                mysqli_stmt_close($stmt2);
            }
        }
    }
    mysqli_stmt_close($stmt);
}

// Unlock driver contact
$unlock_r = null;
$stmt = mysqli_prepare($conn, "SELECT id, driver_id, employer_id FROM contact_unlocks WHERE payment_ref=? AND payment_type='unlock' LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $safe_ref);
    mysqli_stmt_execute($stmt);
    $unlock_res = mysqli_stmt_get_result($stmt);
    if ($unlock_res && $unlock_r = mysqli_fetch_assoc($unlock_res)) {
        $driver_id = (int)$unlock_r['driver_id'];
        $record_eid = (int)$unlock_r['employer_id'];
        $stmt2 = mysqli_prepare($conn, "UPDATE drivers SET unlock_count = unlock_count + 1 WHERE id=?");
        if ($stmt2) {
            mysqli_stmt_bind_param($stmt2, 'i', $driver_id);
            mysqli_stmt_execute($stmt2);
            mysqli_stmt_close($stmt2);
        }
        $d = null;
        $e = null;
        $stmt2 = mysqli_prepare($conn, "SELECT phone, email, full_name FROM drivers WHERE id=? LIMIT 1");
        if ($stmt2) {
            mysqli_stmt_bind_param($stmt2, 'i', $driver_id);
            mysqli_stmt_execute($stmt2);
            $d_q = mysqli_stmt_get_result($stmt2);
            if ($d_q && $d = mysqli_fetch_assoc($d_q)) {
                // driver data fetched
            }
            mysqli_stmt_close($stmt2);
        }
        $stmt2 = mysqli_prepare($conn, "SELECT email, company_name FROM employers WHERE id=? LIMIT 1");
        if ($stmt2) {
            mysqli_stmt_bind_param($stmt2, 'i', $record_eid);
            mysqli_stmt_execute($stmt2);
            $e_q = mysqli_stmt_get_result($stmt2);
            if ($e_q && $e = mysqli_fetch_assoc($e_q)) {
                // employer data fetched
            }
            mysqli_stmt_close($stmt2);
        }
        if ($d && $e) {
            send_unlock_email($e['email'], $e['company_name'], $d['full_name'], $d['phone'], $d['email']);
            send_driver_unlock_notification($d['email'], $d['full_name'], $e['company_name'], $e['company_name']);
        }
    }
    mysqli_stmt_close($stmt);
}

http_response_code(200);
echo 'OK';
exit;