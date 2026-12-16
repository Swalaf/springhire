</main>
<footer class="footer">
  <div class="container">
    <div class="footer-grid">
      <div class="footer-brand">
        <div class="logo">
          <div class="logo-mark"><i class="fa-solid fa-bolt"></i></div>
          <div class="logo-text">
            <span class="logo-name" style="color:white">SpringHire</span>
            <span class="logo-tag">BY SPRING DISPATCH</span>
          </div>
        </div>
        <p>Nigeria's Trusted Driver Verification & Hiring Platform. We verify, screen and score drivers so businesses hire with confidence — nationwide.</p>
        <div class="footer-social">
          <a href="<?php echo whatsapp_url(); ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
        </div>
      </div>
      <div class="footer-links">
        <h4>Platform</h4>
        <a href="<?php echo BASE_URL; ?>/index.php">Home</a>
        <a href="<?php echo BASE_URL; ?>/register.php">Register Free</a>
        <a href="<?php echo BASE_URL; ?>/find-drivers.php">Find Drivers</a>
        <a href="<?php echo BASE_URL; ?>/jobs">Driver &amp; Rider Jobs</a>
        <a href="<?php echo BASE_URL; ?>/login.php">Login</a>
        <a href="<?php echo BASE_URL; ?>/contact.php">Contact</a>
        <a href="<?php echo BASE_URL; ?>/privacy.php">Privacy Policy</a>
      </div>
      <div class="footer-links">
        <h4>Hire Drivers</h4>
        <?php require_once __DIR__ . '/seo-landing.php'; ?>
        <a href="<?php echo sh_landing_url('Dispatch Rider'); ?>">Dispatch Riders</a>
        <a href="<?php echo sh_landing_url('Executive Driver'); ?>">Executive Drivers</a>
        <a href="<?php echo sh_landing_url('Personal Driver'); ?>">Personal Drivers</a>
        <a href="<?php echo sh_landing_url('Truck Driver'); ?>">Truck Drivers</a>
        <a href="<?php echo sh_landing_url('', 'Lagos'); ?>">Drivers in Lagos</a>
        <a href="<?php echo sh_landing_url('', 'FCT'); ?>">Drivers in Abuja</a>
        <a href="<?php echo sh_landing_url('', 'Rivers'); ?>">Drivers in Port Harcourt</a>
        <a href="<?php echo BASE_URL; ?>/find-drivers.php">All Drivers</a>
      </div>
      <div class="footer-links">
        <h4>Our network</h4>
        <a href="https://swiftkudi.com/?utm_source=springhire&utm_medium=footer&utm_campaign=crosspromo" target="_blank" rel="noopener">SwiftKudi: gigs, jobs &amp; funding</a>
        <a href="https://whatsapp.com/channel/0029VabHgLZ7oQhdM44bQt14" target="_blank" rel="noopener">WhatsApp job channel</a>
      </div>
      <div class="footer-links">
        <h4>Contact</h4>
        <p><i class="fa-solid fa-location-dot"></i> Nigeria (Nationwide)</p>
        <p><i class="fa-solid fa-phone"></i> <a href="tel:+2349061698609" style="color:inherit">0906 169 8609</a></p>
        <p><i class="fa-solid fa-envelope"></i> <?php echo sanitize(SUPPORT_EMAIL); ?></p>
        <p><a href="<?php echo whatsapp_url(); ?>" target="_blank" rel="noopener" style="color:white"><i class="fa-brands fa-whatsapp"></i> WhatsApp Support</a></p>
        <span class="footer-badge"><i class="fa-solid fa-shield-halved"></i> Secured by Spring Dispatch</span>
      </div>
    </div>
    <?php
      // Directory badges (written by the directory-submit tool). Each link must stay as the directory gave it.
      $dir_badges = json_decode((string)@file_get_contents(__DIR__ . '/directory-badges.json'), true) ?: [];
      if ($dir_badges):
    ?>
    <div class="footer-directory-badges" style="display:flex;flex-wrap:wrap;gap:10px 14px;align-items:center;justify-content:center;margin:24px 0 0">
      <?php foreach ($dir_badges as $b): $w = (int)($b['width'] ?? 0); $h = (int)($b['height'] ?? 0); ?>
        <a href="<?php echo htmlspecialchars($b['href'], ENT_QUOTES); ?>" target="_blank" rel="noopener"><img src="<?php echo htmlspecialchars($b['img_src'], ENT_QUOTES); ?>" alt="<?php echo htmlspecialchars($b['alt'], ENT_QUOTES); ?>" loading="lazy" <?php echo $w && $h ? 'width="' . $w . '" height="' . $h . '" style="max-width:100%;height:auto"' : 'style="height:44px;width:auto;max-width:100%"'; ?>></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="footer-bottom">
      <p>© <?php echo date('Y'); ?> SpringHire. Powered by Spring Dispatch. Built for Nigeria.</p>
      <p class="small">Drivers register free • Employers unlock contacts</p>
    </div>
  </div>
</footer>

<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>AOS.init({duration:700, once:true, offset:80});</script>
<script src="<?php echo BASE_URL; ?>/js/main.js?v=<?php echo @filemtime(__DIR__ . '/../js/main.js'); ?>"></script>
<script src="/js/push.js?v=<?php echo @filemtime(__DIR__ . '/../js/push.js'); ?>" defer></script>
<?php if (isset($extra_js)) echo $extra_js; ?>
</body>
</html>
