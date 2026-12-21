-- Optional shared migration for the corrected brief.
-- Run on a test database first. Coordinate with the checkout/member tracks
-- before running on the group database. Do not run the stages out of order.

-- 1. Allow the new statuses alongside the existing legacy value.
ALTER TABLE orders MODIFY status
    ENUM('pending_payment','confirmed_processing','confirmed','processing','completed','cancelled','failed')
    NOT NULL DEFAULT 'pending_payment';

-- 2. Update Track 1 checkout to write 'confirmed' after successful payment.
-- Update member and reporting code to handle both new status values.
-- Deploy these changes together, then switch Track 7 config to 'separate'.
-- Review old orders and move legacy rows to the correct new state.
-- The following statement assumes the remaining legacy rows are in processing.
-- UPDATE orders SET status = 'processing' WHERE status = 'confirmed_processing';

-- 3. Confirm the count is 0 and no application code still writes the old value:
SELECT COUNT(*) AS remaining_legacy_orders
FROM orders
WHERE status = 'confirmed_processing';

-- Then remove the legacy value:
-- ALTER TABLE orders MODIFY status
--     ENUM('pending_payment','confirmed','processing','completed','cancelled','failed')
--     NOT NULL DEFAULT 'pending_payment';
