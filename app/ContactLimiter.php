<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class ContactLimiter {
    public function __construct(private PDO $db) {}

    public function record(string $ip): void {
        $key=(string)\env_value('APP_KEY','');
        $bucket=$key!=='' ? hash_hmac('sha256','contact:'.$ip,$key) : hash('sha256','contact:'.$ip);
        $q=$this->db->prepare('INSERT INTO contact_rate_limits (bucket_hash,attempt_count,window_start) VALUES (?,1,NOW()) ON DUPLICATE KEY UPDATE attempt_count=IF(window_start<DATE_SUB(NOW(),INTERVAL 10 MINUTE),1,attempt_count+1),window_start=IF(window_start<DATE_SUB(NOW(),INTERVAL 10 MINUTE),NOW(),window_start)');
        $q->execute([$bucket]);
        $check=$this->db->prepare('SELECT attempt_count FROM contact_rate_limits WHERE bucket_hash=?');
        $check->execute([$bucket]);
        if ((int)$check->fetchColumn()>5) throw new RuntimeException('Too many messages. Please try again later.');
    }
}
