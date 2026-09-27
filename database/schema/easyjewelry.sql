
CREATE TABLE IF NOT EXISTS `tbl_account` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `type` int NOT NULL,
  `parentcategory` int NOT NULL,
  `description` varchar(2000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `currency` int NOT NULL,
  `branch` int NOT NULL,
  `opening_edit_date` date NOT NULL,
  `opening_editor` int NOT NULL,
  `currency_opening_balance` double NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`,`type`,`parentcategory`,`currency`,`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_availabilitychange` (
  `id` int NOT NULL AUTO_INCREMENT,
  `barcode` int NOT NULL,
  `shopifyid` bigint NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_backup` (
  `id` int NOT NULL,
  `last_backup` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_bank_transfer` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `from_bank_account` int NOT NULL,
  `amount` double NOT NULL,
  `to_bank_account` int NOT NULL,
  `exchangerate` double NOT NULL,
  `to_amount` double NOT NULL,
  `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_bill` (
  `id` int NOT NULL,
  `billtype` int NOT NULL,
  `billhedgetype` int NOT NULL,
  `billtax` int NOT NULL,
  `billrefnumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `metalozrate` double NOT NULL,
  `metalgrate` int NOT NULL,
  `metalexchangerate` double NOT NULL,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `currency` int NOT NULL,
  `exchangerate` double NOT NULL,
  `totalquantity` double NOT NULL,
  `totalgweight` double NOT NULL,
  `totalpweight` double NOT NULL,
  `subtotalmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `roundoff` double NOT NULL,
  `total` double NOT NULL,
  `purchaser` int NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_bill_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `bill_id` int NOT NULL,
  `item_id` int NOT NULL,
  `description` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `purity` double NOT NULL,
  `quantity` int NOT NULL,
  `gweight` double NOT NULL,
  `pweight` double NOT NULL,
  `unitmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `total` double NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_bill_number` (
  `id` int NOT NULL AUTO_INCREMENT,
  `branch_1` int NOT NULL,
  `branch_2` int NOT NULL,
  `branch_3` int NOT NULL,
  `branch_4` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_branch` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `email` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `landline_number` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `mobile_number` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `address` varchar(2000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_closed_position` (
  `id` int NOT NULL AUTO_INCREMENT,
  `positionid` int NOT NULL,
  `reference` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date` date NOT NULL,
  `metalozrate` float NOT NULL,
  `quantity` float NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_config` (
  `id` int NOT NULL AUTO_INCREMENT,
  `company_name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `website` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `trn` varchar(15) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `cookie_lifetime` int NOT NULL,
  `backup_email` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `backup_frequency` int NOT NULL,
  `exchange_rate_accuracy` int NOT NULL,
  `weight_accuracy` int NOT NULL,
  `amount_accuracy` int NOT NULL,
  `vat_rate` float NOT NULL,
  `grams_per_ounce_rate` float NOT NULL,
  `usd_aed_rate` float NOT NULL,
  `logopicid` int NOT NULL,
  `widelogopicid` int NOT NULL,
  `widelogoarpicid` int NOT NULL,
  `faviconid` int NOT NULL,
  `metal_rate` float NOT NULL,
  `actual_metal_rate` float NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_currency` (
  `id` int NOT NULL AUTO_INCREMENT,
  `currency_abbreviation` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `exchange_rate` float NOT NULL,
  `primary_currency` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `currency_abbreviation` (`currency_abbreviation`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_exchange_metal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `memo` varchar(2000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `party` int NOT NULL,
  `branch` int NOT NULL,
  `creator` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE CURRENT_TIMESTAMP,
  `Edit_log` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_exchange_metal_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `exchange_metal_id` int NOT NULL,
  `item_id` int NOT NULL,
  `item_details_id` int NOT NULL,
  `description` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `purity` double NOT NULL,
  `quantity` int NOT NULL,
  `gweight` double NOT NULL,
  `pweight` double NOT NULL,
  `unitmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `branch` int NOT NULL,
  `type` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_expense` (
  `id` int NOT NULL AUTO_INCREMENT,
  `expense_id` int NOT NULL,
  `taxtype` int NOT NULL,
  `date` date NOT NULL,
  `expense_account` int NOT NULL,
  `party` int NOT NULL,
  `currency` int NOT NULL,
  `exchangerate` double NOT NULL,
  `bank_account` int NOT NULL,
  `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `total` double NOT NULL,
  `closeschemedetailsidpaid` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_expense_main` (
  `id` int NOT NULL AUTO_INCREMENT,
  `taxtype` int NOT NULL,
  `date` date NOT NULL,
  `expense_account` int NOT NULL,
  `party` int NOT NULL,
  `currency` int NOT NULL,
  `exchangerate` double NOT NULL,
  `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `total` double NOT NULL,
  `closeschemedetailsidpaid` int NOT NULL,
  `creator` int NOT NULL,
  `created_at` datetime NOT NULL,
  `editor` int NOT NULL,
  `edited_at` datetime NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_field` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_field_inputs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `field_id` int NOT NULL,
  `value` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `barcode` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_fix_metal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `fixingrefnumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `type` int NOT NULL,
  `metalozrate` double NOT NULL,
  `metalgrate` double NOT NULL,
  `metalexchangerate` double NOT NULL,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `currency` int NOT NULL,
  `exchangerate` double NOT NULL,
  `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `pweight` double NOT NULL,
  `amount` double NOT NULL,
  `invoice_id` int NOT NULL,
  `bill_id` int NOT NULL,
  `branch` int NOT NULL,
  `creator` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_invoice` (
  `id` int NOT NULL,
  `invoicetype` int NOT NULL,
  `invoicehedgetype` int NOT NULL,
  `invoicetax` int NOT NULL,
  `invoicerefnumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `memo` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `invoiceterm` int NOT NULL,
  `metalozrate` double NOT NULL,
  `metalgrate` double NOT NULL,
  `metalexchangerate` double NOT NULL,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `currency` int NOT NULL,
  `exchangerate` double NOT NULL,
  `totalquantity` double NOT NULL,
  `totalgweight` double NOT NULL,
  `totalpweight` double NOT NULL,
  `subtotalmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `roundoff` double NOT NULL,
  `total` double NOT NULL,
  `credit` double NOT NULL,
  `terms` int NOT NULL,
  `salesman` int NOT NULL,
  `paid` int NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_invoice_audit` (
  `id` int NOT NULL AUTO_INCREMENT,
  `invoice_id` int NOT NULL,
  `action` varchar(20) NOT NULL,
  `user_id` int NOT NULL,
  `branch` int NOT NULL,
  `event_at` datetime NOT NULL,
  `invoice_date` date DEFAULT NULL,
  `invoicerefnumber` varchar(191) DEFAULT NULL,
  `party_name` varchar(255) DEFAULT NULL,
  `total` decimal(18,4) DEFAULT NULL,
  `currency_abb` varchar(20) DEFAULT NULL,
  `summary` text,
  `changes_json` longtext,
  `snapshot_json` longtext,
  `previous_json` longtext,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_audit_invoice` (`invoice_id`),
  KEY `idx_invoice_audit_event` (`event_at`),
  KEY `idx_invoice_audit_user` (`user_id`),
  KEY `idx_invoice_audit_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_invoice_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `invoice_id` int NOT NULL,
  `item_id` int NOT NULL,
  `item_details_id` int NOT NULL,
  `description` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `purity` double NOT NULL,
  `quantity` int NOT NULL,
  `gweight` double NOT NULL,
  `pweight` double NOT NULL,
  `unitmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `total` double NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_invoice_number` (
  `id` int NOT NULL AUTO_INCREMENT,
  `branch_1` int NOT NULL,
  `branch_2` int NOT NULL,
  `branch_3` int NOT NULL,
  `branch_4` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_item` (
  `id` int NOT NULL AUTO_INCREMENT,
  `karat` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `item_code` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `description` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `standard_purity` double NOT NULL,
  `actual_purity` double NOT NULL,
  `barcodeable` int NOT NULL,
  `taxable` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `item_code` (`item_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_item_barcode` (
  `id` int NOT NULL AUTO_INCREMENT,
  `in_type` int NOT NULL,
  `in_ref_id` int NOT NULL,
  `in_ref_details_id` int NOT NULL,
  `out_type` int NOT NULL,
  `out_ref_id` int NOT NULL,
  `out_ref_details_id` int NOT NULL,
  `item_id` int NOT NULL,
  `barcode` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `description` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `purity` double NOT NULL,
  `gweight` double NOT NULL,
  `gweighttag` double NOT NULL,
  `remarks` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `pweight` double NOT NULL,
  `unitmaking` double NOT NULL,
  `branch` int NOT NULL,
  `layaway` int NOT NULL,
  `available` int NOT NULL,
  `shopifyid` bigint NOT NULL,
  `soldtoshopify` bigint NOT NULL,
  `location` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_item_nonbarcode` (
  `id` int NOT NULL AUTO_INCREMENT,
  `item_id` int NOT NULL,
  `rem_qty` int NOT NULL,
  `rem_gweight` double NOT NULL,
  `rem_pweight` double NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_journal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `from_account` int NOT NULL,
  `from_party` int NOT NULL,
  `to_account` int NOT NULL,
  `to_party` int NOT NULL,
  `currency` int NOT NULL,
  `exchangerate` double NOT NULL,
  `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `amount` double NOT NULL,
  `creator` int NOT NULL,
  `editor` int NOT NULL,
  `created_at` datetime NOT NULL,
  `edited_at` datetime NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_layaway` (
  `id` int NOT NULL AUTO_INCREMENT,
  `party` int NOT NULL,
  `date` date NOT NULL,
  `item_details_id` int NOT NULL,
  `price` float NOT NULL,
  `branch` int NOT NULL,
  `creator` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_loan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `loanrefnumber` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `party` int NOT NULL,
  `date` date NOT NULL,
  `memo` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_id` int NOT NULL,
  `purity` float NOT NULL,
  `quantity` int NOT NULL,
  `gweight` float NOT NULL,
  `pweight` float NOT NULL,
  `bank` int NOT NULL,
  `method` int NOT NULL,
  `amount` float NOT NULL,
  `duration` int NOT NULL,
  `mir` float NOT NULL,
  `creator` int NOT NULL,
  `status` int NOT NULL,
  `end_date` date NOT NULL,
  `interest_amount` float NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_loan_repayment` (
  `id` int NOT NULL AUTO_INCREMENT,
  `loan_id` int NOT NULL,
  `amount` float NOT NULL,
  `date` date NOT NULL,
  `method` int NOT NULL,
  `type` int NOT NULL,
  `bank` int NOT NULL,
  `creator` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_location` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `weight` float NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_location_change` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `barcode` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `from_location` int NOT NULL,
  `to_location` int NOT NULL,
  `batch` int NOT NULL,
  `creator` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_location_check` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` datetime NOT NULL,
  `location_id` int NOT NULL,
  `creator` int NOT NULL,
  `remarks` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_metal_stocktaking` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `availableitems` longtext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `missingitems` longtext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `totalavailablequantity` int NOT NULL,
  `totalavailablegweight` double NOT NULL,
  `totalavailablepweight` double NOT NULL,
  `totalmissingquantity` int NOT NULL,
  `totalmissinggweight` double NOT NULL,
  `totalmissingpweight` double NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_opening` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `totalquantity` float NOT NULL,
  `totalgweight` float NOT NULL,
  `totalpweight` float NOT NULL,
  `subtotalmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_opening_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `opening_id` int NOT NULL,
  `item_id` int NOT NULL,
  `description` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `purity` double NOT NULL,
  `quantity` int NOT NULL,
  `gweight` double NOT NULL,
  `pweight` double NOT NULL,
  `unitmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_order` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `details` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` int NOT NULL,
  `branch` int NOT NULL,
  `creator` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_party` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type` int NOT NULL,
  `party_name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `description` varchar(2000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `contact_number` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `email` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `trn` varchar(15) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `currency` int NOT NULL,
  `branch` int NOT NULL,
  `opening_edit_date` date NOT NULL,
  `opening_editor` int NOT NULL,
  `metal_opening_balance` double NOT NULL,
  `currency_opening_balance` double NOT NULL,
  `currency_opening_creditdebit` int NOT NULL,
  `metal_opening_creditdebit` int NOT NULL,
  `placeofbirth` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `birthday` date NOT NULL,
  `pid` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `nationality` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `resedentialstatus` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `address` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `sourceoffund` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `politicalconnection` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `employmentstatus` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `employmentdetails` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contact_number` (`contact_number`,`currency`,`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_party_backup` (
  `id` int NOT NULL,
  `type` int NOT NULL,
  `party_name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `description` varchar(2000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `contact_number` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `email` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `trn` varchar(15) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `currency` int NOT NULL,
  `branch` int NOT NULL,
  `opening_edit_date` date NOT NULL,
  `opening_editor` int NOT NULL,
  `metal_opening_balance` double NOT NULL,
  `currency_opening_balance` double NOT NULL,
  `currency_opening_creditdebit` int NOT NULL,
  `metal_opening_creditdebit` int NOT NULL,
  `placeofbirth` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `birthday` date NOT NULL,
  `pid` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `nationality` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `resedentialstatus` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `address` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `sourceoffund` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `politicalconnection` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `employmentstatus` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `employmentdetails` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_position` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type` int NOT NULL,
  `party` int NOT NULL,
  `reference` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date` date NOT NULL,
  `quantity` float NOT NULL,
  `total` float NOT NULL,
  `metalozrate` float NOT NULL,
  `quantityclosed` float NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_purchase_return` (
  `id` int NOT NULL AUTO_INCREMENT,
  `purchasereturntype` int NOT NULL,
  `purchasereturntax` int NOT NULL,
  `purchasereturnrefnumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `metalozrate` double NOT NULL,
  `metalgrate` double NOT NULL,
  `metalexchangerate` double NOT NULL,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `currency` int NOT NULL,
  `exchangerate` double NOT NULL,
  `totalquantity` double NOT NULL,
  `totalgweight` double NOT NULL,
  `totalpweight` double NOT NULL,
  `subtotalmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `roundoff` double NOT NULL,
  `total` double NOT NULL,
  `terms` int NOT NULL,
  `paid` int NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_purchase_return_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `purchasereturn_id` int NOT NULL,
  `item_id` int NOT NULL,
  `item_details_id` int NOT NULL,
  `description` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `purity` double NOT NULL,
  `quantity` int NOT NULL,
  `gweight` double NOT NULL,
  `pweight` double NOT NULL,
  `unitmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `total` double NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_reminder` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `memo` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `creator` int NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_role` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `allowedurls` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_sales_return` (
  `id` int NOT NULL AUTO_INCREMENT,
  `salesreturntype` int NOT NULL,
  `salesreturntax` int NOT NULL,
  `salesreturnrefnumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `metalozrate` double NOT NULL,
  `metalgrate` int NOT NULL,
  `metalexchangerate` double NOT NULL,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `currency` int NOT NULL,
  `exchangerate` double NOT NULL,
  `totalquantity` double NOT NULL,
  `totalgweight` double NOT NULL,
  `totalpweight` double NOT NULL,
  `subtotalmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `roundoff` double NOT NULL,
  `total` double NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_sales_return_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `salesreturn_id` int NOT NULL,
  `item_id` int NOT NULL,
  `description` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `purity` double NOT NULL,
  `quantity` int NOT NULL,
  `gweight` double NOT NULL,
  `pweight` double NOT NULL,
  `unitmaking` double NOT NULL,
  `totalmaking` double NOT NULL,
  `subtotal` double NOT NULL,
  `vat` double NOT NULL,
  `total` double NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_scheme` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `name` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `period` int NOT NULL,
  `amount` double NOT NULL,
  `startdate` date NOT NULL,
  `maxparticipants` int NOT NULL,
  `count` int NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_scheme_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `scheme_id` int NOT NULL,
  `count_id` int NOT NULL,
  `party` int NOT NULL,
  `status` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_sold_metal_fixing` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `reference` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` float NOT NULL,
  `rate` float NOT NULL,
  `amount` float NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_subaccount` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`,`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_token_auth` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `selector_hash` varchar(255) NOT NULL,
  `is_expired` int NOT NULL DEFAULT '0',
  `expiry_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
CREATE TABLE IF NOT EXISTS `tbl_transaction_currency` (
  `id` int NOT NULL AUTO_INCREMENT,
  `transactionrefnumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `type` int NOT NULL,
  `method` int NOT NULL,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `currency` int NOT NULL,
  `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `chequenumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `chequedate` date NOT NULL,
  `bank_account` int NOT NULL,
  `amount` double NOT NULL,
  `invoiceidpaid` int NOT NULL,
  `billidpaid` int NOT NULL,
  `schemedetailsidpaid` int NOT NULL,
  `closeschemedetailsidpaid` int NOT NULL,
  `invoiceidpaidvat` int NOT NULL,
  `billidpaidvat` int NOT NULL,
  `layawayidpaid` int NOT NULL,
  `creator` int NOT NULL,
  `branch` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_transaction_metal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `transaction_metal_id` int NOT NULL,
  `transactionrefnumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `type` int NOT NULL,
  `metalozrate` double NOT NULL,
  `metalgrate` double NOT NULL,
  `metalexchangerate` double NOT NULL,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `to_party` int NOT NULL,
  `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `item_id` int NOT NULL,
  `purity` double NOT NULL,
  `quantity` int NOT NULL,
  `gweight` double NOT NULL,
  `pweight` double NOT NULL,
  `branch` int NOT NULL,
  `creator` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edited_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_transaction_metal_main` (
  `id` int NOT NULL AUTO_INCREMENT,
  `transactionrefnumber` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `type` int NOT NULL,
  `metalozrate` double NOT NULL,
  `metalgrate` double NOT NULL,
  `metalexchangerate` double NOT NULL,
  `date` date NOT NULL,
  `party` int NOT NULL,
  `to_party` int NOT NULL,
  `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `branch` int NOT NULL,
  `creator` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_transfer_metal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `type` int NOT NULL,
  `item_id` int NOT NULL,
  `item_details_id` int NOT NULL,
  `from_branch` int NOT NULL,
  `to_branch` int NOT NULL,
  `quantity` int NOT NULL,
  `gweight` double NOT NULL,
  `purity` double NOT NULL,
  `pweight` double NOT NULL,
  `creator` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
CREATE TABLE IF NOT EXISTS `tbl_user` (
  `userid` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `useremail` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `branch` int NOT NULL,
  `role` int NOT NULL,
  `last_activity` datetime NOT NULL,
  `ipv4` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `info` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `notes` varchar(5000) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `color` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `deleted` int NOT NULL,
  `dppicid` int NOT NULL,
  PRIMARY KEY (`userid`),
  UNIQUE KEY `useremail` (`useremail`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

