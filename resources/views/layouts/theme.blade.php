<script>
    (function () {
        var preferred = window.matchMedia('(prefers-color-scheme: dark)');
        var saved;
        try { saved = localStorage.getItem('crm.theme'); } catch (_) {}
        if (saved !== 'light' && saved !== 'dark') saved = null;

        var mode = saved || (preferred.matches ? 'dark' : 'light');
        function apply(next) {
            mode = next;
            document.documentElement.dataset.theme = next;
        }
        apply(mode);

        document.addEventListener('DOMContentLoaded', function () {
            var button = document.querySelector('[data-theme-toggle]');
            function paint() {
                if (!button) return;
                var darkMode = mode === 'dark';
                button.setAttribute('aria-pressed', String(darkMode));
                button.title = darkMode ? 'Switch to light mode' : 'Switch to dark mode';
                button.querySelector('[data-theme-icon-dark]').style.display = darkMode ? 'none' : '';
                button.querySelector('[data-theme-icon-light]').style.display = darkMode ? '' : 'none';
            }
            if (button) button.addEventListener('click', function () {
                saved = mode === 'dark' ? 'light' : 'dark';
                apply(saved);
                try { localStorage.setItem('crm.theme', saved); } catch (_) {}
                paint();
            });
            function systemChanged(event) {
                if (saved) return;
                apply(event.matches ? 'dark' : 'light');
                paint();
            }
            if (preferred.addEventListener) preferred.addEventListener('change', systemChanged);
            else if (preferred.addListener) preferred.addListener(systemChanged);
            paint();
        });
    })();
</script>
