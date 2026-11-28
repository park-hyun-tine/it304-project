<?php
// _rules.php  (helper: never call this file directly)
// The business rules from README.md. Everything money- or date-related is
// computed HERE, in PHP, never trusted from React or Postman.

require_once __DIR__ . '/_db.php';

const DEFAULT_RATE = 3.00;   // percent per month (Rule 4: only the Admin can use another rate)
const TERM_DAYS    = 30;     // Rule 6: due date = date granted + 30 days
const GRACE_DAYS   = 30;     // Rule 7: maturity date = due date + 30 days
const OPEN_STATUS  = ['active', 'matured'];            // loans that can still be paid or redeemed
const CLOSED_STATUS = ['paid', 'renewed', 'auctioned']; // Rule 12: no new payments

function today(): string
{
    return date('Y-m-d');
}

function add_days(string $date, int $days): string
{
    return date('Y-m-d', strtotime("$date +$days days"));
}

function is_valid_date(string $d): bool
{
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

// Rule 5: interest is per month, a partial month counts as a full month (minimum 1).
function months_elapsed(string $dateGranted): int
{
    $days = (int) floor((strtotime(today()) - strtotime($dateGranted)) / 86400);
    return max(1, (int) ceil($days / 30));
}

// Interest, payments and balance of ONE loan, computed from the database.
// Simple interest on the original principal.
function loan_figures(PDO $pdo, array $loan): array
{
    $st = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE loan_id = ?');
    $st->execute([$loan['id']]);
    $paid = round((float) $st->fetchColumn(), 2);

    // Closed loans (paid / renewed / auctioned) have nothing left to collect.
    if (in_array($loan['status'], CLOSED_STATUS, true)) {
        return [
            'months'          => null,
            'interest'        => null,
            'total_paid'      => $paid,
            'interest_due'    => 0.00,
            'balance'         => 0.00,
            'days_to_maturity' => null,
        ];
    }

    $months   = months_elapsed($loan['date_granted']);
    $interest = round((float) $loan['principal'] * (float) $loan['interest_rate'] / 100 * $months, 2);
    $balance  = round((float) $loan['principal'] + $interest - $paid, 2);

    return [
        'months'          => $months,
        'interest'        => $interest,
        'total_paid'      => $paid,
        'interest_due'    => max(0.00, round($interest - $paid, 2)), // payments cover interest first
        'balance'         => max(0.00, $balance),                    // Rule 11 / 13 use this number
        'days_to_maturity' => (int) floor((strtotime($loan['maturity_date']) - strtotime(today())) / 86400),
    ];
}

// Rule 8: any active loan past its maturity date becomes 'matured', and its item too.
// Runs on every logged-in request, so nobody has to remember to check.
function sync_maturity(PDO $pdo): void
{
    $st = $pdo->prepare("UPDATE loans SET status = 'matured' WHERE status = 'active' AND maturity_date < ?");
    $st->execute([today()]);
    $pdo->exec("UPDATE items i JOIN loans l ON l.item_id = i.id
                SET i.status = 'matured'
                WHERE l.status = 'matured' AND i.status = 'pawned'");
}

// Attach the computed figures to a loan row for the response.
function with_figures(PDO $pdo, array $loan): array
{
    return $loan + ['figures' => loan_figures($pdo, $loan)];
}

// Look up the customers.id that belongs to a logged-in customer user (or null).
function customer_id_of(PDO $pdo, array $user): ?int
{
    $st = $pdo->prepare('SELECT id FROM customers WHERE user_id = ?');
    $st->execute([$user['id']]);
    $id = $st->fetchColumn();
    return $id === false ? null : (int) $id;
}

// A positive money amount, or null if it is not one.
function money($value): ?float
{
    if (!is_numeric($value)) {
        return null;
    }
    $v = round((float) $value, 2);
    return $v > 0 ? $v : null;
}
