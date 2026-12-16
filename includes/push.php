<?php
/**
 * Web push for SpringHire (free, standard Web Push with VAPID keys — same approach as SwiftKudi).
 * Library: minishlink/web-push in /var/www/springhire-vendor (outside the web root).
 * Keys: VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY / VAPID_SUBJECT from the PHP pool (web) or
 * /etc/cron.d/springhire (cron). With no keys, everything here quietly does nothing.
 */

const PUSH_DAILY_CAP = 3;            // job alerts per subscription per day
const PUSH_VENDOR = '/var/www/springhire-vendor/vendor/autoload.php';

function push_public_key(): string { return (string)(getenv('VAPID_PUBLIC_KEY') ?: ''); }

function push_enabled(): bool {
    return push_public_key() !== '' && getenv('VAPID_PRIVATE_KEY') && is_file(PUSH_VENDOR);
}

/** Send one push. Returns true on success, false on failure, null when the subscription is gone. */
function push_send(array $sub, array $payload): ?bool {
    if (!push_enabled()) return false;
    require_once PUSH_VENDOR;
    static $wp = null;
    if ($wp === null) {
        $wp = new \Minishlink\WebPush\WebPush(['VAPID' => [
            'subject' => getenv('VAPID_SUBJECT') ?: 'mailto:support@springhire.ng',
            'publicKey' => push_public_key(),
            'privateKey' => getenv('VAPID_PRIVATE_KEY'),
        ]], ['TTL' => 6 * 3600, 'urgency' => 'normal'], 15);
        $wp->setReuseVAPIDHeaders(true);
    }
    try {
        $subscription = \Minishlink\WebPush\Subscription::create([
            'endpoint' => $sub['endpoint'],
            'publicKey' => $sub['p256dh'],
            'authToken' => $sub['auth'],
            'contentEncoding' => $sub['content_encoding'] ?: 'aes128gcm',
        ]);
        $payload += ['icon' => '/images/favicon-192.png', 'badge' => '/images/favicon-192.png'];
        $report = $wp->sendOneNotification($subscription, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($report->isSuccess()) return true;
        return $report->isSubscriptionExpired() ? null : false;
    } catch (\Throwable $e) {
        return false;
    }
}

/** Remove a subscription the browser has dropped. */
function push_forget($conn, int $id): void {
    @mysqli_query($conn, 'DELETE FROM push_subscriptions WHERE id=' . $id);
}

/** Push to every device of one driver/employer (e.g. "new applicant", "you were shortlisted"). */
function push_to_user($conn, string $type, int $uid, string $title, string $body, string $url): int {
    if (!$conn || !push_enabled() || $uid <= 0) return 0;
    $t = $type === 'employer' ? 'employer' : 'driver';
    $r = @mysqli_query($conn, "SELECT * FROM push_subscriptions WHERE user_type='$t' AND user_id=$uid");
    $n = 0;
    if ($r) while ($s = mysqli_fetch_assoc($r)) {
        $ok = push_send($s, ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => 'sh-' . $t . '-' . $uid . '-' . time()]);
        if ($ok === null) push_forget($conn, (int)$s['id']); elseif ($ok) $n++;
    }
    return $n;
}

/** Does a subscription want this job? Empty preference lists mean "all". */
function push_wants(array $sub, array $job): bool {
    $types = array_filter(explode('|', (string)$sub['driver_types']));
    $states = array_filter(explode('|', (string)$sub['states']));
    if ($types && $job['driver_type'] !== '' && !in_array($job['driver_type'], $types, true)) return false;
    if ($types && $job['driver_type'] === '') return false;
    if ($states && !in_array($job['state'], $states, true)) return false;
    return true;
}
