<?php
// _db.php  (helper: never call this file directly)
// Database connection, JSON helpers and CORS headers.

date_default_timezone_set('Asia/Manila');

const DB_HOST = 'localhost';
const DB_NAME = 'pawnshop_loan_ledger.db';   // must match the database you imported
const DB_USER = 'root';
const DB_PASS = '';               // XAMPP default is an empty password

header('Content-Type: application/json; charset=utf-8');

// CORS so the React app (later) can call this API with its login cookie.
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['http://localhost:5173', 'http://localhost:3000'];
if (in_array($origin, $allowed, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Send a JSON response and stop.
// (If a transaction is still open, PDO rolls it back automatically when the script ends.)
function respond($data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// Send an error: {"error": "..."} with a status code.
function fail(string $message, int $code = 400): void
{
    respond(['error' => $message], $code);
}

// Read the request body (JSON first, then normal form fields).
function body(): array
{
    $raw  = file_get_contents('php://input');
    $json = json_decode($raw ?: '', true);
    if (is_array($json)) {
        return $json;
    }
    return $_POST;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            fail('Database connection failed. Is MySQL running and is ' . DB_NAME . ' imported?', 500);
        }
    }
    return $pdo;
}
