<?php
declare(strict_types=1);

// Credentials live in the operator's environment. Each line can have its own token.
function line_token(array $line): string {
    return (string)(getenv('WA_TOKEN_'.$line['remote_id']) ?: getenv('WA_TOKEN'));
}
function ai_ready(): bool {
    return !demo() && getenv('CRM_AI_KEY') && getenv('CRM_AI_MODEL')
        && in_array(getenv('CRM_AI_PROVIDER'),['openai','anthropic'],true);
}
function post_json(string $url,array $headers,array $body): array {
    check(!demo(),'External services are disabled in the demo.');
    check(str_starts_with($url,'https://'),'HTTPS required.');
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER=>['Content-Type: application/json',...$headers],CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false]);
    $text=curl_exec($ch);
    $code=curl_getinfo($ch,CURLINFO_HTTP_CODE);
    check($code>=200 && $code<300 && is_string($text),'Provider did not confirm the request. Check the account before retrying.');
    return json_decode($text,true,32,JSON_THROW_ON_ERROR);
}
function signature_ok(string $raw,string $header,string $secret): bool {
    return $secret!=='' && hash_equals('sha256='.hash_hmac('sha256',$raw,$secret),$header);
}
function receive_events(array $payload): void {
    foreach ($payload['entry']??[] as $entry) foreach ($entry['changes']??[] as $change) {
        $v=$change['value']??[];
        $line=one('SELECT * FROM wa_numbers WHERE remote_id=?',[(string)($v['metadata']['phone_number_id']??'')]);
        if (!$line) continue;
        foreach ($v['statuses']??[] as $s) {
            if (in_array($s['status']??'', ['sent','delivered','read','failed'],true)) {
                query("UPDATE messages SET status=? WHERE remote_id=? AND dir='out' AND status!='read'
                  AND NOT(status='delivered' AND ?='sent') AND lead_id IN(SELECT id FROM leads WHERE number_id=?)",
                  [$s['status'],$s['id']??'',$s['status'],$line['id']]);
            }
        }
        foreach ($v['messages']??[] as $m) {
            $rid=(string)($m['id']??'');
            $phone=norm_phone('+'.($m['from']??''));
            if (!$phone || $rid==='' || scalar('SELECT 1 FROM messages WHERE remote_id=?',[$rid])) continue;
            $ts=gmdate('Y-m-d H:i:s',min(time(),(int)($m['timestamp']??time())));
            $name='';
            foreach ($v['contacts']??[] as $c) if (($c['wa_id']??'')===$m['from']) $name=$c['profile']['name']??'';
            $id=scalar('SELECT id FROM leads WHERE phone=? AND number_id=?',[$phone,$line['id']]);
            // Adopt an existing offline lead if it has no line yet.
            if (!$id) {
                $id=scalar('SELECT id FROM leads WHERE phone=? AND number_id IS NULL',[$phone]);
                if ($id) query("UPDATE leads SET number_id=?,channel='whatsapp' WHERE id=?",[$line['id'],$id]);
            }
            if (!$id) $id=add_lead(['phone'=>'+'.$phone,'name'=>mb_substr($name,0,120),'source'=>isset($m['referral'])?'whatsapp_ad':'whatsapp'],null,$line['id'],$ts);
            $body=wa_in_text($m);
            $stop=strtoupper(trim($body))==='STOP';
            query("INSERT INTO messages(lead_id,dir,body,remote_id,status,created_at) VALUES(?,'in',?,?,'received',?)",[$id,$body,$rid,$ts]);
            $mid=(int)db()->lastInsertId();
            query("UPDATE leads SET last_in_at=max(coalesce(last_in_at,''),?),created_at=min(created_at,?),updated_at=? WHERE id=?",[$ts,$ts,now(),$id]);
            if ($stop) query('UPDATE leads SET opted_out=1, bot=0 WHERE id=?',[$id]);
            elseif (strtoupper(trim($body))==='START') query('UPDATE leads SET opted_out=0 WHERE id=?',[$id]);
            automate('inbound',(int)$id);
            if (ai_ready() && ($m['type']??'')==='text' && scalar('SELECT bot FROM leads WHERE id=?',[$id])) {
                query('INSERT INTO jobs(message_id) VALUES(?)',[$mid]);
            }
        }
    }
}
function send_reply(array $lead,string $body,?int $user): void {
    check(!$lead['opted_out'] && $lead['number_id'] && wa_window_open($lead),'This conversation is closed.');
    check(trim($body)!=='' && mb_strlen($body)<=4000,'Enter up to 4,000 characters.');
    $line=one('SELECT * FROM wa_numbers WHERE id=?',[$lead['number_id']]);
    $remote=null;
    if (!demo()) {
        $token=line_token($line);
        $version=getenv('WA_VERSION')?:'v25.0';
        check($token!=='' && preg_match('/^v\d+\.0$/D',$version) && ctype_digit($line['remote_id']),'Check the line credentials and API version.');
        $result=post_json("https://graph.facebook.com/$version/".$line['remote_id'].'/messages',
            ['Authorization: Bearer '.$token],['messaging_product'=>'whatsapp','to'=>$lead['phone'],'type'=>'text','text'=>['body'=>$body]]);
        $remote=$result['messages'][0]['id']??null;
        check((bool)$remote,'No message confirmation. Check before retrying.');
    }
    query("INSERT INTO messages(lead_id,dir,body,user_id,remote_id,status,created_at) VALUES(?,'out',?,?,?,?,?)",
        [$lead['id'],$body,$user,$remote,demo()?'simulated':'accepted',now()]);
    query('UPDATE leads SET updated_at=?,bot=? WHERE id=?',[now(),$user?0:$lead['bot'],$lead['id']]);
}
function ai_draft(array $l): string {
    check(ai_ready() && !$l['opted_out'],'AI is unavailable.');
    $history=query('SELECT dir,body FROM messages WHERE lead_id=? ORDER BY id DESC LIMIT 10',[$l['id']])->fetchAll();
    check(count($history)>0,'No chat history.');
    $messages=[];
    foreach (array_reverse($history) as $row) {
        $messages[]=['role'=>$row['dir']==='in'?'user':'assistant','content'=>mb_substr($row['body'],0,2000)];
    }
    $system="You are a customer service agent. Reply briefly in the customer's language. Never promise prices or availability without supplied facts. Refer uncertain cases to staff. ".setting('instructions');
    $key=getenv('CRM_AI_KEY');
    $base=['model'=>getenv('CRM_AI_MODEL'),'messages'=>$messages];
    if (getenv('CRM_AI_PROVIDER')==='anthropic') {
        $data=post_json('https://api.anthropic.com/v1/messages',['x-api-key: '.$key,'anthropic-version: 2023-06-01'],
            $base+['system'=>$system,'max_tokens'=>400]);
        $text=$data['content'][0]['text']??'';
    } else {
        array_unshift($base['messages'],['role'=>'system','content'=>$system]);
        $data=post_json('https://api.openai.com/v1/chat/completions',['Authorization: Bearer '.$key],$base+['max_completion_tokens'=>800]);
        $text=$data['choices'][0]['message']['content']??'';
    }
    check(trim($text)!=='','Provider returned no draft.');
    return mb_substr(trim($text),0,4000);
}
