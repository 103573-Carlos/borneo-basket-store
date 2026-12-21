-- ============================================================
-- Track 6 additions — Order History, Receipts & Email
-- Run this AFTER the main schema.sql (11 tables) is already in place.
-- Does not alter any existing column; only adds what Track 6 needs.
-- ============================================================

USE borneo_basket;

-- Lets us prove (and query) that a confirmation email was sent for a payment.
ALTER TABLE payments
    ADD COLUMN email_sent_at TIMESTAMP NULL DEFAULT NULL AFTER paid_at;

-- Acts as a fake "outbox" so we can demo real-looking sent receipts
-- without needing real SMTP credentials. Doubles as evidence for the
-- mail/payment failure-handling test (status can be 'failed').
CREATE TABLE IF NOT EXISTS email_log (
    email_log_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    to_email VARCHAR(100) NOT NULL,
    subject VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    status ENUM('sent', 'failed') NOT NULL DEFAULT 'sent',
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_email_log_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
) ENGINE=InnoDB;
