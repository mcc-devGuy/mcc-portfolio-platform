<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<section class="hero">
    <div class="hero-inner">
        <p class="eyebrow"><?= esc($copy['eyebrow']) ?></p>
        <h1><?= esc($copy['title']) ?></h1>
        <p class="hero-copy"><?= esc($copy['intro']) ?></p>
        <div class="hero-actions">
            <a class="button" href="#products"><?= esc($copy['primary']) ?></a>
            <a class="button button-outline" href="#how-it-works"><?= esc($copy['secondary']) ?></a>
        </div>
        <p class="hero-meta">Hamburg · Germany / Europe <span>•</span> Quality Engineering <span>•</span> Information Security</p>
    </div>
</section>

<section id="products" class="section product-section">
    <div class="section-heading">
        <p class="eyebrow"><?= esc($copy['eyebrow']) ?></p>
        <h2><?= esc($copy['products']) ?></h2>
        <p><?= esc($copy['products_intro']) ?></p>
    </div>
    <div class="product-grid">
        <article class="product-card product-card-featured">
            <span class="product-kicker">01 · BUSINESS OBLIGATIONS</span>
            <h3><?= esc($copy['fristen']) ?></h3>
            <p><?= esc($copy['fristen_desc']) ?></p>
            <span class="status"><?= esc($copy['coming']) ?></span>
        </article>
        <article class="product-card">
            <span class="product-kicker">02 · FINANCE & OPERATIONS</span>
            <h3><?= esc($copy['invoice']) ?></h3>
            <p><?= esc($copy['invoice_desc']) ?></p>
            <span class="status"><?= esc($copy['coming']) ?></span>
        </article>
        <article class="product-card">
            <span class="product-kicker">03 · CYBERSECURITY</span>
            <h3><?= esc($copy['nis2']) ?></h3>
            <p><?= esc($copy['nis2_desc']) ?></p>
            <span class="status"><?= esc($copy['coming']) ?></span>
        </article>
    </div>
</section>

<section id="how-it-works" class="section how-section">
    <div class="how-panel">
        <p class="eyebrow">MCCARNEY DIGITAL</p>
        <h2><?= esc($copy['how']) ?></h2>
        <p><?= esc($copy['how_desc']) ?></p>
    </div>
</section>
<?= $this->endSection() ?>
