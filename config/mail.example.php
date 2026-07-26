<?php
/**
 * config/mail.php
 * ------------------------------------------------------------------
 * Gmail SMTP settings for sending real emails (booking confirmations,
 * payment verifications, membership activation, etc).
 *
 * HOW TO SET THIS UP (100% free, takes 5 minutes):
 *   1. Use (or create) a Gmail account for your business, e.g.
 *      vehicleforyou.noreply@gmail.com
 *   2. Turn on 2-Step Verification on that Google account:
 *      https://myaccount.google.com/security
 *   3. Create an "App Password":
 *      https://myaccount.google.com/apppasswords
 *      -> App: "Mail", Device: "Other (Vehicle For You)"
 *      -> Google gives you a 16-character password like: abcd efgh ijkl mnop
 *   4. Paste that 16-character password below as MAIL_PASSWORD
 *      (NOT your normal Gmail password — Gmail blocks that for SMTP).
 *   5. Set MAIL_ENABLED to true.
 *
 * Until you do this, MAIL_ENABLED stays false and the site will simply
 * skip sending emails (booking/payment features keep working normally).
 * ------------------------------------------------------------------
 */

return [
    // Flip to true once you've filled in real Gmail credentials below.
    'enabled'    => false,

    // Gmail SMTP server settings (these three rarely need to change)
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'encryption' => 'tls', // 'tls' for port 587, 'ssl' for port 465

    // Your Gmail address + App Password (see steps above)
    'username'   => 'yourbusiness@gmail.com',
    'password'   => 'your-16-char-app-password',

    // What recipients see as the sender
    'from_email' => 'yourbusiness@gmail.com',
    'from_name'  => 'Vehicle For You',
];
