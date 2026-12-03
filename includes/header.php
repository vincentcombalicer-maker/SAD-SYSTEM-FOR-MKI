<?php

require_once __DIR__ . '/functions.php';

$pageTitle = isset($pageTitle) && is_string($pageTitle) ? $pageTitle : APP_NAME;
$stylesheet = isset($stylesheet) && in_array($stylesheet, ['b2c', 'b2b', 'admin'], true)
    ? $stylesheet
    : '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Metro Kitchen Innovations Inc. portal selection and system scaffold.">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/main.css')) ?>">
    <?php if ($stylesheet !== ''): ?>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/' . $stylesheet . '.css')) ?>">
    <?php endif; ?>
</head>
<body>
