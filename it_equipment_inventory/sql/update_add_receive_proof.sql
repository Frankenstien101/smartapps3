ALTER TABLE `stock_transactions`
ADD COLUMN `receive_proof_path` VARCHAR(255) NULL AFTER `received_at`,
ADD COLUMN `receive_proof_note` TEXT NULL AFTER `receive_proof_path`;
