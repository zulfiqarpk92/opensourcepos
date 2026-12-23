CREATE TABLE IF NOT EXISTS `ospos_installation_ledger` (
	`sale_id` INT(11) NOT NULL,
	`override_amount` DECIMAL(15,2) NULL DEFAULT NULL,
	`paid_amount` DECIMAL(15,2) NOT NULL DEFAULT '0.00',
	`paid_date` DATE NULL DEFAULT NULL,
	`updated_at` DATETIME NOT NULL,
	PRIMARY KEY (`sale_id`)
)
COLLATE='utf8_general_ci' ENGINE=InnoDB;
