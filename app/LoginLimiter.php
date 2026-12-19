<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class LoginLimiter {
    private string $ipBucket;
    private string $accountBucket;
    public function __construct(private PDO $db,string $email,string $ip) {
        $this->ipBucket=hash('sha256','ip:'.$ip);
        $this->accountBucket=hash('sha256','account:'.mb_strtolower(trim($email)).':'.$ip);
    }
    public function check(): void {
        $q=$this->db->prepare('SELECT COUNT(*) FROM login_attempts WHERE bucket_hash IN (?,?) AND blocked_until>NOW()');
        $q->execute([$this->ipBucket,$this->accountBucket]);
        if ((int)$q->fetchColumn()>0) throw new RuntimeException('Too many attempts. Try again shortly.');
    }
    public function failed(): void {
        foreach ([[$this->accountBucket,5],[$this->ipBucket,20]] as [$bucket,$limit]) {
            $q=$this->db->prepare('INSERT INTO login_attempts (bucket_hash,failed_count,last_attempt_at,blocked_until) VALUES (?,1,NOW(),NULL) ON DUPLICATE KEY UPDATE failed_count=IF(last_attempt_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE),1,failed_count+1),last_attempt_at=NOW(),blocked_until=IF(failed_count>=?,DATE_ADD(NOW(),INTERVAL 15 MINUTE),blocked_until)');
            $q->execute([$bucket,$limit]);
        }
    }
    public function succeeded(): void {
        $this->db->prepare('DELETE FROM login_attempts WHERE bucket_hash=?')->execute([$this->accountBucket]);
    }
}
