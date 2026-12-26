<?php
declare(strict_types=1);
require __DIR__.'/icons.php';
function h(mixed $s): string { return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function mark(string $label): string {
    return '<div class="mark"><img width="34" height="34" src="mark.svg" alt="">'.h($label).'</div>';
}
function notice(string $msg,bool $err=false): void {
    echo '<p role="status" class="'.($err?'warn':'notice').'">'.h($msg).'</p>';
}
function input(string $key,string $label,mixed $val='',string $type='text',bool $required=false,string $hint=''): string {
    return '<label>'.h($label).'<input type="'.h($type).'" name="'.h($key).'" value="'.h($val).'" placeholder="'.h($hint).'"'.($required?' required':'').'></label>';
}
function area(string $key,string $label,string $val='',string $hint=''): string {
    return '<label>'.h($label).'<textarea rows="3" name="'.h($key).'" placeholder="'.h($hint).'">'.h($val).'</textarea></label>';
}
function select_box(string $key,string $label,array $options,mixed $val=''): string {
    $s='<label>'.h($label).'<select name="'.h($key).'">';
    foreach($options as $k=>$name) $s.='<option value="'.h($k).'"'.((string)$k===(string)$val?' selected':'').'>'.h($name).'</option>';
    return $s.'</select></label>';
}
function form(string $action,int $id=0,string $class=''): string {
    return '<form method="post" class="'.$class.'"'.($action==='import'?' enctype="multipart/form-data"':'').'><input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.h($action).'"><input type="hidden" name="id" value="'.$id.'">';
}
function mini(string $act,int $id,string $label,string $ico=''): string {
    return form($act,$id,'mini').'<button>'.icon($ico).h($label).'</button></form>';
}
function avatar(string $name): string {
    $parts=preg_split('/\s+/u',trim($name))?:[];
    $ab=mb_substr($parts[0]??'',0,1).mb_substr($parts[1]??'',0,1);
    return '<span class="avatar a'.(abs(crc32($name))%5).'">'.h(mb_strtoupper($ab)).'</span>';
}
function credentials(): string {
    return input('email','Email','','email',true).input('password','Password','','password',true,'At least 12 characters');
}
function brand_fields(): void {
    echo input('brand_name','Business name',setting('brand_name'),'text',true).
        '<div class="pair">'.input('color','Accent',setting('color','#146a61'),'color').
        input('country_code','10-digit local prefix',setting('country_code'),'text',false,'e.g. 91').'</div>'.
        select_box('timezone','Timezone',array_combine(timezone_identifiers_list(),timezone_identifiers_list()),setting('timezone','UTC'));
}
function members(): array { return query('SELECT id,name FROM users WHERE active=1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR); }
function fields(array $l,bool $admin): void {
    echo input('name','Name',$l['name']??'','text',true);
    if (!$l) echo input('phone','Phone','','tel',true,'Include country code').select_box('source','Source',sources_all(),'manual');
    echo input('email','Email',$l['email']??'','email').input('destination','Interest',$l['destination']??'').
        '<div class="pair">'.input('budget','Budget',$l['budget']??'').input('travellers','People',$l['travellers']??'').'</div>';
    if ($admin) {
        $people=members();
        if (!empty($l['assigned_to']) && !isset($people[$l['assigned_to']])) $people[$l['assigned_to']]='Inactive agent';
        echo select_box('assigned_to','Owner',[0=>$l?'Unassigned':'Auto-assign']+$people,$l['assigned_to']??0);
    }
    echo '<div class="pair">'.select_box('pipeline_id','Pipeline',pipelines(),$l['pipeline_id']??1).
        select_box('score','Priority',SCORES,$l['score']??'warm').'</div>'.
        input('tags','Tags',trim($l['tags']??'',','),'text',false,'Separate with commas');
}
function preview(array $row): string {
    return '<a class="person" href="?p=inbox&amp;id='.$row['id'].'">'.avatar($row['name']).'<span>'.h($row['name']).'<small>'.h($row['destination']?:source_label($row['source'])).'</small></span></a>';
}
function stage_badge(string $stage): string {
    return '<span class="pill '.h($stage).'">'.h(stage_label($stage)).'</span>';
}
