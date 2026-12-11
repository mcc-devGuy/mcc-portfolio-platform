<?php
$isGerman = ($locale ?? 'en') === 'de';
$t = static fn(string $en, string $de): string => $isGerman ? $de : $en;
$formatDate = static function (string $value) use ($isGerman): string {
    try {
        $date = new DateTimeImmutable($value);
        $formatter = new IntlDateFormatter(
            $isGerman ? 'de_DE' : 'en_GB',
            IntlDateFormatter::MEDIUM,
            IntlDateFormatter::SHORT,
            date_default_timezone_get()
        );
        return $formatter->format($date) ?: $value;
    } catch (Throwable) {
        return $value;
    }
};
$page = (int) $notifications['page'];
$totalPages = (int) $notifications['total_pages'];
?>
<!doctype html>
<html lang="<?= $isGerman ? 'de' : 'en' ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($t('Notifications', 'Benachrichtigungen')) ?> · McCarney</title>
<link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
<style>
.notice-page{max-width:900px;margin:0 auto;padding:44px 24px 80px}
.notice-panel{background:var(--surface);border:1px solid var(--line);border-radius:16px;padding:24px;margin:20px 0}
.notice-muted{color:var(--muted);font-size:13px}
.notice-form{display:grid;gap:14px}
.notice-form label{display:flex;gap:10px;align-items:center}
.notice-list-heading,.notice-pagination{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
.notice-list-heading h2{margin:0}
.notice-list{margin-top:12px}
.notice-item{padding:18px 16px;margin:12px 0;border:1px solid var(--line);border-left:4px solid transparent;border-radius:10px;background:var(--surface)}
.notice-item.is-unread{border-left-color:var(--brand);background:var(--surface-soft)}
.notice-item p{margin:7px 0}
.notice-item strong{font-weight:650}
.notice-status{display:inline-block;font-size:12px;font-weight:700;margin-right:8px}
.notice-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:10px}
.notice-actions form{display:inline}
.notice-actions button,.notice-pagination a{font:inherit}
.notice-pagination{border-top:1px solid var(--line);padding-top:18px;margin-top:18px}
.notice-pagination a[aria-disabled="true"]{opacity:.45;pointer-events:none}
.notice-empty{padding:28px 8px;text-align:center}
.notice-empty h3{margin:0 0 8px}
.notice-nav-count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:var(--brand);color:#fff;font-size:11px;font-weight:700}
@media(max-width:600px){.notice-page{padding:28px 16px 56px}.notice-panel{padding:18px}.notice-list-heading{align-items:flex-start}}
</style>
</head>
<body>
<header class="site-header">
<a href="<?= site_url('/') ?>" class="brand"><span class="brand-mark">M</span><span class="brand-name">McCarney<small>DIGITAL ASSURANCE</small></span></a>
<nav class="primary-nav" aria-label="<?= esc($t('Account navigation', 'Kontonavigation')) ?>">
<a href="<?= site_url('account/support') ?>"><?= esc($t('Support', 'Support')) ?></a>
<a href="<?= site_url('account/notifications') ?>" aria-current="page"><?= esc($t('Notifications', 'Benachrichtigungen')) ?><?php if ((int) $notifications['unread_count'] > 0): ?> <span class="notice-nav-count" aria-label="<?= esc($t((string) $notifications['unread_count'] . ' unread notifications', (string) $notifications['unread_count'] . ' ungelesene Benachrichtigungen')) ?>"><?= (int) $notifications['unread_count'] ?></span><?php endif ?></a>
</nav>
</header>
<main class="notice-page">
<p class="eyebrow"><?= esc($t('YOUR ACCOUNT', 'IHR KONTO')) ?></p>
<h1><?= esc($t('Notifications', 'Benachrichtigungen')) ?></h1>
<?php if (isset($_GET['saved'])): ?><p role="status"><?= esc($t('Preferences saved.', 'Einstellungen gespeichert.')) ?></p><?php endif ?>
<?php if (isset($_GET['error'])): ?><p role="alert"><?= esc($t('Preferences could not be saved.', 'Einstellungen konnten nicht gespeichert werden.')) ?></p><?php endif ?>
<?php if (isset($_GET['read_all'])): ?><p role="status"><?= esc($t('All notifications have been marked as read.', 'Alle Benachrichtigungen wurden als gelesen markiert.')) ?></p><?php endif ?>

<section class="notice-panel" aria-labelledby="notice-preferences-title">
<h2 id="notice-preferences-title"><?= esc($t('Notification preferences', 'Benachrichtigungseinstellungen')) ?></h2>
<p class="notice-muted"><?= esc($t('Email is a saved preference only. Email delivery is not active yet.', 'E-Mail ist derzeit nur eine gespeicherte Präferenz. Der E-Mail-Versand ist noch nicht aktiviert.')) ?></p>
<form class="notice-form" method="post" action="<?= site_url('account/notifications/preferences') ?>">
<?= csrf_field() ?>
<label><input type="checkbox" name="support_replies_in_app" value="1" <?= (int) $preferences['support_replies_in_app'] === 1 ? 'checked' : '' ?>> <?= esc($t('In-app alerts when support replies', 'In-App-Hinweise bei Supportantworten')) ?></label>
<label><input type="checkbox" name="support_replies_email" value="1" <?= (int) $preferences['support_replies_email'] === 1 ? 'checked' : '' ?>> <?= esc($t('Email notification preference (not yet delivered)', 'E-Mail-Benachrichtigung vormerken (noch kein Versand)')) ?></label>
<button class="button" type="submit"><?= esc($t('Save preferences', 'Einstellungen speichern')) ?></button>
</form>
</section>

<section class="notice-panel" aria-labelledby="notice-list-title">
<div class="notice-list-heading">
<div>
<h2 id="notice-list-title"><?= esc($t('Notifications', 'Benachrichtigungen')) ?></h2>
<p class="notice-muted" aria-live="polite"><?= esc(sprintf($t('%d unread · %d total', '%d ungelesen · %d insgesamt'), (int) $notifications['unread_count'], (int) $notifications['total_count'])) ?></p>
</div>
<?php if ((int) $notifications['unread_count'] > 0): ?>
<form method="post" action="<?= site_url('account/notifications/read-all') ?>"><?= csrf_field() ?><button class="button" type="submit"><?= esc($t('Mark all as read', 'Alle als gelesen markieren')) ?></button></form>
<?php endif ?>
</div>

<?php if ($notifications['items'] === []): ?>
<div class="notice-empty" role="status">
<h3><?= esc($t('You are all caught up', 'Alles auf dem neuesten Stand')) ?></h3>
<p class="notice-muted"><?= esc($t('There are no notifications to show right now. We will list relevant account updates here.', 'Aktuell gibt es keine Benachrichtigungen. Relevante Konto-Updates erscheinen künftig hier.')) ?></p>
</div>
<?php else: ?>
<div class="notice-list" aria-label="<?= esc($t('Notification list', 'Benachrichtigungsliste')) ?>">
<?php foreach ($notifications['items'] as $item): $unread = $item['read_at'] === null; ?>
<article class="notice-item<?= $unread ? ' is-unread' : '' ?>"<?= $unread ? ' aria-label="' . esc($t('Unread notification', 'Ungelesene Benachrichtigung')) . '"' : '' ?>>
<div class="notice-status"><?= esc($unread ? $t('UNREAD', 'UNGELESEN') : $t('READ', 'GELESEN')) ?></div>
<strong><?= esc($t('A support team member replied to your request.', 'Das Supportteam hat auf Ihre Anfrage geantwortet.')) ?></strong>
<p class="notice-muted"><time datetime="<?= esc(date('c', strtotime($item['created_at']))) ?>"><?= esc($formatDate($item['created_at'])) ?></time></p>
<div class="notice-actions">
<a href="<?= site_url('account/support?request=' . (int) $item['resource_id']) ?>"><?= esc($t('Open request', 'Anfrage öffnen')) ?></a>
<?php if ($unread): ?>
<form method="post" action="<?= site_url('account/notifications/' . (int) $item['id'] . '/read') ?>"><?= csrf_field() ?><button type="submit"><?= esc($t('Mark as read', 'Als gelesen markieren')) ?></button></form>
<?php endif ?>
</div>
</article>
<?php endforeach ?>
</div>
<?php endif ?>

<?php if ($totalPages > 1): ?>
<nav class="notice-pagination" aria-label="<?= esc($t('Notification pages', 'Benachrichtigungsseiten')) ?>">
<a class="button button-outline button-small" href="<?= site_url('account/notifications?page=' . max(1, $page - 1)) ?>"<?= $page <= 1 ? ' aria-disabled="true" tabindex="-1"' : '' ?>><?= esc($t('Previous', 'Zurück')) ?></a>
<span class="notice-muted" aria-current="page"><?= esc(sprintf($t('Page %d of %d', 'Seite %d von %d'), $page, $totalPages)) ?></span>
<a class="button button-outline button-small" href="<?= site_url('account/notifications?page=' . min($totalPages, $page + 1)) ?>"<?= $page >= $totalPages ? ' aria-disabled="true" tabindex="-1"' : '' ?>><?= esc($t('Next', 'Weiter')) ?></a>
</nav>
<?php endif ?>
</section>
</main>
</body>
</html>
