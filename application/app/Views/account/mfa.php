<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Multi-factor authentication · McCarney</title><body><main>
<h1>Multi-factor authentication</h1>
<p>Use an authenticator app to add a second sign-in factor. Recovery codes are shown once and should be stored somewhere safe.</p>
<?php if (! empty($status)): ?><p role="status"><?= esc($status) === 'enabled' ? 'Authenticator MFA is enabled.' : (esc($status) === 'disabled' ? 'Authenticator MFA is disabled.' : 'MFA settings updated.') ?></p><?php endif ?>
<?php if (! empty($error)): ?><p role="alert">The requested MFA action could not be completed. Check the code and try again.</p><?php endif ?>
<?php if (! empty($recoveryCodes)): ?>
<section><h2>Save your recovery codes now</h2><p>Each code works once. They will not be shown again.</p><ul><?php foreach ($recoveryCodes as $code): ?><li><code><?= esc($code) ?></code></li><?php endforeach ?></ul></section>
<?php endif ?>
<?php if (! empty($enabled)): ?>
<p><strong>Authenticator MFA is enabled.</strong></p>
<form method="post" action="<?= site_url('account/mfa/disable') ?>"><?= csrf_field() ?><label>Current authenticator or unused recovery code <input name="code" required autocomplete="one-time-code"></label><button type="submit">Disable MFA</button></form>
<?php elseif (! empty($setup['secret'])): ?>
<h2>Connect your authenticator</h2>
<p>Enter this secret manually in your authenticator app:</p><p><code><?= esc($setup['secret']) ?></code></p>
<?php if (! empty($otpauthUri)): ?><p>Provisioning URI: <code><?= esc($otpauthUri) ?></code></p><?php endif ?>
<form method="post" action="<?= site_url('account/mfa/confirm') ?>"><?= csrf_field() ?><label>Six-digit code <input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></label><button type="submit">Verify and enable MFA</button></form>
<?php else: ?>
<p><strong>Authenticator MFA is not enabled.</strong></p>
<form method="post" action="<?= site_url('account/mfa/setup') ?>"><?= csrf_field() ?><button type="submit">Set up authenticator MFA</button></form>
<?php endif ?>
<p><a href="<?= site_url('account/sessions') ?>">Manage sessions</a></p>
</main></body></html>
