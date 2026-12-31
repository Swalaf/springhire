<?php
$page_title = !empty($landing) ? $landing['title'] : 'Find Drivers';
$page_desc = !empty($landing) ? $landing['desc'] : 'Search verified drivers across Nigeria. Filter by type, state, experience, salary and SpringTrust score.';
require_once 'includes/header.php';
require_once __DIR__ . '/includes/seo-landing.php';

// Filters
$type = trim($_GET['type'] ?? '');
$state = trim($_GET['state'] ?? '');
$lga = trim($_GET['lga'] ?? '');
$exp_min = (int)($_GET['exp_min'] ?? 0);
$salary_max = (int)($_GET['salary_max'] ?? 0);
$emp_pref = trim($_GET['emp_pref'] ?? '');
$score_min = (int)($_GET['score_min'] ?? 0);
$available = isset($_GET['available']) ? 1 : 0;
$license = trim($_GET['license'] ?? '');
$verified_plus = isset($_GET['verified_plus']) ? 1 : 0;
$featured = isset($_GET['featured']) ? 1 : 0;
$sort = $_GET['sort'] ?? 'score';

$drivers = [];
$total = 0;

if ($conn) {
    // Marketplace: approved, not suspended, profile completion >= 80
    $where = [
        "status='approved'",
        "status != 'suspended'",
        "incident_status != 'Suspended'",
        "(profile_completion >= 80 OR profile_completion IS NULL OR profile_completion = 0)"
    ];
    // Note: profile_completion 0/NULL recalculated client-side filter below for legacy rows
    $params = [];
    $types = '';

    if ($type !== '') { $where[] = "driver_type = ?"; $params[] = $type; $types .= 's'; }
    if ($state !== '') { $where[] = "state = ?"; $params[] = $state; $types .= 's'; }
    if ($lga !== '') { $where[] = "lga LIKE ?"; $params[] = '%'.$lga.'%'; $types .= 's'; }
    if ($exp_min > 0) { $where[] = "years_experience >= ?"; $params[] = $exp_min; $types .= 'i'; }
    if ($salary_max > 0) { $where[] = "salary_expectation <= ?"; $params[] = $salary_max; $types .= 'i'; }
    if ($emp_pref !== '') { $where[] = "employment_preference = ?"; $params[] = $emp_pref; $types .= 's'; }
    if ($score_min > 0) { $where[] = "overall_score >= ?"; $params[] = $score_min; $types .= 'i'; }
    if ($available) { $where[] = "available_immediately = 1"; }
    if ($license !== '') { $where[] = "license_class LIKE ?"; $params[] = '%'.$license.'%'; $types .= 's'; }
    if ($verified_plus) { $where[] = "verified_plus = 1"; }
    if ($featured) { $where[] = "featured = 1"; }

    // Featured first (active featured), then score
    $order = "featured DESC, verified_plus DESC, overall_score DESC";
    if ($sort === 'newest') $order = "created_at DESC";
    if ($sort === 'experience') $order = "years_experience DESC";
    if ($sort === 'rating') $order = "avg_rating DESC, overall_score DESC";
    if ($sort === 'score') $order = "featured DESC, verified_plus DESC, overall_score DESC";

    $sql = "SELECT * FROM drivers WHERE " . implode(' AND ', $where) . " ORDER BY $order LIMIT 80";
    
    $raw = [];
    if (!empty($params)) {
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($r = mysqli_fetch_assoc($res)) $raw[] = $r;
            mysqli_stmt_close($stmt);
        }
    } else {
        $res = @mysqli_query($conn, $sql);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $raw[] = $r;
    }
    // Enforce 80% completion (recalc if column empty)
    foreach ($raw as $r) {
        $pct = !empty($r['profile_completion']) ? (int)$r['profile_completion'] : profile_completion($r);
        if ($pct < 80) continue;
        if (!is_featured_active($r) && !empty($r['featured'])) {
            // expired featured — still show but not prioritized (already sorted by DB)
        }
        $drivers[] = $r;
    }
    $total = count($drivers);
} else {
    // No database connection — empty marketplace (production requires DB)
    $drivers = [];
    $total = 0;
}
?>

<section class="section" style="padding-top:40px">
  <div class="container">
    <div class="section-head" style="margin-bottom:28px" data-aos="fade-up">
      <?php if (!empty($landing)): ?>
      <span class="kicker"><i class="fa-solid fa-location-dot"></i> <?php echo sanitize($landing['state'] !== '' ? sh_state_name($landing['state']) : 'Nationwide'); ?></span>
      <h1 style="font-size:clamp(26px,4vw,38px)"><?php echo sanitize($landing['h1']); ?></h1>
      <p style="max-width:760px;margin:0 auto"><?php echo $landing['intro']; ?></p>
      <?php else: ?>
      <span class="kicker"><i class="fa-solid fa-magnifying-glass"></i> Search Nationwide</span>
      <h1 style="font-size:clamp(26px,4vw,38px)">Find Verified Drivers</h1>
      <p>Filter by type, location, experience and SpringTrust™ score. Unlock contact when ready.</p>
      <?php endif; ?>
    </div>

    <div class="search-layout">
      <!-- Filters -->
      <?php
        // On phones the filters sit behind this button so drivers show first.
        $active_filters = count(array_filter([$type, $state, $lga, $exp_min, $salary_max, $emp_pref, $score_min, $available, $license, $verified_plus, $featured]));
        // Preselect the state dropdown (it is keyed by state ID).
        $state_sel_id = '';
        if ($state !== '' && $conn) {
            $st = mysqli_prepare($conn, "SELECT id FROM states WHERE name=? LIMIT 1");
            if ($st) { mysqli_stmt_bind_param($st, 's', $state); mysqli_stmt_execute($st); $rr = mysqli_fetch_assoc(mysqli_stmt_get_result($st)); $state_sel_id = $rr ? (string)$rr['id'] : ''; mysqli_stmt_close($st); }
        }
      ?>
      <button type="button" class="btn btn-white btn-block filter-toggle" aria-expanded="false" aria-controls="filterPanel"
        onclick="var p=document.getElementById('filterPanel');var o=p.classList.toggle('open');this.setAttribute('aria-expanded',o);this.querySelector('.ft-label').textContent=o?'Hide filters':'Filter drivers';">
        <i class="fa-solid fa-sliders"></i> <span class="ft-label">Filter drivers</span><?php if ($active_filters): ?> <span class="badge badge-soft" style="margin-left:6px"><?php echo $active_filters; ?> on</span><?php endif; ?>
      </button>
      <aside class="filter-panel" id="filterPanel">
        <form method="GET" action="find-drivers.php">
          <h3 style="font-size:15px;margin-bottom:14px"><i class="fa-solid fa-sliders"></i> Filters</h3>
          
          <div class="form-group">
            <label>Driver Type</label>
            <select name="type" class="input">
              <option value="">All Types</option>
              <?php foreach (DRIVER_TYPES as $t): ?>
              <option value="<?php echo sanitize($t); ?>" <?php echo $type===$t?'selected':''; ?>><?php echo sanitize($t); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div data-location-group="search">
            <div class="form-group">
              <label>Country</label>
              <select name="country" data-location="country" class="input">
                <option value="Nigeria" selected>Nigeria</option>
              </select>
              <input type="hidden" name="state" data-location-text="state" value="<?php echo sanitize($state); ?>">
              <input type="hidden" name="lga" data-location-text="lga" value="<?php echo sanitize($lga); ?>">
            </div>
            <div class="form-group">
              <label>State</label>
              <select data-location="state" data-placeholder="State" data-selected="<?php echo sanitize($state_sel_id); ?>" class="input">
                <option value="">All States</option>
              </select>
            </div>
            <div class="form-group">
              <label>LGA</label>
              <select data-location="lga" data-placeholder="LGA" data-selected="" class="input">
                <option value="">All LGAs</option>
              </select>
            </div>
          </div>
          <div class="form-group">
            <label>Min Experience (years)</label>
            <select name="exp_min" class="input">
              <option value="0">Any</option>
              <?php for($i=1;$i<=7;$i++): ?>
              <option value="<?php echo $i; ?>" <?php echo $exp_min==$i?'selected':''; ?>><?php echo $i; ?>+</option>
              <?php endfor; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Max Salary Expectation (₦)</label>
            <input type="number" name="salary_max" class="input" value="<?php echo $salary_max?:''; ?>" placeholder="e.g. 100000">
          </div>
          <div class="form-group">
            <label>Employment Type</label>
            <select name="emp_pref" class="input">
              <option value="">Any</option>
              <option value="Salary" <?php echo $emp_pref==='Salary'?'selected':''; ?>>Salary</option>
              <option value="Remittance" <?php echo $emp_pref==='Remittance'?'selected':''; ?>>Remittance</option>
              <option value="Either" <?php echo $emp_pref==='Either'?'selected':''; ?>>Either</option>
            </select>
          </div>
          <div class="form-group">
            <label>Min SpringTrust™ Score</label>
            <select name="score_min" class="input">
              <option value="0">Any</option>
              <option value="50" <?php echo $score_min==50?'selected':''; ?>>50+</option>
              <option value="65" <?php echo $score_min==65?'selected':''; ?>>65+</option>
              <option value="80" <?php echo $score_min==80?'selected':''; ?>>80+</option>
              <option value="90" <?php echo $score_min==90?'selected':''; ?>>90+</option>
            </select>
          </div>
          <div class="form-group">
            <label>License Class</label>
            <input type="text" name="license" class="input" value="<?php echo sanitize($license); ?>" placeholder="A, B, C...">
          </div>
          <div class="form-group">
            <label class="check-group"><input type="checkbox" name="available" value="1" <?php echo $available?'checked':''; ?>> Available Immediately</label>
          </div>
          <div class="form-group">
            <label class="check-group"><input type="checkbox" name="verified_plus" value="1" <?php echo $verified_plus?'checked':''; ?>> Verified+</label>
          </div>
          <div class="form-group">
            <label class="check-group"><input type="checkbox" name="featured" value="1" <?php echo $featured?'checked':''; ?>> Featured</label>
          </div>
          <div class="form-group">
            <label>Sort By</label>
            <select name="sort" class="input">
              <option value="score" <?php echo $sort==='score'?'selected':''; ?>>Highest Trust Score</option>
              <option value="newest" <?php echo $sort==='newest'?'selected':''; ?>>Newest</option>
              <option value="experience" <?php echo $sort==='experience'?'selected':''; ?>>Most Experienced</option>
              <option value="rating" <?php echo $sort==='rating'?'selected':''; ?>>Highest Rated</option>
            </select>
          </div>
          <button type="submit" class="btn btn-primary btn-block"><i class="fa-solid fa-filter"></i> Apply Filters</button>
          <a href="find-drivers.php" class="btn btn-white btn-block" style="margin-top:8px">Reset</a>
        </form>
      </aside>

      <!-- Results -->
      <div class="search-results">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:8px">
          <div style="font-size:14px;font-weight:600;color:var(--gray-700)"><?php echo $total; ?> driver<?php echo $total!==1?'s':''; ?> found</div>
          <?php if (!$conn): ?><span class="badge badge-medium">Database not connected</span><?php endif; ?>
        </div>

        <?php if (empty($drivers)): ?>
          <div class="form-card text-center" style="padding:40px">
            <i class="fa-solid fa-magnifying-glass" style="font-size:32px;color:var(--gray-300);margin-bottom:12px"></i>
            <?php if (!empty($landing)): ?>
            <h3 style="margin-bottom:8px">No <?php echo sanitize(strtolower($landing['type'] !== '' ? sh_type_plural($landing['type']) : 'drivers')); ?> listed<?php echo $landing['state'] !== '' ? ' in ' . sanitize(sh_state_name($landing['state'])) : ''; ?> yet</h3>
            <p style="color:var(--gray-500);font-size:14px;margin-bottom:16px">New drivers join every week. See all verified drivers, or register free and we'll have your account ready when they do.</p>
            <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap">
              <a href="find-drivers.php" class="btn btn-dark btn-sm">See All Drivers</a>
              <a href="employer-register.php" class="btn btn-white btn-sm">Register Free</a>
            </div>
            <?php else: ?>
            <h3 style="margin-bottom:8px">No drivers match your filters</h3>
            <p style="color:var(--gray-500);font-size:14px;margin-bottom:16px">Try broadening your search or reset filters.</p>
            <a href="find-drivers.php" class="btn btn-dark btn-sm">Reset Filters</a>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="driver-grid">
            <?php foreach ($drivers as $di => $d): if ($di > 0 && $di % 6 === 0) sh_promo(intdiv($di, 6) - 1); 
              $is_saved = employer_logged_in() ? employer_is_saved($conn, $_SESSION['employer_id'], $d['id']) : false;
            ?>
            <div class="driver-card" style="position:relative">
              <a href="driver-profile.php?id=<?php echo (int)$d['id']; ?>" style="display:block;color:inherit">
                <div class="driver-card-top">
                  <div class="driver-avatar">
                    <?php if (!empty($d['passport_photo']) && file_exists(__DIR__.'/uploads/'.$d['passport_photo'])): ?>
                      <img src="uploads/<?php echo sanitize($d['passport_photo']); ?>" alt="">
                    <?php else: ?>
                      <span><?php echo strtoupper(substr(get_first_name($d['full_name']),0,1)); ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="score-ring score-ring-sm" style="--pct:<?php echo (int)$d['overall_score']; ?>%"><span><?php echo (int)$d['overall_score']; ?></span></div>
                </div>
                <h3><?php echo sanitize(get_first_name($d['full_name'])); ?>
                  <?php if (!empty($d['featured'])): ?> <i class="fa-solid fa-star" style="color:var(--accent);font-size:12px" title="Featured+"></i><?php endif; ?>
                </h3>
                <div class="driver-meta"><?php echo sanitize($d['driver_type']); ?></div>
                <div class="driver-loc"><i class="fa-solid fa-location-dot"></i> <?php echo sanitize($d['lga']); ?>, <?php echo sanitize($d['state']); ?> • <?php echo (int)$d['years_experience']; ?> yrs</div>
                <div class="driver-tags">
                  <?php if (!empty($d['verified_plus'])): ?><span class="badge badge-soft">Verified+</span><?php endif; ?>
                  <?php echo get_risk_badge($d['risk_level']); ?>
                  <?php if (!empty($d['available_immediately'])): ?><span class="badge badge-low" style="font-size:10px">Available</span><?php endif; ?>
                  <span class="badge" style="font-size:10px"><?php echo sanitize($d['employment_preference']); ?></span>
                </div>
                <div class="driver-footer" style="margin-bottom:8px">
                  <span><?php echo star_rating($d['avg_rating'] ?? 0); ?> (<?php echo (int)($d['review_count'] ?? 0); ?>)</span>
                </div>
              </a>
              <div style="display:flex;gap:6px">
                <?php if (employer_logged_in() && $conn && employer_is_unlocked($conn, $_SESSION['employer_id'], $d['id'])): ?>
                  <?php
                    $wa_card = !empty($d['whatsapp']) ? $d['whatsapp'] : ($d['phone'] ?? '');
                    if (!empty($wa_card)):
                  ?>
                  <a href="<?php echo whatsapp_chat($wa_card, 'Hello, I found you on SpringHire and would like to discuss a driving opportunity.'); ?>" target="_blank" rel="noopener" class="btn btn-sm" style="padding:7px 10px;font-size:11px;background:#25D366;color:white;border-color:#25D366" title="Chat on WhatsApp">
                    <i class="fa-brands fa-whatsapp"></i>
                  </a>
                  <?php endif; ?>
                <?php else: ?>
                  <?php
                    $has_sub = employer_logged_in() && $conn ? employer_has_active_unlimited($conn, $_SESSION['employer_id']) : false;
                    $label = $has_sub ? '🔓 Unlock Instantly' : 'Unlock Contact';
                    $sub_badge = $has_sub ? '<span class="badge badge-low" style="position:absolute;top:-6px;right:-6px;font-size:8px;padding:2px 5px;z-index:2">Included In Your Subscription</span>' : '';
                    $btn_color = $has_sub ? 'background:#0e9f6e;border-color:#0e9f6e;color:white' : '';
                  ?>
                  <a href="<?php echo employer_logged_in() ? 'employer-unlock.php?driver_id='.(int)$d['id'] : 'payment.php?type=unlock&driver_id='.(int)$d['id']; ?>" class="btn btn-dark btn-sm" style="flex:1;padding:7px 10px;font-size:12px;position:relative;<?php echo $btn_color; ?>"><?php echo $label; ?><?php echo $sub_badge; ?></a>
                <?php endif; ?>
                <?php if (employer_logged_in()): ?>
                  <a href="save-driver.php?id=<?php echo (int)$d['id']; ?>&redirect=<?php echo urlencode('find-drivers.php?'.($_SERVER['QUERY_STRING'] ?? '')); ?>" class="btn btn-white btn-sm" style="padding:7px 10px;font-size:11px" title="<?php echo $is_saved ? 'Unsave' : 'Save'; ?>">
                    <i class="fa-<?php echo $is_saved ? 'solid' : 'regular'; ?> fa-bookmark"></i> <?php echo $is_saved ? 'Saved' : 'Save'; ?>
                  </a>
                <?php else: ?>
                  <a href="employer-register.php?save=<?php echo (int)$d['id']; ?>" class="btn btn-white btn-sm" style="padding:7px 10px;font-size:11px"><i class="fa-regular fa-bookmark"></i> Save</a>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div style="margin-top:40px">
      <h2 style="font-size:18px;margin-bottom:12px">Popular searches</h2>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php
        $pop = [];
        foreach (SH_TOP_STATES as $st) $pop[] = ['', $st];
        foreach (array_slice(SH_TOP_TYPES, 0, 4) as $tp) foreach (array_slice(SH_TOP_STATES, 0, 3) as $st) $pop[] = [$tp, $st];
        foreach ($pop as [$tp, $st]):
            $label = ($tp !== '' ? sh_type_plural($tp) : 'Drivers') . ' in ' . sh_state_name($st);
        ?>
          <a href="<?php echo sh_landing_url($tp, $st); ?>" class="badge badge-soft" style="padding:7px 12px;font-size:12px;text-decoration:none"><?php echo sanitize($label); ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
