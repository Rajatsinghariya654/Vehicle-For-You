# Vehicle For You — Complete Project Notes

**Last updated:** July 2026
**Status:** All 6 planned phases complete and tested.

This document is your reference for everything that was built, fixed, and how to run/host the project. Keep it updated as you make further changes.

---

## 1. What This Project Is

A full-stack vehicle rental platform (PHP + MySQL, OOP, PDO) — cars, bikes, trucks, buses — with:
- Public browsing/booking site
- User accounts (login, profile, bookings, membership)
- Admin panel (vehicles, rentals, users, membership, analytics)
- Manual COD/UPI payment flow (no payment gateway — see "Payments" below for why)
- Real email notifications
- Membership system with discounts and perks

---

## 2. Critical Bugs Found & Fixed (pre-existing, before any new features)

These existed in the original project and were fixed during this work:

1. **`database/schema.sql` failed to import** — a broken apostrophe escape in the sample data (`India\''s...`) caused a SQL syntax error on import. Fixed.
2. **Default admin login (`admin` / `admin123`) never worked** — the seeded password hash in `schema.sql` didn't actually match `admin123`. Regenerated a correct hash.
3. **`schema.sql` couldn't be safely re-run** — missing `DROP TABLE IF EXISTS` for a few tables caused errors on reset. Fixed, and tested 3x consecutive re-imports.
4. Leftover old project branding ("DriveEasy") in the meta description and footer — replaced with "Vehicle For You" throughout.
5. Insecure image upload validation (trusted the browser-supplied file type, which is spoofable) — replaced with real file-content sniffing (`finfo` + `getimagesize`).

---

## 3. Feature Summary by Phase

### Phase 1 — Core Booking & Payments
- **Real-time availability**: a vehicle is blocked for a date range only if another *confirmed* booking overlaps those exact dates (not just a static on/off flag).
- **Payment methods**: Cash on Delivery (COD) or manual UPI (user enters a transaction ID; no payment gateway involved — see note below).
- **Admin payment confirmation**: "Confirm Cash" / "Verify UPI" buttons in Admin → Rentals. A booking only counts as real revenue once confirmed.
- **Revenue logic**: Dashboard shows *Total Revenue* (confirmed only), *Pending* (awaiting confirmation), and a UPI-only *service/repair fund* bucket.

> **Why no real payment gateway (Razorpay/PayU/etc)?** Every gateway charges a per-transaction fee (~2%+GST) even on "free" plans, and requires a registered business + bank account — it also won't work on localhost/XAMPP without a live domain + HTTPS. Manual UPI is the genuinely free, XAMPP-compatible option. When you register a real business, swapping in a gateway later is a contained change (mainly in `ajax/book.php`, `ajax/membership.php`, and the admin confirm screens).

### Phase 2 — Membership System
- `membership.php`: plan cards, purchase (COD/UPI), live countdown timer to expiry, purchase history.
- Membership discount replaces the old **flat 10%-for-everyone discount** — now non-members pay full price, members get their plan's discount (10% Monthly / 15% Yearly by default).
- Admin → Membership: confirm payments, and manage **member-only perks** (fleet update posts + discount vouchers with coupon codes).

### Phase 3 — Notifications & Fines
- Late fine payment is **UPI-only** (`ajax/pay_fine.php`), with admin verification.
- `user_notifications` table + a notification panel on `profile.php` (payment confirmed, fine verified, etc., with dates).
- Admin dashboard notification feed now has type-specific icons, unread highlighting, and a "mark all read" action.

### Phase 4 — Email & Branding
- Real email via **Gmail SMTP + PHPMailer** (library vendored in `lib/PHPMailer/`, no Composer needed).
- **Configure it**: edit `config/mail.php` — set `enabled => true` and your Gmail address + [App Password](https://myaccount.google.com/apppasswords) (steps are documented inline in that file). Until configured, emails are silently skipped (logged to `email_logs.txt`) and nothing breaks.
- Emails sent for: welcome on signup, booking confirmation, payment/fine verified, membership activated, overdue-return reminder.
- New logo/favicon applied across every page (`assets/images/logo.png`, `favicon.ico`, etc.).
- SMS was intentionally **not** implemented (per your decision) — every real SMS API has a cost; email + in-app notifications cover this for free.

### Phase 5 — Security & Polish
- **Portable install paths** — redirects no longer hardcode `/vehicle-for-you/`; the project works if you rename the folder or install in a subdirectory (tested by installing under a different folder name).
- `.htaccess` in `assets/uploads/` blocks PHP execution (defense against malicious uploads).
- Image uploads validated by real file content (`finfo`/`getimagesize`), not the spoofable browser-supplied MIME type.
- **Login rate-limiting**: 5 failed attempts locks that IP out for 15 minutes (user login and admin login both).
- **Cancel booking**: users can cancel their own upcoming confirmed bookings from "My Bookings".
- **Forgot/reset password**: full email-token flow (`forgot_password.php` / `reset_password.php`), tokens expire in 30 minutes and are single-use.
- **Pagination** on the vehicle listing (12 per page).
- **CSRF protection** across every admin form and user action (cancel booking, pay fine, reviews, wishlist) — a hidden token per session, verified on every POST.

### Phase 6 — E-commerce Extras
- **Ratings & Reviews** — users can rate/review a completed rental once; average rating shows on vehicle cards.
- **Wishlist** — heart icon on vehicle cards, toggled via AJAX.
- **Invoice PDF download** — branded PDF per booking (`invoice.php?rental_id=...`), built with a vendored copy of FPDF (`lib/fpdf.php` + `lib/font/`).
- **Terms of Service, Privacy Policy, Contact Us** (working form, saves to DB + emails admin).
- **Custom 404 page**, `robots.txt`, `sitemap.xml`, Open Graph tags.
- **Admin Analytics dashboard** (`admin/analytics.php`) — revenue trend, bookings by type, top vehicles, payment split, membership growth (Chart.js via CDN).
- **CSV export** — Admin → Rentals / Users / Membership each have an "Export CSV" button.
- **Multi-image gallery per vehicle** — admin can upload up to 6 extra photos per vehicle; shown as a clickable thumbnail strip in the booking modal.

---

## 4. Database

All tables are defined in **`database/schema.sql`** — this is the single source of truth for a fresh install.

If you already have a live database and don't want to lose data, run these **in order** instead of re-importing schema.sql:
```
database/migration_phase1.sql   -- payment fields on rentals
database/migration_phase2.sql   -- membership tables
database/migration_phase3.sql   -- user_notifications table
database/migration_v2_updates.sql -- coupon_code column on rentals (Round 2 fixes)
```
(Phases 4–6 only added tables that are also safely created via `CREATE TABLE IF NOT EXISTS`-style patterns in schema.sql; if you need standalone migration files for those too, copy the relevant `CREATE TABLE` blocks from schema.sql — ask if you want these split out formally.)

**16 tables total**: `admins`, `users`, `vehicles`, `rentals`, `settings`, `admin_notifications`, `user_notifications`, `membership_plans`, `memberships`, `member_perks`, `login_attempts`, `password_resets`, `contact_messages`, `reviews`, `wishlists`, `vehicle_images`.

---

## 5. Setup Instructions (XAMPP)

1. Copy the project folder into `C:\xampp\htdocs\` (any folder name works — paths are portable).
2. Start Apache + MySQL in the XAMPP control panel.
3. Import `database/schema.sql` via phpMyAdmin or `mysql -u root < database/schema.sql`.
4. Check `config/database.php` matches your MySQL credentials (default XAMPP: user `root`, empty password).
5. (Optional but recommended) Configure real email in `config/mail.php` — see Phase 4 notes above.
6. Visit `http://localhost/<your-folder-name>/` for the site, `.../admin/login.php` for the admin panel.

**Default admin login:** `admin` / `admin123` — change this after first login (there's no in-app admin-password-change screen yet; update `admins.password_hash` directly via a PHP one-liner: `password_hash('yournewpassword', PASSWORD_BCRYPT)`).

---

## 6. Testing Performed

Every feature above was tested against a **real MySQL database and a real PHP server** in this session (not just code review) — including full end-to-end flows: register → login → book → pay → admin confirm → email attempt → invoice download, CSRF token round-trips, rate-limit lockouts, malicious file upload rejection, and folder-rename portability. A final full regression pass confirmed zero PHP errors across every page.

---

## 7. Round 2 Fixes (post-delivery feedback)

After the first complete delivery, these fixes/features were added based on your feedback:

1. **Wishlist heart icon was covering the availability dot** — moved the heart button down (`top:34px`) so both are visible on the vehicle card.
2. **Real-time "currently rented" status** — a vehicle now automatically shows as unavailable (both on the site and in the admin panel) the moment an active booking's pickup time has started and its return time hasn't passed yet. Admin's manual availability toggle is disabled and labeled "Out with customer" during that window, and the API itself refuses to force it available (checked with a direct API call bypassing the UI, confirmed blocked).
3. **Wishlist page** (`wishlist.php`) — shows actual vehicle cards for everything the user has saved, added to the navbar on Fleet / My Bookings / My Membership.
4. **Logo/icon background** — the source logo had a white square background behind the black circular badge; regenerated every favicon/logo size with a black background instead (verified no gray halo artifacts at the circle edge).
5. **Admin Analytics page appearing all-black** — root cause: the admin panel uses a dark theme (`#0f1117` background), and Chart.js defaults to dark text/gridlines — completely invisible on a dark background. Fixed by setting explicit light colors for every chart's labels, legend, and gridlines.
6. **Profile picture upload** — users can now click their avatar circle on "My Profile" to upload a photo (JPG/PNG/WebP, real file-content validated, 3MB max). Shows immediately in the navbar and profile page across the whole site.
7. **Booking modal redesign — critical bug found and fixed**: the modal had no `max-height` or scroll capability at all (`overflow: hidden` with unlimited content height). As more sections were added (payment method, image gallery), content below the fold was being silently clipped — this was very likely the "information sahi se nahi dikh raha" issue. Fixed with `max-height: 90vh` + a properly scrolling body — verified with real browser rendering (Puppeteer) that the modal now scrolls correctly and the confirm button is always reachable, even on short viewports.
8. **Coupon code apply** — added a coupon input + Apply button in the booking modal. Validated **server-side only** against `member_perks` voucher codes (never trusts the client); automatically takes whichever is better — the user's membership discount or the coupon's discount — never both stacked. The applied coupon code is saved on the rental record for admin visibility. Verified end-to-end with real browser rendering: applying `SAVE20` correctly showed "Coupon Discount — 20% Off" and recalculated the final payable amount live.

All of the above were verified with real MySQL + PHP server testing, and the modal/coupon UI was additionally verified with actual Chrome rendering (via Puppeteer) — not just code review — including layout measurements confirming no overlapping or clipped elements.

## 8. Known Limitations / Good Next Steps

- No real payment gateway (by design — see Phase 1 note). Add one later if the business scales and gets a bank account.
- No SMS (by design — costs money; email covers it for free).
- No in-app "change admin password" screen yet — must update the DB directly.
- Membership plans (price/duration/discount) are edited directly in `membership_plans` table — no admin UI for that yet.
- `sitemap.xml` uses relative URLs as a placeholder — update to absolute URLs once you have a real domain.

---

## 9. Hosting for Free (once ready to go live)

For a PHP + MySQL project like this, reasonable free options:
- **InfinityFree** or **000webhost** — free PHP + MySQL hosting, good for demos/portfolios.
- **Railway** or **Render** — free tiers support PHP via Docker, more setup work but more control.

Whichever you pick, remember to:
1. Set `config/mail.php` → `enabled = true` with real Gmail credentials.
2. Update `config/database.php` with the host's DB credentials.
3. Re-import `database/schema.sql` on the host's MySQL.
4. Change the default admin password immediately.
