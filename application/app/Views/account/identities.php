<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connected sign-in methods | McCarney</title>
</head>
<body>
<main>
    <h1>Connected sign-in methods</h1>
    <p>Connect an external identity to this McCarney account. Email-address similarity never merges accounts.</p>

    <?php if (($message ?? '') !== ''): ?>
        <p role="status"><?= esc($message) ?></p>
    <?php endif; ?>

    <h2>Available providers</h2>
    <ul>
        <?php foreach (($providers ?? []) as $provider): ?>
            <li>
                <?= esc(ucfirst($provider['key'])) ?>
                <?php if ($provider['enabled']): ?>
                    <form method="post" action="<?= site_url('account/identities/' . rawurlencode($provider['key']) . '/connect') ?>">
                        <?= csrf_field() ?>
                        <button type="submit">Connect</button>
                    </form>
                <?php else: ?>
                    <span>Not configured</span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <h2>Linked identities</h2>
    <?php if (empty($linkedIdentities)): ?>
        <p>No external sign-in methods are linked.</p>
    <?php else: ?>
        <ul>
            <?php foreach ($linkedIdentities as $identity): ?>
                <li>
                    <?= esc(ucfirst($identity['provider'])) ?>
                    <?php if (! empty($identity['email_at_provider'])): ?>
                        — <?= esc($identity['email_at_provider']) ?>
                    <?php endif; ?>
                    <form method="post" action="<?= site_url('account/identities/' . rawurlencode($identity['provider']) . '/unlink') ?>">
                        <?= csrf_field() ?>
                        <button type="submit">Unlink</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</main>
</body>
</html>
