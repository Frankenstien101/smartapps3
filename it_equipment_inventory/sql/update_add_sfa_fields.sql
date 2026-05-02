ALTER TABLE stock_transactions
    ADD COLUMN agent_name VARCHAR(120) DEFAULT NULL AFTER remarks,
    ADD COLUMN seller_name VARCHAR(120) DEFAULT NULL AFTER agent_name,
    ADD COLUMN brand VARCHAR(120) DEFAULT NULL AFTER seller_name,
    ADD COLUMN model VARCHAR(120) DEFAULT NULL AFTER brand,
    ADD COLUMN serial_number VARCHAR(120) DEFAULT NULL AFTER model,
    ADD COLUMN date_deployed DATE DEFAULT NULL AFTER serial_number;
