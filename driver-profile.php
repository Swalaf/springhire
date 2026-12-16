<?php
$page_title = 'Driver Profile';
require_once 'includes/header.php';

$id = (int)($_GET['id'] ?? 0);
$driver = null;
$reviews = [];

if ($conn && $id > 0) {
    // Listed drivers are public; a driver can also preview their own profile before it is listed.
    $own_preview = driver_logged_in() && (int)$_SESSION['driver_id'] === $id;
    $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE id=? AND (status='approved' OR ?=1) LIMIT 1");
    if ($stmt) {
        $own_flag = $own_preview ? 1 : 0;
        mysqli_stmt_bind_param($stmt, "ii", $id, $own_flag);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $driver = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if ($driver) {
            $stmt2 = $own_preview ? null : mysqli_prepare($conn, "UPDATE drivers SET profile_views = profile_views + 1 WHERE id=?");
            if ($stmt2) {
                mysqli_stmt_bind_param($stmt2, "i", $id);
                mysqli_stmt_execute($stmt2);
                mysqli_stmt_close($stmt2);
            }
            $stmt3 = mysqli_prepare($conn, "SELECT * FROM reviews WHERE driver_id=? AND status='approved' ORDER BY created_at DESC LIMIT 10");
            if ($stmt3) {
                mysqli_stmt_bind_param($stmt3, "i", $id);
                mysqli_stmt_execute($stmt3);
                $rres = mysqli_stmt_get_result($stmt3);
                if ($rres) while ($r = mysqli_fetch_assoc($rres)) $reviews[] = $r;
                mysqli_stmt_close($stmt3);
            }
        }
    }
}

if (!$driver) {
    echo '<section class="section"><div class="container text-center" style="padding:60px 20px"><h2>Driver not found</h2><p style="color:var(--gray-500);margin:12px 0 20px">This profile may be pending approval or does not exist.</p><a href="find-drivers.php" class="btn btn-dark">Browse Drivers</a></div></section>';
    require_once 'includes/footer.php';
    exit;
}

$page_title = get_first_name($driver['full_name']) . ' — ' . $driver['driver_type'];
$completion = profile_completion($driver);
?>

<section class="section" style="padding-top:32px">
  <div class="container">
    <?php if (!empty($own_preview) && ($driver['status'] ?? '') !== 'approved'): $gaps = driver_listing_gaps($driver); ?>
      <div class="alert alert-info" style="margin-bottom:18px">
        <i class="fa-solid fa-eye"></i> <strong>Preview: employers can't see your profile yet.</strong>
        <?php if ($gaps): ?>To be listed: <?php echo sanitize(implode(' · ', $gaps)); ?>. <a href="driver-dashboard.php" style="font-weight:600">Finish now</a>
        <?php else: ?>Your profile is complete and is being listed.<?php endif; ?>
      </div>
    <?php endif; ?>
    <a href="find-drivers.php" style="font-size:13px;color:var(--gray-500);display:inline-flex;align-items:center;gap:6px;margin-bottom:16px"><i class="fa-solid fa-arrow-left"></i> Back to search</a>

    <?php if (isset($_GET['unlock'])): ?>
      <?php if ($_GET['unlock'] === 'unlimited'): ?>
        <div class="alert alert-success" style="margin-bottom:16px"><i class="fa-solid fa-check"></i> Driver successfully unlocked using your Unlimited Monthly subscription.</div>
      <?php elseif ($_GET['unlock'] === 'already'): ?>
        <div class="alert alert-soft" style="margin-bottom:16px"><i class="fa-solid fa-info-circle"></i> You already unlocked this driver. Contact details are displayed below.</div>
      <?php endif; ?>
    <?php endif; ?>

    <div class="profile-layout">
      <!-- Main profile -->
      <div class="profile-main">
        <div class="form-card" style="padding:24px" data-aos="fade-up">
          <div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap">
            <div class="driver-avatar driver-avatar-lg">
              <?php if (!empty($driver['passport_photo']) && file_exists(__DIR__.'/uploads/'.$driver['passport_photo'])): ?>
                <img src="uploads/<?php echo sanitize($driver['passport_photo']); ?>" alt="">
              <?php else: ?>
                <span><?php echo strtoupper(substr(get_first_name($driver['full_name']),0,1)); ?></span>
              <?php endif; ?>
            </div>
            <div style="flex:1;min-width:200px">
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px">
                <h1 style="font-size:26px;margin:0"><?php echo sanitize(get_first_name($driver['full_name'])); ?></h1>
                <?php if (!empty($driver['verified_plus'])): ?><span class="badge badge-soft"><i class="fa-solid fa-badge-check"></i> Verified+</span><?php endif; ?>
                <?php if (!empty($driver['featured'])): ?><span class="badge" style="background:#FEF3C7;color:#92400E;border-color:#FDE68A"><i class="fa-solid fa-star"></i> Featured</span><?php endif; ?>
              </div>
              <div style="font-size:15px;color:var(--gray-600);margin-bottom:8px"><?php echo sanitize($driver['driver_type']); ?> • <?php echo sanitize($driver['gender'] ?? ''); ?></div>
              <div style="font-size:13px;color:var(--gray-500);margin-bottom:12px"><i class="fa-solid fa-location-dot"></i> <?php echo sanitize($driver['lga']); ?>, <?php echo sanitize($driver['state']); ?></div>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <?php echo get_risk_badge($driver['risk_level']); ?>
                <?php echo get_recommendation_badge($driver['recommendation']); ?>
                <?php if (!empty($driver['available_immediately'])): ?><span class="badge badge-low">Available Now</span><?php else: ?><span class="badge badge-medium">Notice Required</span><?php endif; ?>
                <?php if (($driver['incident_status'] ?? 'No Incident') === 'No Incident'): ?><span class="badge badge-low">No Incident</span><?php endif; ?>
              </div>
            </div>
            <div class="score-ring" style="--pct:<?php echo (int)$driver['overall_score']; ?>%"><span><?php echo (int)$driver['overall_score']; ?></span></div>
          </div>
        </div>

        <div class="form-card" style="padding:22px;margin-top:16px" data-aos="fade-up">
          <h3 style="font-size:15px;margin-bottom:14px">Profile Details</h3>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;font-size:13px">
            <div><span class="label-sm">Experience</span><div style="font-weight:600"><?php echo (int)$driver['years_experience']; ?> years</div></div>
            <div><span class="label-sm">Employment Preference</span><div style="font-weight:600"><?php echo sanitize($driver['employment_preference']); ?></div></div>
            <div><span class="label-sm">Salary Expected</span><div style="font-weight:600"><?php echo format_naira($driver['salary_expectation']); ?>/month</div></div>
            <div><span class="label-sm">License Class</span><div style="font-weight:600"><?php echo sanitize($driver['license_class'] ?: '—'); ?></div></div>
            <div><span class="label-sm">Can Drive</span><div style="font-weight:600"><?php echo !empty($driver['can_ride_manual'])?'Manual ':''; ?><?php echo !empty($driver['can_ride_automatic'])?'Automatic':''; ?><?php echo empty($driver['can_ride_manual'])&&empty($driver['can_ride_automatic'])?'—':''; ?></div></div>
            <div><span class="label-sm">Willing to Relocate</span><div style="font-weight:600"><?php echo !empty($driver['willing_to_relocate'])?'Yes':'No'; ?></div></div>
            <div><span class="label-sm">Preferred Work Location</span><div style="font-weight:600"><?php echo sanitize($driver['preferred_work_lga'] ?? ''); ?>, <?php echo sanitize($driver['preferred_work_state'] ?? $driver['state']); ?></div></div>
            <div><span class="label-sm">Employer Rating</span><div><?php echo star_rating($driver['avg_rating'] ?? 0); ?> <span style="color:var(--gray-500)">(<?php echo (int)($driver['review_count'] ?? 0); ?>)</span></div></div>
            <div><span class="label-sm">Profile Completion</span>
              <div style="display:flex;align-items:center;gap:8px">
                <div class="score-mini" style="width:100px"><div class="score-mini-fill" style="width:<?php echo $completion; ?>%;background:var(--primary)"></div></div>
                <span style="font-weight:600"><?php echo $completion; ?>%</span>
              </div>
            </div>
          </div>
        </div>

        <div class="form-card" style="padding:22px;margin-top:16px" data-aos="fade-up">
          <h3 style="font-size:15px;margin-bottom:14px">SpringTrust™ Breakdown</h3>
          <?php
          $traits = [
            'Integrity' => $driver['integrity_score'] ?? 0,
            'Reliability' => $driver['reliability_score'] ?? 0,
            'Professionalism' => $driver['professionalism_score'] ?? 0,
            'Customer Care' => $driver['customer_care_score'] ?? 0,
            'Financial Responsibility' => $driver['financial_score'] ?? 0,
            'Responsibility' => $driver['responsibility_score'] ?? 0,
            'Experience' => $driver['experience_score'] ?? 0,
          ];
          foreach ($traits as $name => $score):
            $color = get_score_color($score);
          ?>
          <div style="margin-bottom:10px">
            <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px"><span style="font-weight:600"><?php echo $name; ?></span><span style="font-weight:700;color:<?php echo $color; ?>"><?php echo (int)$score; ?>%</span></div>
            <div class="score-mini"><div class="score-mini-fill" style="width:<?php echo (int)$score; ?>%;background:<?php echo $color; ?>"></div></div>
          </div>
          <?php endforeach; ?>
        </div>

        <?php if (!empty($reviews)): ?>
        <div class="form-card" style="padding:22px;margin-top:16px" data-aos="fade-up">
          <h3 style="font-size:15px;margin-bottom:14px">Employer Reviews</h3>
          <?php foreach ($reviews as $rev): ?>
          <div style="padding:14px;border:1px solid var(--gray-100);border-radius:12px;margin-bottom:10px">
            <div style="display:flex;justify-content:space-between;margin-bottom:6px">
              <span style="font-weight:700;font-size:13px"><?php echo sanitize($rev['employer_name']); ?></span>
              <span style="font-size:11px;color:var(--gray-500)"><?php echo substr($rev['created_at'] ?? '', 0, 10); ?></span>
            </div>
            <div style="font-size:12px;margin-bottom:6px">
              Prof <?php echo (int)$rev['professionalism']; ?> • Comm <?php echo (int)$rev['communication']; ?> • Attend <?php echo (int)$rev['attendance']; ?> • Vehicle <?php echo (int)$rev['vehicle_care']; ?> • Rel <?php echo (int)$rev['reliability']; ?>
            </div>
            <?php if (!empty($rev['comment'])): ?><p style="font-size:13px;color:var(--gray-600)"><?php echo sanitize($rev['comment']); ?></p><?php endif; ?>
            <?php if (!empty($rev['would_hire_again'])): ?><span class="badge badge-low" style="margin-top:6px">Would hire again</span><?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Unlock sidebar — phone/email/address/emergency/NIN hidden until unlocked -->
      <aside class="profile-sidebar" data-aos="fade-left">
        <div class="form-card" style="padding:22px;position:sticky;top:90px">
          <?php
            $eid = employer_logged_in() ? (int)$_SESSION['employer_id'] : 0;
            $is_saved_profile = $eid ? employer_is_saved($conn, $eid, $driver['id']) : false;
            $has_unlock_record = false;
            if ($eid && $conn) {
                $q = @mysqli_query($conn, "SELECT id FROM contact_unlocks WHERE employer_id=$eid AND driver_id=".(int)$driver['id']." AND payment_status IN ('paid','unlocked') LIMIT 1");
                $has_unlock_record = $q && mysqli_num_rows($q) > 0;
            }
            $is_unlocked_profile = $eid && ($has_unlock_record || employer_is_unlocked($conn, $eid, $driver['id']));
            
            // Auto-unlock for unlimited/enterprise employers and persist it
            if ($eid && !$has_unlock_record && $conn) {
                $plan_q = @mysqli_query($conn, "SELECT * FROM employers WHERE id=$eid LIMIT 1");
                if ($plan_q && ($plan_r = mysqli_fetch_assoc($plan_q))) {
                    $is_active_unlimited = employer_has_active_unlimited($conn, $eid);
                    $is_active_enterprise = employer_has_active_enterprise($conn, $eid);
                    if ($is_active_unlimited || $is_active_enterprise) {
                        $method = $is_active_unlimited ? 'unlimited_monthly' : 'enterprise';
                        $ref = 'AUTO_'.strtoupper($method).'_'.time().rand(100,999);
                        $stmt = mysqli_prepare($conn, "INSERT INTO contact_unlocks (driver_id, employer_id, employer_name, employer_email, employer_phone, amount, payment_type, payment_status, payment_ref, unlock_method) VALUES (?, ?, ?, ?, ?, 0.00, 'unlock', 'unlocked', ?, ?)");
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "iisssss", $driver['id'], $eid, $plan_r['company_name'], $plan_r['email'], $plan_r['phone'], $ref, $method);
                            mysqli_stmt_execute($stmt);
                            mysqli_stmt_close($stmt);
                            @mysqli_query($conn, "UPDATE drivers SET unlock_count = unlock_count + 1 WHERE id=".(int)$driver['id']);
                            $has_unlock_record = true;
                            $is_unlocked_profile = true;
                            if (!empty($driver['email'])) {
                                send_driver_unlock_notification($driver['email'], $driver['full_name'] ?? 'Driver', $plan_r['contact_person'] ?? 'Employer', $plan_r['company_name'] ?? 'Employer');
                            }
                            notify_admin('Auto Unlock (Unlimited Plan)', '<p>' . sanitize($plan_r['company_name']) . ' auto-unlocked driver #' . (int)$driver['id'] . ' via Unlimited plan.</p>');
                        }
                    }
                }
            }
          ?>
          <div style="display:flex;gap:8px;margin-bottom:14px">
            <a href="save-driver.php?id=<?php echo (int)$driver['id']; ?>&redirect=<?php echo urlencode('driver-profile.php?id='.$driver['id']); ?>" class="btn btn-white btn-sm" style="flex:1">
              <i class="fa-<?php echo $is_saved_profile?'solid':'regular'; ?> fa-bookmark"></i> <?php echo $is_saved_profile?'Saved':'Save Driver'; ?>
            </a>
            <?php if ($eid): ?>
              <a href="compare.php" class="btn btn-white btn-sm"><i class="fa-solid fa-scale-balanced"></i></a>
            <?php endif; ?>
          </div>
          
          <?php if ($is_unlocked_profile): ?>
            <div class="alert alert-success" style="text-align:center"><i class="fa-solid fa-check"></i> Contact Unlocked</div>
            <div style="text-align:left;margin-bottom:16px;display:grid;gap:10px">
              <div style="padding:14px;background:var(--success-light);border:1px solid #BBF7D0;border-radius:12px">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-600);margin-bottom:4px"><i class="fa-solid fa-phone"></i> Phone</div>
                <div style="font-size:16px;font-weight:800"><a href="tel:<?php echo sanitize($driver['phone'] ?? ''); ?>" style="color:var(--dark)"><?php echo sanitize($driver['phone'] ?? '—'); ?></a></div>
              </div>
              <div style="padding:14px;background:var(--success-light);border:1px solid #BBF7D0;border-radius:12px">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-600);margin-bottom:4px"><i class="fa-solid fa-envelope"></i> Email</div>
                <div style="font-size:14px;font-weight:700;word-break:break-all"><a href="mailto:<?php echo sanitize($driver['email'] ?? ''); ?>" style="color:var(--dark)"><?php echo sanitize($driver['email'] ?? '—'); ?></a></div>
              </div>
              <?php
                $wa_number = !empty($driver['whatsapp']) ? $driver['whatsapp'] : $driver['phone'];
                if (!empty($wa_number)):
              ?>
              <a href="<?php echo whatsapp_chat($wa_number, 'Hello, I found you on SpringHire and would like to discuss a driving opportunity.'); ?>" target="_blank" rel="noopener" class="btn btn-primary btn-block" style="background:#25D366;border-color:#25D366"><i class="fa-brands fa-whatsapp"></i> Chat on WhatsApp</a>
              <?php endif; ?>
            </div>
            <a href="employer-history.php" class="btn btn-dark btn-block btn-sm">View Unlock History</a>
          <?php else: ?>
            <?php
              // Check subscription state for badge + label
              $has_unlimited_sub = employer_logged_in() && $conn ? employer_has_active_unlimited($conn, $_SESSION['employer_id']) : false;
              $sub_expired = employer_logged_in() && $conn && isset($_SESSION['employer_id']) ? (employer_subscription_info($conn, $_SESSION['employer_id'])['type'] === 'UNLIMITED_MONTHLY' && !employer_has_active_unlimited($conn, $_SESSION['employer_id'])) : false;
              $btn_label = $has_unlimited_sub ? '🔓 Unlock Instantly' : 'Unlock Contact';
              $btn_color = $has_unlimited_sub ? 'background:#0e9f6e;border-color:#0e9f6e' : '';
              $sub_badge = $has_unlimited_sub ? '<div style="margin:8px 0"><span class="badge badge-low" style="font-size:11px;padding:5px 10px">✓ Included In Your Subscription</span></div>' : '';
              $is_driver_viewer = driver_logged_in();
            ?>
            <?php if ($is_driver_viewer): ?>
              <div class="alert alert-info" style="margin-bottom:16px;font-size:13px;text-align:left">
                <i class="fa-solid fa-circle-info"></i> <strong>Employer access only.</strong> As a driver you cannot unlock another driver’s contact details. Register or login as an employer to hire drivers.
              </div>
              <div style="display:grid;gap:8px;margin-bottom:14px">
                <a href="employer-register.php" class="btn btn-dark btn-block"><i class="fa-solid fa-building"></i> Register as Employer</a>
                <a href="login.php" class="btn btn-white btn-block"><i class="fa-solid fa-right-to-bracket"></i> Employer Login</a>
              </div>
            <?php elseif ($sub_expired): ?>
              <div class="alert alert-warning" style="margin-bottom:14px;font-size:13px;padding:10px 12px;text-align:left">
                <i class="fa-solid fa-circle-exclamation"></i> <strong>Your Unlimited Monthly subscription has expired.</strong>
              </div>
              <div style="display:grid;gap:8px;margin-bottom:10px">
                <a href="employer-payment.php?plan=unlimited" class="btn btn-primary btn-block"><i class="fa-solid fa-rotate"></i> Renew Subscription</a>
                <a href="payment.php?type=unlock&driver_id=<?php echo (int)$driver['id']; ?>" class="btn btn-dark btn-block"><i class="fa-solid fa-bolt"></i> Pay As You Go</a>
              </div>
            <?php else: ?>
            <div style="text-align:center;margin-bottom:16px">
              <div style="font-size:12px;font-weight:700;letter-spacing:.08em;color:var(--gray-500);text-transform:uppercase;margin-bottom:8px">Contact Details Hidden</div>
              <div style="padding:16px;background:var(--gray-50);border-radius:12px;margin-bottom:12px">
                <div style="font-size:13px;color:var(--gray-500);margin-bottom:4px"><i class="fa-solid fa-phone"></i> Phone</div>
                <div style="font-weight:700;letter-spacing:2px;color:var(--gray-400)">••• ••• ••••</div>
              </div>
              <div style="padding:16px;background:var(--gray-50);border-radius:12px">
                <div style="font-size:13px;color:var(--gray-500);margin-bottom:4px"><i class="fa-solid fa-envelope"></i> Email</div>
                <div style="font-weight:700;letter-spacing:1px;color:var(--gray-400)">••••@••••.•••</div>
              </div>
              <div style="margin-top:10px;font-size:11px;color:var(--gray-500)"><i class="fa-solid fa-eye-slash"></i> Exact address, emergency contact & NIN hidden</div>
            </div>
            <?php if (!$has_unlimited_sub): ?>
            <div style="text-align:center;margin-bottom:14px">
              <div style="font-size:28px;font-weight:800;color:var(--dark)">₦<?php echo number_format(UNLOCK_PRICE); ?></div>
              <div style="font-size:13px;color:var(--gray-400);text-decoration:line-through">₦<?php echo number_format(UNLOCK_PRICE_NORMAL); ?></div>
              <div style="font-size:12px;color:var(--success);font-weight:600;margin-top:4px">Launch Price</div>
            </div>
            <?php endif; ?>
            <?php echo $sub_badge; ?>
              <a href="employer-unlock.php?driver_id=<?php echo (int)$driver['id']; ?>" class="btn btn-primary btn-block btn-lg" style="<?php echo $btn_color; ?>"><i class="fa-solid fa-lock-open"></i> <?php echo $btn_label; ?></a>
            <p style="font-size:11px;color:var(--gray-500);text-align:center;margin-top:10px">Get phone & email instantly. Hire directly — no middleman.</p>
            <?php endif; ?>
          <?php endif; ?>
          <hr style="border:none;border-top:1px solid var(--gray-100);margin:16px 0">
          <div style="font-size:12px;color:var(--gray-600);display:grid;gap:6px">
            <div><i class="fa-solid fa-shield-halved" style="color:var(--primary)"></i> SpringTrust™ verified</div>
            <div><i class="fa-solid fa-file-shield" style="color:var(--primary)"></i> Documents checked</div>
            <div><i class="fa-solid fa-eye-slash" style="color:var(--primary)"></i> NIN & address hidden</div>
          </div>
        </div>
      </aside>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
