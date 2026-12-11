<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Business workspace</title>
<body><main><h1>Create a business workspace</h1><p>You will become its owner. You can invite employees after creation.</p>
<?php if (! empty($errors)): ?><ul><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul><?php endif ?>
<form method="post" action="<?= site_url('workspace/business') ?>">
<?= csrf_field() ?>
<label>Legal company name <input name="legal_name" required maxlength="200"></label>
<label>Workspace display name <input name="display_name" required maxlength="200"></label>
<label>Country <select name="country"><option value="DE" selected>Germany</option><option value="AT">Austria</option><option value="NL">Netherlands</option><option value="FR">France</option></select></label>
<label>Language <select name="locale"><option value="de" selected>Deutsch</option><option value="en">English</option></select></label>
<button type="submit">Create business workspace</button></form></main></body></html>
