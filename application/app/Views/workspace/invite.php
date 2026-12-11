<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Invite a colleague</title>
<body><main><h1>Invite a colleague</h1><p>You need the member-management permission in the selected workspace. Workspace IDs are not secrets; permission is always checked server-side.</p>
<?php if (! empty($errors)): ?><ul><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul><?php endif ?>
<form method="post" action="<?= site_url('workspace/invite') ?>">
<?= csrf_field() ?>
<label>Workspace ID <input type="number" name="organisation_id" min="1" required></label>
<label>Colleague email <input type="email" name="email" maxlength="254" required></label>
<label>Role <select name="role"><option value="organisation_member">Member</option><option value="organisation_admin">Administrator</option></select></label>
<button type="submit">Send invitation</button></form></main></body></html>
