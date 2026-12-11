<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Verify sign-in · McCarney</title><body><main>
<h1>Verify your sign-in</h1>
<p>Enter the six-digit code from your authenticator app, or an unused recovery code.</p>
<?php if (isset($error)): ?><p role="alert"><?= esc($error) ?></p><?php endif ?>
<form method="post" action="<?= site_url('mfa/challenge') ?>"><?= csrf_field() ?><label>Authenticator or recovery code <input name="code" required autocomplete="one-time-code" autofocus></label><button type="submit">Verify</button></form>
</main></body></html>
