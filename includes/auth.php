<?php

require_once __DIR__ . '/session.php';

function current_user(): ?array
{
    start_secure_session();

    $user = $_SESSION['authenticated_user'] ?? null;
    if (!is_array($user) || !isset($user['role']) || !is_string($user['role'])) {
        return null;
    }

    return $user;
}

function is_authenticated(): bool
{
    return current_user() !== null;
}

function verify_password(string $password, string $passwordHash): bool
{
    return password_verify($password, $passwordHash);
}
