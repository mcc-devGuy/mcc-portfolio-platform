<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Personal workspace</title>
<body><main><h1>Create your personal workspace</h1><p>Your personal workspace keeps individual activity separate from business workspaces.</p>
<form method="post" action="<?= site_url('workspace/personal') ?>">
<?= csrf_field() ?>
<label>Workspace name <input name="display_name" maxlength="200" placeholder="Your name or preferred workspace name"></label>
<label>Country <select name="country"><option value="DE" selected>Germany</option><option value="AT">Austria</option><option value="NL">Netherlands</option><option value="FR">France</option></select></label>
<label>Language <select name="locale"><option value="de" selected>Deutsch</option><option value="en">English</option></select></label>
<button type="submit">Create personal workspace</button></form></main></body></html>
