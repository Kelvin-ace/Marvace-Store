<?php
declare(strict_types=1);
namespace Edaps;

use PDO;

final class Shipping {
    public static function method(PDO $db,string $country): ?array {
        $methods=$db->query('SELECT * FROM shipping_methods WHERE enabled=1 ORDER BY id')->fetchAll();
        foreach ($methods as $method) if (in_array($country,json_decode($method['country_codes_json'],true)?:[],true)) return $method;
        if ($country==='ZA') return null;
        foreach ($methods as $method) if (in_array('*',json_decode($method['country_codes_json'],true)?:[],true)) return $method;
        return null;
    }
}
