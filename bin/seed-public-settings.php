<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
// Zone 1 is from the source SQL. The owner confirmed on Dec 5, 2026 that the
// source's unassigned zone 2 ('Goe') covers all countries outside South Africa.
$db=db();
$db->prepare("INSERT IGNORE INTO shipping_methods (legacy_instance_id,zone_name,country_codes_json,method_code,title,cost,enabled) VALUES (1,'South Africa','[\"ZA\"]','free_shipping','Free shipping',0,1)")->execute();
$db->prepare("INSERT IGNORE INTO shipping_methods (legacy_instance_id,zone_name,country_codes_json,method_code,title,cost,enabled) VALUES (2,'Goe','[\"*\"]','flat_rate','Flat rate',10,1)")->execute();
$db->prepare("INSERT IGNORE INTO settings (key_name,value_json) VALUES ('currency','\"ZAR\"')")->execute();
echo "Public store settings seeded.\n";
