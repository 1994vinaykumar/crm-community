<?php
if (PHP_SAPI!=='cli') exit;
$ok=PHP_VERSION_ID>=80200;
echo 'PHP ',PHP_VERSION,"\n";
foreach (['mbstring','pdo_sqlite','curl','session'] as $ext) {
    echo $ext,extension_loaded($ext)?" OK\n":" missing\n";
    $ok=$ok && extension_loaded($ext);
}
$dir=dirname(__DIR__).'/var';
if (!is_writable(is_dir($dir)?$dir:dirname($dir))) {
    echo "Ensure var/ exists and is writable by PHP.\n";
    $ok=false;
}
exit($ok?0:1);
