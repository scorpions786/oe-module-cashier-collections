-- Cashier Collections Reconciliation module schema

CREATE TABLE IF NOT EXISTS `oe_cashier_collections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `collected_date` date NOT NULL,
  `cashier_id` int(11) NOT NULL COMMENT 'references users.id',
  `facility_id` int(11) NOT NULL DEFAULT 0 COMMENT 'references facility.id (0 = all/unspecified)',
  `currency_code` varchar(10) NOT NULL DEFAULT '',
  `denominations_json` text COMMENT 'JSON map of denomination value to counted quantity',
  `total_cash` decimal(14,3) NOT NULL DEFAULT 0.000,
  `total_card` decimal(14,3) NOT NULL DEFAULT 0.000,
  `total_other` decimal(14,3) NOT NULL DEFAULT 0.000,
  `remarks` text,
  `created_by` int(11) NOT NULL COMMENT 'references users.id',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by` int(11) DEFAULT NULL COMMENT 'references users.id',
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_collected_date` (`collected_date`),
  KEY `idx_cashier_date` (`cashier_id`, `collected_date`),
  KEY `idx_facility_date` (`facility_id`, `collected_date`)
) ENGINE=InnoDB COMMENT='Daily cashier drawer counts for payment reconciliation';
