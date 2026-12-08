<!doctype html>
<html lang="<?= esc($locale) ?>" data-theme-mode="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= esc($copy['intro']) ?>">
    <title><?= esc($title) ?> · McCarney</title>
    <script>
    (() => {
        try {
            const mode = localStorage.getItem('mcc-theme-mode') || 'system';
            const resolved = mode === 'system'
                ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                : mode;
            document.documentElement.dataset.themeMode = mode;
            document.documentElement.dataset.theme = resolved;
        } catch (_) {
            document.documentElement.dataset.theme = 'light';
        }
    })();
    </script>
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <script src="<?= base_url('assets/js/preferences.js') ?>" defer></script>
</head>
<body>
<header class="site-header">
    <a class="brand" href="<?= site_url($locale) ?>" aria-label="McCarney Portfolio">
        <span class="brand-mark" aria-hidden="true">M</span>
        <span class="brand-name">McCarney<small>CONSULTING</small></span>
    </a>
    <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-nav">
        <span class="sr-only">Menu</span><span aria-hidden="true">☰</span>
    </button>
    <nav id="primary-nav" class="primary-nav" aria-label="Primary navigation">
        <a href="<?= site_url($locale) ?>"><?= esc($copy['nav_home']) ?></a>
        <a href="#products"><?= esc($copy['nav_products']) ?></a>
        <a href="#how-it-works"><?= esc($copy['nav_how']) ?></a>
        <a href="https://mc-carney.com/"><?= esc($copy['nav_company']) ?></a>
    </nav>
    <div class="header-tools">
        <label class="sr-only" for="language-select"><?= esc($copy['language']) ?></label>
        <select id="language-select" aria-label="<?= esc($copy['language']) ?>">
            <option value="en" <?= $locale === 'en' ? 'selected' : '' ?>>EN</option>
            <option value="de" <?= $locale === 'de' ? 'selected' : '' ?>>DE</option>
        </select>
        <label class="sr-only" for="theme-select"><?= esc($copy['theme']) ?></label>
        <select id="theme-select" aria-label="<?= esc($copy['theme']) ?>">
            <option value="system"><?= esc($copy['system']) ?></option>
            <option value="light"><?= esc($copy['light']) ?></option>
            <option value="dark"><?= esc($copy['dark']) ?></option>
        </select>
        <a class="button button-small" href="#products"><?= esc($copy['primary']) ?></a>
    </div>
</header>
<main><?= $this->renderSection('content') ?></main>
<footer class="site-footer">
    <a class="footer-brand" href="https://mc-carney.com/">McCarney Consulting</a>
    <p><?= esc($copy['footer']) ?></p>
    <p>© <?= date('Y') ?> McCarney Consulting GmbH</p>
</footer>
</body>
</html>
