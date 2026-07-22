# SpringHire — Nigeria's Trusted Driver Verification & Hiring Platform

**Powered by Spring Dispatch**

Lightweight automated driver marketplace. Upload to cPanel and run — no npm, no Composer, no build step.

## Stack
- PHP + MySQL
- HTML5 / CSS3 / Vanilla JS
- Google Fonts, Font Awesome, AOS (CDN only)
- Paystack payments (live keys required for production)

## Features
- **Drivers register FREE** — 12 driver types, nationwide (all 36 states + FCT)
- **SpringTrust™ Assessment** — 10 situational questions → score 0–100, risk level, recommendation
- **Find Drivers** — MySQL filters: type, state, LGA, experience, salary, employment, score, availability, license
- **Driver Profiles** — Public view hides phone/email/NIN; Unlock Contact at ₦999 (launch)
- **Paystack payments** — Contact unlock, Verified+, Unlimited Monthly subscription
- **Employer login/register** — Unlock contacts, browse free, save & compare drivers
- **Admin** — Approve/reject/suspend drivers, Verified Incident Register, reviews, unlocks, messages, revenue
- **Email** — PHP `mail()` for registration, verification, unlock confirmation, contact

## Pages
| Page | File |
|------|------|
| Home | `index.php` |
| Register Free | `register.php` |
| Find Drivers | `find-drivers.php` |
| Driver Profile | `driver-profile.php?id=N` |
| Employer Login | `login.php` |
| Employer Register | `employer-register.php` |
| Driver Login | `driver-login.php` |
| Contact | `contact.php` |
| Payment | `payment.php` |
| Admin | `admin/login.php` |

## cPanel Production Deploy

1. Zip project, upload to `public_html`, extract
2. Create MySQL DB + user with ALL PRIVILEGES
3. Import `database.sql` in phpMyAdmin
4. Edit `includes/config.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'cpanel_db_user');
   define('DB_PASS', 'strong_password');
   define('DB_NAME', 'cpanel_db_name');

   define('PAYSTACK_PUBLIC_KEY', 'pk_live_xxxxx');
   define('PAYSTACK_SECRET_KEY', 'sk_live_xxxxx');
   // APP_ENV defaults to production
   ```
5. Ensure `uploads/` is writable (755 or 775)
6. Force HTTPS in cPanel / SSL
7. Login to admin and **change the default password immediately**

### Default Admin (change on first login)
- URL: `/admin/login.php`
- Username: `admin`
- Password: `ChangeMe@2026!`

### Optional: clean an existing demo database
If you previously imported demo data, run `production_cleanup.sql` in phpMyAdmin once.

## Pricing (Launch)
- Driver registration: **Free**
- Contact unlock: **₦999** (normal ₦5,000)
- Verified+: **₦999** (normal ₦5,000)
- Unlimited Monthly: **₦2,999** (normal ₦10,000)

## Driver Types
Dispatch Rider, Motorcycle Rider, Uber Driver, Keke Driver, Bus Driver, Mini Bus Driver, Pickup Driver, Van Driver, Truck Driver, Executive Driver, Company Driver, Personal Driver

## Verified Incident Register
Admin-only statuses: No Incident | Pending Review | Verified Incident | Suspended  
Never automatic.

## Environment
| Setting | Production | Local dev |
|---------|------------|-----------|
| `APP_ENV` | `production` (default) | `local` |
| `PAYMENT_MODE` | `live` | `test` |
| Paystack keys | Live keys required | Optional (simulation only when APP_ENV=local) |

## Security Notes
- Errors are logged to `error.log`, never displayed in production
- CSRF protection on admin POST actions
- Prepared statements for auth and payments
- Upload MIME + extension validation
- Direct access blocked for `includes/`, `config.php`, `database.sql`, `error.log`
- PHP execution blocked under `uploads/`

© SpringHire · Powered by Spring Dispatch
