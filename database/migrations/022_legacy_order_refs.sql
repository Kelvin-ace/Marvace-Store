CREATE TABLE IF NOT EXISTS legacy_order_refs (
 order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 wp_order_id BIGINT UNSIGNED NOT NULL UNIQUE,
 payment_method VARCHAR(100) NOT NULL DEFAULT '',
 payment_method_title VARCHAR(190) NOT NULL DEFAULT '',
 transaction_id VARCHAR(190) NOT NULL DEFAULT '',
 original_status VARCHAR(40) NOT NULL DEFAULT '',
 FOREIGN KEY (order_id) REFERENCES orders(id)
);
