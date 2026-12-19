CREATE TABLE IF NOT EXISTS stock_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 variation_id BIGINT UNSIGNED NULL,
 order_id BIGINT UNSIGNED NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 change_quantity INT NOT NULL,
 quantity_after INT NOT NULL,
 reason VARCHAR(50) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (product_id) REFERENCES products(id),
 FOREIGN KEY (variation_id) REFERENCES product_variations(id),
 FOREIGN KEY (order_id) REFERENCES orders(id),
 FOREIGN KEY (actor_user_id) REFERENCES users(id),
 INDEX (product_id,created_at), INDEX (variation_id,created_at)
)
