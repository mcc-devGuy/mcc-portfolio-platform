<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= esc($csrfToken, 'attr') ?>">
    <meta name="description" content="Protected McCarney support case workspace">
    <title>Support workspace · McCarney</title>
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/support-console.css') ?>">
    <script src="<?= base_url('assets/js/support-console.js') ?>" defer></script>
</head>
<body class="support-body">
<header class="support-header">
    <a class="support-brand" href="<?= site_url('/') ?>" aria-label="McCarney">
        <span class="support-mark" aria-hidden="true">M</span>
        <span>McCarney<small>SUPPORT WORKSPACE</small></span>
    </a>
    <div class="support-tools">
        <label class="sr-only" for="support-language">Language</label>
        <select id="support-language" aria-label="Language">
            <option value="en" selected>English</option>
            <option value="de">Deutsch</option>
        </select>
        <a href="<?= site_url('/') ?>" data-i18n="back">Back to platform</a>
        <form method="post" action="<?= site_url('logout') ?>">
            <?= csrf_field() ?>
            <button type="submit" data-i18n="signOut">Sign out</button>
        </form>
    </div>
</header>
<main class="support-shell" id="support-console" data-api="<?= esc(site_url('support'), 'attr') ?>">
    <div class="support-heading">
        <div>
            <p class="support-eyebrow" data-i18n="eyebrow">MCCARNEY · SERVICE OPERATIONS</p>
            <h1 data-i18n="title">Support workspace</h1>
            <p data-i18n="intro">Handle customer service requests with least-privilege access and a clear audit trail.</p>
        </div>
        <span class="support-security"><span aria-hidden="true">●</span> <span data-i18n="secure">MFA-protected session</span></span>
    </div>

    <section class="support-panel" aria-label="Support case queue">
        <div class="support-panel-heading">
            <div>
                <h2 data-i18n="queue">Case queue</h2>
                <p data-i18n="queueIntro">Only submitted service requests are shown. Assessment answers, evidence and tenant documents are not available.</p>
            </div>
            <button type="button" id="support-refresh" class="support-button secondary" data-i18n="refresh">Refresh</button>
        </div>
        <div class="support-filters">
            <label><span data-i18n="search">Search</span><input id="support-search" type="search" maxlength="120" placeholder="Case, organisation or requester"></label>
            <label><span data-i18n="status">Status</span>
                <select id="support-status">
                    <option value="" data-i18n="all">All cases</option>
                    <option value="new" data-i18n="new">New</option>
                    <option value="open" data-i18n="open">Open</option>
                    <option value="pending_customer" data-i18n="pending">Pending customer</option>
                    <option value="resolved" data-i18n="resolved">Resolved</option>
                    <option value="closed" data-i18n="closed">Closed</option>
                </select>
            </label>
            <button type="button" id="support-apply" class="support-button primary" data-i18n="apply">Apply</button>
        </div>
        <div id="support-message" class="support-message" role="status" hidden></div>
        <div id="support-queue" class="support-queue" aria-live="polite">
            <p class="support-loading" data-i18n="loading">Loading cases…</p>
        </div>
        <div id="support-pagination" class="support-pagination" hidden>
            <button type="button" id="support-prev" class="support-button secondary" data-i18n="previous">Previous</button>
            <span id="support-page-label"></span>
            <button type="button" id="support-next" class="support-button secondary" data-i18n="next">Next</button>
        </div>
    </section>

    <section id="support-detail" class="support-detail" aria-live="polite" hidden>
        <div class="support-detail-heading">
            <div>
                <p class="support-eyebrow" data-i18n="caseDetail">CASE DETAIL</p>
                <h2 id="support-case-title"></h2>
                <p id="support-case-meta"></p>
            </div>
            <span id="support-case-status" class="support-status"></span>
        </div>
        <div class="support-detail-grid">
            <article class="support-card">
                <h3 data-i18n="request">Submitted request</h3>
                <p id="support-case-description" class="support-description"></p>
                <dl id="support-case-facts" class="support-facts"></dl>
            </article>
            <article class="support-card">
                <h3 data-i18n="actions">Case actions</h3>
                <p class="support-hint" data-i18n="actionsHint">Changes are permission-checked and recorded in the audit log.</p>
                <div id="support-status-actions" class="support-action-list"></div>
                <div class="support-assign">
                    <label for="support-assignee" data-i18n="assignTo">Assign to support agent</label>
                    <select id="support-assignee">
                        <option value="" data-i18n="chooseAgent">Choose an eligible agent</option>
                    </select>
                    <button type="button" id="support-assign-button" class="support-button primary" data-i18n="assign">Assign case</button>
                </div>
            </article>
        </div>
        <article class="support-card support-history">
            <h3 data-i18n="assignmentHistory">Assignment history</h3>
            <div id="support-assignment-history"></div>
        </article>


        <article class="support-card support-history support-messages">
            <div class="support-notes-heading">
                <div>
                    <h3 data-i18n="conversation">Customer conversation</h3>
                    <p class="support-hint" data-i18n="conversationHint">Visible to the customer and authorised support staff. Keep internal observations in the separate internal notes area.</p>
                </div>
                <span class="support-internal-label" data-i18n="customerVisible">CUSTOMER VISIBLE</span>
            </div>
            <div id="support-messages-list" class="support-notes-list" aria-live="polite">
                <p class="support-hint" data-i18n="messagesLoading">Loading conversation…</p>
            </div>
            <form id="support-reply-form" class="support-note-form" hidden>
                <label for="support-reply-body" data-i18n="replyToCustomer">Reply to customer</label>
                <textarea id="support-reply-body" name="body" rows="4" maxlength="4000" required data-i18n-placeholder="replyPlaceholder" placeholder="Write a customer-visible reply."></textarea>
                <div class="support-note-form-footer">
                    <span id="support-reply-count" class="support-hint">0 / 4000</span>
                    <button type="submit" class="support-button primary" data-i18n="sendReply">Send reply</button>
                </div>
            </form>
        </article>
        <article class="support-card support-history support-notes">
            <div class="support-notes-heading">
                <div>
                    <h3 data-i18n="internalNotes">Internal notes</h3>
                    <p class="support-hint" data-i18n="internalNotesHint">Visible only to authorised support staff. Notes cannot be edited or deleted.</p>
                </div>
                <span class="support-internal-label" data-i18n="internalOnly">INTERNAL ONLY</span>
            </div>
            <div id="support-notes-list" class="support-notes-list" aria-live="polite">
                <p class="support-hint" data-i18n="notesLoading">Loading internal notes…</p>
            </div>
            <form id="support-note-form" class="support-note-form" hidden>
                <label for="support-note-body" data-i18n="addInternalNote">Add an internal note</label>
                <textarea id="support-note-body" name="body" rows="4" maxlength="4000" required data-i18n-placeholder="notePlaceholder" placeholder="Record an internal handover or support observation."></textarea>
                <div class="support-note-form-footer">
                    <span id="support-note-count" class="support-hint">0 / 4000</span>
                    <button type="submit" class="support-button primary" data-i18n="saveNote">Add note</button>
                </div>
            </form>
        </article>
    </section>

    <p class="support-footnote" data-i18n="footnote">This workspace is separate from platform administration. It does not provide account impersonation, password resets or general customer-content browsing.</p>
</main>
</body>
</html>
