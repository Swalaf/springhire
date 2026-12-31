<?php
/**
 * "Continue with Google" for drivers and employers.
 *
 * Settings come from the server environment (set in the PHP-FPM pool), never from code:
 *   GOOGLE_CLIENT_ID      OAuth client ID from Google Cloud Console
 *   GOOGLE_CLIENT_SECRET  its secret
 * When either is missing the buttons are hidden and google-login.php refuses to run.
 *
 * Flow (google-login.php):
 *   1. /google-login?role=driver|employer  -> remember role + random state, send visitor to Google
 *   2. Google sends them back to /google-login?code=...&state=...
 *   3. Swap the code for an ID token, check it with Google, then:
 *        - account already linked to this Google ID     -> log in
 *        - account with the same (Google-verified) email -> link it, log in
 *        - no account                                    -> open the registration form prefilled
 */

const GOOGLE_AUTH_ENDPOINT  = 'https://accounts.google.com/o/oauth2/v2/auth';
const GOOGLE_TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
const GOOGLE_TOKENINFO_ENDPOINT = 'https://oauth2.googleapis.com/tokeninfo';

function google_client_id(): string     { return (string)(getenv('GOOGLE_CLIENT_ID') ?: ''); }
function google_client_secret(): string { return (string)(getenv('GOOGLE_CLIENT_SECRET') ?: ''); }

function google_enabled(): bool {
    return google_client_id() !== '' && google_client_secret() !== '';
}

function google_redirect_uri(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'springhire.ng';
    // Only ever send Google back to our own domain.
    if (!preg_match('/^(www\.)?springhire\.ng$|^localhost(:\d+)?$/', $host)) $host = 'springhire.ng';
    $host = preg_replace('/^www\./', '', $host);
    return $scheme . '://' . $host . '/google-login';
}

/** The "Continue with Google" button. $role is 'driver' or 'employer'. */
function google_button(string $role, string $label = 'Continue with Google', int $next_driver_id = 0): string {
    if (!google_enabled()) return '';
    $url = 'google-login.php?role=' . urlencode($role);
    if ($next_driver_id > 0) $url .= '&next=' . $next_driver_id;
    $g = '<svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>';
    return '<a href="' . htmlspecialchars($url, ENT_QUOTES) . '" class="btn btn-white btn-block google-btn" '
         . 'style="display:flex;align-items:center;justify-content:center;gap:10px;border:1px solid var(--gray-200,#e5e7eb);font-weight:600">'
         . $g . '<span>' . htmlspecialchars($label, ENT_QUOTES) . '</span></a>';
}

/** "or" divider shown between the Google button and the email form. */
function google_divider(): string {
    if (!google_enabled()) return '';
    return '<div style="display:flex;align-items:center;gap:10px;margin:16px 0;color:var(--gray-400,#9ca3af);font-size:12px">'
         . '<span style="flex:1;height:1px;background:var(--gray-200,#e5e7eb)"></span>or'
         . '<span style="flex:1;height:1px;background:var(--gray-200,#e5e7eb)"></span></div>';
}

/** Google details waiting to be used by a registration form, or null. */
function google_signup_pending(string $role): ?array {
    $g = $_SESSION['google_signup'] ?? null;
    if (!is_array($g) || ($g['role'] ?? '') !== $role) return null;
    if (time() - (int)($g['at'] ?? 0) > 3600) { unset($_SESSION['google_signup']); return null; }
    return $g;
}

/**
 * After a registration form created an account: if it was started with Google and the
 * email was not changed, link the Google ID to the new account.
 */
function google_link_new_account($conn, string $role, int $id, string $email): void {
    $g = google_signup_pending($role);
    if (!$g || !$conn || $id <= 0) return;
    if (strcasecmp(trim($email), $g['email']) !== 0) return;
    $table = $role === 'driver' ? 'drivers' : 'employers';
    $stmt = mysqli_prepare($conn, "UPDATE `$table` SET google_id=?, email_verified=1 WHERE id=? AND google_id IS NULL");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'si', $g['sub'], $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    unset($_SESSION['google_signup']);
}

/** POST form-encoded data, return decoded JSON or null. */
function google_http_post(string $url, array $fields): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) return null;
    $j = json_decode($body, true);
    return is_array($j) ? $j : null;
}

function google_http_get(string $url): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) return null;
    $j = json_decode($body, true);
    return is_array($j) ? $j : null;
}

/**
 * Swap the authorization code for the visitor's verified Google profile.
 * Returns ['sub','email','name'] or null if anything does not check out.
 */
function google_fetch_profile(string $code, string $nonce): ?array {
    $tok = google_http_post(GOOGLE_TOKEN_ENDPOINT, [
        'code' => $code,
        'client_id' => google_client_id(),
        'client_secret' => google_client_secret(),
        'redirect_uri' => google_redirect_uri(),
        'grant_type' => 'authorization_code',
    ]);
    if (!$tok || empty($tok['id_token'])) return null;

    // Let Google validate the token's signature and expiry, then check it is meant for us.
    $info = google_http_get(GOOGLE_TOKENINFO_ENDPOINT . '?id_token=' . urlencode($tok['id_token']));
    if (!$info) return null;
    if (($info['aud'] ?? '') !== google_client_id()) return null;
    if (!in_array($info['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) return null;
    if ((int)($info['exp'] ?? 0) < time()) return null;
    if (!hash_equals($nonce, (string)($info['nonce'] ?? ''))) return null;
    $verified = $info['email_verified'] ?? false;
    if (!($verified === true || $verified === 'true')) return null;
    if (empty($info['sub']) || empty($info['email'])) return null;

    return [
        'sub' => (string)$info['sub'],
        'email' => strtolower(trim((string)$info['email'])),
        'name' => trim((string)($info['name'] ?? '')),
    ];
}
