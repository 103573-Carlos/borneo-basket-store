# Test Case Report: `TC-CONC-01`

## 1. Test Case Summary

| Field | Details |
| :--- | :--- |
| **Test ID** | `TC-CONC-01` — Atomic Checkout Overselling Prevention |
| **Module / Track** | Checkout (`public/checkout.php`), Database Integrity, Admin Analytics (`admin/dashboard.php`) |
| **Objective** | Verify that InnoDB row-level locking (`SELECT ... FOR UPDATE`) inside an atomic transaction prevents two simultaneous buyers from purchasing the final unit of stock. |
| **Preconditions** | Product `Pua Kumbu Table Runner` (`product_id = 1`, RM 189.90 ) set to `stock = 1` and `is_available = 1`. Two isolated browser sessions (`uid=2` left window, `uid=3` right window) each staged on `public/checkout.php` with 1 unit of `product_id = 1`, valid Sarawak postcode (`94300`, `Kota Samarahan`, `Sarawak`), distinct delivery addresses (`Lot 12, Jalan Muara Tuang` vs. `Lot 15, Jalan Test, Kota Samarahan`), and payment method `FPX Online Banking`. Temporary `sleep(3);` placed after the `FOR UPDATE` loop to force request overlap, and `$pdo = db();` added to read the helper connection from `config/db.php`. |
| **Test Steps** | 1. Stage both checkout sessions side by side on `public/checkout.php` and capture `T8-01.png`.<br>2. Click **Confirm & Pay** in the left window (`uid=2`).<br>3. Within 3 seconds, click **Confirm & Pay** in the right window (`uid=3`).<br>4. Capture both browser outcomes side by side (`T8-02.png`).<br>5. Query `products`, `orders`, and `order_items` for `product_id = 1` in phpMyAdmin (`T8-03.jpg`).<br>6. Open `admin/dashboard.php` to verify sales and inventory KPIs reflect the transaction (`T8-04.png`).<br>7. Remove the temporary `sleep(3);` line from `public/checkout.php`. |
| **Expected Result** | Exactly one transaction commits, creating 1 order and deducting stock to `0`; the second transaction waits for the lock release, reads the updated state, rolls back cleanly, and displays an unavailable or insufficient-stock error. Dashboard KPIs show RM 189.90 in sales, 1 transaction, and 1 unit sold. |
| **Actual Result** | Left window (`uid=2`) displayed **Order Confirmed!** (`Receipt No: BB-20261218-00006`, `Order ID: #6`, `Status: confirmed_processing`, `Subtotal: RM 189.90`, `Delivery Fee: RM 0.00` under the free-shipping over RM 150.00 rule, `Total Paid: RM 189.90`). Right window (`uid=3`) displayed **Checkout could not be completed: Craft 'Pua Kumbu Table Runner' is currently unavailable.** and retained the cart form. phpMyAdmin confirmed `product_id = 1` at `stock = 0` and `is_available = 0`, with exactly **1** row returned from `orders` joined with `order_items` (`order_id = 6`, `user_id = 2`, `confirmed_processing`, `quantity = 1`). The Admin Analytics Dashboard recorded **Total sales: RM 189.90**, **Transactions: 1**, **Units sold: 1**, **Members: 2**, **Products: 6**, **Textiles** / **Iban** chart totals, and sale date **`2026-12-18`**. |
| **Status** | **PASS** |

---

## 2. Technical Analysis

* **Why the unavailable message fired before insufficient stock:** When the winning checkout commits, `public/checkout.php` executes `UPDATE products SET stock = stock - ?, is_available = IF(stock - ? <= 0, 0, is_available) WHERE product_id = ?`. Because stock hit `0`, `is_available` flipped to `0`. Once the second transaction exited its `FOR UPDATE` wait and re-read the committed row, the `is_available !== 1` guard executed before the `stock < $qty` check, triggering rollback and preserving data integrity.
* **Why pairing browser and database captures matters:** Browser output alone only confirms what PHP rendered; verifying `products`, `orders`, and `order_items` directly in phpMyAdmin proves no silent duplicate order was written and stock did not drop below `0`.

---

## 3. Evidence Figures

* **Figure 1 (`T8-01.png`):** Side-by-side staged checkout sessions for `Pua Kumbu Table Runner` (`RM 189.90`, Qty `1`) across two separate browsers with distinct Sarawak delivery addresses.
* **Figure 2 (`T8-02.png`):** Side-by-side post-submission results showing confirmed `Order #6` (`BB-20261218-00006`) on the left and the availability rejection on the right.
* **Figure 3 (`T8-03.jpg`):** phpMyAdmin verification confirming `stock = 0` and `is_available = 0` for `product_id = 1`, alongside exactly 1 committed order (`order_id = 6`, `user_id = 2`, `confirmed_processing`, Qty `1`).
* **Figure 4 (`T8-04.png`):** Admin Analytics Dashboard reflecting the RM 189.90 sale (`2026-12-18`, Textiles / Iban), with only 2 low-stock items displayed (`Beaded Necklace` at `0` and `Songket Scarf` at `3`).

---

