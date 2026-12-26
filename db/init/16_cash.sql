CREATE TABLE IF NOT EXISTS obi_wallet (
 client_id INT PRIMARY KEY,
 balance BIGINT NOT NULL DEFAULT 0 CHECK(balance >= 0),
 FOREIGN KEY(client_id) REFERENCES `user`(user_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS obi_bill (
 transaction_id INT PRIMARY KEY,
 order_id INT UNIQUE NOT NULL,
 client_id INT NOT NULL,
 method ENUM('card','cash') NOT NULL,
 spent BIGINT NOT NULL CHECK(spent >= 0),
 earned BIGINT NOT NULL CHECK(earned >= 0),
 lines_json JSON NOT NULL,
 FOREIGN KEY(transaction_id) REFERENCES `transaction`(transaction_id),
 FOREIGN KEY(order_id) REFERENCES obi_checkout(order_id),
 FOREIGN KEY(client_id) REFERENCES obi_wallet(client_id)
) ENGINE=InnoDB;
GRANT SELECT,INSERT,UPDATE ON restaurant_db.obi_wallet TO 'restaurant_app'@'%';
GRANT SELECT,INSERT ON restaurant_db.obi_bill TO 'restaurant_app'@'%';
GRANT SELECT,INSERT ON restaurant_db.`transaction` TO 'restaurant_app'@'%';
