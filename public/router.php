<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if (is_string($path) && !str_contains($path,'..') && !str_contains($path,'/.')) {
    $file=realpath(__DIR__.$path);$root=realpath(__DIR__);
    if ($file!==false && $root!==false && str_starts_with($file,$root.DIRECTORY_SEPARATOR) && is_file($file) && !preg_match('/\.(?:php|phtml|phar|cgi|pl|asp|aspx|env|ini|log|sql|bak|gz|tar|zip)$/i',$file)) return false;
}
require __DIR__.'/index.php';
