ALTER TABLE cart_items ADD COLUMN IF NOT EXISTS line_key VARCHAR(64) NOT NULL DEFAULT '' AFTER variation_id;
ALTER TABLE cart_items ADD UNIQUE KEY cart_line_key (cart_id,line_key);
