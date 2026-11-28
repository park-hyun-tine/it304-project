# Sanglalog API: Postman tests

Base URL: `http://localhost/sanglalog-pawnshop-loan-ledger/api/`
Body type: **raw, JSON**. Postman keeps the login cookie by itself, so log in first.
Demo logins (password for all: `password`): `admin@sanglalog.test`, `staff@sanglalog.test`, `maria@sanglalog.test` (customer), `pedro@sanglalog.test` (customer)

| # | Request | Expect | Rule |
|---|---------|--------|------|
| 1 | GET `loans.php` (not logged in) | 401 | login |
| 2 | POST `login.php` `{"email":"staff@sanglalog.test","password":"wrong"}` | 401 | login |
| 3 | POST `login.php` `{"email":"staff@sanglalog.test","password":"password"}` | 200 | login |
| 4 | GET `loans.php` | 200, Loan 2 is now `matured` | 8 |
| 5 | GET `loans.php?status=matured` | 200, list of matured loans | 8 |
| 6 | POST `loans.php` `{"item_id":4,"principal":9000}` | **409** principal > appraised value | 2 |
| 7 | POST `loans.php` `{"item_id":4,"principal":-5}` | **422** | 2 |
| 8 | POST `loans.php` `{"item_id":1,"principal":1000}` | **409** item already has an active loan | 3 |
| 9 | POST `loans.php` `{"item_id":4,"principal":2000,"interest_rate":10}` | **403** only Admin sets the rate | 4 |
| 10 | POST `loans.php` `{"item_id":4,"principal":2000}` | **201**, due +30 days, maturity +60 days | 6, 7 |
| 11 | POST `payments.php` `{"loan_id":1,"amount":0}` | **422** | 10 |
| 12 | POST `payments.php` `{"loan_id":1,"amount":99999}` | **409** more than balance | 11 |
| 13 | POST `payments.php` `{"loan_id":3,"amount":100}` | **409** loan already paid | 12 |
| 14 | PUT `loans.php?id=1&action=redeem` | **409** balance is not 0 | 13 |
| 15 | PUT `loans.php?id=1&action=renew` | **409** if interest is still due, else 201 | 14 |
| 16 | POST `auctions.php` `{"loan_id":1,"starting_price":1000}` (as staff) | **403** Admin only | 9 |
| 17 | Log in as admin, POST `auctions.php` `{"loan_id":1,"starting_price":1000}` | **409** loan is not matured | 9 |
| 18 | As admin, POST `auctions.php` `{"loan_id":2,"starting_price":2000}` | **201** (Loan 2 is matured) | 9 |
| 19 | Log in as `maria@sanglalog.test`, GET `loans.php` | 200, only Maria's loans | 15 |
| 20 | Same login, GET `loans.php?id=2` | empty or 404, never Pedro's loan | 15 |
| 21 | Same login, POST `payments.php` | **403** | roles |

Each result must match the status code in the table. Take a screenshot of the ones that should fail (409, 422, 403) for your teacher.
