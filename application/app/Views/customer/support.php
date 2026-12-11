<?php
$isGerman = ($locale ?? 'en') === 'de';
$t = static function (string $en, string $de) use ($isGerman): string {
    return $isGerman ? $de : $en;
};
$statusLabels = [
    'new' => $t('New', 'Neu'),
    'open' => $t('Open', 'Offen'),
    'pending_customer' => $t('Waiting for you', 'Wartet auf Sie'),
    'resolved' => $t('Resolved', 'Gelöst'),
    'closed' => $t('Closed', 'Geschlossen'),
];
$typeLabels = [
    'general' => $t('General question', 'Allgemeine Frage'),
    'product_support' => $t('Product support', 'Produktsupport'),
    'billing' => $t('Billing', 'Abrechnung'),
    'account' => $t('Account access', 'Kontozugang'),
];
?>
<!doctype html>
<html lang="<?= $isGerman ? 'de' : 'en' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= esc($t('Submit and track your McCarney support requests', 'McCarney-Supportanfragen einreichen und verfolgen')) ?>">
    <title><?= esc($t('My support requests', 'Meine Supportanfragen')) ?> · McCarney</title>
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <style>
        .support-page{max-width:1040px;margin:0 auto;padding:48px 24px 80px}
        .support-page h1{font-size:clamp(32px,4vw,48px);letter-spacing:-.04em;line-height:1.12;margin:8px 0 14px}
        .support-intro{max-width:760px;color:var(--muted);margin-bottom:30px}
        .support-panel{background:var(--surface);border:1px solid var(--line);border-radius:16px;padding:clamp(20px,3vw,30px);margin:22px 0;box-shadow:var(--shadow)}
        .support-panel h2{margin-top:0;font-size:21px}
        .support-form{display:grid;gap:10px;max-width:700px}
        .support-form label{font-size:13px;font-weight:650;margin-top:8px}
        .support-form select,.support-form textarea{width:100%;border:1px solid var(--line);border-radius:10px;background:var(--surface);color:var(--text);padding:12px;font:inherit}
        .support-form textarea{resize:vertical;min-height:140px}
        .support-form button{justify-self:start;border:0;cursor:pointer;margin-top:10px}
        .support-note{color:var(--muted);font-size:12px}
        .support-alert{padding:12px 15px;border:1px solid var(--line);border-radius:10px;margin:16px 0}
        .support-table-wrap{overflow-x:auto}
        .support-table{width:100%;border-collapse:collapse;font-size:13px}
        .support-table th,.support-table td{text-align:left;padding:12px 10px;border-bottom:1px solid var(--line);white-space:nowrap}
        .support-table th{color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.06em}
        .support-table a{color:var(--brand);text-decoration:underline;text-underline-offset:3px}
        .support-nav-count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:var(--brand);color:#fff;font-size:11px;font-weight:700}.support-detail-message{white-space:pre-wrap;overflow-wrap:anywhere;background:var(--surface-soft);border-radius:10px;padding:16px}
        @media(max-width:640px){.support-page{padding-top:30px}.support-panel{padding:18px}}
    </style>
</head>
<body>
<header class="site-header">
    <a href="<?= site_url('/') ?>" class="brand" aria-label="McCarney">
        <span class="brand-mark" aria-hidden="true">M</span><span class="brand-name">McCarney<small>DIGITAL ASSURANCE</small></span>
    </a>
    <nav class="primary-nav" aria-label="<?= esc($t('Account navigation', 'Kontonavigation')) ?>">
        <a href="<?= site_url('/') ?>"><?= esc($t('Platform overview', 'Plattformübersicht')) ?></a>
        <a href="<?= site_url('account/support') ?>" aria-current="page"><?= esc($t('Support', 'Support')) ?></a>
        <a href="<?= site_url('account/notifications') ?>"><?= esc($t('Notifications', 'Benachrichtigungen')) ?><?php if (($notificationUnreadCount ?? 0) > 0): ?> <span class="support-nav-count" aria-label="<?= esc($t((string) $notificationUnreadCount . ' unread notifications', (string) $notificationUnreadCount . ' ungelesene Benachrichtigungen')) ?>"><?= (int) $notificationUnreadCount ?></span><?php endif ?></a>
        <a href="<?= site_url('account/sessions') ?>"><?= esc($t('Account security', 'Kontosicherheit')) ?></a>
    </nav>
</header>
<main class="support-page">
    <p class="eyebrow"><?= esc($t('CUSTOMER AREA', 'KUNDENBEREICH')) ?></p>
    <h1><?= esc($t('My support requests', 'Meine Supportanfragen')) ?></h1>
    <p class="support-intro"><?= esc($t('Submit a request and follow its status here. You will only see requests you submitted. Staff-only notes and internal case discussions are never shown in this area.', 'Reichen Sie eine Anfrage ein und verfolgen Sie hier den Bearbeitungsstand. Sie sehen nur Ihre eigenen Anfragen. Interne Notizen und Gespräche des Supportteams werden hier niemals angezeigt.')) ?></p>

    <?php if (isset($error) && $error !== null): ?>
        <p class="support-alert" role="alert"><?= esc($error) ?></p>
    <?php endif; ?>
    <?php if (! empty($createdReference)): ?>
        <p class="support-alert" role="status"><?= esc($t('Your request was submitted. Reference:', 'Ihre Anfrage wurde übermittelt. Referenz:')) ?> #<?= esc((string) $createdReference) ?></p>
    <?php endif; ?>

    <section class="support-panel" aria-labelledby="new-request-heading">
        <h2 id="new-request-heading"><?= esc($t('Create a support request', 'Supportanfrage erstellen')) ?></h2>
        <?php if ($workspaces === []): ?>
            <p><?= esc($t('You need an active workspace before submitting a request. Set up your personal workspace or join a business workspace first.', 'Sie benötigen einen aktiven Arbeitsbereich, um eine Anfrage einzureichen. Richten Sie zuerst Ihren persönlichen Arbeitsbereich ein oder treten Sie einem Unternehmensarbeitsbereich bei.')) ?></p>
        <?php else: ?>
        <form class="support-form" method="post" action="<?= site_url('account/support') ?>">
            <?= csrf_field() ?>
            <label for="organisation_id"><?= esc($t('Workspace', 'Arbeitsbereich')) ?></label>
            <select id="organisation_id" name="organisation_id" required>
                <?php foreach ($workspaces as $workspace): ?>
                    <option value="<?= esc((string) $workspace['id']) ?>"><?= esc($workspace['display_name']) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="service_type"><?= esc($t('Request type', 'Anfragetyp')) ?></label>
            <select id="service_type" name="service_type" required>
                <?php foreach ($typeLabels as $key => $label): ?>
                    <option value="<?= esc($key) ?>"><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="description"><?= esc($t('How can we help?', 'Wie können wir Ihnen helfen?')) ?></label>
            <textarea id="description" name="description" rows="6" minlength="10" maxlength="5000" required></textarea>
            <p class="support-note"><?= esc($t('Please do not include passwords, payment-card details, special-category personal data or confidential evidence files.', 'Bitte geben Sie keine Passwörter, Zahlungskartendaten, besonderen Kategorien personenbezogener Daten oder vertraulichen Nachweisdateien an.')) ?></p>
            <button type="submit" class="button"><?= esc($t('Submit request', 'Anfrage senden')) ?></button>
        </form>
        <?php endif; ?>
    </section>

    <section class="support-panel" aria-labelledby="requests-heading">
        <h2 id="requests-heading"><?= esc($t('Your submitted requests', 'Ihre eingereichten Anfragen')) ?></h2>
        <?php if ($requests === []): ?>
            <p><?= esc($t('You have not submitted any support requests yet.', 'Sie haben bisher keine Supportanfragen eingereicht.')) ?></p>
        <?php else: ?>
            <div class="support-table-wrap">
            <table class="support-table">
                <thead><tr>
                    <th><?= esc($t('Reference', 'Referenz')) ?></th>
                    <th><?= esc($t('Workspace', 'Arbeitsbereich')) ?></th>
                    <th><?= esc($t('Type', 'Typ')) ?></th>
                    <th><?= esc($t('Status', 'Status')) ?></th>
                    <th><?= esc($t('Submitted', 'Eingereicht')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($requests as $item): ?>
                    <tr>
                        <td><a href="<?= site_url('account/support?request=' . (int) $item['id']) ?>">#<?= esc((string) $item['id']) ?></a></td>
                        <td><?= esc($item['workspace_name']) ?></td>
                        <td><?= esc($typeLabels[$item['service_type']] ?? $item['service_type']) ?></td>
                        <td><?= esc($statusLabels[$item['request_status']] ?? $item['request_status']) ?></td>
                        <td><?= esc($item['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($selectedRequest !== null): ?>
    <section class="support-panel" aria-labelledby="request-detail-heading">
        <h2 id="request-detail-heading"><?= esc($t('Request', 'Anfrage')) ?> #<?= esc((string) $selectedRequest['id']) ?></h2>
        <p><strong><?= esc($t('Status:', 'Status:')) ?></strong> <?= esc($statusLabels[$selectedRequest['request_status']] ?? $selectedRequest['request_status']) ?></p>
        <p><strong><?= esc($t('Workspace:', 'Arbeitsbereich:')) ?></strong> <?= esc($selectedRequest['workspace_name']) ?></p>
        <p><strong><?= esc($t('Submitted:', 'Eingereicht:')) ?></strong> <?= esc($selectedRequest['created_at']) ?></p>
        <h3><?= esc($t('Your message', 'Ihre Nachricht')) ?></h3>
        <p class="support-detail-message"><?= esc($selectedRequest['description'] ?? '') ?></p>
    </section>

    <section class="support-panel" id="conversation" aria-labelledby="conversation-heading">
        <h3 id="conversation-heading"><?= esc($t('Conversation', 'Nachrichtenverlauf')) ?></h3>
        <p class="support-note"><?= esc($t('Messages here are visible to you and the authorised support team. Internal staff notes are kept separate and are never shown here.', 'Diese Nachrichten sind für Sie und das berechtigte Supportteam sichtbar. Interne Mitarbeiternotizen werden getrennt gespeichert und hier niemals angezeigt.')) ?></p>
        <?php if (! empty($_GET['message_error'])): ?>
            <p class="support-alert" role="alert"><?= esc($t('Your message could not be sent. Please check that it is not empty and the request is still open.', 'Ihre Nachricht konnte nicht gesendet werden. Bitte prüfen Sie, ob sie nicht leer und die Anfrage noch offen ist.')) ?></p>
        <?php endif; ?>
        <ol class="support-conversation" style="list-style:none;padding:0;display:grid;gap:14px">
            <?php foreach (($messages ?? []) as $message): ?>
                <li style="border:1px solid var(--line);border-radius:12px;padding:14px">
                    <p><strong><?= esc($message['author_name']) ?></strong> · <?= esc($message['author_type'] === 'support' ? $t('Support team', 'Supportteam') : $t('You', 'Sie')) ?></p>
                    <p class="support-detail-message"><?= esc($message['body']) ?></p>
                    <time class="support-note"><?= esc($message['created_at']) ?></time>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($selectedRequest['request_status'] !== 'closed'): ?>
        <form class="support-form" method="post" action="<?= site_url('account/support/' . (int) $selectedRequest['id'] . '/messages') ?>">
            <?= csrf_field() ?>
            <label for="customer-message"><?= esc($t('Your reply', 'Ihre Antwort')) ?></label>
            <textarea id="customer-message" name="body" rows="4" maxlength="4000" required></textarea>
            <button type="submit" class="button"><?= esc($t('Send message', 'Nachricht senden')) ?></button>
        </form>
        <?php else: ?>
            <p class="support-note"><?= esc($t('This request is closed. Reopen it by submitting a new support request.', 'Diese Anfrage ist geschlossen. Bitte reichen Sie eine neue Supportanfrage ein.')) ?></p>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main>
</body>
</html>
