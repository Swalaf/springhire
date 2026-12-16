<?php
$page_title = 'Contact';
require_once 'includes/header.php';

$success = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $email === '' || $subject === '' || $message === '') {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($phone !== '' && !validate_ng_phone($phone)) {
        $error = 'Please enter a valid Nigerian phone number or leave it blank.';
    } elseif (strlen($message) < 10) {
        $error = 'Message must be at least 10 characters.';
    } elseif ($conn) {
        $stmt = mysqli_prepare($conn, "INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?,?,?,?,?)");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "sssss", $name, $email, $phone, $subject, $message);
            if (mysqli_stmt_execute($stmt)) {
                $success = true;
                send_email(ADMIN_EMAIL, 'Contact: '.$subject, email_template('New Contact Message',
                    '<p><strong>From:</strong> '.sanitize($name).' ('.sanitize($email).')</p>
                    <p><strong>Phone:</strong> '.sanitize($phone).'</p>
                    <p><strong>Subject:</strong> '.sanitize($subject).'</p>
                    <p>'.nl2br(sanitize($message)).'</p>'));
                send_email($email, 'We received your message', email_template('Message Received',
                    '<p>Hi '.sanitize($name).',</p><p>Thanks for contacting SpringHire. We will respond within 24–48 hours.</p>'));
            } else {
                $error = 'Could not send message. Please try again.';
            }
            mysqli_stmt_close($stmt);
        }
    } else {
        $error = 'Service temporarily unavailable. Please try again later.';
    }
}
?>

<section class="section">
  <div class="container">
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-envelope"></i> Contact</span>
      <h2>Get in Touch</h2>
      <p>Questions about hiring, verification or partnerships? Send us a message.</p>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1.2fr;gap:28px;max-width:900px;margin:0 auto" class="contact-grid">
      <div data-aos="fade-right">
        <div class="form-card" style="padding:22px">
          <h3 style="font-size:15px;margin-bottom:16px">Contact Info</h3>
          <div style="display:grid;gap:14px;font-size:14px">
            <div style="display:flex;gap:12px;align-items:flex-start">
              <div class="ic" style="width:40px;height:40px;border-radius:10px;background:var(--primary-light);color:var(--primary);display:grid;place-items:center"><i class="fa-solid fa-location-dot"></i></div>
              <div><div style="font-weight:600">Location</div><div style="color:var(--gray-600);font-size:13px">Nigeria (Nationwide)</div></div>
            </div>
            <div style="display:flex;gap:12px;align-items:flex-start">
              <div class="ic" style="width:40px;height:40px;border-radius:10px;background:var(--success-light);color:var(--success);display:grid;place-items:center"><i class="fa-solid fa-phone"></i></div>
              <div><div style="font-weight:600">Phone</div><div style="color:var(--gray-600);font-size:13px">0808 123 4567</div></div>
            </div>
            <div style="display:flex;gap:12px;align-items:flex-start">
              <div class="ic" style="width:40px;height:40px;border-radius:10px;background:#FEF3C7;color:#92400E;display:grid;place-items:center"><i class="fa-solid fa-envelope"></i></div>
              <div><div style="font-weight:600">Email</div><div style="color:var(--gray-600);font-size:13px"><?php echo sanitize(SUPPORT_EMAIL); ?></div></div>
            </div>
            <div style="display:flex;gap:12px;align-items:flex-start">
              <div class="ic" style="width:40px;height:40px;border-radius:10px;background:#DCFCE7;color:#166534;display:grid;place-items:center"><i class="fa-brands fa-whatsapp"></i></div>
              <div>
                <div style="font-weight:600">WhatsApp Support</div>
                <a href="<?php echo whatsapp_url('Hello SpringHire Support, I need help with driver verification / hiring.'); ?>" target="_blank" rel="noopener" style="color:var(--primary);font-size:13px">Click to chat on WhatsApp</a>
              </div>
            </div>
          </div>
          <div style="margin-top:20px;padding:14px;background:var(--gray-50);border-radius:12px;font-size:12px;color:var(--gray-600)">
            <strong>Powered by Spring Dispatch</strong><br>
            Nigeria's Trusted Driver Verification & Hiring Platform
          </div>
        </div>
      </div>

      <div data-aos="fade-left">
        <?php if ($success): ?>
          <div class="form-card text-center" style="padding:40px 28px">
            <div style="width:64px;height:64px;border-radius:50%;background:var(--success-light);color:var(--success);display:grid;place-items:center;margin:0 auto 14px;font-size:24px"><i class="fa-solid fa-check"></i></div>
            <h3 style="margin-bottom:8px">Message Sent!</h3>
            <p style="color:var(--gray-600);font-size:14px;margin-bottom:16px">We'll get back to you within 24–48 hours.</p>
            <?php require_once __DIR__ . '/includes/check-email-notice.php'; echo sh_check_email_notice('We received your message', '', 'compact'); ?>
            <div style="height:14px"></div>
            <a href="index.php" class="btn btn-dark btn-sm">Back Home</a>
          </div>
        <?php else: ?>
          <form method="POST" class="form-card" style="padding:22px">
            <?php if ($error): ?><div class="alert alert-error"><?php echo sanitize($error); ?></div><?php endif; ?>
            <div class="form-group">
              <label>Name *</label>
              <input type="text" name="name" class="input" required>
            </div>
            <div class="form-group">
              <label>Email *</label>
              <input type="email" name="email" class="input" required>
            </div>
            <div class="form-group">
              <label>Phone</label>
              <input type="tel" name="phone" class="input">
            </div>
            <div class="form-group">
              <label>Subject *</label>
              <input type="text" name="subject" class="input" required placeholder="e.g. Hiring inquiry">
            </div>
            <div class="form-group">
              <label>Message *</label>
              <textarea name="message" required placeholder="How can we help?"></textarea>
            </div>
            <button type="submit" name="send_message" class="btn btn-primary btn-block"><i class="fa-solid fa-paper-plane"></i> Send Message</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<style>
@media(max-width:768px){.contact-grid{grid-template-columns:1fr!important}}
</style>

<?php require_once 'includes/footer.php'; ?>
