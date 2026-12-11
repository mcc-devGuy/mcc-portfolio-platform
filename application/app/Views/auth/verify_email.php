<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Verify your McCarney account</title>
<body>
<main>
<h1>Verify your McCarney account</h1>
<p>Confirm that you want to verify this email address. Opening this page alone will not activate the account.</p>
<form method="post" action="<?= site_url('verify-email') ?>">
<?= csrf_field() ?>
<input type="hidden" name="token" value="<?= esc($token ?? '') ?>">
<button type="submit" <?= empty($token) ? 'disabled' : '' ?>>Confirm email address</button>
</form>
</main>
</body>
</html>
