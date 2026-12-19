ALTER TABLE payments ADD COLUMN next_check_at DATETIME NULL AFTER verified_at;
UPDATE payments SET next_check_at=DATE_ADD(created_at,INTERVAL 30 MINUTE) WHERE status='pending' AND next_check_at IS NULL;
ALTER TABLE payments ADD INDEX payment_reconciliation (status,next_check_at);
