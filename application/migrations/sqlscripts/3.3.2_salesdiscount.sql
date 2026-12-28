INSERT INTO `ospos_permissions` (`permission_id`, `module_id`) VALUES
('sales_discount', 'sales');

INSERT INTO `ospos_grants` (`permission_id`, `person_id`, `menu_group`) VALUES
('sales_discount', 1, '--');
