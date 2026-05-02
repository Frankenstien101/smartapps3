ALTER TABLE stock_transactions
ADD COLUMN seller_name VARCHAR(120) DEFAULT NULL AFTER agent_name;
