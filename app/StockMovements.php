<?php
declare(strict_types=1);
namespace Edaps;

use PDO;

final class StockMovements {
    public function __construct(private PDO $db) {}
    public function record(int $productId,?int $variationId,?int $orderId,?int $actorUserId,int $change,int $after,string $reason): void {
        $q=$this->db->prepare('INSERT INTO stock_movements (product_id,variation_id,order_id,actor_user_id,change_quantity,quantity_after,reason) VALUES (?,?,?,?,?,?,?)');
        $q->execute([$productId,$variationId,$orderId,$actorUserId,$change,$after,$reason]);
    }
}
