<?php
// payments.php
// GET  [?loan_id=1]   staff/admin: all payments. customer: only payments on their own loans (Rule 15).
// POST                staff/admin: record a payment. Rules 10, 11, 12 are checked here.
require_once __DIR__ . '/_auth.php';

$pdo = db();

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
            $where[]  = 'l.customer_id = ?';
            $params[] = $mine;
        }
        if (isset($_GET['loan_id'])) {
            $where[]  = 'p.loan_id = ?';
            $params[] = (int) $_GET['loan_id'];
        }

        $sql = 'SELECT p.* FROM payments p JOIN loans l ON l.id = p.loan_id'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY p.paid_at, p.id';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        respond($st->fetchAll());
        break;

    case 'POST':
        $user    = require_role(['admin', 'staff']);
        $b       = body();
        $loan_id = (int) ($b['loan_id'] ?? 0);
        $amount  = money($b['amount'] ?? null);

        if ($loan_id <= 0) {
            fail('loan_id is required', 422);
        }
        if ($amount === null) {                                          // Rule 10
            fail('amount must be a number greater than zero', 422);
        }

        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM loans WHERE id = ? FOR UPDATE');
        $st->execute([$loan_id]);
        $loan = $st->fetch();
        if (!$loan) {
            fail('Loan not found', 404);
        }
        if (!in_array($loan['status'], OPEN_STATUS, true)) {             // Rule 12
            fail('This loan is already ' . $loan['status'] . ' and cannot receive payments', 409);
        }

        // Rule 11: the balance is recomputed here. Any "balance" sent by the client is ignored.
        $fig = loan_figures($pdo, $loan);
        if ($amount > $fig['balance'] + 0.004) {
            fail('Payment (' . number_format($amount, 2) . ') is more than the outstanding balance (' . number_format($fig['balance'], 2) . ')', 409);
        }

        // The server decides the payment type, not the client.
        if (abs($amount - $fig['balance']) < 0.005) {
            $type = 'full';
        } elseif ($amount <= $fig['interest_due'] + 0.004) {
            $type = 'interest';
        } else {
            $type = 'partial';
        }

        $paidAt = date('Y-m-d H:i:s');
        $st = $pdo->prepare('INSERT INTO payments (loan_id, amount, payment_type, paid_at, received_by) VALUES (?,?,?,?,?)');
        $st->execute([$loan_id, $amount, $type, $paidAt, $user['id']]);
        $newId = (int) $pdo->lastInsertId();
        $pdo->commit();

        respond([
            'id'           => $newId,
            'loan_id'      => $loan_id,
            'amount'       => $amount,
            'payment_type' => $type,
            'paid_at'      => $paidAt,
            'received_by'  => $user['id'],
            'figures'      => loan_figures($pdo, $loan),   // balance after this payment
        ], 201);
        break;

    default:
        fail('Method not allowed', 405);
}
