<?php
$page_title = 'Privacy Policy';
$page_desc = 'How SpringHire collects, uses and protects the personal data of drivers, riders and employers.';
require_once 'includes/header.php';
$support = defined('SUPPORT_EMAIL') ? SUPPORT_EMAIL : 'support@springhire.ng';
?>

<section class="section">
  <div class="container" style="max-width:820px">
    <div class="section-head" style="text-align:left">
      <span class="kicker"><i class="fa-solid fa-shield-halved"></i> Privacy</span>
      <h1 style="margin:10px 0 6px">Privacy Policy</h1>
      <p style="color:var(--gray-500)">Last updated: 28 November 2026</p>
    </div>

    <div class="form-card" style="padding:28px;line-height:1.7">
      <p>SpringHire (springhire.ng) connects drivers and dispatch riders with employers across Nigeria. This policy explains what personal data we collect, why, who we share it with, and the choices you have. We process personal data in line with the Nigeria Data Protection Act 2023.</p>

      <h3>1. What we collect</h3>
      <p><strong>Drivers and riders:</strong> your name, email, phone and WhatsApp number, date of birth, gender, home and preferred work location, driving experience and licence class, NIN, emergency contact, the documents and photos you upload (passport photo, driver's licence, utility bill, selfie), your answers to the SpringTrust&trade; assessment and the scores worked out from them.</p>
      <p><strong>Employers:</strong> company name, contact person, email, phone, location, company type, and optionally your logo, CAC number, website and address.</p>
      <p><strong>Sign in with Google:</strong> if you choose "Continue with Google", Google shares your name, email address and Google account ID with us. We use them only to sign you in and to fill in your registration form. We do not get your Google password or access to anything else in your Google account.</p>
      <p><strong>Payments:</strong> payments are handled by Paystack. We receive the payment reference, amount and status. We never see or store your card details.</p>
      <p><strong>Usage:</strong> pages visited, IP address, browser and referring site, through our own visit log and Google Analytics, so we can keep the site working and understand how it is used.</p>

      <h3>2. How we use it</h3>
      <ul>
        <li>To create and manage your account and sign you in.</li>
        <li>To verify drivers and riders and calculate SpringTrust&trade; scores.</li>
        <li>To show driver profiles to employers searching for staff, and to give an employer a driver's contact details after they unlock that profile.</li>
        <li>To process payments and subscriptions.</li>
        <li>To send account emails such as registration confirmations, password resets and payment receipts.</li>
        <li>To prevent fraud, handle reports and incidents, and keep the platform safe.</li>
      </ul>

      <h3>3. Who we share it with</h3>
      <ul>
        <li><strong>Employers</strong> see a driver's public profile. Contact details are shared only with employers who unlock that driver.</li>
        <li><strong>Service providers</strong> who run parts of the service for us: our hosting provider, Paystack (payments), Google (sign-in and analytics) and our email provider.</li>
        <li><strong>Authorities</strong> when the law requires it.</li>
      </ul>
      <p>We do not sell your personal data.</p>

      <h3>4. How long we keep it</h3>
      <p>We keep your data while your account is active. If you ask us to delete your account, we delete or anonymise your personal data within 30 days, except records we must keep by law (for example payment records).</p>

      <h3>5. Your rights</h3>
      <p>You can ask to see, correct or delete your personal data, or withdraw consent, by emailing <a href="mailto:<?php echo sanitize($support); ?>"><?php echo sanitize($support); ?></a>. Drivers can also update most details from their dashboard. If you signed in with Google, you can remove SpringHire's access at any time from your Google Account settings.</p>

      <h3>6. Security</h3>
      <p>The site uses HTTPS, passwords are stored hashed, and access to uploaded documents and admin tools is restricted. No system is perfectly secure, so please keep your password private.</p>

      <h3>7. Changes and contact</h3>
      <p>We may update this policy and will change the date above when we do. Questions: <a href="mailto:<?php echo sanitize($support); ?>"><?php echo sanitize($support); ?></a> or <a href="contact.php">our contact page</a>.</p>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
