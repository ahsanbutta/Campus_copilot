// Campus Copilot — assets/notifications.js (Phase 2)
// Registers Service Worker (sw.js), polls api/notifications.php,
// updates live bell badges, fires Browser Notification API alerts,
// and plays the soft chime (assets/alarm.wav) respecting mute & quiet hours.
(function () {
    var sideBadge = document.getElementById('notif-badge');
    var topBadge = document.getElementById('topbar-notif-badge');
    var enableBtn = document.getElementById('enableBrowserAlerts');
    var testAlarmBtn = document.getElementById('testAlarmBtn');
    var basePath = document.body.getAttribute('data-base-path') || '';
    var audio = null;
    var swReg = null;
    var lastSeenId = parseInt(sessionStorage.getItem('cc_last_notif_id') || '0', 10) || 0;
    var initialized = lastSeenId > 0;

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(basePath + 'sw.js').then(function (reg) {
            swReg = reg;
        }).catch(function () {});
    }

    function playAlarm() {
        try {
            if (!audio) {
                audio = new Audio(basePath + 'assets/alarm.wav');
                audio.volume = 0.55;
            }
            audio.currentTime = 0;
            audio.play().catch(function () {});
        } catch (e) {}
    }

    function fireBrowserNotification(title, body, link) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return;
        var opts = { body: body, data: { url: link || (basePath + 'notifications.php') } };
        if (swReg && swReg.showNotification) {
            swReg.showNotification(title, opts).catch(function () {
                new Notification(title, { body: body });
            });
        } else {
            new Notification(title, { body: body });
        }
    }

    function showToast(alertItem) {
        var existing = document.getElementById('liveAlertToast');
        if (existing) existing.remove();
        var toast = document.createElement('div');
        toast.id = 'liveAlertToast';
        toast.className = 'live-toast';
        toast.setAttribute('role', 'status');
        var strong = document.createElement('strong');
        strong.textContent = alertItem.title;
        var p = document.createElement('p');
        p.textContent = alertItem.body;
        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn secondary small';
        closeBtn.textContent = 'Dismiss';
        closeBtn.addEventListener('click', function () { toast.remove(); });
        toast.appendChild(strong);
        toast.appendChild(p);
        toast.appendChild(closeBtn);
        document.body.appendChild(toast);
        setTimeout(function () { if (toast.parentNode) toast.remove(); }, 12000);
    }

    function updateBadges(count) {
        [sideBadge, topBadge].forEach(function (el) {
            if (!el) return;
            el.textContent = String(count);
            el.classList.toggle('is-hidden', count <= 0);
        });
    }

    function poll() {
        var url = basePath + 'api/notifications.php?since_id=' + encodeURIComponent(lastSeenId);
        fetch(url)
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || typeof data.unread === 'undefined') return;
                updateBadges(parseInt(data.unread, 10) || 0);

                if (initialized && Array.isArray(data.alerts) && data.alerts.length > 0) {
                    var newest = data.alerts[0];
                    showToast(newest);
                    if (data.alarm_enabled) {
                        playAlarm();
                    }
                    if (data.push_enabled) {
                        fireBrowserNotification(newest.title, newest.body, newest.link);
                    }
                }
                if (typeof data.latest_id === 'number' && data.latest_id > lastSeenId) {
                    lastSeenId = data.latest_id;
                    sessionStorage.setItem('cc_last_notif_id', String(lastSeenId));
                }
                initialized = true;
            })
            .catch(function () {});
    }

    if (enableBtn && 'Notification' in window) {
        if (Notification.permission === 'granted') {
            enableBtn.textContent = 'Browser Alerts Enabled';
            enableBtn.disabled = true;
        }
        enableBtn.addEventListener('click', function () {
            Notification.requestPermission().then(function (perm) {
                if (perm === 'granted') {
                    enableBtn.textContent = 'Browser Alerts Enabled';
                    enableBtn.disabled = true;
                    fireBrowserNotification('Campus Copilot Alerts Enabled', 'You will receive live browser alerts and reminders according to your Profile settings.');
                }
            });
        });
    }

    if (testAlarmBtn) {
        testAlarmBtn.addEventListener('click', function () {
            playAlarm();
            showToast({ title: 'Test Alarm Chime', body: 'This soft chime plays when a lecture reminder or urgent alert arrives while the portal is open.' });
            fireBrowserNotification('Campus Copilot — Test Alarm', 'Your browser push & alarm channel is working.');
        });
    }

    poll();
    setInterval(poll, 30000);
})();
