-- ============================================================
-- Sanglalog: Pawnshop Loan Ledger  |  database.sql (Activity #3)
-- Database name is unique to this system so it never collides
-- with a classmate's database on a shared laptop.
-- Put the same name (sanglalog_db) in your PHP config file.
-- ============================================================

CREATE DATABASE IF NOT EXISTS sanglalog_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_general_ci;

USE sanglalog_db;

-- Drop in reverse order of dependency so the script can be re-imported
DROP TABLE IF EXISTS auctions;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS loans;
DROP TABLE IF EXISTS items;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS users;

-- ------------------------------------------------------------
-- users (login)
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','staff','customer') NOT NULL DEFAULT 'customer',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ------------------------------------------------------------
-- customers
-- ------------------------------------------------------------
CREATE TABLE customers (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  user_id         INT NULL,
  full_name       VARCHAR(100) NOT NULL,
  contact_number  VARCHAR(20)  NOT NULL,
  address         VARCHAR(255) NOT NULL,
  valid_id_number VARCHAR(50)  NOT NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ------------------------------------------------------------
-- items (things pawned)
-- ------------------------------------------------------------
CREATE TABLE items (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  customer_id     INT NOT NULL,
  description     VARCHAR(255) NOT NULL,
  category        ENUM('jewelry','gadget','appliance','other') NOT NULL DEFAULT 'other',
  appraised_value DECIMAL(10,2) NOT NULL,
  status          ENUM('pawned','redeemed','matured','auctioned') NOT NULL DEFAULT 'pawned',
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(id)
);

-- ------------------------------------------------------------
-- loans
-- interest_rate is percent per month, saved on the loan (Rule 4)
-- due_date = date_granted + 30 days, maturity_date = due_date + 30 days
-- ------------------------------------------------------------
CREATE TABLE loans (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  item_id       INT NOT NULL,
  customer_id   INT NOT NULL,
  principal     DECIMAL(10,2) NOT NULL,
  interest_rate DECIMAL(5,2)  NOT NULL,
  date_granted  DATE NOT NULL,
  due_date      DATE NOT NULL,
  maturity_date DATE NOT NULL,
  status        ENUM('active','renewed','paid','matured','auctioned') NOT NULL DEFAULT 'active',
  FOREIGN KEY (item_id)     REFERENCES items(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id)
);

-- ------------------------------------------------------------
-- payments
-- ------------------------------------------------------------
CREATE TABLE payments (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  loan_id      INT NOT NULL,
  amount       DECIMAL(10,2) NOT NULL,
  payment_type ENUM('interest','partial','full') NOT NULL,
  paid_at      DATETIME NOT NULL,
  received_by  INT NOT NULL,
  FOREIGN KEY (loan_id)     REFERENCES loans(id),
  FOREIGN KEY (received_by) REFERENCES users(id)
);

-- ------------------------------------------------------------
-- auctions
-- ------------------------------------------------------------
CREATE TABLE auctions (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  item_id        INT NOT NULL,
  loan_id        INT NOT NULL,
  auction_date   DATE NOT NULL,
  starting_price DECIMAL(10,2) NOT NULL,
  sold_price     DECIMAL(10,2) NULL,
  buyer_name     VARCHAR(100) NULL,
  status         ENUM('scheduled','sold','unsold') NOT NULL DEFAULT 'scheduled',
  approved_by    INT NOT NULL,
  FOREIGN KEY (item_id)     REFERENCES items(id),
  FOREIGN KEY (loan_id)     REFERENCES loans(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
);

-- ============================================================
-- SAMPLE DATA
-- All passwords below are the word:  password
-- (bcrypt hash, so PHP password_verify() works)
-- ============================================================

INSERT INTO users (id, name, email, password_hash, role) VALUES
(1, 'Admin Owner',   'admin@sanglalog.test',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
(2, 'Staff Cashier', 'staff@sanglalog.test',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'staff'),
(3, 'Maria Santos',  'maria@sanglalog.test',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'customer'),
(4, 'Pedro Reyes',   'pedro@sanglalog.test',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'customer');

INSERT INTO customers (id, user_id, full_name, contact_number, address, valid_id_number) VALUES
(1, 3,    'Maria Santos',  '09171234567', 'Purok 2, Poblacion', 'PH-ID-1001'),
(2, 4,    'Pedro Reyes',   '09181234567', 'Purok 5, Poblacion', 'PH-ID-1002'),
(3, NULL, 'Ana Dela Cruz', '09191234567', 'Purok 1, Poblacion', 'PH-ID-1003');

INSERT INTO items (id, customer_id, description, category, appraised_value, status) VALUES
(1, 1, 'Gold necklace, 18k, 10 grams',  'jewelry',   5000.00, 'pawned'),     -- Loan 1 (PASS)
(2, 2, 'Used smartphone, 128GB',        'gadget',    4000.00, 'pawned'),     -- Loan 2 (overdue, still marked pawned)
(3, 3, 'Electric rice cooker',          'appliance', 2500.00, 'redeemed'),   -- Loan 3 (paid)
(4, 1, 'Silver bracelet',               'jewelry',   4000.00, 'pawned');     -- Loan 4 (FAIL: principal too high)

-- Today in the sample is 2026-11-28
INSERT INTO loans (id, item_id, customer_id, principal, interest_rate, date_granted, due_date, maturity_date, status) VALUES
-- Loan 1: PASS. Principal 3000 <= appraised 5000, not yet due.
(1, 1, 1, 3000.00, 3.00, '2026-11-10', '2026-12-10', '2027-01-09', 'active'),

-- Loan 2: FAIL (Rule 8). Maturity date 2026-09-30 is long past, but status is
-- still 'active' like the logbook. The PHP check must flag it as matured.
(2, 2, 2, 2500.00, 3.00, '2026-08-01', '2026-08-31', '2026-09-30', 'active'),

-- Loan 3: PASS. Fully paid, item redeemed.
(3, 3, 3, 1500.00, 3.00, '2026-10-01', '2026-10-31', '2026-11-30', 'paid'),

-- Loan 4: FAIL (Rule 2). Principal 9000 is more than appraised value 4000.
(4, 4, 1, 9000.00, 3.00, '2026-11-20', '2026-12-20', '2027-01-19', 'active');

INSERT INTO payments (id, loan_id, amount, payment_type, paid_at, received_by) VALUES
-- PASS: interest payment on Loan 1 (3000 x 3% = 90)
(1, 1, 90.00,   'interest', '2026-11-25 10:00:00', 2),

-- PASS: full payment on Loan 3 (1500 principal + 45 interest for 1 month)
(2, 3, 1545.00, 'full',     '2026-10-20 14:30:00', 2),

-- FAIL (Rule 12): payment recorded on Loan 3 AFTER it was already paid
(3, 3, 200.00,  'partial',  '2026-11-05 09:00:00', 2),

-- FAIL (Rule 11): payment of 5000 is larger than Loan 1's balance (3000 + interest)
(4, 1, 5000.00, 'partial',  '2026-11-26 16:00:00', 2);

-- An auction for an item that is NOT matured, to test Rule 9 (FAIL).
-- Item 1 / Loan 1 are still active and not past maturity, so PHP should reject this.
INSERT INTO auctions (id, item_id, loan_id, auction_date, starting_price, sold_price, buyer_name, status, approved_by) VALUES
(1, 1, 1, '2026-12-15', 3000.00, NULL, NULL, 'scheduled', 1);

-- ============================================================
-- TEST GUIDE (what each sample row is for)
-- Loan 1  PASS  : valid principal, not due yet
-- Loan 2  FAIL  : past maturity but still 'active' (PHP must flag as matured)
-- Loan 3  PASS  : paid in full, item redeemed
-- Loan 4  FAIL  : principal 9000 > appraised value 4000
-- Pay 1   PASS  : valid interest payment
-- Pay 2   PASS  : valid full payment
-- Pay 3   FAIL  : payment on an already paid loan
-- Pay 4   FAIL  : payment larger than the balance
-- Auction 1 FAIL: auction for an item that is not matured
-- ============================================================