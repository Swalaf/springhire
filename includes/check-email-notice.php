<?php
/**
 * "We've sent you an email — check Spam too" box, with a small picture of an email app
 * so people who rarely use email know where to look.
 *
 *   echo sh_check_email_notice('Reset your SpringHire password');
 *   echo sh_check_email_notice('Welcome to SpringHire', $email, 'compact');
 */
function sh_check_email_notice(string $subject, string $email = '', string $variant = 'full'): string {
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $from = 'noreply@springhire.ng';
    $sentTo = $email !== '' ? ' to <strong>' . $e($email) . '</strong>' : '';
    $wa = function_exists('whatsapp_url') ? whatsapp_url("Hello SpringHire, I didn't receive the email \"$subject\".") : '#';

    // Picture: a phone email app with the Spam folder highlighted and an arrow pointing at it.
    $svg = '
<svg viewBox="0 0 260 200" width="100%" style="max-width:260px;display:block;margin:0 auto" role="img" aria-label="Open your email app, look in Inbox, then in the Spam or Junk folder">
  <rect x="58" y="6" width="144" height="188" rx="18" fill="var(--gray-100,#f3f4f6)" stroke="var(--gray-300,#d1d5db)" stroke-width="2"/>
  <rect x="66" y="22" width="128" height="164" rx="8" fill="#fff" stroke="var(--gray-200,#e5e7eb)"/>
  <text x="76" y="40" font-size="11" font-weight="700" fill="#111827" font-family="Inter,Arial,sans-serif">Mail</text>
  <rect x="72" y="48" width="116" height="22" rx="5" fill="#eef2ff"/>
  <text x="80" y="63" font-size="10" fill="#4338ca" font-family="Inter,Arial,sans-serif">📥 Inbox</text>
  <text x="80" y="87" font-size="10" fill="#6b7280" font-family="Inter,Arial,sans-serif">🏷️ Promotions</text>
  <rect x="72" y="96" width="116" height="24" rx="5" fill="#fef3c7" stroke="#f59e0b" stroke-width="2"/>
  <text x="80" y="112" font-size="10" font-weight="700" fill="#92400e" font-family="Inter,Arial,sans-serif">⚠️ Spam / Junk</text>
  <circle cx="176" cy="108" r="8" fill="#ef4444"/><text x="176" y="112" font-size="9" fill="#fff" text-anchor="middle" font-family="Inter,Arial,sans-serif">1</text>
  <rect x="72" y="130" width="116" height="40" rx="5" fill="#fff" stroke="var(--gray-200,#e5e7eb)"/>
  <text x="78" y="145" font-size="8.5" font-weight="700" fill="#111827" font-family="Inter,Arial,sans-serif">SpringHire</text>
  <text x="78" y="157" font-size="8" fill="#6b7280" font-family="Inter,Arial,sans-serif">' . $e(mb_strimwidth($subject, 0, 17, '…')) . '</text>
  <rect x="140" y="152" width="44" height="13" rx="6" fill="#16a34a"/><text x="162" y="161" font-size="7.5" fill="#fff" text-anchor="middle" font-family="Inter,Arial,sans-serif">Not spam</text>
  <path d="M232 70 C 222 90, 210 100, 196 106" stroke="#ef4444" stroke-width="3" fill="none" stroke-linecap="round"/>
  <path d="M196 106 l9 -9 M196 106 l12 2" stroke="#ef4444" stroke-width="3" fill="none" stroke-linecap="round"/>
  <text x="214" y="58" font-size="10" font-weight="700" fill="#ef4444" font-family="Inter,Arial,sans-serif">Look</text>
  <text x="214" y="70" font-size="10" font-weight="700" fill="#ef4444" font-family="Inter,Arial,sans-serif">here</text>
</svg>';

    $steps = '
  <ol style="margin:12px 0 0;padding-left:20px;display:grid;gap:6px;font-size:13px;color:var(--gray-700,#374151);text-align:left">
    <li>Open your email app (Gmail, Yahoo, Outlook…) and look in your <strong>Inbox</strong>.</li>
    <li>Not there? Open the <strong>Spam</strong> or <strong>Junk</strong> folder. In Gmail, also check <strong>Promotions</strong>.</li>
    <li>Found it in Spam? Open it and tap <strong>“Not spam”</strong> (or <strong>“Report not spam”</strong> / <strong>“Move to Inbox”</strong>).</li>
    <li>To make sure our next emails reach your Inbox, add <strong>' . $from . '</strong> to your <strong>contacts</strong>.</li>
  </ol>
  <p style="margin:10px 0 0;font-size:12px;color:var(--gray-500,#6b7280);text-align:left">Look for an email from <strong>' . $from . '</strong> titled <strong>“' . $e($subject) . '”</strong>. It can take up to 5 minutes. Still nothing? <a href="' . $e($wa) . '" target="_blank" rel="noopener" style="color:var(--primary);font-weight:600">Message us on WhatsApp</a>.</p>';

    if ($variant === 'compact') {
        return '<details class="check-email-notice" style="margin-top:10px;text-align:left">'
             . '<summary style="cursor:pointer;font-size:13px;font-weight:600;color:var(--primary)"><i class="fa-solid fa-envelope-open-text"></i> We emailed you' . $sentTo . '. Can’t find it? Check your Spam folder</summary>'
             . '<div style="margin-top:10px">' . $svg . $steps . '</div></details>';
    }

    return '<div class="check-email-notice" style="border:1px solid #fde68a;background:#fffbeb;border-radius:14px;padding:16px;margin:14px 0;text-align:left">'
         . '<div style="display:flex;gap:10px;align-items:flex-start;margin-bottom:10px">'
         . '<i class="fa-solid fa-envelope-circle-check" style="font-size:22px;color:#d97706;margin-top:2px"></i>'
         . '<div><strong style="font-size:14px;color:#92400e">Check your email' . ($sentTo !== '' ? '' : '') . '</strong>'
         . '<div style="font-size:13px;color:#92400e">We’ve sent you an email' . $sentTo . '. If you don’t see it, it may be in your <strong>Spam</strong> or <strong>Junk</strong> folder.</div></div></div>'
         . $svg . $steps . '</div>';
}
