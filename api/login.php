<?php
// login.php
// POST   {email, password}  -> log in (starts a session cookie)
// GET                       -> who am I?
// DELETE                    -> log out
require_once __DIR__ . '/_auth.php';

switch ($_SERVER['REQUEST_METHOD']) {
    case 'POST':
        $b        = body();
        $email    = trim($b['email'] ?? '');
        $password = $b['password'] ?? '';
        if ($email === '' || $password === '') {
            fail('email and password are required', 422);
        }

        $st = db()->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();

        if (!$u || !password_verify($password, $u['password_hash'])) {
            fail('Wrong email or password', 401);
        }

        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']];
        respond(['message' => 'Logged in', 'user' => $_SESSION['user']]);
        break;

    case 'GET':
        $u = current_user();
        if (!$u) {
            fail('Not logged in', 401);
        }
        respond(['user' => $u]);
        break;

    case 'DELETE':
        $_SESSION = [];
        session_destroy();
        respond(['message' => 'Logged out']);
        break;

    default:
        fail('Method not allowed', 405);
}
