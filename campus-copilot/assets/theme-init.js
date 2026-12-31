// Campus Copilot — assets/theme-init.js
// Runs in <head> before paint to apply saved or OS theme without flash.
(function () {
    try {
        var saved = localStorage.getItem('cc_theme');
        var dark = saved ? (saved === 'dark') : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
    } catch (e) {}
})();
