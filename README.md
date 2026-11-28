# Sanglalog: Pawnshop Loan Ledger

## The Problem

A pawnshop in the town proper writes every loan in a logbook and computes the interest by hand. Mistakes in the interest are common, and nobody reliably tracks which items are already past their maturity date. Items that should have gone to auction stay on the shelf, so the shop loses money. Sanglalog replaces the logbook with one ledger that records each pawned item, loan, payment and auction, computes the balance automatically, and flags every item that is past maturity.

## Roles

| Role | What they can do |
|------|------------------|
| **Admin (Owner)** | Manage staff accounts, set the interest rate and loan terms, view all reports, approve and record auctions. |
| **Staff (Appraiser/Cashier)** | Register customers, appraise and record pawned items, create loans, record payments, redeem items, renew loans, view the list of matured items. |
| **Customer** | Log in to view only their own loans, due dates, outstanding balance and payment history (read only). |

## Resources

**users**
- id, name, email, password_hash, role (admin / staff / customer), created_at

**customers**
- id, user_id (optional login), full_name, contact_number, address, valid_id_number, created_at

**items**
- id, customer_id, description, category (jewelry / gadget / appliance / other), appraised_value, status (pawned / redeemed / matured / auctioned), created_at

**loans**
- id, item_id, customer_id, principal, interest_rate (percent per month), date_granted, due_date, maturity_date, status (active / renewed / paid / matured / auctioned)

**payments**
- id, loan_id, amount, payment_type (interest / partial / full), paid_at, received_by (user id)

**auctions**
- id, item_id, loan_id, auction_date, starting_price, sold_price, buyer_name, status (scheduled / sold / unsold), approved_by (user id)

## Rules

1. Every loan must belong to one registered customer and one pawned item.
2. The loan principal must be greater than zero and cannot be more than the appraised value of the item.
3. An item can only have one active loan at a time.
4. The interest rate is set by the Admin and is saved on the loan when it is created.
5. Interest is computed per month from the date granted, and a partial month counts as a full month.
6. The due date is 30 days after the date granted unless the loan is renewed.
7. The maturity date is 30 days after the due date (a grace period).
8. A loan not fully paid after its maturity date becomes matured, and its item becomes ready for auction.
9. Only the Admin can approve an auction, and only for a matured item.
10. A payment amount must be greater than zero.
11. A payment cannot be larger than the outstanding balance (principal plus unpaid interest, minus payments made).
12. A loan that is already paid, renewed or auctioned cannot receive new payments.
13. An item can only be redeemed when the outstanding balance is exactly zero.
14. A renewal requires the interest due to be paid first, and it moves the due date forward by 30 days.
15. Customers can only see their own loans and payments.
16. Only the Admin can change the interest rate or manage staff accounts.

## Key Featured 

The one thing Sanglalog must get right is the **outstanding balance and the maturity status of every loan**. These are exactly what the logbook gets wrong: interest computed by hand, and items past maturity that nobody notices. If the balance is wrong, the shop either releases an item that is not fully paid or overcharges a customer. If maturity is missed, an item that should be auctioned stays on the shelf and the shop loses money.

This must be checked in **PHP**, not only in React, because React runs in the customer's browser and can be bypassed. Anyone can send a request directly with Postman or edit the page, for example to redeem an item with an unpaid balance or pay more than is owed. The PHP API is the only place the shop controls, so it must:

1. Recompute the interest and balance from the database every time, and never trust an amount sent from the frontend.
2. Compare today's date with each loan's maturity date and mark overdue loans as matured, even if no one opens that loan.
3. Reject a payment that is zero, negative or larger than the balance.
4. Reject a redemption unless the balance is exactly zero.
5. Reject any action on a loan that is already paid, renewed or auctioned.
6. Check the user's role before every action.

React can still show friendly warnings, but PHP makes the final decision.