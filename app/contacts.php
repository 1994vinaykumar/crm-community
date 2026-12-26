<?php
declare(strict_types=1);

function norm_phone(string $p): string {
    $p=trim($p);
    if (!preg_match('/^\+?[0-9 ().-]+$/D',$p)) return '';
    $digits=preg_replace('/\D/','',$p);
    if (str_starts_with($digits,'00')) $digits=substr($digits,2);
    elseif (!str_starts_with($p,'+') && strlen($digits)===10) $digits=setting('country_code').$digits;
    return preg_match('/^[1-9]\d{7,14}$/D',$digits)?$digits:'';
}
function next_owner(array $lead): ?int {
    if ($id=rule_match($lead)) return $id;
    $id=scalar("SELECT id FROM users WHERE active=1 AND available=1 AND role='agent'
                ORDER BY (id>?) DESC,id LIMIT 1",[(int)setting('last_owner')]);
    if (!$id) return null;
    setting_set('last_owner',(string)$id);
    return (int)$id;
}
function pipeline_id(int $id): int {
    check((bool)scalar('SELECT 1 FROM pipelines WHERE id=?',[$id]),'Unknown pipeline.');
    return $id;
}
function owner_id(int $id): ?int {
    if (!$id) return null;
    check((bool)scalar('SELECT 1 FROM users WHERE id=? AND active=1',[$id]),'Pick an active team member.');
    return $id;
}
// Call inside a write transaction. One thread per normalized phone and WhatsApp line.
function add_lead(array $data,?int $user=null,?int $line=null,?string $ts=null): int {
    $phone=norm_phone($data['phone']??'');
    check($phone!=='','Enter a valid phone number including the country code.');
    $source=$data['source']??'manual';
    $fields=[
        'name'=>trim($data['name']??'')?:'+'.$phone,'phone'=>$phone,'email'=>empty($data['email'])?'':email_of($data['email']),
        'destination'=>$data['destination']??'','budget'=>$data['budget']??'','travellers'=>$data['travellers']??'',
        'tags'=>tags_store(explode(',',$data['tags']??'')),'score'=>$data['score']??'warm',
        'source'=>$source,'channel'=>$line?'whatsapp':$source,'pipeline_id'=>pipeline_id((int)($data['pipeline_id']??1)),
        'number_id'=>$line,'created_at'=>$ts??now(),'updated_at'=>now()
    ];
    check(isset(SCORES[$fields['score']]),'Choose hot, warm or cold.');
    if (scalar('SELECT 1 FROM leads WHERE phone=? AND number_id IS ?',[$phone,$line])) {
        throw new DomainException('That number already has a lead on this line.');
    }
    $fields['assigned_to']=!empty($data['assigned_to'])?owner_id((int)$data['assigned_to']):next_owner($fields);
    $fields['bot']=(int)($line && !demo() && setting('bot_default')==='1');
    query('INSERT INTO leads('.implode(',',array_keys($fields)).') VALUES('.implode(',',array_fill(0,count($fields),'?')).')',array_values($fields));
    $id=(int)db()->lastInsertId();
    activity($id,'Created from '.source_label($source),$user);
    if (!empty($data['notes'])) activity($id,$data['notes'],$user);
    automate('created',$id);
    return $id;
}
function automate(string $event,int $id): void {
    $l=one('SELECT * FROM leads WHERE id=?',[$id]);
    foreach (query('SELECT * FROM automations WHERE event=? ORDER BY id',[$event]) as $a) {
        if (!auto_conds_ok($a,$l)) continue;
        if ($a['action']==='tag') {
            $l['tags']=tags_store([...tags_list($l['tags']),$a['value']]);
            query('UPDATE leads SET tags=? WHERE id=?',[$l['tags'],$id]);
        } elseif ($a['action']==='remind') {
            query('UPDATE leads SET followup_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()+3600*(int)$a['value']),$id]);
        } else {
            query('UPDATE leads SET score=? WHERE id=?',[$a['value'],$id]);
        }
        activity($id,'Automation · '.$a['action'].' '.$a['value']);
    }
}
function save_lead(array $l,array $u): void {
    $stage=choice('stage',STAGES);
    $owner=$u['role']==='admin'?owner_id((int)field('assigned_to')):$l['assigned_to'];
    $email=field('email',254);
    $pipe=pipeline_id((int)field('pipeline_id'));
    $bot=(int)($l['number_id'] && !$l['opted_out'] && isset($_POST['bot']) && ai_ready());
    query('UPDATE leads SET name=?,email=?,destination=?,budget=?,travellers=?,stage=?,score=?,tags=?,assigned_to=?,pipeline_id=?,followup_at=?,bot=?,updated_at=? WHERE id=?',
        [field('name',120,true),$email?email_of($email):'',field('destination'),field('budget'),field('travellers'),$stage,choice('score',SCORES),
         tags_store(explode(',',field('tags',600))),$owner,$pipe,due_time(field('followup_at')),$bot,now(),$l['id']]);
    activity($l['id'],$stage===$l['stage']?'Updated lead':'Moved to '.stage_label($stage),$u['id']);
    if ($l['assigned_to']!==$owner) activity($l['id'],'Changed lead owner',$u['id']);
    if ($stage!==$l['stage']) automate('stage:'.$stage,$l['id']);
}
function import_csv(string $file,int $user): string {
    check(is_file($file) && filesize($file)<=2097152,'Choose a UTF-8 CSV under 2 MB.');
    $fp=fopen($file,'rb');
    $head=fgetcsv($fp,0,',','"','');
    check((bool)$head,'Empty spreadsheet.');
    $head=array_map(fn($h)=>strtolower(trim(str_replace("\xef\xbb\xbf",'',(string)$h))),$head);
    $map=leads_import_guess($head);
    check(isset($map['phone']),'Include a phone column.');
    $ok=$skip=0;
    while (($row=fgetcsv($fp,0,',','"',''))!==false) {
        check($ok+$skip<1000,'Maximum 1,000 rows per file.');
        $d=['source'=>'import'];
        foreach ($map as $f=>$col) $d[$f]=trim((string)($row[$col]??''));
        foreach (['tags','created_at'] as $f) if (($col=array_search($f,$head,true))!==false) $d[$f]=trim($row[$col]??'');
        if (empty($d['score'])) $d['score']='warm';
        $d['score']=strtolower($d['score']);
        $ts=null;
        if (!empty($d['created_at'])) {
            $parsed=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$d['created_at']);
            if (!$parsed || $parsed->format('Y-m-d H:i:s')!==$d['created_at']) { $skip++;continue; }
            $ts=$d['created_at'];
        }
        if (!mb_check_encoding($d) || max(array_map('strlen',$d))>4000) { $skip++;continue; }
        try { add_lead($d,$user,null,$ts);$ok++; } catch (DomainException $e) { $skip++; }
    }
    fclose($fp);
    return "Imported $ok leads. Skipped $skip invalid or duplicate rows.";
}
function export_csv(array $u): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="leads.csv"');
    $out=fopen('php://output','w');
    $cols=['name','phone','email','destination','budget','travellers','score','tags','stage','source','created_at'];
    fputcsv($out,$cols,',','"','');
    foreach(query('SELECT '.implode(',',$cols).' FROM leads WHERE '.scope($u)) as $row) {
        $row['tags']=trim($row['tags'],',');
        fputcsv($out,array_map(fn($v)=>preg_match('/^[\s\x00-\x1f]*[=+@-]/',(string)$v)?"'".$v:$v,$row),',','"','');
    }
    exit;
}
