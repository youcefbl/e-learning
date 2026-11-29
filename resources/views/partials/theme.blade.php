{{-- Applies the light/dark choice before the first paint (no white flash). Same key as Filament,
     so one choice covers the app, the public site and the back office. Keep in sync with
     resources/app/index.html and resources/app/lib/theme.ts. --}}
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
(function () {
    var KEY = 'filament:theme:mode', root = document.documentElement, media = window.matchMedia('(prefers-color-scheme: dark)');
    function mode() { try { var v = localStorage.getItem(KEY); return v === 'light' || v === 'dark' ? v : 'system'; } catch (e) { return 'system'; } }
    function apply() {
        var m = mode(), dark = m === 'dark' || (m === 'system' && media.matches);
        root.classList.toggle('dark', dark);
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.setAttribute('content', dark ? '#1a1d21' : '#0d6e6e');
        document.querySelectorAll('[data-theme-mode]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-theme-mode') === m)); });
    }
    apply();
    media.addEventListener('change', apply);
    window.addEventListener('storage', function (e) { if (e.key === KEY) apply(); });
    // Buttons with data-theme-mode="light|dark|system" (public site footer).
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-theme-mode]');
        if (!b) return;
        try { localStorage.setItem(KEY, b.getAttribute('data-theme-mode')); } catch (err) {}
        apply();
    });
    document.addEventListener('DOMContentLoaded', apply);
})();
</script>
