<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Accept workspace invitation</title>
<body><main><h1>Accept workspace invitation</h1><p>The invitation is bound to the email address it was sent to. Sign in with that account before accepting.</p>
<form method="post" action="<?= site_url('workspace/invitation/accept') ?>">
<?= csrf_field() ?><input type="hidden" name="token" value="<?= esc($token ?? '') ?>">
<button type="submit">Accept invitation</button></form></main></body></html>
