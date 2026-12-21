# Borneo Basket Track 7

PHP 8.1+ with PDO MySQL, mbstring and fileinfo. This module uses the team's MySQL schema with no changes required for its default legacy-status mode.

## Open the module

1. Unzip the package. Put the `track7` folder inside the PHP project root, alongside the existing database connection and login files.
2. Open `track7/config.php`. Match the connection file path, PDO variable and administrator session ID to your group's project. If your group uses its own session name or bootstrap, initialize it in `index.php` before this module's `session_start()` call, or use that project's own session startup in its place.
3. In that same config, match `image_directory` and `image_url` to the product media folder used by the storefront. The default is `uploads/products` in the root. The PHP worker needs write permission. Serve this as a data-only image directory with script execution disabled. Match storefront image URLs to the same folder so the saved `image_filename` appears there. Existing product filenames can be stored in the configured media folder.
4. Use the existing group's admin login and then visit `track7/index.php` under the same host, scheme, port and login session. Example `http://localhost/borneo_basket/track7/index.php`. At least one product and a valid administrator account make it easier to test edits. The group login and schema are required for a working site.
5. PHP must accept request and upload sizes sufficient for a 2 MiB image and surrounding form data. Keep the server-side image check in the module.

## What the module handles

- **Products** lists products and supports adding, editing, updating price and stock, replacing an image, and deleting or unpublishing a product. If a product has an order history, it is unpublished to preserve the foreign key. The storefront should apply its normal availability filter. An unreferenced product is deleted, with cart and tag relations handled by the supplied schema's foreign keys.
- **Categories** lists, adds, edits and deletes categories. Deletion of an in-use category displays a message and requires moving its products first.
- **Members** lists only member accounts and filters by name, email or phone.
- **Orders** lists orders and applies eligible status changes one step at a time. Checkout continues to own payment confirmation and failure handling. To offer administrator cancellations, set `order_effects` to the team's shared transaction handler that applies the cancellation's inventory and payment effects. The callback must use the supplied PDO connection and must leave transaction commit/rollback and the status write to Track 7.
- **Audit log** shows price, stock and order-status changes. The original record update and each corresponding audit insert are committed together. No-change edits do not create misleading log rows. Replaced image files are retained so other consumers can still resolve existing image references. Files from a failed edit are removed when the transaction was not committed.
- **Lecturer rules** are exposed in `config.php` as write-operation callbacks. Add the two actual lecturer-assigned rules after receiving their wording. Each callback receives the action and before/after values. Throw `DomainException` to reject a change. The project brief and group task division state the requirement but do not specify the rules.

## Match the order status versions

The supplied schema stores `confirmed_processing`. The corrected project brief has separate `confirmed` and `processing` steps. The default `legacy` mode lets you test with the supplied schema. To match the corrected brief, coordinate the stages in `order-status-migration.sql` with Tracks 1, 6 and 8, then set `order_flow` to `separate`. Once an order is confirmed by checkout, Track 7 can advance it to processing, then completed. Old combined statuses need a team decision on how historical rows should be classified before backfill.

## Test evidence to collect

| ID | Category | Preconditions and steps | Expected result | Actual result / evidence |
|---|---|---|---|---|
| F5 | Functional | Sign in as admin. Edit an existing product from RM189.90 and 10 units to RM199.90 and 8 units, or record your actual starting data. Advance a confirmed order to processing, or move a legacy confirmed/processing order to completed. View the product and order as a member, then open the admin audit log. | The current product price and inventory reflect the update. The member's order history shows the new status. The audit log contains the correct old/new values for price, stock and order status. Existing order-item snapshots keep their original price. | Record the result and Pass/Fail. Keep the admin form, member screen and audit screenshots. |
| T7-R1 | Transaction / business rule | Open Orders in two tabs while the test order is in processing (or confirmed/processing in legacy mode). Complete the order from the first tab. On the second tab, choose Completed and submit the older form. | The server rejects the stale transition. The order stays completed and there is exactly one status-change entry for that transition. | Record the order ID, both responses and the audit rows. Record Pass/Fail. |

For a separate file check, upload one allowed product image and verify the renamed image appears in the storefront. Test a JPG, PNG or WebP above 2 MiB and confirm the upload is rejected. Capture real results after connecting the module to the group's project.
