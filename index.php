<?php

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Choose your portal | ' . APP_NAME;
require __DIR__ . '/includes/header.php';
?>
<header class="brand-bar">
    <a class="brand-mark" href="<?= e(app_url('')) ?>" aria-label="Metro Kitchen Innovations home">
        <img src="<?= e(app_url('assets/images/logos/mkilogo.jpg')) ?>" alt="Metro Kitchen Innovations logo">
    </a>
    <span class="brand-divider" aria-hidden="true"></span>
    <a class="brand-mark brand-mark--retail" href="<?= e(app_url('')) ?>" aria-label="Top Tokyo Grocers home">
        <img src="<?= e(app_url('assets/images/logos/toptokyologo.png')) ?>" alt="Top Tokyo Grocers logo">
    </a>
    <p class="brand-caption">A Metro Kitchen Innovations company</p>
</header>

<main class="landing">
    <section class="landing-intro" aria-labelledby="landing-title">
        <p class="eyebrow">METRO KITCHEN INNOVATIONS INC.</p>
        <h1 id="landing-title">Welcome.<br><span>Choose your portal.</span></h1>
        <p class="intro-copy">
            Select the workspace that matches how you work with Top Tokyo Grocers.
        </p>
    </section>

    <figure class="storefront-banner">
        <img
            src="<?= e(app_url('assets/images/banners/hero-banner.jpg')) ?>"
            alt="Japanese grocery storefront entrance with shoppers"
        >
    </figure>

    <section class="portal-grid" aria-label="Available system portals">
        <a class="portal-card portal-card--b2c" href="<?= e(app_url('modules/b2c/index.php')) ?>">
            <span class="portal-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none">
                    <path d="M3 4h2l2.2 11.1a2 2 0 0 0 2 1.6h8.5a2 2 0 0 0 1.9-1.4L21 8H6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    <circle cx="10" cy="20" r="1.2" fill="currentColor"/>
                    <circle cx="18" cy="20" r="1.2" fill="currentColor"/>
                </svg>
            </span>
            <span class="portal-type">B2C · RETAIL CUSTOMERS</span>
            <strong>Shop for your home</strong>
            <span class="portal-description">A dedicated retail shopping experience.</span>
            <span class="portal-action">Enter customer portal <span aria-hidden="true">→</span></span>
        </a>

        <a class="portal-card portal-card--b2b" href="<?= e(app_url('modules/b2b/index.php')) ?>">
            <span class="portal-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none">
                    <path d="M3 21V8l9-5 9 5v13M3 10h18M8 21v-6h8v6M7 12h.01M12 12h.01M17 12h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>
            <span class="portal-type">B2B · BUSINESS PARTNERS</span>
            <strong>Manage business orders</strong>
            <span class="portal-description">A separate workspace for branches and partners.</span>
            <span class="portal-action">Enter business portal <span aria-hidden="true">→</span></span>
        </a>

        <a class="portal-card portal-card--admin" href="<?= e(app_url('modules/admin/index.php')) ?>">
            <span class="portal-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none">
                    <path d="M12 3 4 6v5c0 5 3.4 8.5 8 10 4.6-1.5 8-5 8-10V6l-8-3Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>
            <span class="portal-type">ADMIN · INTERNAL MANAGEMENT</span>
            <strong>Open the admin workspace</strong>
            <span class="portal-description">A separate foundation for authorized staff workflows.</span>
            <span class="portal-action">Enter admin portal <span aria-hidden="true">→</span></span>
        </a>
    </section>

    <p class="foundation-note">
        Project foundation only: portal workflows, authentication, and business features are not active yet.
    </p>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
