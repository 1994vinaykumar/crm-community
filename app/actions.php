<?php
declare(strict_types=1);

const EVENTS=['created'=>'Lead created','inbound'=>'Message received',
    'stage:new'=>'Moved to New','stage:qualifying'=>'Moved to Qualifying','stage:qualified'=>'Moved to Qualified',
    'stage:contacted'=>'Moved to Contacted','stage:quoted'=>'Moved to Quoted',
    'stage:paying'=>'Moved to Closing','stage:won'=>'Moved to Won','stage:lost'=>'Moved to Lost'];
const ACTIONS=['tag'=>'Add tag','remind'=>'Set follow-up in hours','score'=>'Set score'];
function go(string $page,string $message=''): never {
    if ($message!=='') $_SESSION['flash']=$message;
    header('Location: ?p='.$page, true,303);
    exit;
}
function authenticate(string $action): never {
    check(!demo(),'Use the demo account.');
    $setup=!installed();
    check($action===($setup?'setup':'login'),'Refresh and try again.');
    $ip=$_SERVER['REMOTE_ADDR']??'unknown';
    query('DELETE FROM attempts WHERE at<?',[time()-900]);
    check(scalar('SELECT COUNT(*) FROM attempts WHERE ip=?',[$ip])<8,'Too many attempts. Wait 15 minutes.');
    query('INSERT INTO attempts VALUES(?,?)',[$ip,time()]);
    if ($setup) {
        $key=getenv('CRM_SETUP_KEY')?:'';
        check(strlen($key)>=24 && hash_equals($key,field('setup_key',256,true)),'Check the setup key or ask the server operator to set it.');
        $hash=new_password();
        $id=atomic(function() use($hash) {
            check(!installed(),'Setup is complete.');
            $id=create_user(field('name',80,true),field('email',254,true),$hash,'admin');
            brand_settings();
            return $id;
        });
    } else {
        $u=one('SELECT * FROM users WHERE email=? AND active=1',[field('email',254,true)]);
        check($u && is_string($_POST['password']??null) && password_verify($_POST['password'],$u['password']),'Check your login details.');
        $id=$u['id'];
    }
    query('DELETE FROM attempts WHERE ip=?',[$ip]);
    login_as($id);
    go('home');
}
function brand_settings(): void {
    $zone=field('timezone',80,true);
    check(in_array($zone,timezone_identifiers_list(),true),'Select a timezone.');
    $color=field('color',7,true);
    check((bool)preg_match('/^#[a-f0-9]{6}$/iD',$color),'Invalid color.');
    $cc=field('country_code',3);
    check($cc==='' || preg_match('/^[1-9]\d{0,2}$/D',$cc),'Use a numeric country code.');
    foreach (['brand_name'=>field('brand_name',60,true),'timezone'=>$zone,'color'=>$color,'country_code'=>$cc] as $k=>$v) setting_set($k,$v);
}
function handle(array $u,string $action,int $id): never {
    $admin=$u['role']==='admin';
    if ($action==='logout') { $_SESSION=[];session_destroy();go('login'); }
    if ($action==='export') { check($admin,'Admins only.');export_csv($u); }
    if ($action==='password') {
        check(!demo() && password_verify((string)($_POST['old']??''),scalar('SELECT password FROM users WHERE id=?',[$u['id']])),'Incorrect current password.');
        query('UPDATE users SET password=?,revision=revision+1 WHERE id=?',[new_password(),$u['id']]);
        login_as($u['id']);go('profile','Password changed.');
    }
    if ($action==='create') {
        $data=[];
        foreach(['name','phone','email','destination','travellers','budget','tags','notes','pipeline_id'] as $k) $data[$k]=field($k,$k==='notes'?4000:254);
        $data['source']=choice('source',sources_all());
        $data['assigned_to']=$admin?(int)field('assigned_to'):$u['id'];
        $data['score']=choice('score',SCORES);
        $id=atomic(fn()=>add_lead($data,$u['id']));
        go('inbox&id='.$id,'Lead added.');
    }
    if (in_array($action,['save','note','send','draft','done'],true)) {
        $l=contact($id,$u);
        if ($action==='send') send_reply($l,field('body',4000,true),$u['id']);
        if ($action==='draft') $_SESSION['draft'][$id]=ai_draft($l);
        if ($action==='note') activity($id,field('note',4000,true),$u['id']);
        if ($action==='save') atomic(fn()=>save_lead(contact($id,$u),$u));
        if ($action==='done') {
            query('UPDATE leads SET followup_at=NULL WHERE id=? AND '.scope($u),[$id]);
            activity($id,'Follow-up completed',$u['id']);go('followups','Follow-up completed.');
        }
        go('inbox&id='.$id,$action==='save'?'Lead updated.':'');
    }
    check($admin,'Admins only.');
    switch ($action) {
        case 'import':
            $file=$_FILES['csv']['tmp_name']??'';
            check(is_uploaded_file($file),'Choose a CSV file.');
            go('leads',atomic(fn()=>import_csv($file,$u['id'])));
        case 'settings':
            atomic(function(){
                brand_settings();
                setting_set('custom_sources',field('custom_sources',1500));
                setting_set('instructions',field('instructions',4000));
                setting_set('bot_default',ai_ready() && isset($_POST['bot_default'])?'1':'0');
            });
            go('settings','Settings saved.');
        case 'member':
            check(!demo(),'Team sign-ins are disabled in the demo.');
            create_user(field('name',80,true),field('email',254,true),new_password(),'agent');
            go('team','Agent added.');
        case 'active':
        case 'available':
            check($id!==$u['id'],'Choose another account.');
            query("UPDATE users SET $action=1-$action, revision=revision+1 WHERE id=? AND role='agent'",[$id]);
            go('team','Team updated.');
        case 'pipeline':
            $name=field('name',60,true);
            check(!scalar('SELECT 1 FROM pipelines WHERE name=?',[$name]),'Pipeline already exists.');
            query('INSERT INTO pipelines(name) VALUES(?)',[$name]);
            go('settings','Pipeline added.');
        case 'line':
            check(!demo(),'External connections are disabled in the demo.');
            $remote=field('remote_id',30,true);
            $phone=norm_phone(field('phone',30,true));
            check(ctype_digit($remote) && $phone,'Check your number and phone number ID.');
            check(!scalar('SELECT 1 FROM wa_numbers WHERE remote_id=?',[$remote]),'That line already exists.');
            query('INSERT INTO wa_numbers(label,phone,remote_id) VALUES(?,?,?)',[field('label',60,true),$phone,$remote]);
            go('settings','WhatsApp line added.');
        case 'route':
            $member=owner_id((int)field('assigned_to'));
            check((bool)$member,'Select a team member.');
            $f=choice('field',RULE_FIELDS);
            $v=field('value',60,true);
            if (in_array($f,['budget_min','pax_min'],true)) check(is_numeric($v) && (float)$v>=1,'Enter a positive threshold.');
            query('INSERT INTO assign_rules(field,value,user_id) VALUES(?,?,?)',[$f,$v,$member]);
            go('automation','Assignment rule added.');
        case 'auto':
            $a=choice('action_type',ACTIONS);
            $v=field('value',30,true);
            if ($a==='score') check(isset(SCORES[$v]),'Enter hot, warm or cold.');
            if ($a==='remind') check(ctype_digit($v) && (int)$v>0 && (int)$v<=8760,'Enter 1–8760 hours.');
            $conditions=['tag'=>field('tag',30),'source'=>field('source'),'pipeline'=>(int)field('pipeline_id')];
            query('INSERT INTO automations(event,conds,action,value) VALUES(?,?,?,?)',[choice('event',EVENTS),json_encode($conditions),$a,$v]);
            go('automation','Automation enabled.');
        case 'unroute':
        case 'unauto':
            query('DELETE FROM '.($action==='unroute'?'assign_rules':'automations').' WHERE id=?',[$id]);
            go('automation','Rule removed.');
    }
    throw new DomainException('Unknown request.');
}
