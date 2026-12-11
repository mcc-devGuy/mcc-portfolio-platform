<?php
$isGerman=($locale??'en')==='de';
$t=static fn(string $en,string $de):string=>$isGerman?$de:$en;
?>
<!doctype html>
<html lang="<?= $isGerman?'de':'en' ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($t('Notifications','Benachrichtigungen')) ?> · McCarney</title>
<link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
<style>
.notice-page{max-width:900px;margin:0 auto;padding:44px 24px 80px}.notice-panel{background:var(--surface);border:1px solid var(--line);border-radius:16px;padding:24px;margin:20px 0}.notice-item{padding:16px 0;border-bottom:1px solid var(--line)}.notice-item:last-child{border:0}.notice-muted{color:var(--muted);font-size:13px}.notice-form{display:grid;gap:14px}.notice-form label{display:flex;gap:10px;align-items:center}.notice-item form{display:inline}
</style>
</head>
<body>
<header class="site-header"><a href="<?= site_url('/') ?>" class="brand"><span class="brand-mark">M</span><span class="brand-name">McCarney<small>DIGITAL ASSURANCE</small></span></a><nav class="primary-nav"><a href="<?= site_url('account/support') ?>"><?= esc($t('Support','Support')) ?></a></nav></header>
<main class="notice-page">
<p class="eyebrow"><?= esc($t('YOUR ACCOUNT','IHR KONTO')) ?></p><h1><?= esc($t('Notifications','Benachrichtigungen')) ?></h1>
<?php if(isset($_GET['saved'])): ?><p role="status"><?= esc($t('Preferences saved.','Einstellungen gespeichert.')) ?></p><?php endif ?>
<?php if(isset($_GET['error'])): ?><p role="alert"><?= esc($t('Preferences could not be saved.','Einstellungen konnten nicht gespeichert werden.')) ?></p><?php endif ?>
<section class="notice-panel"><h2><?= esc($t('Notification preferences','Benachrichtigungseinstellungen')) ?></h2>
<p class="notice-muted"><?= esc($t('Email is a saved preference only. Email delivery is not active yet.','E-Mail ist derzeit nur eine gespeicherte Präferenz. Der E-Mail-Versand ist noch nicht aktiviert.')) ?></p>
<form class="notice-form" method="post" action="<?= site_url('account/notifications/preferences') ?>"><?= csrf_field() ?>
<label><input type="checkbox" name="support_replies_in_app" value="1" <?= (int)$preferences['support_replies_in_app']===1?'checked':'' ?>> <?= esc($t('In-app alerts when support replies','In-App-Hinweise bei Supportantworten')) ?></label>
<label><input type="checkbox" name="support_replies_email" value="1" <?= (int)$preferences['support_replies_email']===1?'checked':'' ?>> <?= esc($t('Email notification preference (not yet delivered)','E-Mail-Benachrichtigung vormerken (noch kein Versand)')) ?></label>
<button class="button" type="submit"><?= esc($t('Save preferences','Einstellungen speichern')) ?></button></form></section>
<section class="notice-panel"><h2><?= esc($t('Recent notifications','Letzte Benachrichtigungen')) ?> · <?= (int)$notifications['unread_count'] ?></h2>
<?php if($notifications['items']===[]): ?><p><?= esc($t('You have no notifications yet.','Sie haben noch keine Benachrichtigungen.')) ?></p><?php else: foreach($notifications['items'] as $item): ?>
<article class="notice-item"><strong><?= esc($t('A support team member replied to your request.','Das Supportteam hat auf Ihre Anfrage geantwortet.')) ?></strong>
<p class="notice-muted"><?= esc($item['created_at']) ?> · <?= (int)$item['read_at']===0?esc($t('Unread','Ungelesen')):esc($t('Read','Gelesen')) ?></p>
<a href="<?= site_url('account/support?request='.(int)$item['resource_id']) ?>"><?= esc($t('Open request','Anfrage öffnen')) ?></a>
<?php if($item['read_at']===null): ?><form method="post" action="<?= site_url('account/notifications/'.(int)$item['id'].'/read') ?>"><?= csrf_field() ?><button type="submit"><?= esc($t('Mark as read','Als gelesen markieren')) ?></button></form><?php endif ?>
</article>
<?php endforeach; endif ?></section>
</main></body></html>
