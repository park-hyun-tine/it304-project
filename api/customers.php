<?php
// customers.php
// GET  [?id=1]  staff/admin: all customers. customer: only their own (Rule 15).
// POST          staff/admin: register a customer.
// PUT  ?id=1    staff/admin: update a customer.
require_once __DIR__ . '/_auth.php';

$pdo = db();
$id  = (int) ($_GET['id'] ?? 0);

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $user = require_login();

        if ($user['role'] === 'customer') {          // Rule 15
            $mine = customer_id_of($pdo, $user);
            if ($mine === null || ($id && $id !== $mine)) {
                fail('Forbidden: you can only see your own record', 403);
            }
            $id = $mine;
        }

        if ($id) {
            $st = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
            $st->execute([$id]);
            $row = $st->fetch();
            if (!$row) {
                fail('Customer not found', 404);
            }
            respond($row);
        }
        respond($pdo->query('SELECT * FROM customers ORDER BY full_name')->fetchAll());
        break;

    case 'POST':
        require_role(['admin', 'staff']);
        $b = body();
        $f = [];
        foreach (['full_name', 'contact_number', 'address', 'valid_id_number'] as $k) {
            $f[$k] = trim($b[$k] ?? '');
            if ($f[$k] === '') {
                fail("$k is required", 422);
            }
        }

        // A valid ID can belong to only one customer.
        $st = $pdo->prepare('SELECT id FROM customers WHERE valid_id_number = ?');
        $st->execute([$f['valid_id_number']]);
        if ($st->fetch()) {
            fail('A customer with this valid ID number already exists', 409);
        }

        $st = $pdo->prepare('INSERT INTO customers (full_name, contact_number, address, valid_id_number) VALUES (?,?,?,?)');
        $st->execute([$f['full_name'], $f['contact_number'], $f['address'], $f['valid_id_number']]);
        respond(['id' => (int) $pdo->lastInsertId()] + $f, 201);
        break;

    case 'PUT':
        require_role(['admin', 'staff']);
        if (!$id) {
            fail('id is required, e.g. customers.php?id=1', 422);
        }
        $b  = body();
        $st = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
        $st->execute([$id]);
        $cur = $st->fetch();
        if (!$cur) {
            fail('Customer not found', 404);
        }

        $new = [];
        foreach (['full_name', 'contact_number', 'address', 'valid_id_number'] as $k) {
            $new[$k] = array_key_exists($k, $b) ? trim((string) $b[$k]) : $cur[$k];
            if ($new[$k] === '') {
                fail("$k cannot be empty", 422);
            }
        }
        $st = $pdo->prepare('SELECT id FROM customers WHERE valid_id_number = ? AND id <> ?');
        $st->execute([$new['valid_id_number'], $id]);
        if ($st->fetch()) {
            fail('Another customer already has this valid ID number', 409);
        }

        $st = $pdo->prepare('UPDATE customers SET full_name=?, contact_number=?, address=?, valid_id_number=? WHERE id=?');
        $st->execute([$new['full_name'], $new['contact_number'], $new['address'], $new['valid_id_number'], $id]);
        respond(['id' => $id] + $new);
        break;

    default:
        fail('Method not allowed', 405);
}
