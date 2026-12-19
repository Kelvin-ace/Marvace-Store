ALTER TABLE products ADD COLUMN display_order INT NOT NULL DEFAULT 100 AFTER status;
ALTER TABLE payments ADD COLUMN authorization_url VARCHAR(1000) NULL AFTER reference;
CREATE TABLE IF NOT EXISTS inventory_reservations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_item_id BIGINT UNSIGNED NOT NULL UNIQUE,
 product_id BIGINT UNSIGNED NOT NULL, variation_id BIGINT UNSIGNED NULL,
 quantity INT UNSIGNED NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active',
 expires_at DATETIME NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (order_item_id) REFERENCES order_items(id), FOREIGN KEY (product_id) REFERENCES products(id),
 FOREIGN KEY (variation_id) REFERENCES product_variations(id), INDEX (status,expires_at)
);
UPDATE products SET display_order=CASE slug
 WHEN 'e-daps-soft-soft-breathable-shorts' THEN 1
 WHEN 'e-daps-tough-fashion-shorts' THEN 2
 WHEN 'light-mask-shorts' THEN 3
 WHEN 'new-collection-2' THEN 4
 WHEN 'oversized-daps-angel-collection' THEN 5
 WHEN 'the-are-street-wear-by-e-daps' THEN 6
 WHEN 'the-fresh-minimalism-tee' THEN 7
 WHEN 'he-graffiti-dream-t-shirt' THEN 8
 ELSE 100 END;
