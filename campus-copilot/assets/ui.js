// Campus Copilot — assets/ui.js (Phase 2)
// Dark/Light mode toggle, public mobile menu toggle,
// reduced-motion-safe animated KPI counters, and scroll reveal.
(function () {
    var root = document.documentElement;
    var toggle = document.getElementById('themeToggle');
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function syncThemeButton() {
        if (!toggle) return;
        var isDark = root.getAttribute('data-theme') === 'dark';
        toggle.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        toggle.setAttribute('title', isDark ? 'Switch to light mode' : 'Switch to dark mode');
        var label = toggle.querySelector('.theme-label');
        if (label) label.textContent = isDark ? 'Light' : 'Dark';
    }

    if (toggle) {
        syncThemeButton();
        toggle.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('cc_theme', next); } catch (e) {}
            syncThemeButton();
        });
    }

    // Public mobile navigation menu toggle
    var pubMenuBtn = document.getElementById('pubMenuToggle');
    var pubDrawer = document.getElementById('pubNavDrawer');
    if (pubMenuBtn && pubDrawer) {
        pubMenuBtn.addEventListener('click', function () {
            var open = !pubDrawer.classList.contains('is-open');
            pubDrawer.classList.toggle('is-open', open);
            pubMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // Animated KPI counters (respects prefers-reduced-motion)
    document.querySelectorAll('[data-count-to]').forEach(function (el) {
        var target = parseFloat(el.getAttribute('data-count-to'));
        var suffix = el.getAttribute('data-count-suffix') || '';
        var decimals = parseInt(el.getAttribute('data-count-decimals') || '0', 10);
        if (isNaN(target)) return;

        if (reducedMotion) {
            el.textContent = (decimals > 0 ? target.toFixed(decimals) : Math.round(target)) + suffix;
            return;
        }

        var startTs = null;
        var duration = 520;
        function step(ts) {
            if (!startTs) startTs = ts;
            var p = Math.min(1, (ts - startTs) / duration);
            var eased = 1 - Math.pow(1 - p, 3);
            var val = target * eased;
            el.textContent = (decimals > 0 ? val.toFixed(decimals) : Math.round(val)) + suffix;
            if (p < 1) {
                requestAnimationFrame(step);
            } else {
                el.textContent = (decimals > 0 ? target.toFixed(decimals) : Math.round(target)) + suffix;
            }
        }
        requestAnimationFrame(step);
    });

    // Subtle scroll-reveal animations (respects prefers-reduced-motion)
    var reveals = document.querySelectorAll('.reveal');
    if (reveals.length > 0) {
        if (reducedMotion || !('IntersectionObserver' in window)) {
            reveals.forEach(function (el) { el.classList.add('is-visible'); });
        } else {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        io.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.12 });
            reveals.forEach(function (el) { io.observe(el); });
        }
    }

    // PWA Install prompt button
    var installBtn = document.getElementById('pwaInstallBtn');
    var deferredPrompt = null;
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        if (installBtn) installBtn.classList.remove('is-hidden');
    });
    if (installBtn) {
        installBtn.addEventListener('click', function () {
            if (!deferredPrompt) return;
            deferredPrompt.prompt();
            deferredPrompt.userChoice.finally(function () {
                deferredPrompt = null;
                installBtn.classList.add('is-hidden');
            });
        });
    }
})();
