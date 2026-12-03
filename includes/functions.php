<?php

require_once dirname(__DIR__) . '/config/config.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $path = ltrim($path, '/');

    if ($path === '') {
        return APP_BASE_URL . '/';
    }

    return APP_BASE_URL . '/' . $path;
}

function redirect_to(string $path, int $statusCode = 302): void
{
    if (headers_sent($file, $line)) {
        throw new RuntimeException(sprintf('Cannot redirect after output began in %s:%d.', $file, $line));
    }

    header('Location: ' . app_url($path), true, $statusCode);
    exit;
}

function render_module_placeholder(string $portal, string $section): void
{
    $portal = strtoupper($portal);
    $pageTitle = $section . ' | ' . $portal . ' Portal';
    $stylesheet = strtolower($portal);

    require APP_ROOT . '/includes/header.php';
    render_placeholder_content($portal, $section);
    require APP_ROOT . '/includes/footer.php';
}

function render_placeholder_content(string $portal, string $section): void
{
    ?>
    <main class="placeholder-page">
        <p class="eyebrow"><?= e($portal) ?> PORTAL</p>
        <h1><?= e($section) ?></h1>
        <p class="placeholder-notice">
            This page is part of the project scaffold. Its workflow and functionality have not been implemented.
        </p>
        <?php if ($portal === 'ADMIN'): ?>
            <p class="placeholder-notice">
                Administrator authentication and permission checks are not active yet.
            </p>
        <?php endif; ?>
        <a class="text-link" href="<?= e(app_url('')) ?>">Return to portal selection</a>
    </main>
    <?php
}

function render_information_placeholder(string $title): void
{
    $pageTitle = $title . ' | ' . APP_NAME;

    require APP_ROOT . '/includes/header.php';
    ?>
    <main class="placeholder-page">
        <p class="eyebrow">COMPANY INFORMATION</p>
        <h1><?= e($title) ?></h1>
        <p class="placeholder-notice">This page has not been drafted yet.</p>
        <a class="text-link" href="<?= e(app_url('')) ?>">Return to portal selection</a>
    </main>
    <?php
    require APP_ROOT . '/includes/footer.php';
}
