<?php
// SpringHire - Paystack Callback Handler
// Powered by Spring Dispatch
// Verifies payment after Paystack redirect and applies benefits

require_once 'includes/config.php';
require_once 'includes/functions.php';

$ref = $_GET['ref'] ?? '';
$type = $_GET['type'] ?? 'unlock'; // unlock | verified_plus | employer_plan
$driver_id = (int)($_GET['driver_id'] ?? 0);
$plan = $_GET['plan'] ?? '';

if (empty($ref)) {
    header('Location: index.php');
    exit;
}

if (!paystack_enabled()) {
    // Paystack not configured — redirect with error
    header('Location: payment.php?type=' . urlencode($type) . '&driver_id=' . $driver_id . '&success=0&status=error&message=' . urlencode('Payment gateway not configured.'));
    exit;
}

// Verify with Paystack
$data = paystack_verify($ref);

if (!$data || ($data['status'] ?? '') !== 'success') {
    $fail_target = ($type === 'employer_plan') ? 'employer-payment.php' : 'payment.php';
    $qs = 'type=' . urlencode($type) . '&driver_id=' . $driver_id . '&success=0&status=failed&ref=' . urlencode($ref);
    if ($plan) $qs .= '&plan=' . urlencode($plan);
    header('Location: ' . $fail_target . '?' . $qs);
    exit;
}

// Payment verified successfully
$paystack_ref = $data['reference'] ?? $ref;
$amount_paid = ($data['amount'] ?? 0) / 100; // kobo to naira

// Prevent duplicate processing: check if already marked paid/unlocked
$already_processed = false;
if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT id FROM employer_payments WHERE payment_ref=? AND payment_status IN ('paid','unlocked') LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 's', $ref);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $already_processed = ($res && mysqli_num_rows($res) > 0);
        mysqli_stmt_close($stmt);
    }
    if (!$already_processed) {
        $stmt2 = mysqli_prepare($conn, "SELECT id FROM contact_unlocks WHERE payment_ref=? AND payment_status IN ('paid','unlocked') LIMIT 1");
        if ($stmt2) {
            mysqli_stmt_bind_param($stmt2, 's', $ref);
            mysqli_stmt_execute($stmt2);
            $res2 = mysqli_stmt_get_result($stmt2);
            $already_processed = ($res2 && mysqli_num_rows($res2) > 0);
            mysqli_stmt_close($stmt2);
        }
    }
}

if ($already_processed) {
    if ($type === 'employer_plan') {
        header('Location: employer-payment.php?success=1&plan=' . urlencode($plan) . '&ref=' . urlencode($ref));
    } else {
        header('Location: payment.php?type=' . urlencode($type) . '&driver_id=' . $driver_id . '&success=1&status=unlocked&ref=' . urlencode($ref));
    }
    exit;
}

if ($type === 'employer_plan' && $plan) {
    // Employer plan payment
    if ($conn && employer_logged_in()) {
        $eid = (int)$_SESSION['employer_id'];
        $safe_amount = (float)$amount_paid;

        // Mark payment as paid/unlocked
        $stmt = mysqli_prepare($conn, "UPDATE employer_payments SET payment_status='paid', paystack_ref=?, amount=? WHERE payment_ref=? AND employer_id=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'sssi', $paystack_ref, $safe_amount, $ref, $eid);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $stmt = mysqli_prepare($conn, "UPDATE employer_payments SET payment_status='unlocked' WHERE payment_ref=? AND employer_id=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'si', $ref, $eid);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        // Apply plan benefits
        if ($plan === 'unlimited') {
            $stmt = mysqli_prepare($conn, "UPDATE employers SET plan='unlimited', verified_employer=1, subscription_status='ACTIVE', subscription_type='UNLIMITED_MONTHLY', expiry_date=DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id=?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $eid);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $_SESSION['employer_plan'] = 'unlimited';
            $_SESSION['employer_verified'] = 1;
            $stmt = mysqli_prepare($conn, "SELECT email, company_name FROM employers WHERE id=? LIMIT 1");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $eid);
                mysqli_stmt_execute($stmt);
                $emp_res = mysqli_stmt_get_result($stmt);
                if ($emp_res && $emp = mysqli_fetch_assoc($emp_res)) {
                    send_plan_upgraded_email($emp['email'], $emp['company_name'], $plan);
                    notify_admin('Employer Upgraded to Unlimited', '<p>' . sanitize($emp['company_name']) . ' upgraded to Unlimited Monthly via Paystack.</p>');
                    // In-app + audit
                    send_notification($conn, $eid, 'employer', 'subscription_activated', 'Welcome to Unlimited Monthly!', 'You can now unlock unlimited drivers for 30 days. Ref: ' . $ref, 'employer-dashboard.php');
                    send_notification($conn, 0, 'admin', 'new_payment', 'Unlimited Monthly subscription', ($emp['company_name'] ?? 'Employer') . ' upgraded to Unlimited — ₦' . number_format($safe_amount), 'admin/employers.php?view=' . (int)$eid);
                    audit_log($conn, 'subscription_purchase', 'Unlimited Monthly for employer #' . (int)$eid . ' — ₦' . number_format($safe_amount));
                }
                mysqli_stmt_close($stmt);
            }
        } elseif ($plan === 'pay_as_you_go') {
            // Create unlock credit — mark as paid/unlocked
            $stmt = mysqli_prepare($conn, "UPDATE employer_payments SET payment_status='unlocked' WHERE payment_ref=? AND employer_id=? LIMIT 1");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'si', $ref, $eid);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
    }
    header('Location: employer-payment.php?success=1&plan=' . urlencode($plan) . '&ref=' . urlencode($ref));
    exit;

} else {
    // Driver unlock or verified_plus payment
    if ($conn && $driver_id > 0) {
        $safe_amount = (float)$amount_paid;

        // Find the unlock record
        $stmt = mysqli_prepare($conn, "SELECT id, employer_id FROM contact_unlocks WHERE payment_ref=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $ref);
            mysqli_stmt_execute($stmt);
            $unlock_res = mysqli_stmt_get_result($stmt);
            if ($unlock_res && $row = mysqli_fetch_assoc($unlock_res)) {
                $unlock_id = (int)$row['id'];
                $record_eid = (int)$row['employer_id'];

                // Verify driver_id matches the unlock record
                $stmt2 = mysqli_prepare($conn, "SELECT driver_id FROM contact_unlocks WHERE id=? LIMIT 1");
                if ($stmt2) {
                    mysqli_stmt_bind_param($stmt2, 'i', $unlock_id);
                    mysqli_stmt_execute($stmt2);
                    $verify_res = mysqli_stmt_get_result($stmt2);
                    if ($verify_res && $vrow = mysqli_fetch_assoc($verify_res)) {
                        $actual_driver_id = (int)$vrow['driver_id'];
                        if ($actual_driver_id !== $driver_id) {
                            // Driver ID mismatch - security issue
                            mysqli_stmt_close($stmt2);
                            mysqli_stmt_close($stmt);
                            header('Location: payment.php?type=' . urlencode($type) . '&driver_id=' . $driver_id . '&success=0&status=error&message=' . urlencode('Invalid driver reference.'));
                            exit;
                        }
                    }
                    mysqli_stmt_close($stmt2);
                }

                // Mark as paid/unlocked
                $stmt2 = mysqli_prepare($conn, "UPDATE contact_unlocks SET payment_status='paid', paystack_ref=?, amount=? WHERE id=?");
                if ($stmt2) {
                    mysqli_stmt_bind_param($stmt2, 'ssi', $paystack_ref, $safe_amount, $unlock_id);
                    mysqli_stmt_execute($stmt2);
                    mysqli_stmt_close($stmt2);
                }
                $stmt2 = mysqli_prepare($conn, "UPDATE contact_unlocks SET payment_status='unlocked' WHERE id=?");
                if ($stmt2) {
                    mysqli_stmt_bind_param($stmt2, 'i', $unlock_id);
                    mysqli_stmt_execute($stmt2);
                    mysqli_stmt_close($stmt2);
                }

                if ($type === 'unlock') {
                    // Unlock driver contact
                    $stmt2 = mysqli_prepare($conn, "UPDATE drivers SET unlock_count = unlock_count + 1 WHERE id=?");
                    if ($stmt2) {
                        mysqli_stmt_bind_param($stmt2, 'i', $driver_id);
                        mysqli_stmt_execute($stmt2);
                        mysqli_stmt_close($stmt2);
                    }

                    // Get driver and employer details for notifications
                    $driver_email = '';
                    $driver_name = '';
                    $driver_phone = '';
                    $employer_email = '';
                    $employer_name = 'Employer';

                    $stmt2 = mysqli_prepare($conn, "SELECT phone, email, full_name FROM drivers WHERE id=? LIMIT 1");
                    if ($stmt2) {
                        mysqli_stmt_bind_param($stmt2, 'i', $driver_id);
                        mysqli_stmt_execute($stmt2);
                        $driver_res = mysqli_stmt_get_result($stmt2);
                        if ($driver_res && $d = mysqli_fetch_assoc($driver_res)) {
                            $driver_email = $d['email'] ?? '';
                            $driver_name = $d['full_name'] ?? '';
                            $driver_phone = $d['phone'] ?? '';
                        }
                        mysqli_stmt_close($stmt2);
                    }

                    if ($record_eid > 0) {
                        $stmt2 = mysqli_prepare($conn, "SELECT email, company_name FROM employers WHERE id=? LIMIT 1");
                        if ($stmt2) {
                            mysqli_stmt_bind_param($stmt2, 'i', $record_eid);
                            mysqli_stmt_execute($stmt2);
                            $emp_res = mysqli_stmt_get_result($stmt2);
                            if ($emp_res && $emp = mysqli_fetch_assoc($emp_res)) {
                                $employer_email = $emp['email'] ?? '';
                                $employer_name = $emp['company_name'] ?? 'Employer';
                            }
                            mysqli_stmt_close($stmt2);
                        }
                    }

                    if ($driver_email && $employer_email) {
                        send_unlock_email($employer_email, $employer_name, $driver_name, $driver_phone, $driver_email);
                    }
                    notify_admin('New Unlock Request (Paystack)', '<p>' . sanitize($employer_name) . ' unlocked driver #' . $driver_id . ' — ₦' . number_format($safe_amount) . '</p>');
                    // In-app: notify driver & employer, audit
                    if (!empty($driver_id)) send_notification($conn, (int)$driver_id, 'driver', 'employer_unlocked_contact', 'An employer unlocked your contact', ($employer_name ?: 'An employer') . ' can now call or email you', 'driver-dashboard.php');
                    if (!empty($record_eid)) send_notification($conn, (int)$record_eid, 'employer', 'unlock_successful', 'Driver unlocked', ($driver_name ?: 'Driver') . ' unlocked. Ref: ' . $ref, 'driver-profile.php?id=' . (int)$driver_id);
                    audit_log($conn, 'unlock_contact', 'Paystack unlock: driver #' . (int)$driver_id . ' — ₦' . number_format($safe_amount));
                } else {
                    // Verified+ upgrade
                    $stmt2 = mysqli_prepare($conn, "UPDATE drivers SET verified_plus=1, featured=1 WHERE id=?");
                    if ($stmt2) {
                        mysqli_stmt_bind_param($stmt2, 'i', $driver_id);
                        mysqli_stmt_execute($stmt2);
                        mysqli_stmt_close($stmt2);
                    }
                    notify_admin('New Verified+ Upgrade (Paystack)', '<p>Driver #' . $driver_id . ' upgraded to Verified+ — ₦' . number_format($safe_amount) . '</p>');
                    send_notification($conn, (int)$driver_id, 'driver', 'verification_approved', 'Welcome to Verified+!', 'Your profile is now Verified+ with priority ranking', 'driver-dashboard.php');
                    audit_log($conn, 'verified_plus_purchase', 'Driver #' . (int)$driver_id . ' — ₦' . number_format($safe_amount));
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
    if ($type === 'unlock' && $driver_id) {
        header('Location: driver-profile.php?id=' . (int)$driver_id . '&unlock=success');
    } elseif ($type === 'verified_plus') {
        header('Location: driver-dashboard.php?payment=success');
    } else {
        header('Location: employer-dashboard.php?payment=success');
    }
    exit;
}
