<?php
// SpringHire - Helper Functions
// Powered by Spring Dispatch

// Error handling and logging
function log_error($message, $context = []) {
    $log_file = __DIR__ . '/../error.log';
    $timestamp = date('Y-m-d H:i:s');
    $context_str = !empty($context) ? ' | Context: ' . json_encode($context) : '';
    $entry = "[$timestamp] $message$context_str" . PHP_EOL;
    @file_put_contents($log_file, $entry, FILE_APPEND | LOCK_EX);
}

function show_error($message, $redirect = null) {
    if ($redirect) {
        header('Location: ' . $redirect . '?error=' . urlencode($message));
        exit;
    }
    echo '<div class="alert alert-danger">' . sanitize($message) . '</div>';
}

function handle_db_error($operation) {
    global $conn;
    if (!$conn) {
        log_error("Database connection failed during: $operation");
        return false;
    }
    if (mysqli_connect_errno()) {
        log_error("Database connection error during: $operation - " . mysqli_connect_error());
        return false;
    }
    return true;
}

// Set error handler
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    // Library deprecation notices are not errors; keep them out of the error log
    if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) return true;
    log_error("PHP Error: $errstr", ['file' => $errfile, 'line' => $errline, 'errno' => $errno]);
    return true;
});

set_exception_handler(function($e) {
    log_error("Uncaught Exception: " . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
    if (headers_sent()) {
        echo '<div class="alert alert-danger">An unexpected error occurred. Please try again later.</div>';
    } else {
        header('Location: index.php?error=1');
    }
    exit;
});

function sanitize($data) {
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate Nigerian phone numbers.
 * Accepts: 08012345678, 8012345678, +2348012345678, 2348012345678
 */
function validate_ng_phone($phone) {
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') return false;
    // Strip leading country code
    if (str_starts_with($digits, '234') && strlen($digits) === 13) {
        $digits = '0' . substr($digits, 3);
    } elseif (strlen($digits) === 10 && in_array($digits[0], ['7', '8', '9'], true)) {
        $digits = '0' . $digits;
    }
    // Must be 11 digits starting with 07/08/09
    if (!preg_match('/^0[789][01]\d{8}$/', $digits)) return false;
    return $digits;
}

/** Normalize phone to 0XXXXXXXXXX form or empty string if invalid */
function normalize_ng_phone($phone) {
    $v = validate_ng_phone($phone);
    return $v ? $v : '';
}

/** Password strength: min 6 chars (matches existing UI), recommend mixed */
function validate_password_strength($password, $min = 6) {
    if (!is_string($password) || strlen($password) < $min) {
        return 'Password must be at least ' . $min . ' characters.';
    }
    return '';
}

/** Check duplicate email on drivers or employers table */
function email_exists($conn, $email, $table = 'drivers', $exclude_id = 0) {
    if (!$conn || !$email) return false;
    $table = ($table === 'employers') ? 'employers' : 'drivers';
    $sql = "SELECT id FROM $table WHERE email=?";
    if ($exclude_id > 0) $sql .= " AND id<>" . (int)$exclude_id;
    $sql .= " LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $exists = ($res && mysqli_num_rows($res) > 0);
    mysqli_stmt_close($stmt);
    return $exists;
}

/** Check duplicate phone on drivers or employers table */
function phone_exists($conn, $phone, $table = 'drivers', $exclude_id = 0) {
    if (!$conn || !$phone) return false;
    $table = ($table === 'employers') ? 'employers' : 'drivers';
    $norm = normalize_ng_phone($phone);
    $check = $norm !== '' ? $norm : $phone;
    $sql = "SELECT id FROM $table WHERE phone=? OR phone=?";
    if ($exclude_id > 0) $sql .= " AND id<>" . (int)$exclude_id;
    $sql .= " LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, 'ss', $check, $phone);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $exists = ($res && mysqli_num_rows($res) > 0);
    mysqli_stmt_close($stmt);
    return $exists;
}

function get_score_color($score) {
    if ($score >= 80) return '#0e9f6e';
    if ($score >= 60) return '#f59e0b';
    return '#ef4444';
}

function get_risk_badge($risk) {
    $r = strtoupper((string)$risk);
    if ($r === 'LOW') return '<span class="badge badge-low">LOW RISK</span>';
    if ($r === 'MEDIUM') return '<span class="badge badge-medium">MEDIUM RISK</span>';
    return '<span class="badge badge-high">HIGH RISK</span>';
}

function get_recommendation_badge($rec) {
    $class = 'badge-medium';
    if ($rec === 'Highly Recommended') $class = 'badge-low';
    if ($rec === 'Recommended') $class = 'badge-soft';
    if ($rec === 'Not Recommended') $class = 'badge-high';
    return '<span class="badge '.$class.'">'.sanitize($rec).'</span>';
}

function get_first_name($full_name) {
    $parts = explode(' ', trim($full_name));
    return $parts[0] ?? $full_name;
}

function format_naira($amount) {
    return '₦' . number_format((float)$amount);
}

function star_rating($rating) {
    $full = floor($rating);
    $half = ($rating - $full) >= 0.5 ? 1 : 0;
    $empty = 5 - $full - $half;
    $html = '';
    for ($i = 0; $i < $full; $i++) $html .= '<i class="fa-solid fa-star" style="color:#FFD41D"></i>';
    if ($half) $html .= '<i class="fa-solid fa-star-half-stroke" style="color:#FFD41D"></i>';
    for ($i = 0; $i < $empty; $i++) $html .= '<i class="fa-regular fa-star" style="color:#D1D5DB"></i>';
    return $html;
}

// SpringTrust Score Calculation Engine (hidden from applicants)
function calculate_springscore($answers) {
    $scenarios = [
        'q1' => [ // Excess money transfer
            'a' => ['integrity'=>10,'financial'=>10,'customer_care'=>8, 'reliability'=>9],
            'b' => ['integrity'=>4,'financial'=>5,'customer_care'=>5, 'reliability'=>5],
            'c' => ['integrity'=>0,'financial'=>0,'customer_care'=>2, 'reliability'=>2],
            'd' => ['integrity'=>7,'financial'=>8,'customer_care'=>7, 'reliability'=>7],
        ],
        'q2' => [ // Employer forgets expensive package
            'a' => ['integrity'=>10,'professionalism'=>10,'financial'=>10,'responsibility'=>10],
            'b' => ['integrity'=>2,'professionalism'=>2,'financial'=>1,'responsibility'=>1],
            'c' => ['integrity'=>8,'professionalism'=>8,'financial'=>8,'responsibility'=>8],
            'd' => ['integrity'=>5,'professionalism'=>4,'financial'=>5,'responsibility'=>4],
        ],
        'q3' => [ // Running late
            'a' => ['reliability'=>10,'professionalism'=>9,'customer_care'=>9,'responsibility'=>9],
            'b' => ['reliability'=>2,'professionalism'=>3,'customer_care'=>3,'responsibility'=>2],
            'c' => ['reliability'=>6,'professionalism'=>6,'customer_care'=>6,'responsibility'=>5],
            'd' => ['reliability'=>8,'professionalism'=>7,'customer_care'=>8,'responsibility'=>7],
        ],
        'q4' => [ // Vehicle develops fault
            'a' => ['reliability'=>10,'professionalism'=>10,'responsibility'=>9],
            'b' => ['reliability'=>1,'professionalism'=>2,'responsibility'=>1],
            'c' => ['reliability'=>8,'professionalism'=>8,'responsibility'=>8],
            'd' => ['reliability'=>5,'professionalism'=>4,'responsibility'=>4],
        ],
        'q5' => [ // Customer aggressive
            'a' => ['customer_care'=>10,'professionalism'=>10,'responsibility'=>9,'integrity'=>8],
            'b' => ['customer_care'=>1,'professionalism'=>1,'responsibility'=>1],
            'c' => ['customer_care'=>5,'professionalism'=>4,'responsibility'=>4],
            'd' => ['customer_care'=>7,'professionalism'=>7,'responsibility'=>7],
        ],
        'q6' => [ // Found lost property
            'a' => ['integrity'=>10,'financial'=>10,'professionalism'=>10,'responsibility'=>10],
            'b' => ['integrity'=>0,'financial'=>0,'professionalism'=>0,'responsibility'=>0],
            'c' => ['integrity'=>7,'financial'=>7,'professionalism'=>7,'responsibility'=>7],
            'd' => ['integrity'=>4,'financial'=>4,'professionalism'=>4,'responsibility'=>4],
        ],
        'q7' => [ // Handling company money
            'a' => ['financial'=>10,'integrity'=>10,'reliability'=>9,'responsibility'=>9],
            'b' => ['financial'=>0,'integrity'=>0,'reliability'=>2,'responsibility'=>1],
            'c' => ['financial'=>5,'integrity'=>4,'reliability'=>5,'responsibility'=>5],
            'd' => ['financial'=>8,'integrity'=>8,'reliability'=>8,'responsibility'=>8],
        ],
        'q8' => [ // Pressure from friends
            'a' => ['integrity'=>10,'professionalism'=>10,'responsibility'=>10,'reliability'=>9],
            'b' => ['integrity'=>0,'professionalism'=>0,'responsibility'=>0,'reliability'=>1],
            'c' => ['integrity'=>5,'professionalism'=>4,'responsibility'=>5,'reliability'=>5],
            'd' => ['integrity'=>8,'professionalism'=>8,'responsibility'=>8,'reliability'=>8],
        ],
        'q9' => [ // Traffic violations
            'a' => ['responsibility'=>10,'professionalism'=>10,'reliability'=>9],
            'b' => ['responsibility'=>0,'professionalism'=>1,'reliability'=>2],
            'c' => ['responsibility'=>5,'professionalism'=>4,'reliability'=>5],
            'd' => ['responsibility'=>8,'professionalism'=>8,'reliability'=>8],
        ],
        'q10' => [ // Honesty under pressure
            'a' => ['integrity'=>10,'professionalism'=>10,'responsibility'=>9,'customer_care'=>8],
            'b' => ['integrity'=>2,'professionalism'=>2,'responsibility'=>3,'customer_care'=>3],
            'c' => ['integrity'=>7,'professionalism'=>7,'responsibility'=>7,'customer_care'=>7],
            'd' => ['integrity'=>9,'professionalism'=>9,'responsibility'=>8,'customer_care'=>8],
        ],
    ];

    $totals = [
        'integrity'=>0,'reliability'=>0,'professionalism'=>0,
        'customer_care'=>0,'financial'=>0,'responsibility'=>0
    ];
    $counts = [
        'integrity'=>0,'reliability'=>0,'professionalism'=>0,
        'customer_care'=>0,'financial'=>0,'responsibility'=>0
    ];

    foreach ($answers as $qid => $opt) {
        if (!isset($scenarios[$qid][$opt])) continue;
        foreach ($scenarios[$qid][$opt] as $trait => $score) {
            $totals[$trait] += $score;
            $counts[$trait] += 10;
        }
    }

    $scores = [];
    foreach ($totals as $trait => $total) {
        $max = $counts[$trait] > 0 ? $counts[$trait] : 1;
        $scores[$trait] = (int) round(($total / $max) * 100);
    }

    $overall = (int) round(
        ($scores['integrity'] * 0.25) +
        ($scores['financial'] * 0.20) +
        ($scores['reliability'] * 0.20) +
        ($scores['professionalism'] * 0.15) +
        ($scores['responsibility'] * 0.10) +
        ($scores['customer_care'] * 0.10)
    );

    if ($overall >= 75 && $scores['integrity'] >= 70 && $scores['financial'] >= 70) {
        $risk = 'LOW';
    } elseif ($overall >= 50) {
        $risk = 'MEDIUM';
    } else {
        $risk = 'HIGH';
    }

    if ($overall >= 85) $rec = 'Highly Recommended';
    elseif ($overall >= 65) $rec = 'Recommended';
    elseif ($overall >= 45) $rec = 'Needs Interview';
    else $rec = 'Not Recommended';

    return [
        'integrity' => $scores['integrity'],
        'reliability' => $scores['reliability'],
        'professionalism' => $scores['professionalism'],
        'customer_care' => $scores['customer_care'],
        'financial' => $scores['financial'],
        'responsibility' => $scores['responsibility'],
        'overall' => $overall,
        'risk' => $risk,
        'recommendation' => $rec
    ];
}

function calculate_experience_score($years) {
    if ($years >= 7) return 95;
    if ($years >= 5) return 80;
    if ($years >= 3) return 65;
    if ($years >= 1) return 45;
    return 25;
}

function handle_upload($file_input, $folder) {
    if (!isset($_FILES[$file_input]) || $_FILES[$file_input]['error'] !== UPLOAD_ERR_OK) return null;

    $allowed_ext = ['jpg','jpeg','png','webp','pdf'];
    $allowed_mime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    $tmp = $_FILES[$file_input]['tmp_name'];
    if (!is_uploaded_file($tmp)) return null;

    $ext = strtolower(pathinfo($_FILES[$file_input]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_ext, true)) return null;

    if ($_FILES[$file_input]['size'] > 5 * 1024 * 1024) return null;

    // MIME validation (finfo preferred, getimagesize fallback for images)
    $mime = null;
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = finfo_file($finfo, $tmp);
            finfo_close($finfo);
        }
    }
    if (!$mime && function_exists('mime_content_type')) {
        $mime = @mime_content_type($tmp);
    }
    if ($mime && !isset($allowed_mime[$mime])) return null;
    // Prefer extension derived from MIME when available
    if ($mime && isset($allowed_mime[$mime])) {
        $ext = $allowed_mime[$mime];
    }

    // Block double extensions / path tricks
    $safe_folder = preg_replace('/[^a-z0-9_\-]/i', '', $folder);
    if ($safe_folder === '') return null;

    $newName = time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest_dir = __DIR__ . '/../uploads/' . $safe_folder;
    if (!is_dir($dest_dir)) {
        @mkdir($dest_dir, 0755, true);
    }
    $dest = $dest_dir . '/' . $newName;

    if (move_uploaded_file($tmp, $dest)) {
        @chmod($dest, 0644);
        return $safe_folder . '/' . $newName;
    }
    return null;
}

// Generate secure random token
function generate_token($length = 32) {
    return bin2hex(random_bytes($length));
}

// Improved email via PHP mail() with spam-reduction headers
function send_email($to, $subject, $body) {
    // Built to look like a normal, well-formed email so inbox providers trust it:
    // encoded subject/name, a plain-text copy next to the HTML, our own Message-ID,
    // a real Reply-To mailbox, and no "X-Mailer: PHP" / priority headers that spam filters dislike.
    $domain = substr(strrchr(SITE_EMAIL, '@'), 1) ?: 'springhire.ng';
    $reply = defined('SUPPORT_EMAIL') ? SUPPORT_EMAIL : SITE_EMAIL;
    $boundary = 'sh-' . bin2hex(random_bytes(12));
    $text = trim(html_entity_decode(strip_tags(preg_replace(
        ['~<(br|/p|/div|/h[1-6]|/li|hr)[^>]*>~i', '~<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', '~[ \t]+~'],
        ["\n", '$2 ($1)', ' '], $body)), ENT_QUOTES, 'UTF-8'));
    $text = preg_replace("~\n\s*\n\s*\n+~", "\n\n", $text);

    $headers  = 'From: ' . mb_encode_mimeheader(SITE_NAME, 'UTF-8') . ' <' . SITE_EMAIL . ">\r\n";
    $headers .= 'Reply-To: ' . $reply . "\r\n";
    $headers .= 'Date: ' . date('r') . "\r\n";
    $headers .= 'Message-ID: <' . bin2hex(random_bytes(10)) . '.' . time() . '@' . $domain . ">\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= 'Content-Type: multipart/alternative; boundary="' . $boundary . "\"\r\n";

    $msg  = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
    $msg .= "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body));
    $msg .= "--$boundary--\r\n";

    return @mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'B'), $msg, $headers);
}

// Email verification helpers (disabled — all accounts are auto-verified)
function send_verification_email($to, $name, $token, $type = 'driver') {
    // Email verification disabled
    return true;
}

function create_verification_token($conn, $id, $type = 'driver') {
    // Email verification disabled
    return '';
}

function verify_email_token($conn, $token, $type = 'driver') {
    // Email verification disabled
    return false;
}

function is_email_verified($conn, $id, $type = 'driver') {
    // Email verification disabled — always return true
    return true;
}

function email_template($title, $content) {
    return '<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;background:#f5f5f5;padding:20px">
    <div style="max-width:560px;margin:0 auto;background:white;border-radius:12px;padding:28px;border:1px solid #e5e7eb">
    <div style="font-weight:800;font-size:18px;color:#0B1220;margin-bottom:4px"><img src="https://springhire.ng/images/logo-mark.png" width="36" height="36" alt="" style="display:inline-block;vertical-align:middle;border:0;border-radius:10px;margin-right:10px"><span style="vertical-align:middle">SpringHire</span></div>
    <div style="font-size:11px;color:#0F3BFF;font-weight:700;letter-spacing:0.1em;margin-bottom:20px">POWERED BY SPRING DISPATCH</div>
    <h2 style="color:#0B1220;font-size:20px;margin:0 0 12px">'.$title.'</h2>
    <div style="color:#4B5563;font-size:14px;line-height:1.6">'.$content.'</div>
    <hr style="border:none;border-top:1px solid #e5e7eb;margin:24px 0">
    <p style="font-size:12px;color:#9CA3AF;margin:0 0 6px">You are receiving this because you have an account or contacted SpringHire at springhire.ng. Add '.SITE_EMAIL.' to your contacts so our emails reach your inbox.</p>
    <p style="font-size:12px;color:#9CA3AF;margin:0">© '.date('Y').' SpringHire. Nigeria\'s Trusted Driver Verification & Hiring Platform. Questions? Reply to this email or write to '.(defined('SUPPORT_EMAIL') ? SUPPORT_EMAIL : SITE_EMAIL).'.</p>
    </div></body></html>';
}

// Get site stats - optimized to use a single query
function get_stats($conn) {
    $stats = ['drivers'=>0,'employers'=>0,'connections'=>0,'avg_score'=>0];
    if (!$conn) return $stats;
    
    // Single query to get all stats at once
    $q = @mysqli_query($conn, "SELECT
        (SELECT COUNT(*) FROM drivers WHERE status='approved') as drivers,
        (SELECT COUNT(*) FROM employers) as employers,
        (SELECT COUNT(*) FROM contact_unlocks WHERE payment_status='paid') as connections,
        (SELECT AVG(overall_score) FROM drivers WHERE status='approved') as avg_score");
    if ($q && ($r = mysqli_fetch_assoc($q))) {
        $stats['drivers'] = (int)($r['drivers'] ?? 0);
        $stats['employers'] = (int)($r['employers'] ?? 0);
        $stats['connections'] = (int)($r['connections'] ?? 0);
        $stats['avg_score'] = (int)round($r['avg_score'] ?? 0);
    }
    
    return $stats;
}

// Profile completion fields (used for % and missing list)
function profile_completion_fields() {
    return [
        'passport_photo' => 'Photo / Passport',
        'drivers_licence' => 'Driver License',
        'selfie' => 'Selfie',
        'utility_bill' => 'Utility Bill',
        'emergency_contact' => 'Emergency Contact',
        'nin' => 'NIN',
        'years_experience' => 'Experience',
        'state' => 'State (Location)',
        'lga' => 'LGA (Location)',
        'employment_preference' => 'Employment Preference',
        'full_name' => 'Full Name',
        'email' => 'Email',
        'phone' => 'Phone',
        'driver_type' => 'Driver Type',
    ];
}

// Profile completion percentage 0-100
function profile_completion($driver) {
    $fields = profile_completion_fields();
    $filled = 0;
    foreach (array_keys($fields) as $f) {
        $v = $driver[$f] ?? null;
        if ($f === 'years_experience') {
            if ($v !== null && $v !== '') $filled++;
        } elseif (!empty($v)) {
            $filled++;
        }
    }
    return (int)round(($filled / count($fields)) * 100);
}

// List missing profile fields for admin
function profile_missing_fields($driver) {
    $fields = profile_completion_fields();
    $missing = [];
    foreach ($fields as $key => $label) {
        $v = $driver[$key] ?? null;
        if ($key === 'years_experience') {
            if ($v === null || $v === '') $missing[] = $label;
        } elseif (empty($v)) {
            $missing[] = $label;
        }
    }
    return $missing;
}

// Marketplace visibility: approved + not suspended + completion >= 80
function is_marketplace_visible($driver) {
    if (($driver['status'] ?? '') !== 'approved') return false;
    if (($driver['incident_status'] ?? '') === 'Suspended') return false;
    if (($driver['status'] ?? '') === 'suspended') return false;
    return profile_completion($driver) >= 80;
}

// Sync profile_completion column if DB connected - optimized to only select needed columns
function update_profile_completion($conn, $driver_id) {
    if (!$conn || !$driver_id) return;
    $id = (int)$driver_id;
    // Only select the fields needed for profile_completion calculation
    $fields = implode(',', array_keys(profile_completion_fields()));
    $res = @mysqli_query($conn, "SELECT $fields FROM drivers WHERE id=$id LIMIT 1");
    if (!$res || !($d = mysqli_fetch_assoc($res))) return;
    $pct = profile_completion($d);
    @mysqli_query($conn, "UPDATE drivers SET profile_completion=$pct WHERE id=$id");
    auto_list_driver($conn, $id);
}

/** What a driver still needs before being listed automatically (empty array = ready). */
function driver_listing_gaps(array $d): array {
    $gaps = [];
    if ((int)($d['onboarding_step'] ?? 0) > 0) $gaps[] = 'Finish all 4 sign-up steps';
    if (empty($d['passport_photo'])) $gaps[] = 'Upload your passport photo';
    if (empty($d['drivers_licence'])) $gaps[] = "Upload your driver's licence";
    if (empty($d['selfie'])) $gaps[] = 'Upload a selfie holding your licence';
    if (!preg_match('/^\d{11}$/', (string)($d['nin'] ?? ''))) $gaps[] = 'Add your 11-digit NIN';
    if (profile_completion($d) < 80) $gaps[] = 'Complete your profile to at least 80%';
    return $gaps;
}

/**
 * List a driver automatically as soon as everything required is filled in (no admin
 * approval needed). Only moves 'pending' to 'approved': rejected or suspended drivers stay
 * as they are, and admins can still suspend anyone.
 */
function auto_list_driver($conn, $driver_id): bool {
    if (!$conn || !$driver_id) return false;
    $id = (int)$driver_id;
    $res = @mysqli_query($conn, "SELECT * FROM drivers WHERE id=$id LIMIT 1");
    if (!$res || !($d = mysqli_fetch_assoc($res))) return false;
    if (($d['status'] ?? '') !== 'pending' || ($d['incident_status'] ?? '') === 'Suspended') return false;
    if (driver_listing_gaps($d)) return false;
    @mysqli_query($conn, "UPDATE drivers SET status='approved' WHERE id=$id AND status='pending'");
    if (mysqli_affected_rows($conn) < 1) return false;
    if (function_exists('send_notification')) {
        send_notification($conn, $id, 'driver', 'profile_approved', "You're live on SpringHire!",
            'Your profile is complete, so employers can now find you and contact you.', 'driver-dashboard.php');
    }
    if (function_exists('audit_log')) audit_log($conn, 'driver_auto_listed', 'Driver #' . $id . ' listed automatically (profile complete)');
    return true;
}

// Featured still active (no expiry or future expiry)
function is_featured_active($driver) {
    if (empty($driver['featured'])) return false;
    if (empty($driver['featured_expires'])) return true;
    return strtotime($driver['featured_expires']) >= strtotime(date('Y-m-d'));
}

// Notify admin via PHP mail()
function notify_admin($subject, $html_body) {
    return send_email(ADMIN_EMAIL, $subject, email_template($subject, $html_body));
}

// ─── Employer helpers ────────────────────────────────────────────
function employer_logged_in() {
    return !empty($_SESSION['employer_id']);
}
function employer_session() {
    return [
        'id' => $_SESSION['employer_id'] ?? 0,
        'company' => $_SESSION['employer_company'] ?? '',
        'name' => $_SESSION['employer_name'] ?? '',
        'email' => $_SESSION['employer_email'] ?? '',
        'plan' => $_SESSION['employer_plan'] ?? 'free',
        'verified' => !empty($_SESSION['employer_verified']),
    ];
}
function employer_plan_label($plan) {
    $map = [
        'free' => 'Free',
        'pay_as_you_go' => 'Pay As You Go',
        'unlimited' => 'Unlimited Monthly',
        'enterprise' => 'Enterprise',
    ];
    return $map[$plan] ?? ucfirst($plan);
}
function employer_available_unlocks($conn, $employer_id) {
    if (!$conn) return ['unlimited'=>true,'count'=>999];
    $eid = (int)$employer_id;
    $q = @mysqli_query($conn, "SELECT plan, verified_employer FROM employers WHERE id=$eid LIMIT 1");
    if (!$q || !($r = mysqli_fetch_assoc($q))) return ['unlimited'=>false,'count'=>0];
    if (in_array($r['plan'], ['unlimited','enterprise'])) {
        return ['unlimited'=>true,'count'=>999,'plan'=>$r['plan'],'verified'=>(int)$r['verified_employer']];
    }
    // Free / Pay As You Go: no free unlocks, must pay per unlock
    $is_pay = $r['plan'] === 'pay_as_you_go';
    return ['unlimited'=>false,'count'=>0,'used'=>0,'is_pay'=>$is_pay,'plan'=>$r['plan'],'verified'=>(int)$r['verified_employer']];
}
function employer_saved_count($conn, $employer_id) {
    if (!$conn) return 0;
    $q = @mysqli_query($conn, "SELECT COUNT(*) as c FROM saved_drivers WHERE employer_id=".(int)$employer_id);
    return $q ? (int)mysqli_fetch_assoc($q)['c'] : 0;
}
function employer_is_saved($conn, $employer_id, $driver_id) {
    if (!$conn) return false;
    $q = @mysqli_query($conn, "SELECT id FROM saved_drivers WHERE employer_id=".(int)$employer_id." AND driver_id=".(int)$driver_id." LIMIT 1");
    return $q && mysqli_num_rows($q) > 0;
}
function employer_is_unlocked($conn, $employer_id, $driver_id) {
    if (!$conn) return false;
    $eid = (int)$employer_id;
    $did = (int)$driver_id;
    // Already unlocked this driver before? Always allow viewing that driver.
    $q2 = @mysqli_query($conn, "SELECT id FROM contact_unlocks WHERE employer_id=$eid AND driver_id=$did AND payment_status IN ('paid','unlocked') LIMIT 1");
    if ($q2 && mysqli_num_rows($q2) > 0) return true;
    // Active Unlimited Monthly or Enterprise subscription unlocks every driver
    if (employer_has_active_unlimited($conn, $eid) || employer_has_active_enterprise($conn, $eid)) {
        return true;
    }
    return false;
}

// Subscription helpers for Unlimited Monthly workflow
function employer_subscription_info($conn, $employer_id) {
    $default = [
        'status' => 'EXPIRED',
        'type' => 'FREE',
        'expiry_date' => null,
        'days_remaining' => 0,
        'active' => false,
    ];
    if (!$conn || !$employer_id) return $default;
    $eid = (int)$employer_id;
    $q = @mysqli_query($conn, "SELECT subscription_status, subscription_type, expiry_date, plan FROM employers WHERE id=$eid LIMIT 1");
    if (!$q || !($r = mysqli_fetch_assoc($q))) return $default;

    $status = strtoupper($r['subscription_status'] ?? 'EXPIRED');
    $type = strtoupper($r['subscription_type'] ?? 'FREE');
    $expiry = $r['expiry_date'] ?? null;
    $plan = $r['plan'] ?? 'free';

    // Fallback: legacy unlimited plan without subscription fields is treated as active for 30 days from now
    // so the patch does not break existing unlimited employers until they explicitly renew.
    if ($type === 'FREE' && in_array($plan, ['unlimited','enterprise'])) {
        $type = $plan === 'unlimited' ? 'UNLIMITED_MONTHLY' : 'ENTERPRISE';
        $status = 'ACTIVE';
        $expiry = date('Y-m-d H:i:s', strtotime('+30 days'));
    }

    $active = ($status === 'ACTIVE' && $expiry && strtotime($expiry) > time());
    $days = $expiry ? max(0, (int)floor((strtotime($expiry) - time()) / 86400)) : 0;

    return [
        'status' => $status,
        'type' => $type,
        'expiry_date' => $expiry,
        'days_remaining' => $days,
        'active' => $active,
    ];
}

function employer_has_active_unlimited($conn, $employer_id) {
    $info = employer_subscription_info($conn, $employer_id);
    return $info['active'] && $info['type'] === 'UNLIMITED_MONTHLY';
}

function employer_has_active_enterprise($conn, $employer_id) {
    $info = employer_subscription_info($conn, $employer_id);
    return $info['active'] && $info['type'] === 'ENTERPRISE';
}

function employer_create_unlimited_unlock($conn, $employer, $driver_id) {
    if (!$conn || empty($employer) || empty($driver_id)) return false;
    $eid = (int)$employer['id'];
    $did = (int)$driver_id;
    // Prevent duplicate unlock record for this driver
    $q = @mysqli_query($conn, "SELECT id FROM contact_unlocks WHERE employer_id=$eid AND driver_id=$did AND payment_status IN ('paid','unlocked') LIMIT 1");
    if ($q && mysqli_num_rows($q) > 0) return true;

    $ref = 'UNLIMITED_'.time().rand(100,999);
    $stmt = mysqli_prepare($conn, "INSERT INTO contact_unlocks (driver_id, employer_id, employer_name, employer_email, employer_phone, amount, payment_type, payment_status, payment_ref, unlock_method) VALUES (?, ?, ?, ?, ?, 0.00, 'unlock', 'unlocked', ?, 'unlimited_monthly')");
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, "iissss", $did, $eid, $employer['company_name'], $employer['email'], $employer['phone'], $ref);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    if ($ok) {
        @mysqli_query($conn, "UPDATE drivers SET unlock_count = unlock_count + 1 WHERE id=$did");
    }
    return $ok;
}

function employer_unlocks_this_month($conn, $employer_id) {
    if (!$conn || !$employer_id) return 0;
    $eid = (int)$employer_id;
    $start = date('Y-m-01 00:00:00');
    $end = date('Y-m-t 23:59:59');
    $q = @mysqli_query($conn, "SELECT COUNT(*) as c FROM contact_unlocks WHERE employer_id=$eid AND unlock_method='unlimited_monthly' AND created_at BETWEEN '$start' AND '$end'");
    return $q ? (int)mysqli_fetch_assoc($q)['c'] : 0;
}

// Get all employer dashboard stats in a single query - optimized for performance
function get_employer_dashboard_stats($conn, $employer_id) {
    if (!$conn || !$employer_id) {
        return [
            'saved_count' => 0,
            'unlocks_this_month' => 0,
        ];
    }
    $eid = (int)$employer_id;
    $start = date('Y-m-01 00:00:00');
    $end = date('Y-m-t 23:59:59');
    $q = @mysqli_query($conn, "SELECT
        (SELECT COUNT(*) FROM saved_drivers WHERE employer_id=$eid) as saved_count,
        (SELECT COUNT(*) FROM contact_unlocks WHERE employer_id=$eid AND unlock_method='unlimited_monthly' AND created_at BETWEEN '$start' AND '$end') as unlocks_this_month");
    if ($q && ($r = mysqli_fetch_assoc($q))) {
        return [
            'saved_count' => (int)($r['saved_count'] ?? 0),
            'unlocks_this_month' => (int)($r['unlocks_this_month'] ?? 0),
        ];
    }
    return [
        'saved_count' => 0,
        'unlocks_this_month' => 0,
    ];
}

function employer_profile_completion($employer) {
    $fields = ['company_name','contact_person','email','phone','state','company_logo','company_type'];
    $filled = 0;
    foreach ($fields as $f) if (!empty($employer[$f])) $filled++;
    return (int)round(($filled / count($fields)) * 100);
}

// ─── Paystack helpers (cPanel-friendly, no Composer) ─────────────
// Paystack currency (admin setting overrides config default)
function paystack_currency() {
    global $conn;
    $v = '';
    if (isset($conn) && $conn && function_exists('get_setting')) {
        try { $v = strtoupper(trim((string)get_setting($conn, 'paystack_currency', ''))); } catch (Throwable $e) { $v = ''; }
    }
    if ($v === '' && defined('PAYSTACK_CURRENCY')) { $v = strtoupper(trim((string)PAYSTACK_CURRENCY)); }
    return $v !== '' ? $v : 'NGN';
}
// Mode of a key: 'live', 'test' or '' (unknown)
function paystack_key_mode($key) {
    if (preg_match('/^(sk|pk)_(live|test)_/', (string)$key, $m)) return $m[2];
    return '';
}
// Live API check of the currently effective secret key. Returns [bool ok, string message].
function paystack_test_connection() {
    $sk = paystack_secret_key();
    if ($sk === '') return [false, 'No secret key is set.'];
    if (!function_exists('curl_init')) return [false, 'cURL is not available on this server.'];
    $ch = curl_init('https://api.paystack.co/bank?perPage=1');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $sk, 'Cache-Control: no-cache']]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) return [false, 'Could not reach Paystack: ' . $err];
    $j = json_decode($body, true);
    if ($code === 200 && !empty($j['status'])) return [true, 'Connected to Paystack. The secret key is valid (' . strtoupper(paystack_key_mode($sk) ?: 'unknown') . ' mode).'];
    $m = is_array($j) && !empty($j['message']) ? $j['message'] : ('HTTP ' . $code);
    return [false, 'Paystack rejected the key: ' . $m];
}

// Paystack keys: admin-saved settings (Admin > Settings) override config.php defaults
function paystack_setting_key($name, $const) {
    global $conn;
    $v = '';
    if (isset($conn) && $conn && function_exists('get_setting')) {
        try { $v = trim((string)get_setting($conn, $name, '')); } catch (Throwable $e) { $v = ''; }
    }
    if ($v === '' && defined($const)) { $v = trim((string)constant($const)); }
    return $v;
}
function paystack_secret_key() { return paystack_setting_key('paystack_secret_key', 'PAYSTACK_SECRET_KEY'); }
function paystack_public_key() { return paystack_setting_key('paystack_public_key', 'PAYSTACK_PUBLIC_KEY'); }

function paystack_enabled() {
    // In dev/test mode, Paystack is never called even if keys are present.
    if (is_dev_payment_mode()) return false;
    return paystack_secret_key() !== '' && paystack_public_key() !== '';
}

// Development / Local payment simulation mode
// Returns true when APP_ENV=local OR PAYMENT_MODE=test.
// While true, NO real Paystack HTTP calls are ever made.
function is_dev_payment_mode() {
    $env = defined('APP_ENV') ? strtolower((string)APP_ENV) : 'production';
    $mode = defined('PAYMENT_MODE') ? strtolower((string)PAYMENT_MODE) : 'live';
    if ($env === 'local' || $env === 'dev' || $env === 'development') return true;
    if ($mode === 'test' || $mode === 'simulate' || $mode === 'simulation') return true;
    return false;
}

// Initialize Paystack transaction — returns authorization_url or false
function paystack_initialize($email, $amount_naira, $reference, $callback_url, $metadata = []) {
    if (!paystack_enabled()) return false;
    $amount_kobo = (int)round($amount_naira * 100); // Paystack uses kobo
    $payload = [
        'email' => $email,
        'amount' => $amount_kobo,
        'currency' => defined('PAYSTACK_CURRENCY') ? paystack_currency() : 'NGN',
        'reference' => $reference,
        'callback_url' => $callback_url,
        'metadata' => $metadata,
    ];
    $ch = curl_init('https://api.paystack.co/transaction/initialize');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . paystack_secret_key(),
            'Content-Type: application/json',
            'Cache-Control: no-cache',
        ],
        CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($err || !$response) return false;
    $data = json_decode($response, true);
    if (!empty($data['status']) && !empty($data['data']['authorization_url'])) {
        return $data['data']; // authorization_url, access_code, reference
    }
    return false;
}

// Verify Paystack transaction by reference — returns data array or false
function paystack_verify($reference) {
    if (!paystack_enabled() || !$reference) return false;
    $ch = curl_init('https://api.paystack.co/transaction/verify/' . rawurlencode($reference));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . paystack_secret_key(),
            'Cache-Control: no-cache',
        ],
        CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($err || !$response) return false;
    $data = json_decode($response, true);
    if (!empty($data['status']) && !empty($data['data']['status']) && $data['data']['status'] === 'success') {
        return $data['data'];
    }
    return false;
}

// Payment record helpers — statuses: pending, paid, failed, cancelled, unlocked
function create_payment_record($conn, $employer_id, $plan, $amount, $type='unlock') {
    if (!$conn) return ['ref'=>'SH'.time().rand(100,999)];
    $ref = 'SH'.time().rand(100,999);
    if ($type === 'employer_plan') {
        $stmt = mysqli_prepare($conn, "INSERT INTO employer_payments (employer_id, plan, amount, payment_status, payment_ref) VALUES (?, ?, ?, 'pending', ?)");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "isds", $employer_id, $plan, $amount, $ref);
            mysqli_stmt_execute($stmt);
            $id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            return ['id'=>$id,'ref'=>$ref];
        }
    }
    return ['ref'=>$ref];
}
function mark_payment_paid($conn, $ref, $paystack_ref='') {
    if (!$conn) return false;
    $safe_ref = mysqli_real_escape_string($conn, $ref);
    $ps = $paystack_ref ? "'".mysqli_real_escape_string($conn,$paystack_ref)."'" : "NULL";
    @mysqli_query($conn, "UPDATE employer_payments SET payment_status='paid', paystack_ref=$ps WHERE payment_ref='$safe_ref'");
    @mysqli_query($conn, "UPDATE employer_payments SET payment_status='unlocked' WHERE payment_ref='$safe_ref'");
    @mysqli_query($conn, "UPDATE contact_unlocks SET payment_status='paid', paystack_ref=$ps WHERE payment_ref='$safe_ref'");
    @mysqli_query($conn, "UPDATE contact_unlocks SET payment_status='unlocked' WHERE payment_ref='$safe_ref'");
    return true;
}
// After Paystack verify: mark paid/unlocked and apply benefits
function verify_paystack_and_unlock($conn, $ref) {
    $data = paystack_verify($ref);
    if (!$data) return false;
    mark_payment_paid($conn, $ref, $data['reference'] ?? $ref);
    return $data;
}

// WhatsApp click-to-chat URL (site support)
function whatsapp_url($message = null) {
    $num = defined('WHATSAPP_NUMBER') ? WHATSAPP_NUMBER : '2348081234567';
    $msg = $message !== null ? $message : (defined('WHATSAPP_MESSAGE') ? WHATSAPP_MESSAGE : 'Hello SpringHire');
    return 'https://wa.me/'.$num.'?text='.rawurlencode($msg);
}

// WhatsApp click-to-chat URL for a specific number (driver, employer, support)
function whatsapp_chat($number, $message = null) {
    $num = preg_replace('/[^0-9]/', '', (string)$number);
    if (empty($num)) return '#';
    $msg = $message !== null ? $message : 'Hello, I found you on SpringHire and would like to connect.';
    return 'https://wa.me/'.$num.'?text='.rawurlencode($msg);
}
function send_employer_register_email($to, $company) {
    send_email($to, 'Welcome to SpringHire', email_template('Welcome employer', '<p>Hi '.sanitize($company).',</p><p>Your employer account is ready. 1 free contact unlock included.</p>'));
    notify_admin('New Employer Registration', '<p>'.sanitize($company).' registered.</p>');
}
function send_unlock_email($to, $company, $driver_name, $phone, $email) {
    send_email($to, 'Contact Unlocked — '.sanitize($driver_name), email_template('Contact Unlocked',
        '<p>Hi '.sanitize($company).',</p><p>Contact for <strong>'.sanitize($driver_name).'</strong></p><p>Phone: '.sanitize($phone).'<br>Email: '.sanitize($email).'</p>'));
}
function send_plan_upgraded_email($to, $company, $plan) {
    send_email($to, 'Plan Upgraded — '.sanitize($plan), email_template('Plan upgraded', '<p>Hi '.sanitize($company).',</p><p>Your plan is now <strong>'.sanitize(employer_plan_label($plan)).'</strong>.</p>'));
}

// ─── Driver helpers ────────────────────────────────────────────
function driver_logged_in() {
    return !empty($_SESSION['driver_id']);
}
function driver_session() {
    return [
        'id' => $_SESSION['driver_id'] ?? 0,
        'name' => $_SESSION['driver_name'] ?? '',
        'email' => $_SESSION['driver_email'] ?? '',
        'phone' => $_SESSION['driver_phone'] ?? '',
    ];
}
function driver_profile_views($conn, $driver_id) {
    if (!$conn || !$driver_id) return 0;
    $q = @mysqli_query($conn, "SELECT profile_views FROM drivers WHERE id=" . (int)$driver_id . " LIMIT 1");
    if ($q && $r = mysqli_fetch_assoc($q)) return (int)($r['profile_views'] ?? 0);
    return 0;
}
function driver_unlock_count($conn, $driver_id) {
    if (!$conn || !$driver_id) return 0;
    $q = @mysqli_query($conn, "SELECT COUNT(*) as c FROM contact_unlocks WHERE driver_id=" . (int)$driver_id . " AND payment_status IN ('paid','unlocked')");
    if ($q && $r = mysqli_fetch_assoc($q)) return (int)($r['c'] ?? 0);
    return 0;
}
function driver_saved_count($conn, $driver_id) {
    if (!$conn || !$driver_id) return 0;
    $q = @mysqli_query($conn, "SELECT COUNT(*) as c FROM saved_drivers WHERE driver_id=" . (int)$driver_id);
    if ($q && $r = mysqli_fetch_assoc($q)) return (int)($r['c'] ?? 0);
    return 0;
}
function driver_recent_unlocks($conn, $driver_id, $limit = 10) {
    if (!$conn || !$driver_id) return [];
    $res = @mysqli_query($conn, "SELECT cu.*, e.company_name, e.contact_person, e.email as employer_email FROM contact_unlocks cu LEFT JOIN employers e ON e.id=cu.employer_id WHERE cu.driver_id=" . (int)$driver_id . " AND cu.payment_status IN ('paid','unlocked') ORDER BY cu.created_at DESC LIMIT " . (int)$limit);
    $rows = [];
    if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
    return $rows;
}
function driver_recent_reviews($conn, $driver_id, $limit = 10) {
    if (!$conn || !$driver_id) return [];
    $res = @mysqli_query($conn, "SELECT * FROM reviews WHERE driver_id=" . (int)$driver_id . " AND status='approved' ORDER BY created_at DESC LIMIT " . (int)$limit);
    $rows = [];
    if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
    return $rows;
}

// Driver document / verification status (which docs have been uploaded)
function driver_verification_status($driver) {
    $docs = [
        'passport_photo' => ['label' => 'Profile Photo / Passport', 'value' => $driver['passport_photo'] ?? ''],
        'drivers_licence'=> ['label' => 'Driver License',           'value' => $driver['drivers_licence'] ?? ''],
        'utility_bill'   => ['label' => 'Utility Bill',             'value' => $driver['utility_bill'] ?? ''],
        'selfie'         => ['label' => 'Selfie',                   'value' => $driver['selfie'] ?? ''],
        'nin'            => ['label' => 'NIN',                      'value' => $driver['nin'] ?? ''],
    ];
    $uploaded = 0; $total = count($docs);
    $missing = [];
    foreach ($docs as $key => $info) {
        if (!empty($info['value'])) { $uploaded++; }
        else { $missing[] = $info['label']; }
    }
    $pct = $total > 0 ? (int)round(($uploaded / $total) * 100) : 0;
    $is_verified = ($uploaded === $total);
    $status = 'unverified';
    if ($uploaded === 0) $status = 'unverified';
    elseif ($is_verified) $status = 'verified';
    elseif ($uploaded >= 3) $status = 'partial';
    else $status = 'incomplete';
    return [
        'docs' => $docs,
        'uploaded' => $uploaded,
        'total' => $total,
        'pct' => $pct,
        'missing' => $missing,
        'is_verified' => $is_verified,
        'status' => $status,
    ];
}

// Driver subscription display (FREE / Verified+)
function driver_subscription_info($driver) {
    $is_verified_plus = !empty($driver['verified_plus']);
    $is_featured = !empty($driver['featured']);
    $expiry = !empty($driver['featured_expires']) ? $driver['featured_expires'] : null;
    $plan = $is_verified_plus ? 'verified_plus' : 'free';
    $status = $is_verified_plus ? 'ACTIVE' : 'INACTIVE';
    if ($is_verified_plus && $expiry && strtotime($expiry) < time()) {
        $status = 'EXPIRED';
    }
    return [
        'plan' => $plan,
        'status' => $status,
        'expiry_date' => $expiry,
        'verified_plus' => $is_verified_plus,
        'featured' => $is_featured,
    ];
}

// Driver payment history (from contact_unlocks where payment_type='verified_plus' + dedicated driver_payments table)
function driver_payment_history($conn, $driver_id, $limit = 50) {
    if (!$conn || !$driver_id) return [];
    $did = (int)$driver_id;
    $rows = [];

    // 1) Verified+ purchases are stored in contact_unlocks with payment_type='verified_plus'
    $res = @mysqli_query($conn, "SELECT 'verified_plus' AS source, id, amount, payment_status, payment_ref, paystack_ref, created_at
        FROM contact_unlocks WHERE driver_id=$did AND payment_type='verified_plus'
        ORDER BY created_at DESC LIMIT " . (int)$limit);
    if ($res) while ($r = mysqli_fetch_assoc($res)) {
        $r['plan'] = 'Verified+';
        $rows[] = $r;
    }

    // 2) Generic driver_payments table (if it exists) — keeps a clean history independent of unlocks
    $check = @mysqli_query($conn, "SHOW TABLES LIKE 'driver_payments'");
    if ($check && mysqli_num_rows($check) > 0) {
        $res2 = @mysqli_query($conn, "SELECT 'driver_payments' AS source, id, amount, payment_status, payment_ref, paystack_ref, created_at, plan
            FROM driver_payments WHERE driver_id=$did
            ORDER BY created_at DESC LIMIT " . (int)$limit);
        if ($res2) while ($r = mysqli_fetch_assoc($res2)) $rows[] = $r;
    }

    // Sort newest first
    usort($rows, function($a, $b) {
        return strcmp($b['created_at'] ?? '', $a['created_at'] ?? '');
    });
    return array_slice($rows, 0, $limit);
}

// Recent notifications for the dashboard
function driver_notifications($conn, $driver) {
    $notes = [];
    if (!$driver) return $notes;
    $did = (int)$driver['id'];

    // Profile status
    $status = $driver['status'] ?? 'pending';
    if ($status === 'pending') {
        $notes[] = [
            'icon' => 'fa-hourglass-half',
            'color' => 'info',
            'title' => 'Profile under review',
            'body' => 'Your documents are being reviewed. You will appear in employer search once approved.',
            'link' => 'driver-dashboard.php',
            'time' => 'Now',
        ];
    } elseif ($status === 'rejected') {
        $notes[] = [
            'icon' => 'fa-circle-xmark',
            'color' => 'danger',
            'title' => 'Profile not approved',
            'body' => 'Please update your documents or contact support.',
            'link' => 'driver-verification.php',
            'time' => 'Now',
        ];
    } elseif ($status === 'approved') {
        $notes[] = [
            'icon' => 'fa-circle-check',
            'color' => 'success',
            'title' => 'Profile approved',
            'body' => 'Your profile is live in the marketplace. Keep it updated to attract more employers.',
            'link' => 'driver-dashboard.php',
            'time' => 'Now',
        ];
    }

    // Verification docs
    $ver = driver_verification_status($driver);
    if (!empty($ver['missing']) && count($ver['missing']) > 0) {
        $notes[] = [
            'icon' => 'fa-id-card',
            'color' => 'info',
            'title' => 'Upload missing documents',
            'body' => 'Pending: ' . implode(', ', $ver['missing']),
            'link' => 'driver-verification.php',
            'time' => 'Now',
        ];
    }

    // Verified+ upgrade prompt
    if (empty($driver['verified_plus'])) {
        $notes[] = [
            'icon' => 'fa-badge-check',
            'color' => 'primary',
            'title' => 'Upgrade to Verified+',
            'body' => 'Get higher search ranking and a verified badge — ₦' . number_format(VERIFIED_PLUS_PRICE) . ' launch price.',
            'link' => 'payment.php?type=verified_plus&driver_id=' . $did,
            'time' => 'Now',
        ];
    }

    // Recent unlocks (last 3) and saves (last 2) - combined query
    if ($conn) {
        $res = @mysqli_query($conn, "(SELECT 'unlock' as type, cu.employer_name, cu.created_at, e.company_name
            FROM contact_unlocks cu LEFT JOIN employers e ON e.id=cu.employer_id
            WHERE cu.driver_id=$did AND cu.payment_status IN ('paid','unlocked')
            ORDER BY cu.created_at DESC LIMIT 3)
            UNION ALL
            (SELECT 'save' as type, '' as employer_name, sd.created_at, e.company_name
            FROM saved_drivers sd LEFT JOIN employers e ON e.id=sd.employer_id
            WHERE sd.driver_id=$did ORDER BY sd.created_at DESC LIMIT 2)
            ORDER BY created_at DESC LIMIT 5");
        if ($res) while ($r = mysqli_fetch_assoc($res)) {
            if ($r['type'] === 'unlock') {
                $name = $r['company_name'] ?: ($r['employer_name'] ?: 'An employer');
                $notes[] = [
                    'icon' => 'fa-lock-open',
                    'color' => 'success',
                    'title' => $name . ' unlocked your contact',
                    'body' => 'They can now call or email you directly.',
                    'link' => 'driver-dashboard.php',
                    'time' => substr($r['created_at'], 0, 10),
                ];
            } else {
                $name = $r['company_name'] ?: 'An employer';
                $notes[] = [
                    'icon' => 'fa-bookmark',
                    'color' => 'soft',
                    'title' => $name . ' saved your profile',
                    'body' => 'They may contact you soon.',
                    'link' => 'driver-dashboard.php',
                    'time' => substr($r['created_at'], 0, 10),
                ];
            }
        }
    }

    return $notes;
}

// Driver self-search appearance count (how many times driver appeared in search results)
function driver_search_appearances($conn, $driver_id) {
    // Without analytics tracking we approximate via profile_views.
    return driver_profile_views($conn, $driver_id);
}

// Driver saved-by-employers count
function driver_saved_by_employers($conn, $driver_id) {
    if (!$conn || !$driver_id) return 0;
    $q = @mysqli_query($conn, "SELECT COUNT(*) as c FROM saved_drivers WHERE driver_id=" . (int)$driver_id);
    return $q ? (int)mysqli_fetch_assoc($q)['c'] : 0;
}

// Driver contact unlock count (paid / unlocked)
function driver_contact_unlocks($conn, $driver_id) {
    if (!$conn || !$driver_id) return 0;
    $q = @mysqli_query($conn, "SELECT COUNT(*) as c FROM contact_unlocks WHERE driver_id=" . (int)$driver_id . " AND payment_status IN ('paid','unlocked')");
    return $q ? (int)mysqli_fetch_assoc($q)['c'] : 0;
}

// Get all driver dashboard stats in a single query - optimized for performance
function get_driver_dashboard_stats($conn, $driver_id) {
    if (!$conn || !$driver_id) {
        return [
            'profile_views' => 0,
            'unlock_count' => 0,
            'saved_count' => 0,
            'saved_by_employers' => 0,
            'contact_unlocks' => 0,
            'search_appearances' => 0,
        ];
    }
    $did = (int)$driver_id;
    $q = @mysqli_query($conn, "SELECT
        (SELECT profile_views FROM drivers WHERE id=$did) as profile_views,
        (SELECT COUNT(*) FROM contact_unlocks WHERE driver_id=$did AND payment_status IN ('paid','unlocked')) as unlock_count,
        (SELECT COUNT(*) FROM saved_drivers WHERE driver_id=$did) as saved_count,
        (SELECT COUNT(*) FROM saved_drivers WHERE driver_id=$did) as saved_by_employers,
        (SELECT COUNT(*) FROM contact_unlocks WHERE driver_id=$did AND payment_status IN ('paid','unlocked')) as contact_unlocks,
        (SELECT profile_views FROM drivers WHERE id=$did) as search_appearances");
    if ($q && ($r = mysqli_fetch_assoc($q))) {
        return [
            'profile_views' => (int)($r['profile_views'] ?? 0),
            'unlock_count' => (int)($r['unlock_count'] ?? 0),
            'saved_count' => (int)($r['saved_count'] ?? 0),
            'saved_by_employers' => (int)($r['saved_by_employers'] ?? 0),
            'contact_unlocks' => (int)($r['contact_unlocks'] ?? 0),
            'search_appearances' => (int)($r['search_appearances'] ?? 0),
        ];
    }
    return [
        'profile_views' => 0,
        'unlock_count' => 0,
        'saved_count' => 0,
        'saved_by_employers' => 0,
        'contact_unlocks' => 0,
        'search_appearances' => 0,
    ];
}

// Driver password reset helpers (driver table already has reset_token/reset_expires if added by patch)
function driver_create_reset_token($conn, $email) {
    if (!$conn) return false;
    $safe = mysqli_real_escape_string($conn, $email);
    $q = @mysqli_query($conn, "SELECT id FROM drivers WHERE email='$safe' AND status != 'suspended' LIMIT 1");
    if (!$q || !($r = mysqli_fetch_assoc($q))) return false;
    $id = (int)$r['id'];
    $token = generate_token();
    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
    $safe_t = mysqli_real_escape_string($conn, $token);
    $safe_e = mysqli_real_escape_string($conn, $expires);
    @mysqli_query($conn, "UPDATE drivers SET reset_token='$safe_t', reset_expires='$safe_e' WHERE id=$id");
    return $token;
}
function driver_verify_reset_token($conn, $token) {
    if (!$conn || empty($token)) return false;
    $safe = mysqli_real_escape_string($conn, $token);
    $now = date('Y-m-d H:i:s');
    $q = @mysqli_query($conn, "SELECT id, full_name, email FROM drivers WHERE reset_token='$safe' AND reset_expires > '$now' LIMIT 1");
    if ($q && ($r = mysqli_fetch_assoc($q))) return $r;
    return false;
}
function driver_clear_reset_token($conn, $id) {
    if (!$conn || !$id) return;
    @mysqli_query($conn, "UPDATE drivers SET reset_token=NULL, reset_expires=NULL WHERE id=" . (int)$id);
}
function send_driver_reset_email($to, $name, $token) {
    $url = BASE_URL . '/driver-reset.php?token=' . urlencode($token);
    $body = email_template('Reset your password',
        '<p>Hi ' . sanitize($name) . ',</p>
        <p>We received a request to reset your SpringHire driver password. Click the button below to choose a new one:</p>
        <p style="text-align:center;margin:24px 0">
            <a href="' . $url . '" style="display:inline-block;padding:14px 28px;background:#0F3BFF;color:white;text-decoration:none;border-radius:999px;font-weight:700">Reset Password</a>
        </p>
        <p style="font-size:12px;color:#6B7280">If the button doesn\'t work, copy and paste: ' . $url . '</p>
        <p style="font-size:12px;color:#6B7280">This link expires in 1 hour. If you did not request a reset, ignore this email.</p>'
    );
    return send_email($to, 'Reset your SpringHire password', $body);
}
function send_driver_unlock_notification($driver_email, $driver_name, $employer_name, $company_name) {
    send_email($driver_email, 'Someone is interested in hiring you — SpringHire', email_template('New employer interest',
        '<p>Hi ' . sanitize($driver_name) . ',</p>
        <p>Great news! An employer just unlocked your contact on <strong>SpringHire</strong>.</p>
        <div style="background:#F0FDF4;border:1px solid #BBF7D0;border-radius:10px;padding:14px;margin:16px 0">
            <p style="margin:0;font-size:14px"><strong>' . sanitize($company_name) . '</strong> (' . sanitize($employer_name) . ')</p>
        </div>
        <p style="font-size:13px;color:var(--gray-600)">They can now call or email you directly. Be ready to respond!</p>
        <p style="font-size:12px;color:var(--gray-500)">You can view your dashboard to see all employer activity on your profile.</p>'
    ));
}
function send_driver_save_notification($driver_email, $driver_name, $employer_name, $company_name) {
    send_email($driver_email, 'An employer saved your profile — SpringHire', email_template('Profile saved by employer',
        '<p>Hi ' . sanitize($driver_name) . ',</p>
        <p>An employer just saved your profile on <strong>SpringHire</strong>. They may contact you soon.</p>
        <div style="background:#EFF6FF;border:1px solid #BFDBFE;border-radius:10px;padding:14px;margin:16px 0">
            <p style="margin:0;font-size:14px"><strong>' . sanitize($company_name) . '</strong> (' . sanitize($employer_name) . ')</p>
        </div>
        <p style="font-size:13px;color:var(--gray-600)">Keep your profile updated to make the best impression.</p>'
    ));
}
function send_driver_review_notification($driver_email, $driver_name, $employer_name, $company_name, $rating) {
    $stars = str_repeat('★', (int)$rating) . str_repeat('☆', 5 - (int)$rating);
    send_email($driver_email, 'You received a new review — SpringHire', email_template('New review received',
        '<p>Hi ' . sanitize($driver_name) . ',</p>
        <p>You received a new review from an employer on <strong>SpringHire</strong>.</p>
        <div style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;padding:14px;margin:16px 0;text-align:center">
            <p style="margin:0;font-size:24px;color:#D97706">' . $stars . '</p>
            <p style="margin:4px 0 0;font-size:13px"><strong>' . sanitize($company_name) . '</strong> (' . sanitize($employer_name) . ')</p>
        </div>
        <p style="font-size:13px;color:var(--gray-600)">This review is now visible on your public profile.</p>'
    ));
}
?>