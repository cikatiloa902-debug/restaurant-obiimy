-- Keep existing readiness records. Resolve MySQL's generated FK name.
SET @ddl = IF(EXISTS(
 SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='obi_ready'
 AND COLUMN_NAME='order_id' AND REFERENCED_TABLE_NAME='order'
), 'SELECT 1',
 'ALTER TABLE obi_ready ADD CONSTRAINT fk_obi_ready_order FOREIGN KEY (order_id) REFERENCES `order` (order_id) ON DELETE CASCADE');
PREPARE ready_stmt FROM @ddl;
EXECUTE ready_stmt;
DEALLOCATE PREPARE ready_stmt;
SET @old_fk = (
 SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='obi_ready'
 AND COLUMN_NAME='order_id' AND REFERENCED_TABLE_NAME='obi_checkout'
);
SET @ddl = IF(@old_fk IS NULL, 'SELECT 1',
 CONCAT('ALTER TABLE obi_ready DROP FOREIGN KEY `',REPLACE(@old_fk,'`','``'),
 '`'));
PREPARE ready_stmt FROM @ddl;
EXECUTE ready_stmt;
DEALLOCATE PREPARE ready_stmt;
SELECT REFERENCED_TABLE_NAME AS ready_parent FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='obi_ready' AND COLUMN_NAME='order_id'
AND REFERENCED_TABLE_NAME IS NOT NULL;
