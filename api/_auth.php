<?php
// _auth.php  (helper: never call this file directly)
// Login session + role checks. Rules 9, 15, 16 start here.

require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_rules.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

// 401 if not logged in. Also refreshes maturity statuses (Rule 8).
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        fail('Login required', 401);
    }
    sync_maturity(db());
    return $user;
}

// 403 if the logged-in user's role is not in $roles.
function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        fail('Forbidden: your role (' . $user['role'] . ') cannot do this', 403);
    }
    return $user;
}
