<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
define('COMMUNITY_MEMORY_TEST',true);
putenv('CRM_DEMO=1');
require __DIR__.'/../app/core.php';
set_error_handler(static function($level,$message){throw new ErrorException($message,0,$level);});
function expect(bool $ok,string $name): void {
    if (!$ok) throw new RuntimeException("Failed: $name");
    echo "PASS  $name\n";
}
crm_migrate(db());
expect(!installed() && scalar('PRAGMA integrity_check')==='ok','Blank installation and repeat migration');
$hash=password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT);
$admin=create_user('Sam','sam@example.test',$hash,'admin');
$a=create_user('Taylor','taylor@example.test',$hash,'agent');
$b=create_user('Morgan','morgan@example.test',$hash,'agent');
query("INSERT INTO wa_numbers(label,phone,remote_id) VALUES('One','12025550101','100'),('Two','12025550102','200')");
query("INSERT INTO automations(event,conds,action,value) VALUES('inbound','{}','tag','inbound')");
query("INSERT INTO assign_rules(field,value,user_id) VALUES('number','02',?)",[$a]);
function payload(string $mid,string $line,string $text,int $time): array {
    return ['entry'=>[['changes'=>[['value'=>[
        'metadata'=>['phone_number_id'=>$line],
        'contacts'=>[['wa_id'=>'12025550111','profile'=>['name'=>'Test Contact']]],
        'messages'=>[['id'=>$mid,'from'=>'12025550111','timestamp'=>$time,'type'=>'text','text'=>['body'=>$text]]]
    ]]]]]];
}
$t=time();
$m=payload('msg1','100','Hello',$t);
$key=random_bytes(24);$body=json_encode($m);
$sig='sha256='.hash_hmac('sha256',$body,$key);
expect(signature_ok($body,$sig,$key) && !signature_ok($body.' ',$sig,$key),'Signed payload validation');
atomic(fn()=>receive_events($m));
atomic(fn()=>receive_events($m));
expect(scalar('SELECT COUNT(*) FROM messages')===1,'Webhook retry deduplication');
receive_events(payload('msg0','100','Earlier',$t-400));
$l=one('SELECT * FROM leads WHERE id=1');
expect($l['created_at']===gmdate('Y-m-d H:i:s',$t-400) && $l['last_in_at']===gmdate('Y-m-d H:i:s',$t),'Out-of-order first contact and reply window');
expect(tags_list($l['tags'])===['inbound'] && $l['assigned_to']===$a,'Workflow and rotation');
receive_events(payload('msg2','200','Other line',$t));
expect(scalar('SELECT count(*) FROM leads')===2 && scalar('SELECT assigned_to FROM leads WHERE number_id=2')===$a,'Separate line threads and assignment rule');
send_reply($l,'Local simulation',$a);
expect(scalar("SELECT count(*) FROM messages WHERE status='simulated'")===1,'Demo cannot deliver externally');
receive_events(payload('msg3','100','STOP',$t));
$blocked=false;
try {send_reply(one('SELECT * FROM leads WHERE id=1'),'Test',$a);} catch(DomainException $e){$blocked=true;}
expect($blocked,'Opt-out prevents sending');
expect(!wa_window_open(['last_in_at'=>gmdate('Y-m-d H:i:s',$t-90000)]),'Expired window');
$f=tempnam(sys_get_temp_dir(),'rows');
try {
    file_put_contents($f,"Name,Phone,Interest,Created_at\nSam,+12025550150,Art,2025-01-01 10:10:10\nSam,+12025550150,Art,\nTest,xxx,Demo,\n");
    $result=atomic(fn()=>import_csv($f,$admin));
    expect(str_contains($result,'Imported 1') && str_contains($result,'Skipped 2'),'CSV import, duplicate and invalid rows');
    expect(scalar("SELECT assigned_to FROM leads WHERE destination='Art'")===$b,'Next agent in rotation');
} finally { unlink($f); }
expect(scalar('PRAGMA integrity_check')==='ok' && !one('PRAGMA foreign_key_check'),'Database integrity');
