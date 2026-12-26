<?php
declare(strict_types=1);
ini_set('display_errors','0');
require dirname(__DIR__).'/app/core.php';
if (demo() || !getenv('WA_APP_SECRET') || !getenv('WA_VERIFY_TOKEN')) { http_response_code(404);exit; }
if ($_SERVER['REQUEST_METHOD']==='GET') {
    if (($_GET['hub_mode']??'')==='subscribe' && hash_equals(getenv('WA_VERIFY_TOKEN'),(string)($_GET['hub_verify_token']??''))) {
        header('Content-Type: text/plain');echo (string)($_GET['hub_challenge']??'');exit;
    }
    http_response_code(403);exit;
}
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405);exit; }
$raw=file_get_contents('php://input',false,null,0,2000001);
if (strlen($raw)>2000000) { http_response_code(413);exit; }
if (!signature_ok($raw,$_SERVER['HTTP_X_HUB_SIGNATURE_256']??'',getenv('WA_APP_SECRET'))) { http_response_code(403);exit; }
try {
    $payload=json_decode($raw,true,48,JSON_THROW_ON_ERROR);
    if (!installed()) { http_response_code(503);exit; }
    atomic(fn()=>receive_events($payload));
    echo 'OK';
} catch (JsonException $e) { http_response_code(400); }
catch (Throwable $e) { http_response_code(500); }
