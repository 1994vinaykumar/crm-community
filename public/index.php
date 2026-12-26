<?php
declare(strict_types=1);

ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
header('Referrer-Policy: no-referrer');
set_exception_handler(function(Throwable $e) {
    error_log('CRM '.get_class($e).' at '.basename($e->getFile()).' line '.$e->getLine());
    http_response_code(500);
    echo 'CRM could not complete this request. Check PHP extensions, storage permissions and server logs.';
});
require dirname(__DIR__).'/app/core.php';
require dirname(__DIR__).'/app/actions.php';
require dirname(__DIR__).'/app/ui.php';
if (demo() && !in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)) {
    http_response_code(403); exit('Demo mode is local only.');
}
session_name(demo()?'community_demo':'community_crm');
session_start(['use_strict_mode'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Lax',
    'cookie_secure'=>(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') || getenv('CRM_HTTPS')==='1']);
if (demo()) {
    require dirname(__DIR__).'/app/demo.php';
    seed_demo();
    if (!current_user()) login_as(1);
}
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$u=current_user();
$admin=($u['role']??'')==='admin';
$pages=['home'=>['Overview','home'],'inbox'=>['Inbox','chat'],'leads'=>['Leads','users'],
    'followups'=>['Follow-ups','calendar'],'reports'=>['Reports','chart']];
if ($admin) $pages+=['automation'=>['Automation','zap'],'team'=>['Team','user'],'settings'=>['Settings','settings']];
$p=(string)($_GET['p']??'home');
if (!isset($pages[$p]) && !in_array($p,['new','profile'],true)) $p='home';
if (!$u) $p=installed()?'login':'setup';
$id=(int)($_GET['id']??0);
$flash=$_SESSION['flash']??'';
unset($_SESSION['flash']);
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) {
        http_response_code(403);exit('Session expired. Reload the page.');
    }
    try {
        $action=field('action');
        if (!$u) authenticate($action);
        handle($u,$action,(int)field('id'));
    } catch (DomainException $e) { $error=$e->getMessage(); }
}
$brand=setting('brand_name','CRM Community');
$title=$pages[$p][0]??ucfirst($p);
if ($p==='new') $title='Add lead';
$color=setting('color','#146a61');
if (!preg_match('/^#[a-f0-9]{6}$/iD',$color)) $color='#146a61';
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h($title.' · '.$brand)?></title>
<link rel="stylesheet" href="app.css"><link rel="icon" href="mark.svg">
<script defer src="app.js"></script>
</head><body style="--accent:<?=$color?>">
<?php if (!$u): ?>
<main class="auth"><section class="card">
<?=mark('CRM Community')?>
<h1><?=$p==='setup'?'Create your workspace':'Welcome back'?></h1>
<p><?=$p==='setup'?'Set up the first administrator and business profile.':h($brand)?></p>
<?php if ($error) notice($error,true); ?>
<?=form($p)?>
<?php if ($p==='setup'): ?>
<?php if (strlen((string)getenv('CRM_SETUP_KEY'))<24): ?>
<p class="warn">Setup is locked. Set CRM_SETUP_KEY on the server using the installation guide.</p>
<?php endif ?>
<?=input('setup_key','One-time setup key','','password',true).input('name','Your name','', 'text',true)?>
<?php endif ?>
<?=credentials()?>
<?php if ($p==='setup') brand_fields(); ?>
<button class="primary"><?=$p==='login'?'Sign in':'Create workspace'?><?=icon('chev-r')?></button>
</form></section></main>
<?php else: ?>
<aside id="rail"><?=mark($brand)?>
<small>WORKSPACE</small><nav>
<?php foreach($pages as $key=>[$label,$ico]): ?>
<a href="?p=<?=$key?>" <?=$key===$p?'aria-current="page"':''?>><?=icon($ico).h($label)?>
<?php if ($key==='followups' && $n=scalar('SELECT count(*) FROM leads WHERE '.scope($u).' AND followup_at<=?',[now()])): ?><b class="count"><?=$n?></b><?php endif ?>
</a>
<?php endforeach ?>
</nav>
<footer><a class="person" href="?p=profile"><?=avatar($u['name'])?><span><?=h($u['name'])?><small><?=ucfirst($u['role'])?></small></span></a>
<?php if (!demo()) echo mini('logout',0,'Sign out','logout'); ?>
<small>CRM Community · 0.1.0</small></footer></aside>
<main class="workspace">
<header><button type="button" id="menu" aria-controls="rail" aria-expanded="false" aria-label="Navigation"><?=icon('menu')?></button>
<h1><?=h($title)?></h1>
<?php if (demo()): ?><span class="pill sandbox">Local demo</span><?php endif ?>
<a class="primary btn" href="?p=new"><?=icon('plus')?> Add lead</a></header>
<div class="content">
<?php
if ($flash) notice($flash);
if ($error) notice($error,true);
if (in_array($p,['home','leads','followups','reports','new','inbox'],true)) require dirname(__DIR__).'/app/workspace.php';
else require dirname(__DIR__).'/app/manage.php';
?>
</div></main>
<?php endif ?>
</body></html>
