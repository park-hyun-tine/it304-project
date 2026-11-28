<?php
// items.php
// GET  [?id=1][&status=matured]  staff/admin: all items. customer: only their own (Rule 15).
// POST                           staff/admin: record a new pawned item.
// PUT  ?id=1                     staff/admin: correct an item (only while pawned, with no open loan).
require_once __DIR__ . '/_auth.php';

$pdo        = db();
$id         = (int) ($_GET['id'] ?? 0);
$CATEGORIES = ['jewelry', 'gadget', 'appliance', 'other'];
$STATUSES   = ['pawned', 'redeemed', 'matured', 'auctioned'];

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $user   = require_login();
        $where  = [];
        $params = [];

        if ($user['role'] === 'customer') {          // Rule 15
            $mine = customer_id_of($pdo, $user);
            if ($mine === null) {
                respond([]);
            }
            $where[]  = 'customer_id = ?';
            $params[] = $mine;
        }
        if ($id) {
            $where[]  = 'id = ?';
            $params[] = $id;
        }
        if (isset($_GET['status'])) {
            if (!in_array($_GET['status'], $STATUSES, true)) {
                fail('status must be one of: ' . implode(', ', $STATUSES), 422);
            }
            $where[]  = 'status = ?';
            $params[] = $_GET['status'];
        }

        $sql = 'SELECT * FROM items' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id';
        $st  = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        if ($id) {
            if (!$rows) {
                fail('Item not found', 404);
            }
            respond($rows[0]);
        }
        respond($rows);
        break;

    case 'POST':
        require_role(['admin', 'staff']);
        $b           = body();
        $customer_id = (int) ($b['customer_id'] ?? 0);
        $description = trim($b['description'] ?? '');
        $category    = $b['category'] ?? 'other';
        $value       = money($b['appraised_value'] ?? null);

        if ($customer_id <= 0 || $description === '') {
            fail('customer_id and description are required', 422);
        }
        if (!in_array($category, $CATEGORIES, true)) {
            fail('category must be one of: ' . implode(', ', $CATEGORIES), 422);
        }
        if ($value === null) {
            fail('appraised_value must be a number greater than zero', 422);
        }

        $st = $pdo->prepare('SELECT id FROM customers WHERE id = ?');   // Rule 1: registered customer only
        $st->execute([$customer_id]);
        if (!$st->fetch()) {
            fail('Customer is not registered. Register the customer first.', 409);
        }

        $st = $pdo->prepare("INSERT INTO items (customer_id, description, category, appraised_value, status) VALUES (?,?,?,?, 'pawned')");
        $st->execute([$customer_id, $description, $category, $value]);
        respond([
            'id' => (int) $pdo->lastInsertId(), 'customer_id' => $customer_id, 'description' => $description,
            'category' => $category, 'appraised_value' => $value, 'status' => 'pawned',
        ], 201);
        break;

    case 'PUT':
        require_role(['admin', 'staff']);
        if (!$id) {
            fail('id is required, e.g. items.php?id=1', 422);
        }
        $st = $pdo->prepare('SELECT * FROM items WHERE id = ?');
        $st->execute([$id]);
        $cur = $st->fetch();
        if (!$cur) {
            fail('Item not found', 404);
        }

        $st = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE item_id = ? AND status IN ('active','matured')");
        $st->execute([$id]);
        if ($cur['status'] !== 'pawned' || (int) $st->fetchColumn() > 0) {
            fail('An item can only be edited while it is pawned and has no open loan', 409);
        }

        $b           = body();
        $description = array_key_exists('description', $b) ? trim((string) $b['description']) : $cur['description'];
        $category    = $b['category'] ?? $cur['category'];
        $value       = array_key_exists('appraised_value', $b) ? money($b['appraised_value']) : (float) $cur['appraised_value'];

        if ($description === '') {
            fail('description cannot be empty', 422);
        }
        if (!in_array($category, $CATEGORIES, true)) {
            fail('category must be one of: ' . implode(', ', $CATEGORIES), 422);
        }
        if ($value === null) {
            fail('appraised_value must be a number greater than zero', 422);
        }

        $st = $pdo->prepare('UPDATE items SET description=?, category=?, appraised_value=? WHERE id=?');
        $st->execute([$description, $category, $value, $id]);
        respond(['id' => $id, 'description' => $description, 'category' => $category, 'appraised_value' => $value]);
        break;

    default:
        fail('Method not allowed', 405);
}
