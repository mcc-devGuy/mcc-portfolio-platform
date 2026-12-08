(() => {
    const root = document.documentElement;
    const themeSelect = document.getElementById('theme-select');
    const languageSelect = document.getElementById('language-select');
    const menuToggle = document.querySelector('.menu-toggle');
    const nav = document.getElementById('primary-nav');

    const applyTheme = (mode) => {
        const valid = ['light', 'dark', 'system'].includes(mode) ? mode : 'system';
        const resolved = valid === 'system'
            ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
            : valid;
        root.dataset.themeMode = valid;
        root.dataset.theme = resolved;
        if (themeSelect) themeSelect.value = valid;
    };

    let mode = 'system';
    try { mode = localStorage.getItem('mcc-theme-mode') || 'system'; } catch (_) {}
    applyTheme(mode);

    if (themeSelect) {
        themeSelect.addEventListener('change', () => {
            applyTheme(themeSelect.value);
            try { localStorage.setItem('mcc-theme-mode', themeSelect.value); } catch (_) {}
        });
    }

    const media = window.matchMedia('(prefers-color-scheme: dark)');
    media.addEventListener?.('change', () => {
        if (root.dataset.themeMode === 'system') applyTheme('system');
    });

    if (languageSelect) {
        languageSelect.addEventListener('change', () => {
            const locale = languageSelect.value === 'de' ? 'de' : 'en';
            try { document.cookie = 'mcc_locale=' + locale + '; Path=/; Max-Age=31536000; SameSite=Lax; Secure'; } catch (_) {}
            window.location.href = '/' + locale;
        });
    }

    if (menuToggle && nav) {
        menuToggle.addEventListener('click', () => {
            const expanded = menuToggle.getAttribute('aria-expanded') === 'true';
            menuToggle.setAttribute('aria-expanded', String(!expanded));
            nav.classList.toggle('is-open', !expanded);
        });
    }
})();
