<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if (PHP_SAPI!=='cli') {http_response_code(403);exit(1);}
try {echo json_encode((new Edaps\Refunds(db(),new Edaps\Paystack()))->reconcile(),JSON_THROW_ON_ERROR).PHP_EOL;}
catch (Throwable $e) {error_log('EDAPS refund reconciliation failed: '.get_class($e));exit(1);}
