<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Addresses {
    public function __construct(private PDO $db) {}
    public function forUser(int $userId): array {
        $q=$this->db->prepare('SELECT * FROM customer_addresses WHERE user_id=?');$q->execute([$userId]);
        $result=[];foreach ($q->fetchAll() as $row) $result[$row['address_type']]=$row;
        return $result;
    }
    public function save(int $userId,array $input): void {
        $type=(string)($input['address_type']??'');
        if (!in_array($type,['billing','shipping'],true)) throw new RuntimeException('Invalid address type.');
        $fields=[];
        foreach (['first_name'=>100,'last_name'=>100,'company'=>190,'line1'=>190,'line2'=>190,'city'=>100,'region'=>100,'postal_code'=>30,'phone'=>40] as $key=>$length) {
            $value=trim((string)($input[$key]??''));
            if (mb_strlen($value)>$length) throw new RuntimeException('Address field is too long.');
            $fields[$key]=$value;
        }
        $country=strtoupper(trim((string)($input['country']??'')));
        if ($fields['first_name']==='' || $fields['last_name']==='' || $fields['line1']==='' || $fields['city']==='' || !Countries::valid($country)) throw new RuntimeException('Complete the required address fields.');
        $q=$this->db->prepare('INSERT INTO customer_addresses (user_id,address_type,first_name,last_name,company,line1,line2,city,region,postal_code,country,phone) VALUES (?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE first_name=VALUES(first_name),last_name=VALUES(last_name),company=VALUES(company),line1=VALUES(line1),line2=VALUES(line2),city=VALUES(city),region=VALUES(region),postal_code=VALUES(postal_code),country=VALUES(country),phone=VALUES(phone)');
        $q->execute([$userId,$type,$fields['first_name'],$fields['last_name'],$fields['company'],$fields['line1'],$fields['line2'],$fields['city'],$fields['region'],$fields['postal_code'],$country,$fields['phone']]);
    }
}
