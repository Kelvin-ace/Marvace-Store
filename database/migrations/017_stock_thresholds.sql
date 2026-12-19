ALTER TABLE products ADD COLUMN low_stock_threshold INT UNSIGNED NULL AFTER stock_quantity;
ALTER TABLE product_variations ADD COLUMN low_stock_threshold INT UNSIGNED NULL AFTER stock_quantity
