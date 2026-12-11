<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Submit and track your McCarney support requests">
    <title>My support requests · McCarney</title>
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body>
<header class="site-header">
    <a href="<?= site_url('/') ?>" class="brand" aria-label="McCarney">McCarney</a>
    <nav aria-label="Account navigation"><a href="<?= site_url('/') ?>">Platform overview</a> · <a href="<?= site_url('account/sessions') ?>">Account security</a></nav>
</header>
<main class="page-shell" style="max-width:980px;margin:3rem auto;padding:0 1.25rem">
    <p class="eyebrow">CUSTOMER AREA</p>
    <h1>My support requests</h1>
    <p>Submit a request and follow its status here. You will only see requests you submitted. Staff-only notes and internal case discussions are never shown in this area.</p>

    <?php if (isset($error) && $error !== null): ?>
        <p role="alert"><?= esc($error) ?></p>
    <?php endif; ?>
    <?php if (isset($_GET['created'])): ?>
        <p role="status">Your request was submitted. Reference: #<?= esc((string) $_GET['created']) ?></p>
    <?php endif; ?>

    <section aria-labelledby="new-request-heading">
        <h2 id="new-request-heading">Create a support request</h2>
        <?php if ($workspaces === []): ?>
            <p>You need an active workspace before submitting a request. Set up your personal workspace or join a business workspace first.</p>
        <?php else: ?>
        <form method="post" action="<?= site_url('account/support') ?>">
            <?= csrf_field() ?>
            <label for="organisation_id">Workspace</label>
            <select id="organisation_id" name="organisation_id" required>
                <?php foreach ($workspaces as $workspace): ?>
                    <option value="<?= esc((string) $workspace['id']) ?>"><?= esc($workspace['display_name']) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="service_type">Request type</label>
            <select id="service_type" name="service_type" required>
                <option value="general">General question</option>
                <option value="product_support">Product support</option>
                <option value="billing">Billing</option>
                <option value="account">Account access</option>
            </select>

            <label for="description">How can we help?</label>
            <textarea id="description" name="description" rows="6" minlength="10" maxlength="5000" required></textarea>
            <p>Do not include passwords, payment-card details, special-category personal data or confidential evidence files.</p>
            <button type="submit">Submit request</button>
        </form>
        <?php endif; ?>
    </section>

    <section aria-labelledby="requests-heading">
        <h2 id="requests-heading">Your submitted requests</h2>
        <?php if ($requests === []): ?>
            <p>You have not submitted any support requests yet.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Reference</th><th>Workspace</th><th>Type</th><th>Status</th><th>Submitted</th></tr></thead>
                <tbody>
                <?php foreach ($requests as $item): ?>
                    <tr>
                        <td><a href="<?= site_url('account/support?request=' . (int) $item['id']) ?>">#<?= esc((string) $item['id']) ?></a></td>
                        <td><?= esc($item['workspace_name']) ?></td>
                        <td><?= esc(ucwords(str_replace('_', ' ', $item['service_type']))) ?></td>
                        <td><?= esc(ucwords(str_replace('_', ' ', $item['request_status']))) ?></td>
                        <td><?= esc($item['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <?php if ($selectedRequest !== null): ?>
    <section aria-labelledby="request-detail-heading">
        <h2 id="request-detail-heading">Request #<?= esc((string) $selectedRequest['id']) ?></h2>
        <p><strong>Status:</strong> <?= esc(ucwords(str_replace('_', ' ', $selectedRequest['request_status']))) ?></p>
        <p><strong>Workspace:</strong> <?= esc($selectedRequest['workspace_name']) ?></p>
        <p><strong>Submitted:</strong> <?= esc($selectedRequest['created_at']) ?></p>
        <h3>Your message</h3>
        <p style="white-space:pre-wrap"><?= esc($selectedRequest['description'] ?? '') ?></p>
        <p>Internal staff notes and staff-only discussions are not part of the customer request record.</p>
    </section>
    <?php endif; ?>
</main>
</body>
</html>
