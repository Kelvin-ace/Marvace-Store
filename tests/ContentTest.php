<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Content;

$html='<p><a href="java&#10;script:alert(1)" onclick="alert(2)">bad</a><a href="https://edaps.store/about-us/">About</a><img src="data:image/svg+xml;base64,PHN2Zz4=" onerror="alert(3)"><img src="https://edaps.store/wp-content/uploads/2025/02/high-res-image-1.png" alt="Hero"></p><script>alert(4)</script>';
$safe=Content::safeHtml($html);
if (stripos($safe,'javascript:')!==false || stripos($safe,'onclick')!==false || stripos($safe,'onerror')!==false || stripos($safe,'<script')!==false || stripos($safe,'data:')!==false) throw new RuntimeException('Unsafe content survived sanitization.');
if (!str_contains($safe,'href="/about-us/"') || !str_contains($safe,'/media/wordpress/2025/02/high-res-image-1.png')) throw new RuntimeException('Safe source links were lost.');
echo "PASS: imported HTML removes executable URLs and event handlers while keeping source links\n";
