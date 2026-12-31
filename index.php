<?php
$page_title = 'Home';
$page_desc = 'Browse verified drivers across Nigeria. SpringHire screens drivers for integrity, reliability and professionalism.';
require_once 'includes/header.php';
$stats = get_stats($conn);

// Featured drivers for home
$featured = [];
if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE status='approved' ORDER BY featured DESC, overall_score DESC LIMIT 4");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $featured[] = $r;
        mysqli_stmt_close($stmt);
    }
}
// Demo featured if no DB
if (empty($featured)) {
    $featured = [
        ['id'=>1,'full_name'=>'Tunde Adebayo','driver_type'=>'Dispatch Rider','state'=>'Lagos','lga'=>'Ikeja','years_experience'=>5,'overall_score'=>87,'risk_level'=>'LOW','recommendation'=>'Highly Recommended','verified_plus'=>1,'avg_rating'=>4.8,'available_immediately'=>1,'employment_preference'=>'Salary','salary_expectation'=>80000],
        ['id'=>4,'full_name'=>'Emeka Nwosu','driver_type'=>'Executive Driver','state'=>'Lagos','lga'=>'Lekki','years_experience'=>7,'overall_score'=>94,'risk_level'=>'LOW','recommendation'=>'Highly Recommended','verified_plus'=>1,'avg_rating'=>4.9,'available_immediately'=>1,'employment_preference'=>'Salary','salary_expectation'=>150000],
        ['id'=>5,'full_name'=>'Aisha Bello','driver_type'=>'Company Driver','state'=>'Abuja','lga'=>'Garki','years_experience'=>4,'overall_score'=>81,'risk_level'=>'LOW','recommendation'=>'Highly Recommended','verified_plus'=>1,'avg_rating'=>4.5,'available_immediately'=>1,'employment_preference'=>'Salary','salary_expectation'=>100000],
        ['id'=>8,'full_name'=>'Ibrahim Yusuf','driver_type'=>'Bus Driver','state'=>'Kaduna','lga'=>'Kaduna','years_experience'=>8,'overall_score'=>83,'risk_level'=>'LOW','recommendation'=>'Highly Recommended','verified_plus'=>1,'avg_rating'=>4.6,'available_immediately'=>1,'employment_preference'=>'Salary','salary_expectation'=>95000],
    ];
}
$display_drivers = max($stats['drivers'], 10);
$display_employers = max($stats['employers'], 5);
$display_connections = max($stats['connections'], 12);
$display_avg = $stats['avg_score'] > 0 ? $stats['avg_score'] : 78;
?>

<!-- Hero -->
<section class="hero">
  <div class="container">
    <div class="hero-grid">
      <div data-aos="fade-right">
        <span class="eyebrow"><i class="fa-solid fa-shield-halved"></i> Nationwide • Verified Drivers</span>
        <h1 class="hero-title">Browse <span>Verified Drivers</span> Across Nigeria.</h1>
        <p class="hero-desc">SpringHire screens, verifies and scores every driver with SpringTrust™. Search nationwide — dispatch riders, truck drivers, executive drivers and more. Hire with confidence.</p>
        <div class="hero-ctas">
          <a href="employer-register.php" class="btn btn-primary btn-lg"><i class="fa-solid fa-user-plus"></i> Hire a Driver &mdash; Register Free</a>
          <a href="find-drivers.php" class="btn btn-dark btn-lg"><i class="fa-solid fa-magnifying-glass"></i> Find Drivers</a>
        </div>
        <p style="margin-top:14px;font-size:14px;opacity:.9">Are you a driver? <a href="register.php" style="color:inherit;font-weight:600;text-decoration:underline">Register here to get hired</a></p>
        <div class="hero-trust">
          <div class="avatars">
            <span style="background:#0F3BFF;color:white">TA</span>
            <span style="background:#FFD41D;color:#0B1220">EN</span>
            <span style="background:#0E9F6E;color:white">AB</span>
          </div>
          <span><strong><?php echo $display_drivers; ?>+ drivers</strong> verified across Nigeria</span>
        </div>
      </div>
      <div class="hero-visual" data-aos="fade-left">
        <div class="hero-card">
          <div class="score-head">
            <div>
              <div style="font-size:13px;color:var(--gray-500);font-weight:600">SPRINGTRUST™</div>
              <div style="font-size:18px;font-weight:800;color:var(--dark)">Emeka Nwosu</div>
              <div style="font-size:12px;color:var(--gray-500)">Executive Driver • Lekki, Lagos</div>
            </div>
            <div class="score-ring" style="--pct:94%"><span>94</span></div>
          </div>
          <div class="score-card-preview">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
              <span style="font-size:13px;font-weight:600;color:var(--gray-700)">Risk Level</span>
              <span class="badge badge-low">LOW RISK</span>
            </div>
            <div class="mini-bars">
              <div>
                <div class="mini-bar"><span>Integrity</span><span>95%</span></div>
                <div class="mini-bar-track"><div class="mini-bar-fill" style="width:95%"></div></div>
              </div>
              <div>
                <div class="mini-bar"><span>Reliability</span><span>92%</span></div>
                <div class="mini-bar-track"><div class="mini-bar-fill" style="width:92%"></div></div>
              </div>
              <div>
                <div class="mini-bar"><span>Professionalism</span><span>96%</span></div>
                <div class="mini-bar-track"><div class="mini-bar-fill" style="width:96%"></div></div>
              </div>
            </div>
          </div>
        </div>
        <div class="float-card" style="top:20px;right:-20px">
          <div class="icon" style="background:var(--success)"><i class="fa-solid fa-check"></i></div>
          <div>
            <div style="font-size:12px;font-weight:700;color:var(--dark)">Verified+</div>
            <div style="font-size:11px;color:var(--gray-500)">NIN & Licence</div>
          </div>
        </div>
        <div class="float-card" style="bottom:30px;left:-30px">
          <div class="icon" style="background:var(--primary)"><i class="fa-solid fa-star"></i></div>
          <div>
            <div style="font-size:12px;font-weight:700;color:var(--dark)">Highly Recommended</div>
            <div style="font-size:11px;color:var(--gray-500)">SpringTrust™</div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<div class="container"><?php sh_promo(1); ?></div>

<!-- Counters -->
<section class="section" style="padding:40px 0">
  <div class="container">
    <div class="stat-grid" data-aos="fade-up">
      <div class="stat-card text-center">
        <div class="val" style="color:var(--primary)"><?php echo $display_drivers; ?>+</div>
        <h3>Verified Drivers</h3>
      </div>
      <div class="stat-card text-center">
        <div class="val" style="color:var(--dark)"><?php echo $display_employers; ?>+</div>
        <h3>Employers</h3>
      </div>
      <div class="stat-card text-center">
        <div class="val" style="color:var(--success)"><?php echo $display_connections; ?>+</div>
        <h3>Successful Connections</h3>
      </div>
      <div class="stat-card text-center">
        <div class="val" style="color:var(--warning)"><?php echo $display_avg; ?></div>
        <h3>Avg SpringTrust™</h3>
      </div>
    </div>
  </div>
</section>

<!-- How It Works -->
<section class="section section-gray">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-circle-info"></i> How It Works</span>
      <h2>Hire Verified Drivers in 4 Steps</h2>
      <p>Simple, automatic matching across all 36 states + FCT.</p>
    </div>
    <div class="steps-grid">
      <div class="step-card" data-aos="fade-up" data-aos-delay="0">
        <div class="step-num">01</div>
        <h3>Driver Registers Free</h3>
        <p>Drivers create a free profile, upload documents and complete the SpringTrust™ assessment.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="100">
        <div class="step-num">02</div>
        <h3>We Verify & Score</h3>
        <p>Documents checked. SpringTrust™ score generated automatically from situational judgement.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="200">
        <div class="step-num">03</div>
        <h3>Employers Search</h3>
        <p>Browse and filter drivers by type, state, experience, salary and trust score — nationwide.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="300">
        <div class="step-num">04</div>
        <h3>Unlock & Hire</h3>
        <p>Pay a small fee to unlock contact details. Connect directly. No middleman matching.</p>
      </div>
    </div>
  </div>
</section>

<!-- Featured Drivers -->
<section class="section">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-star"></i> Featured Drivers</span>
      <h2>Top SpringTrust™ Profiles</h2>
      <p>Browse highly recommended drivers ready to work.</p>
    </div>
    <div class="driver-grid">
      <?php foreach ($featured as $d): ?>
      <a href="driver-profile.php?id=<?php echo (int)$d['id']; ?>" class="driver-card" data-aos="fade-up">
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
        <h3><?php echo sanitize(get_first_name($d['full_name'])); ?></h3>
        <div class="driver-meta"><?php echo sanitize($d['driver_type']); ?></div>
        <div class="driver-loc"><i class="fa-solid fa-location-dot"></i> <?php echo sanitize($d['lga']); ?>, <?php echo sanitize($d['state']); ?></div>
        <div class="driver-tags">
          <?php if (!empty($d['verified_plus'])): ?><span class="badge badge-soft">Verified+</span><?php endif; ?>
          <?php echo get_risk_badge($d['risk_level']); ?>
        </div>
        <div class="driver-footer">
          <span><?php echo (int)$d['years_experience']; ?> yrs exp</span>
          <span><?php echo star_rating($d['avg_rating'] ?? 0); ?></span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <div class="text-center mt-3">
      <a href="find-drivers.php" class="btn btn-primary">Browse All Drivers <i class="fa-solid fa-arrow-right"></i></a>
    </div>
  </div>
</section>

<!-- Why SpringTrust -->
<section class="section section-gray">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-shield-halved"></i> Why SpringTrust™</span>
      <h2>Not Just a Background Check</h2>
      <p>SpringTrust™ assesses real-world judgement through situational scenarios.</p>
    </div>
    <div class="trust-grid">
      <div class="trust-list" data-aos="fade-right">
        <div class="trust-item">
          <div class="ic" style="background:var(--primary-light);color:var(--primary)"><i class="fa-solid fa-brain"></i></div>
          <div>
            <h4 style="font-size:14px;margin-bottom:4px">Situational Judgement</h4>
            <p style="font-size:13px;color:var(--gray-600)">10 real-world scenarios test integrity, financial responsibility and customer care.</p>
          </div>
        </div>
        <div class="trust-item">
          <div class="ic" style="background:#FEF3C7;color:#92400E"><i class="fa-solid fa-file-shield"></i></div>
          <div>
            <h4 style="font-size:14px;margin-bottom:4px">Document Verification</h4>
            <p style="font-size:13px;color:var(--gray-600)">NIN, driver's licence, utility bill and selfie — all checked manually.</p>
          </div>
        </div>
        <div class="trust-item">
          <div class="ic" style="background:var(--success-light);color:var(--success)"><i class="fa-solid fa-chart-line"></i></div>
          <div>
            <h4 style="font-size:14px;margin-bottom:4px">Multi-Dimensional Scoring</h4>
            <p style="font-size:13px;color:var(--gray-600)">6 traits: Integrity, Reliability, Professionalism, Customer Care, Financial Responsibility, Responsibility.</p>
          </div>
        </div>
        <div class="trust-item">
          <div class="ic" style="background:#FEE2E2;color:#991B1B"><i class="fa-solid fa-triangle-exclamation"></i></div>
          <div>
            <h4 style="font-size:14px;margin-bottom:4px">Risk Classification</h4>
            <p style="font-size:13px;color:var(--gray-600)">Every driver classified as LOW, MEDIUM or HIGH risk — so you know what you're hiring.</p>
          </div>
        </div>
      </div>
      <div class="trust-card" data-aos="fade-left">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
          <div>
            <div style="font-size:12px;color:var(--gray-500);font-weight:600">EXAMPLE SPRINGTRUST™</div>
            <div style="font-size:16px;font-weight:800;color:var(--dark)">Verified Driver</div>
            <div style="font-size:12px;color:var(--gray-500)">Executive Driver • Experience-based</div>
          </div>
          <div class="score-ring" style="--pct:94%"><span>94</span></div>
        </div>
        <div style="display:grid;gap:10px;margin-bottom:16px">
          <?php
          $sample = ['Integrity'=>95,'Reliability'=>92,'Professionalism'=>96,'Customer Care'=>90,'Financial Resp.'=>98,'Responsibility'=>93];
          foreach ($sample as $name=>$score): ?>
          <div>
            <div class="mini-bar"><span style="font-size:12px"><?php echo $name; ?></span><span style="font-size:12px"><?php echo $score; ?>%</span></div>
            <div class="mini-bar-track"><div class="mini-bar-fill" style="width:<?php echo $score; ?>%;background:var(--success)"></div></div>
          </div>
          <?php endforeach; ?>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:12px;background:var(--success-light);border-radius:10px">
          <span style="font-size:13px;font-weight:600;color:var(--success)">Risk Level</span>
          <span class="badge badge-low">LOW RISK</span>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Benefits -->
<section class="section">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-gift"></i> Benefits</span>
      <h2>Why Businesses Choose SpringHire</h2>
    </div>
    <div class="benefits-grid">
      <div class="benefit-card" data-aos="fade-up">
        <div class="icon" style="background:var(--primary-light);color:var(--primary)"><i class="fa-solid fa-shield-halved"></i></div>
        <h3>Verified & Screened</h3>
        <p>Every driver's identity, documents and judgement checked before they appear in search.</p>
      </div>
      <div class="benefit-card" data-aos="fade-up" data-aos-delay="100">
        <div class="icon" style="background:#FEF3C7;color:#92400E"><i class="fa-solid fa-map"></i></div>
        <h3>Nationwide Coverage</h3>
        <p>Search drivers in all 36 states + FCT. Filter by preferred work location and relocation.</p>
      </div>
      <div class="benefit-card" data-aos="fade-up" data-aos-delay="200">
        <div class="icon" style="background:var(--success-light);color:var(--success)"><i class="fa-solid fa-chart-simple"></i></div>
        <h3>Data-Driven Hiring</h3>
        <p>SpringTrust™ gives objective metrics — not gut feelings — to make hiring decisions.</p>
      </div>
      <div class="benefit-card" data-aos="fade-up">
        <div class="icon" style="background:#FEE2E2;color:#991B1B"><i class="fa-solid fa-lock"></i></div>
        <h3>Contact Unlock</h3>
        <p>Browse free. Pay only when you want to contact a driver. Launch price ₦999.</p>
      </div>
      <div class="benefit-card" data-aos="fade-up" data-aos-delay="100">
        <div class="icon" style="background:var(--primary-light);color:var(--primary)"><i class="fa-solid fa-users"></i></div>
        <h3>13 Driver Types</h3>
        <p>From dispatch riders to truck, trailer and executive drivers — one platform for all roles.</p>
      </div>
      <div class="benefit-card" data-aos="fade-up" data-aos-delay="200">
        <div class="icon" style="background:#FEF3C7;color:#92400E"><i class="fa-solid fa-bolt"></i></div>
        <h3>Automatic Matching</h3>
        <p>No manual matching. Search filters return results instantly from MySQL.</p>
      </div>
    </div>
  </div>
</section>

<!-- Employer Process -->
<section class="section">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-building"></i> Employer Process</span>
      <h2>Hire in 4 Simple Steps</h2>
    </div>
    <div class="steps-grid">
      <div class="step-card" data-aos="fade-up">
        <div class="step-num">1</div>
        <h3>Create Free Account</h3>
        <p>Register your company in 60 seconds. No credit card required.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="100">
        <div class="step-num">2</div>
        <h3>Search & Filter</h3>
        <p>Browse verified drivers by location, type, experience, salary and SpringTrust™ score.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="200">
        <div class="step-num">3</div>
        <h3>Save & Compare</h3>
        <p>Shortlist candidates, compare side-by-side and pick the best fit.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="300">
        <div class="step-num">4</div>
        <h3>Unlock & Contact</h3>
        <p>Pay once to unlock phone, email and WhatsApp. Contact directly and hire.</p>
      </div>
    </div>
  </div>
</section>

<!-- Driver Process -->
<section class="section section-gray">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-id-card"></i> Driver Process</span>
      <h2>Get Hired With SpringTrust™</h2>
    </div>
    <div class="steps-grid">
      <div class="step-card" data-aos="fade-up">
        <div class="step-num">1</div>
        <h3>Register Free</h3>
        <p>Create your profile, upload documents and start getting hired.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="100">
        <div class="step-num">2</div>
        <h3>Take Assessment</h3>
        <p>Answer 10 real-world scenarios. Your SpringTrust™ score is hidden from you.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="200">
        <div class="step-num">3</div>
        <h3>Get Approved</h3>
        <p>Admin reviews documents. Approved drivers appear in employer search.</p>
      </div>
      <div class="step-card" data-aos="fade-up" data-aos-delay="300">
        <div class="step-num">4</div>
        <h3>Get Hired</h3>
        <p>Employers unlock your contact. You receive notifications and interview requests.</p>
      </div>
    </div>
  </div>
</section>

<!-- Pricing -->
<section class="section" id="pricing">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-tags"></i> Pricing</span>
      <h2>Simple, Transparent Pricing</h2>
      <p>Drivers register free. Employers pay only to unlock contacts.</p>
    </div>
    <div class="pricing-grid">
      <div class="pricing-card" data-aos="fade-up">
        <div class="pricing-label">For Drivers</div>
        <h3>Free Registration</h3>
        <div class="pricing-price">₦0</div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Create profile free</li>
          <li><i class="fa-solid fa-check"></i> SpringTrust™ assessment</li>
          <li><i class="fa-solid fa-check"></i> Appear in search when approved</li>
          <li><i class="fa-solid fa-check"></i> Optional Verified+ upgrade</li>
        </ul>
        <a href="register.php" class="btn btn-dark btn-block">Register Free</a>
      </div>
      <div class="pricing-card pricing-featured" data-aos="fade-up" data-aos-delay="100">
        <div class="pricing-badge">Launch Price</div>
        <div class="pricing-label">Unlock Contact</div>
        <h3>Contact Unlock</h3>
        <div class="pricing-price">₦999 <span class="pricing-old">₦5,000</span></div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Full phone number</li>
          <li><i class="fa-solid fa-check"></i> Email address</li>
          <li><i class="fa-solid fa-check"></i> Direct hire — no middleman</li>
          <li><i class="fa-solid fa-check"></i> Browse profiles free forever</li>
        </ul>
        <a href="find-drivers.php" class="btn btn-primary btn-block">Find Drivers</a>
      </div>
      <div class="pricing-card" data-aos="fade-up" data-aos-delay="200">
        <div class="pricing-label">For Drivers</div>
        <h3>Verified+</h3>
        <div class="pricing-price">₦999 <span class="pricing-old">₦5,000</span></div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Verified+ badge</li>
          <li><i class="fa-solid fa-check"></i> Higher search ranking</li>
          <li><i class="fa-solid fa-check"></i> Featured profile</li>
          <li><i class="fa-solid fa-check"></i> Priority visibility</li>
        </ul>
        <a href="register.php" class="btn btn-white btn-block">Register First</a>
      </div>
    </div>
  </div>
</section>

<!-- Testimonials -->
<section class="section">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-quote-left"></i> Testimonials</span>
      <h2>What Employers Say</h2>
    </div>
    <div class="benefits-grid">
      <div class="benefit-card" data-aos="fade-up">
        <div style="margin-bottom:10px"><?php echo star_rating(5); ?></div>
        <p style="font-size:14px;color:var(--gray-700);margin-bottom:12px">"Found a reliable executive driver in Lekki within 24 hours. SpringTrust score made the decision easy."</p>
        <div style="font-weight:700;font-size:13px">Operations Manager</div>
        <div style="font-size:12px;color:var(--gray-500)">Logistics Company, Lagos</div>
      </div>
      <div class="benefit-card" data-aos="fade-up" data-aos-delay="100">
        <div style="margin-bottom:10px"><?php echo star_rating(5); ?></div>
        <p style="font-size:14px;color:var(--gray-700);margin-bottom:12px">"We hired 3 dispatch riders for our food delivery. All had LOW risk scores. Zero drama so far."</p>
        <div style="font-weight:700;font-size:13px">Business Owner</div>
        <div style="font-size:12px;color:var(--gray-500)">Food Delivery, Lagos</div>
      </div>
      <div class="benefit-card" data-aos="fade-up" data-aos-delay="200">
        <div style="margin-bottom:10px"><?php echo star_rating(4.5); ?></div>
        <p style="font-size:14px;color:var(--gray-700);margin-bottom:12px">"As a driver, free registration and the Verified+ badge helped me get more employer views."</p>
        <div style="font-weight:700;font-size:13px">Verified Driver</div>
        <div style="font-size:12px;color:var(--gray-500)">Dispatch Rider, Lagos</div>
      </div>
    </div>
  </div>
</section>

<!-- FAQ -->
<section class="section section-gray">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-circle-question"></i> FAQ</span>
      <h2>Frequently Asked Questions</h2>
    </div>
    <div class="faq-wrap" data-aos="fade-up">
      <div class="faq-item">
        <button class="faq-q">What is SpringTrust™? <i class="fa-solid fa-chevron-down"></i></button>
        <div class="faq-a">SpringTrust™ is our scoring system (0–100) based on integrity, reliability, professionalism, customer care, financial responsibility and responsibility. Calculated from a 10-question situational assessment.</div>
      </div>
      <div class="faq-item">
        <button class="faq-q">Is registration free for drivers? <i class="fa-solid fa-chevron-down"></i></button>
        <div class="faq-a">Yes. Drivers register free, complete the assessment and upload documents. Optional Verified+ upgrade is ₦999 (launch price).</div>
      </div>
      <div class="faq-item">
        <button class="faq-q">How do employers contact drivers? <i class="fa-solid fa-chevron-down"></i></button>
        <div class="faq-a">Browse profiles free. When you find a driver, pay ₦999 (launch) to unlock phone and email. No middleman — you hire directly.</div>
      </div>
      <div class="faq-item">
        <button class="faq-q">Do you cover all of Nigeria? <i class="fa-solid fa-chevron-down"></i></button>
        <div class="faq-a">Yes. Drivers register from any state. Employers can filter by state, LGA, preferred work location and willingness to relocate.</div>
      </div>
      <div class="faq-item">
        <button class="faq-q">What driver types are supported? <i class="fa-solid fa-chevron-down"></i></button>
        <div class="faq-a">Dispatch Rider, Motorcycle Rider, Uber Driver, Trailer Driver, Truck Driver, Pickup Driver, Van Driver, Bus Driver, Mini Bus Driver, Keke Driver, Executive Driver, Personal Driver, Company Driver.</div>
      </div>
      <div class="faq-item">
        <button class="faq-q">What is the Verified Incident Register? <i class="fa-solid fa-chevron-down"></i></button>
        <div class="faq-a">Admin-managed status for drivers: No Incident, Pending Review, Verified Incident, or Suspended. Never automatic — only admin can change it.</div>
      </div>
    </div>
  </div>
</section>

<!-- CTA -->
<section class="section section-dark">
  <div class="container text-center" data-aos="fade-up">
    <h2 style="font-size:36px;margin-bottom:14px">Ready to Hire Verified Drivers?</h2>
    <p style="color:#9CA3AF;font-size:16px;margin-bottom:26px">Join businesses across Nigeria that trust SpringHire.</p>
    <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
      <a href="employer-register.php" class="btn btn-yellow btn-lg"><i class="fa-solid fa-user-plus"></i> Register Your Company Free</a>
      <a href="find-drivers.php" class="btn btn-white btn-lg"><i class="fa-solid fa-magnifying-glass"></i> Find Drivers</a>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
