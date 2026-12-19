<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

if (PHP_SAPI!=='cli') { http_response_code(403);exit; }

try {
    $result=(new Edaps\Orders(db(),new Edaps\Paystack()))->reconcileExpired();
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    error_log('EDAPS payment reconciliation failed: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
    fwrite(STDERR,"Payment reconciliation failed.\n");
    exit(1);
}
