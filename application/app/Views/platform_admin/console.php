<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= esc($csrfToken, 'attr') ?>">
    <meta name="description" content="Protected McCarney platform administration">
    <title>Platform administration · McCarney</title>
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/platform-admin.css') ?>">
    <script src="<?= base_url('assets/js/platform-admin.js') ?>" defer></script>
</head>
<body class="admin-body">
<header class="admin-header">
    <a class="brand" href="<?= site_url('/') ?>" aria-label="McCarney">
        <span class="brand-mark" aria-hidden="true">M</span>
        <span class="brand-name">McCarney<small>PLATFORM ADMIN</small></span>
    </a>
    <div class="admin-header-tools">
        <label class="sr-only" for="admin-language">Language</label>
        <select id="admin-language" aria-label="Language">
            <option value="en" selected>English</option>
            <option value="de">Deutsch</option>
        </select>
        <a class="admin-exit" href="<?= site_url('/') ?>" data-i18n="back">Back to platform</a>
        <form method="post" action="<?= site_url('logout') ?>">
            <?= csrf_field() ?>
            <button class="admin-logout" type="submit" data-i18n="signOut">Sign out</button>
        </form>
    </div>
</header>
<main class="admin-shell" id="admin-console" data-api="<?= esc(site_url('platform-admin'), 'attr') ?>">
    <div class="admin-heading">
        <div>
            <p class="admin-eyebrow" data-i18n="eyebrow">MCCARNEY · CONTROL PLANE</p>
            <h1 data-i18n="title">Platform administration</h1>
            <p class="admin-intro" data-i18n="intro">Manage platform accounts, workspaces, privileged roles and audit events.</p>
        </div>
        <span class="admin-security"><span aria-hidden="true">●</span> <span data-i18n="secure">MFA-protected session</span></span>
    </div>

    <nav class="admin-tabs" aria-label="Administration sections">
        <button type="button" class="is-active" data-section="users" data-i18n="users">Users</button>
        <button type="button" data-section="organisations" data-i18n="organisations">Organisations</button>
        <button type="button" data-section="roles" data-i18n="roles">Platform roles</button>
        <button type="button" data-section="audit" data-i18n="audit">Audit events</button>
    </nav>

    <section class="admin-panel" aria-live="polite">
        <div class="admin-panel-heading">
            <div>
                <h2 id="section-title">Users</h2>
                <p id="section-description" data-i18n="usersDescription">Platform account directory. No customer assessment content is available here.</p>
            </div>
            <button type="button" class="admin-refresh" id="refresh-button" data-i18n="refresh">Refresh</button>
        </div>
        <div class="admin-filters" id="filters">
            <label><span data-i18n="search">Search</span><input id="search-input" type="search" maxlength="120" placeholder="Email, name or ID"></label>
            <label><span data-i18n="status">Status</span><select id="status-filter">
                <option value="" data-i18n="allStatuses">All active records</option>
                <option value="active" data-i18n="active">Active</option>
                <option value="pending" data-i18n="pending">Pending</option>
                <option value="suspended" data-i18n="suspended">Suspended</option>
                <option value="deleted" data-i18n="deleted">Deleted</option>
            </select></label>
            <button type="button" class="admin-search" id="search-button" data-i18n="apply">Apply</button>
        </div>
        <div id="admin-message" class="admin-message" role="status" hidden></div>
        <div id="admin-content" class="admin-content">
            <p class="admin-loading" data-i18n="loading">Loading protected directory…</p>
        </div>
        <div id="admin-pagination" class="admin-pagination" hidden>
            <button type="button" id="previous-page" data-i18n="previous">Previous</button>
            <span id="page-label"></span>
            <button type="button" id="next-page" data-i18n="next">Next</button>
        </div>
        <div id="role-workbench" class="role-workbench" hidden></div>
    </section>
    <p class="admin-footnote" data-i18n="footnote">Access is permission-checked on every request. This console does not provide general tenant-content browsing. Audit events are read-only here and are not represented as tamper-proof.</p>
</main>
</body>
</html>
