<?php
// register.php
// POST  A customer creates their own login. The role is ALWAYS 'customer' (Rule 16:
//       only the Admin manages staff accounts, so nobody can register as staff here).
//
// If the shop already recorded this person (same valid ID number AND same contact number),
// the new login is linked to that record, so they see their existing loans (Rule 15).
// If the ID exists but the details do not match, nothing is linked.
require_once __DIR__ . '/_db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Method not allowed', 405);
}

$pdo = db();
$b   = body();

$f = [];
foreach (['full_name', 'email', 'contact_number', 'address', 'valid_id_number'] as $k) {
    $f[$k] = trim((string) ($b[$k] ?? ''));
    if ($f[$k] === '') {
        fail("$k is required", 422);
    }
}
$password = (string) ($b['password'] ?? '');

if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
    fail('Enter a valid email address', 422);
}
if (strlen($password) < 8) {
    fail('Password must be at least 8 characters', 422);
}

$st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$st->execute([$f['email']]);
if ($st->fetch()) {
    fail('An account with this email already exists', 409);
}

$digits = fn(string $s): string => preg_replace('/\D/', '', $s);

$pdo->beginTransaction();

$st = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?, 'customer')");
$st->execute([$f['full_name'], $f['email'], password_hash($password, PASSWORD_DEFAULT)]);
$userId = (int) $pdo->lastInsertId();

$st = $pdo->prepare('SELECT * FROM customers WHERE valid_id_number = ? FOR UPDATE');
$st->execute([$f['valid_id_number']]);
$existing = $st->fetch();

$linked = false;
if ($existing) {
    if ($existing['user_id'] !== null) {
        fail('This ID number already has an online account', 409);
    }
    if ($digits($existing['contact_number']) !== $digits($f['contact_number'])) {
        fail('Your details do not match the shop records. Please visit the shop so staff can help you.', 409);
    }
    $pdo->prepare('UPDATE customers SET user_id = ? WHERE id = ?')->execute([$userId, $existing['id']]);
    $linked = true;
} else {
    $st = $pdo->prepare('INSERT INTO customers (user_id, full_name, contact_number, address, valid_id_number) VALUES (?,?,?,?,?)');
    $st->execute([$userId, $f['full_name'], $f['contact_number'], $f['address'], $f['valid_id_number']]);
}

$pdo->commit();

respond([
    'message' => $linked
        ? 'Account created and linked to your existing shop record.'
        : 'Account created.',
    'linked'  => $linked,
], 201);
