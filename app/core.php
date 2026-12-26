<?php
declare(strict_types=1);

require_once __DIR__.'/schema.php';
require_once __DIR__.'/rules.php';
require_once __DIR__.'/contacts.php';
require_once __DIR__.'/channels.php';

date_default_timezone_set('UTC');
umask(0077);
function demo(): bool { return getenv('CRM_DEMO') === '1'; }
function now(): string { return gmdate('Y-m-d H:i:s'); }
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $dir = dirname(__DIR__).'/var';
        if (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) throw new RuntimeException('Storage unavailable');
        if (is_link($dir)) throw new RuntimeException('Use a private data directory.');
        $file = demo() ? 'sandbox.sqlite' : 'community.sqlite';
        $memory=PHP_SAPI==='cli' && defined('COMMUNITY_MEMORY_TEST');
        $pdo = new PDO($memory?'sqlite::memory:':'sqlite:'.$dir.'/'.$file,null,null,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
        crm_migrate($pdo);
    }
    return $pdo;
}
function query(string $sql,array $args=[]): PDOStatement {
    $s=db()->prepare($sql);
    foreach(array_values($args) as $i=>$a) $s->bindValue($i+1,$a,is_int($a)?PDO::PARAM_INT:($a===null?PDO::PARAM_NULL:PDO::PARAM_STR));
    $s->execute();
    return $s;
}
function one(string $sql,array $args=[]): ?array { return query($sql,$args)->fetch() ?: null; }
function scalar(string $sql,array $args=[]): mixed { return query($sql,$args)->fetchColumn(); }
function atomic(callable $work): mixed {
    db()->exec('BEGIN IMMEDIATE');
    try {
        $result=$work();
        db()->exec('COMMIT');
        return $result;
    } catch(Throwable $e) {
        db()->exec('ROLLBACK');
        throw $e;
    }
}
function setting(string $key,string $default=''): string {
    $v=scalar('SELECT v FROM settings WHERE k=?',[$key]);
    return $v===false?$default:(string)$v;
}
function setting_set(string $key,string $v): void {
    query('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v',[$key,$v]);
}
function installed(): bool { return (bool)scalar('SELECT EXISTS(SELECT 1 FROM users)'); }
function check(bool $ok,string $why): void { if (!$ok) throw new DomainException($why); }
function field(string $name,int $max=120,bool $required=false): string {
    $v=$_POST[$name]??'';
    check(is_string($v) && mb_check_encoding($v) && mb_strlen($v)<=$max,'Check the length and encoding of '.$name.'.');
    $v=trim($v);
    check(!$required || $v!=='','Please fill in '.$name.'.');
    return $v;
}
function choice(string $key,array $options): string {
    $v=field($key);
    check(isset($options[$v]),'Invalid '.$key.'.');
    return $v;
}
function new_password(): string {
    $p=$_POST['password']??'';
    check(is_string($p) && strlen($p)>=12 && strlen($p)<=72,'Use a password of 12–72 bytes.');
    return password_hash($p,PASSWORD_DEFAULT);
}
function email_of(string $v): string {
    check(filter_var($v,FILTER_VALIDATE_EMAIL)!==false,'Enter a valid email address.');
    return strtolower($v);
}
function create_user(string $name,string $email,string $hash,string $role): int {
    check(!scalar('SELECT 1 FROM users WHERE email=?',[$email]),'Email already registered.');
    query('INSERT INTO users(name,email,password,role) VALUES(?,?,?,?)',[$name,email_of($email),$hash,$role]);
    return (int)db()->lastInsertId();
}
function login_as(int $id): void {
    session_regenerate_id(true);
    $_SESSION=['id'=>$id,'revision'=>(int)scalar('SELECT revision FROM users WHERE id=?',[$id]),'last'=>time()];
}
function current_user(): ?array {
    if (!isset($_SESSION['id']) || time()-($_SESSION['last']??0)>28800) return null;
    $_SESSION['last']=time();
    return one('SELECT id,name,email,role,available FROM users WHERE id=? AND revision=? AND active=1',[$_SESSION['id'],$_SESSION['revision']]);
}
function scope(array $u): string {
    return $u['role']==='admin'?'1=1':'assigned_to='.(int)$u['id'];
}
function contact(int $id,array $u): array {
    $l=one('SELECT * FROM leads WHERE id=? AND '.scope($u),[$id]);
    check((bool)$l,'This lead is unavailable.');
    return $l;
}
function tz(): DateTimeZone { return new DateTimeZone(setting('timezone','UTC')); }
function local_time(?string $t,string $format='j M, H:i'): string {
    return $t?(new DateTimeImmutable($t))->setTimezone(tz())->format($format):'';
}
function due_time(string $raw): ?string {
    if ($raw==='') return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,tz());
    check($d && $d->format('Y-m-d\TH:i')===$raw,'Enter a valid date and time.');
    return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}
