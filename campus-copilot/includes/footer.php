<?php
$basePath = $basePath ?? '';
$layout = $layout ?? 'app';
$uiJs = file_exists(__DIR__ . '/../assets/ui.min.js') ? 'assets/ui.min.js' : 'assets/ui.js';
$layoutJs = file_exists(__DIR__ . '/../assets/layout.min.js') ? 'assets/layout.min.js' : 'assets/layout.js';
$notifJs = file_exists(__DIR__ . '/../assets/notifications.min.js') ? 'assets/notifications.min.js' : 'assets/notifications.js';
?>
<?php if ($layout === 'public'): ?>
</main>
<footer class="pub-footer">
    <div class="wrap pub-footer-grid">
        <div>
            <strong class="pub-footer-brand">Campus Copilot</strong>
            <p class="footer-note">Student portal built for Minhaj University Lahore. Official CMS submissions, fee amounts, and payments must always be completed directly on <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener">cms.mul.edu.pk</a>.</p>
        </div>
        <div>
            <h4>Website</h4>
            <ul class="footer-col-list">
                <li><a href="<?php echo h(public_url('', $basePath)); ?>">Home</a></li>
                <li><a href="<?php echo h(public_url('features', $basePath)); ?>">Features</a></li>
                <li><a href="<?php echo h(public_url('articles', $basePath)); ?>">Student Guides</a></li>
                <li><a href="<?php echo h(public_url('about', $basePath)); ?>">About</a></li>
                <li><a href="<?php echo h(public_url('faq', $basePath)); ?>">FAQ</a></li>
                <li><a href="<?php echo h(public_url('contact', $basePath)); ?>">Contact</a></li>
            </ul>
        </div>
        <div>
            <h4>Student Access</h4>
            <ul class="footer-col-list">
                <li><a href="<?php echo h($basePath); ?>login.php">Sign In</a></li>
                <li><a href="<?php echo h($basePath); ?>register.php">Create Account</a></li>
                <li><a href="https://cms.mul.edu.pk" target="_blank" rel="noopener">MUL CMS Portal</a></li>
            </ul>
        </div>
    </div>
    <div class="wrap pub-footer-bottom">
        <span>Campus Copilot — Independent Student Project for Minhaj University Lahore</span>
        <span>Not an official Minhaj University Lahore website</span>
    </div>
</footer>
<script src="<?php echo h($basePath . $uiJs); ?>" defer></script>
<?php else: ?>
        </main>
        <footer class="app-footer">
            <span>Campus Copilot — Minhaj University Lahore</span>
            <span>Verify official fee amounts &amp; submissions on <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener">cms.mul.edu.pk</a></span>
        </footer>
    </div>
</div>
<script src="<?php echo h($basePath . $layoutJs); ?>" defer></script>
<script src="<?php echo h($basePath . $uiJs); ?>" defer></script>
<script src="<?php echo h($basePath . $notifJs); ?>" defer></script>
<?php endif; ?>
</body>
</html>
