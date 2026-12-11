<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Active sessions · McCarney</title></head>
<body>
<main>
<h1>Active sessions</h1>
<p><a href="<?= site_url('account/mfa') ?>">Manage multi-factor authentication</a></p>
<p>Review where your McCarney account is signed in. You can end an individual session or sign out other devices.</p>
<?php if (! empty($status)): ?>
<p role="status"><?= esc(match ($status) {
    'revoked' => 'The selected session has been revoked.',
    'others-revoked' => 'All other sessions have been revoked.',
    'not-found' => 'That session is no longer active.',
    default => 'The session action could not be completed.',
}) ?></p>
<?php endif ?>
<?php if (empty($sessions)): ?>
<p>No active sessions were found.</p>
<?php else: ?>
<ul>
<?php foreach ($sessions as $session): ?>
<li>
<strong><?= esc(ucfirst($session['auth_method'])) ?></strong>
<?php if ($session['is_current']): ?> — <strong>This device</strong><?php endif ?>
<p>Started: <?= esc($session['created_at']) ?></p>
<p>Last activity: <?= esc($session['last_seen_at']) ?></p>
<p>Expires: <?= esc($session['expires_at']) ?></p>
<?php if (! $session['is_current']): ?>
<form method="post" action="<?= site_url('account/sessions/' . $session['id'] . '/revoke') ?>">
<?= csrf_field() ?><button type="submit">Sign out this session</button>
</form>
<?php endif ?>
</li>
<?php endforeach ?>
</ul>
<form method="post" action="<?= site_url('account/sessions/revoke-others') ?>">
<?= csrf_field() ?><button type="submit">Sign out all other devices</button>
</form>
<?php endif ?>
<form method="post" action="<?= site_url('account/sessions/revoke-all') ?>">
<?= csrf_field() ?><button type="submit">Sign out everywhere (including this device)</button>
</form>
</main>
</body></html>