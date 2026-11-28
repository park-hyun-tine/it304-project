<?php
// loans.php
// GET  [?id=1][&status=matured]   staff/admin: all loans. customer: only their own (Rule 15).
//                                  Every loan comes with computed "figures" (interest, balance).
// POST                            staff/admin: create a loan for a pawned item.
// PUT  ?id=1&action=redeem        staff/admin: release the item (balance must be exactly 0).
// PUT  ?id=1&action=renew         staff/admin: renew (interest must be paid first).
require_once __DIR__ . '/_auth.php';

$pdo      = db();
$id       = (int) ($_GET['id'] ?? 0);
$STATUSES = ['active', 'renewed', 'paid', 'matured', 'auctioned'];

// Load one loan and lock the row so two requests cannot change it at the same time.
function lock_loan(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM loans WHERE id = ? FOR UPDATE');
    $st->execute([$id]);
    $loan = $st->fetch();
    if (!$loan) {
        fail('Loan not found', 404);
    }
    return $loan;
}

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

        $sql = 'SELECT * FROM loans' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id';
        $st  = $pdo->prepare($sql);
        $st->execute($params);
        $rows = array_map(fn($l) => with_figures($pdo, $l), $st->fetchAll());

        if ($id) {
            if (!$rows) {
                fail('Loan not found', 404);
            }
            respond($rows[0]);
        }
        respond($rows);
        break;

    case 'POST':
        $user = require_role(['admin', 'staff']);
        $b    = body();

        $item_id   = (int) ($b['item_id'] ?? 0);
        $principal = money($b['principal'] ?? null);
        if ($item_id <= 0) {
            fail('item_id is required', 422);
        }
        if ($principal === null) {                                      // Rule 2
            fail('principal must be a number greater than zero', 422);
        }

        // Rule 4: only the Admin may use a rate other than the default.
        $rate = DEFAULT_RATE;
        if (array_key_exists('interest_rate', $b)) {
            $asked = money($b['interest_rate']);
            if ($asked === null) {
                fail('interest_rate must be a number greater than zero', 422);
            }
            if ($user['role'] !== 'admin' && abs($asked - DEFAULT_RATE) > 0.001) {
                fail('Only the Admin can set an interest rate other than ' . DEFAULT_RATE . '%', 403);
            }
            $rate = $asked;
        }

        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM items WHERE id = ? FOR UPDATE');
        $st->execute([$item_id]);
        $item = $st->fetch();
        if (!$item) {
            fail('Item not found. Record the pawned item first.', 404);   // Rule 1
        }
        if ($item['status'] !== 'pawned') {
            fail('This item is ' . $item['status'] . ' and cannot get a new loan', 409);
        }

        $st = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE item_id = ? AND status IN ('active','matured')");
        $st->execute([$item_id]);
        if ((int) $st->fetchColumn() > 0) {                              // Rule 3
            fail('This item already has an active loan', 409);
        }
        if ($principal > (float) $item['appraised_value']) {             // Rule 2
            fail('Principal (' . $principal . ') cannot be more than the appraised value (' . $item['appraised_value'] . ')', 409);
        }

        $granted  = today();
        $due      = add_days($granted, TERM_DAYS);                       // Rule 6
        $maturity = add_days($due, GRACE_DAYS);                          // Rule 7

        $st = $pdo->prepare("INSERT INTO loans (item_id, customer_id, principal, interest_rate, date_granted, due_date, maturity_date, status)
                             VALUES (?,?,?,?,?,?,?, 'active')");
        $st->execute([$item_id, $item['customer_id'], $principal, $rate, $granted, $due, $maturity]);
        $newId = (int) $pdo->lastInsertId();
        $pdo->commit();

        $st = $pdo->prepare('SELECT * FROM loans WHERE id = ?');
        $st->execute([$newId]);
        respond(with_figures($pdo, $st->fetch()), 201);
        break;

    case 'PUT':
        $user   = require_role(['admin', 'staff']);
        $action = $_GET['action'] ?? '';
        if (!$id) {
            fail('id is required, e.g. loans.php?id=1&action=redeem', 422);
        }

        switch ($action) {
            case 'redeem':
                $pdo->beginTransaction();
                $loan = lock_loan($pdo, $id);
                if (!in_array($loan['status'], OPEN_STATUS, true)) {             // Rule 12
                    fail('This loan is already ' . $loan['status'], 409);
                }
                $fig = loan_figures($pdo, $loan);
                if ($fig['balance'] > 0.004) {                                   // Rule 13
                    fail('Cannot redeem: outstanding balance is ' . number_format($fig['balance'], 2) . ', it must be exactly 0', 409);
                }
                $pdo->prepare("UPDATE loans SET status = 'paid' WHERE id = ?")->execute([$id]);
                $pdo->prepare("UPDATE items SET status = 'redeemed' WHERE id = ?")->execute([$loan['item_id']]);
                $pdo->commit();
                respond(['message' => 'Item redeemed. Loan is now paid.', 'loan_id' => $id]);
                break;

            case 'renew':
                $pdo->beginTransaction();
                $loan = lock_loan($pdo, $id);
                if ($loan['status'] === 'matured') {
                    fail('This loan is past maturity and can no longer be renewed', 409);   // Rule 8
                }
                if ($loan['status'] !== 'active') {                                          // Rule 12
                    fail('This loan is already ' . $loan['status'], 409);
                }
                $fig = loan_figures($pdo, $loan);
                if ($fig['interest_due'] > 0.004) {                                          // Rule 14
                    fail('Pay the interest first: ' . number_format($fig['interest_due'], 2) . ' is still due', 409);
                }
                if ($fig['balance'] <= 0.004) {
                    fail('Nothing left to renew. Redeem the item instead.', 409);
                }

                // The old loan is closed as "renewed"; a new 30-day loan starts for what is left (the principal).
                $newPrincipal = $fig['balance'];
                $granted      = today();
                $due          = add_days($granted, TERM_DAYS);
                $maturity     = add_days($due, GRACE_DAYS);

                $pdo->prepare("UPDATE loans SET status = 'renewed' WHERE id = ?")->execute([$id]);
                $st = $pdo->prepare("INSERT INTO loans (item_id, customer_id, principal, interest_rate, date_granted, due_date, maturity_date, status)
                                     VALUES (?,?,?,?,?,?,?, 'active')");
                $st->execute([$loan['item_id'], $loan['customer_id'], $newPrincipal, $loan['interest_rate'], $granted, $due, $maturity]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->commit();

                $st = $pdo->prepare('SELECT * FROM loans WHERE id = ?');
                $st->execute([$newId]);
                respond(['message' => 'Loan renewed', 'old_loan_id' => $id, 'new_loan' => with_figures($pdo, $st->fetch())], 201);
                break;

            default:
                fail('action must be "redeem" or "renew"', 422);
        }
        break;

    default:
        fail('Method not allowed', 405);
}
