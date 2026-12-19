<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
if (!Edaps\Mail::ready()) {fwrite(STDERR,"Email transport is not configured.\n");exit(1);}
try {echo json_encode((new Edaps\MailQueue(db()))->deliver(),JSON_THROW_ON_ERROR).PHP_EOL;}
catch (Throwable $e) {error_log('EDAPS email worker failed: '.get_class($e));fwrite(STDERR,"Email worker failed.\n");exit(1);}
