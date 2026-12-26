CREATE TABLE IF NOT EXISTS obi_checkout (
 order_id INT PRIMARY KEY,
 client_id INT NOT NULL,
 request_id CHAR(36) NOT NULL,
 details JSON NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(client_id,request_id),
 FOREIGN KEY(order_id) REFERENCES `order`(order_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS obi_line (
 order_id INT NOT NULL, item_id INT NOT NULL,
 title VARCHAR(150) NOT NULL, qty INT NOT NULL CHECK(qty BETWEEN 1 AND 99),
 price DECIMAL(10,2) NOT NULL,
 PRIMARY KEY(order_id,item_id),
 FOREIGN KEY(order_id) REFERENCES obi_checkout(order_id) ON DELETE CASCADE,
 FOREIGN KEY(item_id) REFERENCES obi_item(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
