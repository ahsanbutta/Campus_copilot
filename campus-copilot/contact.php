<?php
// ============================================================
// Campus Copilot — contact.php (Public Contact Page)
// Displays university contact info and stores inquiries in MySQL.
// ============================================================
$layout = 'public';
$pageTitle = 'Contact';
$seoTitle = 'Contact — Campus Copilot Student Portal';
$metaDescription = 'Send questions or feedback to the Campus Copilot student project team and find official Minhaj University Lahore CMS links.';
$canonicalSlug = 'contact';
$active = 'contact';
require_once __DIR__ . '/includes/header.php';

$msgOk = '';
$msgErr = '';
$name = '';
$email = '';
$subject = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_contact'])) {
    require_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $email === '' || $subject === '' || $message === '') {
        $msgErr = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msgErr = 'Please enter a valid email address.';
    } else {
        try {
            $stmt = db()->prepare(
                "INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$name, $email, $subject, $message]);
            $msgOk = 'Thank you. Your message has been recorded and will be reviewed shortly.';
            $name = $email = $subject = $message = '';
        } catch (PDOException $e) {
            $msgErr = 'Could not save your message: ' . $e->getMessage();
        }
    }
}
?>
<div class="wrap">
    <div class="page-head">
        <div>
            <span class="eyebrow">Get in Touch</span>
            <h1 class="page-title">Contact Campus Copilot</h1>
            <p class="subtitle">Questions about the student portal, feedback, or academic support links for Minhaj University Lahore.</p>
        </div>
    </div>

    <div class="grid-2">
        <section class="card">
            <h2>Send a Message</h2>
            <?php if ($msgOk): ?><div class="alert ok"><?php echo h($msgOk); ?></div><?php endif; ?>
            <?php if ($msgErr): ?><div class="alert error"><?php echo h($msgErr); ?></div><?php endif; ?>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Full Name
                    <input type="text" name="name" value="<?php echo h($name); ?>" placeholder="Your full name" required>
                </label>
                <label>Email Address
                    <input type="email" name="email" value="<?php echo h($email); ?>" placeholder="student@example.com" required>
                </label>
                <label>Subject
                    <input type="text" name="subject" value="<?php echo h($subject); ?>" placeholder="How can we help?" required>
                </label>
                <label>Message
                    <textarea name="message" rows="5" placeholder="Write your message here..." required><?php echo h($message); ?></textarea>
                </label>
                <button type="submit" name="send_contact" class="btn">Send Message</button>
            </form>
        </section>

        <section class="card">
            <h2>University &amp; Portal Information</h2>
            <ul class="list">
                <li><strong>Institution:</strong> Minhaj University Lahore, Pakistan</li>
                <li><strong>Official CMS Portal:</strong> <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener">cms.mul.edu.pk</a></li>
                <li><strong>Fee Payment Channels:</strong> Meezan Bank, Finja, and Easypaisa (via Finja) — verify exact challan amounts on CMS.</li>
                <li><strong>Complaint Handling:</strong> Registered students can submit hostel, transport, or administrative complaints inside the portal with automatic department routing and a 3-day SLA.</li>
            </ul>
            <div class="alert warn">
                For official exam schedules, fee amounts, or grade disputes, always verify directly with your department or on <strong>cms.mul.edu.pk</strong>.
            </div>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
