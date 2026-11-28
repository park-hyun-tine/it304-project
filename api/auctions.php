<?php
// auctions.php
// GET                staff/admin: list auctions.
// POST               ADMIN only: schedule an auction for a matured loan (Rule 9).
// PUT  ?id=1         ADMIN only: record the result {"result":"sold","sold_price":..,"buyer_name":".."} or {"result":"unsold"}.
require_once __DIR__ . '/_auth.php';

$pdo = db();
$id  = (int) ($_GET['id'] ?? 0);

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_role(['admin', 'staff']);
        if ($id) {
            $st = $pdo->prepare('SELECT * FROM auctions WHERE id = ?');
            $st->execute([$id]);
            $row = $st->fetch();
            if (!$row) {
                fail('Auction not found', 404);
            }
            respond($row);
        }
        respond($pdo->query('SELECT * FROM auctions ORDER BY auction_date, id')->fetchAll());
        break;

    case 'POST':
        $user = require_role(['admin']);                                 // Rule 9: Admin only
        $b    = body();

        $loan_id = (int) ($b['loan_id'] ?? 0);
        $start   = money($b['starting_price'] ?? null);
        $date    = $b['auction_date'] ?? today();
        if ($loan_id <= 0) {
            fail('loan_id is required', 422);
        }
        if ($start === null) {
            fail('starting_price must be a number greater than zero', 422);
        }
        if (!is_string($date) || !is_valid_date($date)) {
            fail('auction_date must look like 2026-12-15', 422);
        }

        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM loans WHERE id = ? FOR UPDATE');
        $st->execute([$loan_id]);
        $loan = $st->fetch();
        if (!$loan) {
            fail('Loan not found', 404);
        }
        if ($loan['status'] !== 'matured') {                             // Rule 9: only a matured item
            fail('Only a matured loan can go to auction (this loan is ' . $loan['status'] . ')', 409);
        }

        $st = $pdo->prepare("SELECT COUNT(*) FROM auctions WHERE loan_id = ? AND status IN ('scheduled','sold')");
        $st->execute([$loan_id]);
        if ((int) $st->fetchColumn() > 0) {
            fail('This loan already has an auction', 409);
        }

        $st = $pdo->prepare("INSERT INTO auctions (item_id, loan_id, auction_date, starting_price, status, approved_by)
                             VALUES (?,?,?,?, 'scheduled', ?)");
        $st->execute([$loan['item_id'], $loan_id, $date, $start, $user['id']]);
        $newId = (int) $pdo->lastInsertId();
        $pdo->commit();

        respond([
            'id' => $newId, 'item_id' => (int) $loan['item_id'], 'loan_id' => $loan_id, 'auction_date' => $date,
            'starting_price' => $start, 'status' => 'scheduled', 'approved_by' => $user['id'],
        ], 201);
        break;

    case 'PUT':
        require_role(['admin']);
        if (!$id) {
            fail('id is required, e.g. auctions.php?id=1', 422);
        }
        $b      = body();
        $result = $b['result'] ?? '';
        if (!in_array($result, ['sold', 'unsold'], true)) {
            fail('result must be "sold" or "unsold"', 422);
        }

        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM auctions WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $auction = $st->fetch();
        if (!$auction) {
            fail('Auction not found', 404);
        }
        if ($auction['status'] !== 'scheduled') {
            fail('This auction is already ' . $auction['status'], 409);
        }

        if ($result === 'sold') {
            $price = money($b['sold_price'] ?? null);
            $buyer = trim($b['buyer_name'] ?? '');
            if ($price === null || $buyer === '') {
                fail('sold_price (greater than zero) and buyer_name are required when sold', 422);
            }
            $pdo->prepare("UPDATE auctions SET status='sold', sold_price=?, buyer_name=? WHERE id=?")->execute([$price, $buyer, $id]);
            $pdo->prepare("UPDATE loans SET status='auctioned' WHERE id=?")->execute([$auction['loan_id']]);
            $pdo->prepare("UPDATE items SET status='auctioned' WHERE id=?")->execute([$auction['item_id']]);
        } else {
            // Unsold: the loan and item stay matured and can be scheduled again.
            $pdo->prepare("UPDATE auctions SET status='unsold' WHERE id=?")->execute([$id]);
        }
        $pdo->commit();

        $st = $pdo->prepare('SELECT * FROM auctions WHERE id = ?');
        $st->execute([$id]);
        respond($st->fetch());
        break;

    default:
        fail('Method not allowed', 405);
}
