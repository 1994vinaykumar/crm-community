<?php
declare(strict_types=1);
$where=scope($u);
$owners=members();
$pipe=(int)($_GET['pipe']??0);
$stage=(string)($_GET['stage']??'');
$search=mb_substr(trim((string)($_GET['q']??'')),0,120);
$page=max(1,(int)($_GET['page']??1));
$count=static fn($filter)=>scalar("SELECT COUNT(*) FROM leads WHERE $where AND ($filter)");
function pager(int $page,bool $more): void {
    if ($page===1 && !$more) return;
    echo '<div class="bar">';
    foreach([-1=>'Previous',1=>'Next'] as $i=>$label) {
        if (($i<0 && $page>1) || ($i>0 && $more)) {
            echo '<a href="?'.h(http_build_query(['page'=>$page+$i,'id'=>0]+$_GET)).'">'.$label.'</a>';
        }
    }
    echo '</div>';
}
if ($p==='new'): ?>
<section class="card narrow"><h2>Contact details</h2>
<?=form('create')?><?php fields([],$admin); ?>
<?=area('notes','First note')?><button class="primary">Create lead</button></form></section>
<?php return;endif;

if ($p==='home' || $p==='reports'):
    $total=$count('1');
    $due=$count("followup_at<=datetime('now')");
    $won=$count("stage='won'");
    $active=$count("stage NOT IN ('won','lost')");
    $stats=[['Leads',$total,'users','leads'],['Open',$active,'chat','inbox'],['Due now',$due,'clock','followups'],['Won',$won,'check','leads&stage=won']];
?>
<div class="bar intro"><div><h2><?=$p==='home'?'Welcome, '.h(explode(' ',$u['name'])[0]):'Lead performance'?></h2>
<p><?=h(local_time(now(),'l, j F Y'))?> · <?=h($brand)?></p></div>
<a class="btn" href="?p=followups"><?=icon('calendar')?> View follow-ups</a></div>
<div class="stats"><?php foreach ($stats as [$name,$n,$ic,$link]): ?>
<a class="card stat" href="?p=<?=h($link)?>"><span><?=icon($ic)?> <?=$name?></span><strong><?=$n?></strong></a>
<?php endforeach ?></div>
<div class="columns">
<section class="card"><div class="bar"><h2>Pipeline stages</h2><small><?=$total?> leads</small></div>
<?php foreach(query("SELECT stage, count(*) AS n FROM leads WHERE $where GROUP BY stage ORDER BY n DESC") as $s): ?>
<a class="meter" href="?p=leads&amp;stage=<?=h($s['stage'])?>"><?=h(stage_label($s['stage']))?><i><i style="width:<?=round($s['n']*100/max(1,$total))?>%"></i></i><b><?=$s['n']?></b></a>
<?php endforeach ?>
<?php if (!$total): ?><p>Stages appear when you add a lead.</p><?php endif ?>
</section>
<section class="card"><div class="bar"><h2><?=$p==='reports'?'Lead sources':'Up next'?></h2><a href="?p=<?=($p==='reports'?'leads':'followups')?>">View all</a></div>
<?php if ($p==='reports'): ?>
<?php foreach(query("SELECT source,count(*) n FROM leads WHERE $where GROUP BY source ORDER BY n DESC") as $s): ?>
<div class="row"><?=h(source_label($s['source']))?><b><?=$s['n']?></b></div>
<?php endforeach ?>
<?php else:
$upcoming=query("SELECT * FROM leads WHERE $where AND followup_at IS NOT NULL ORDER BY followup_at LIMIT 4")->fetchAll();
foreach($upcoming as $l): ?>
<div class="row"><?=preview($l)?><small class="<?=$l['followup_at']<=now()?'late':''?>"><?=h(local_time($l['followup_at']))?></small></div>
<?php endforeach;if (!$upcoming): ?><p>Schedule a follow-up in any lead’s details.</p><?php endif;endif ?>
</section></div>
<?php if ($p==='reports'): ?>
<section class="card"><h2>By owner</h2>
<?php foreach(query("SELECT assigned_to,count(*) n,sum(stage='won') wins FROM leads WHERE $where GROUP BY assigned_to ORDER BY n DESC") as $r): ?>
<div class="row"><?=h($owners[$r['assigned_to']??0]??'Unassigned or inactive')?><span><?=$r['wins']?> won / <?=$r['n']?> leads · <?=round(100*$r['wins']/$r['n'])?>%</span></div>
<?php endforeach ?></section>
<?php return;endif;endif;

$args=[];
$order='updated_at DESC,id DESC';
if ($p==='followups') { $where.=' AND followup_at IS NOT NULL';$order='followup_at,id'; }
if ($p!=='home') {
    if ($search!=='') {
        $where.=' AND (name LIKE ? OR phone LIKE ? OR destination LIKE ? OR tags LIKE ? OR email LIKE ?)';
        $args=array_fill(0,5,'%'.$search.'%');
    }
    if ($pipe) { $where.=' AND pipeline_id=?';$args[]=$pipe; }
    if (isset(STAGES[$stage])) { $where.=' AND stage=?';$args[]=$stage; }
}
$size=$p==='home'?5:25;
$rows=query("SELECT * FROM leads WHERE $where ORDER BY $order LIMIT ? OFFSET ?",[...$args,$size+1,($page-1)*$size])->fetchAll();
$more=count($rows)>$size;
if ($more) array_pop($rows);
if ($p==='inbox'):
$selected=null;
if ($id) {
    try { $selected=contact($id,$u); } catch(DomainException $e) { notice($e->getMessage(),true); }
} else $selected=$rows[0]??null;
?>
<div class="inbox <?=$selected && $id?'chosen':''?>">
<section class="threads">
<form class="search" method="get"><input type="hidden" name="p" value="inbox"><input type="search" aria-label="Search inbox" name="q" value="<?=h($search)?>" placeholder="Search conversations"><button aria-label="Search"><?=icon('search')?></button></form>
<?php foreach ($rows as $r):
$last=one('SELECT * FROM messages WHERE lead_id=? ORDER BY id DESC LIMIT 1',[$r['id']]); ?>
<a class="thread <?=($selected['id']??0)===$r['id']?'selected':''?>" href="?p=inbox&amp;id=<?=$r['id']?>&amp;q=<?=urlencode($search)?>&amp;page=<?=$page?>">
<?=avatar($r['name'])?><div><b><?=h($r['name'])?></b><small><?=h($last['body']??$r['destination']?:'No messages yet')?></small></div>
<small><?=h(local_time($r['updated_at'],substr($r['updated_at'],0,10)===gmdate('Y-m-d')?'H:i':'j M'))?></small></a>
<?php endforeach; pager($page,$more); ?>
<?php if (!$rows): ?><p class="empty">No conversations found.</p><?php endif ?>
</section>
<?php if ($selected):
$l=$selected;$id=$l['id'];
$line=one('SELECT label FROM wa_numbers WHERE id=?',[$l['number_id']]);
$canSend=$line && wa_window_open($l) && !$l['opted_out'];
$draft=$_SESSION['draft'][$id]??'';
unset($_SESSION['draft'][$id]);
?>
<section class="chat">
<div class="chathead"><a class="back" href="?p=inbox" aria-label="Back to inbox"><?=icon('back')?></a><?=avatar($l['name'])?>
<div><strong><?=h($l['name'])?></strong><small><?=h($line['label']??source_label($l['source']))?> · +<?=h($l['phone'])?></small></div>
<a href="#details" class="detailLink">Details</a></div>
<div class="messages">
<?php $lastDay='';$history=query('SELECT * FROM messages WHERE lead_id=? ORDER BY created_at DESC,id DESC LIMIT 100',[$id])->fetchAll();
foreach(array_reverse($history) as $m):
$day=local_time($m['created_at'],'j M Y');
if ($lastDay!==$day): $lastDay=$day; ?><div class="day"><?=$day?></div><?php endif ?>
<div class="bubble <?=$m['dir']==='out'?'out':''?>"><?=h($m['body'])?><small><?=h(local_time($m['created_at'],'H:i'))?> <?=h($m['dir']==='out'?' · '.$m['status']:'')?></small></div>
<?php endforeach;if (!$history): ?><p class="empty">No messages yet. Add a private note under Details.</p><?php endif ?>
</div>
<div class="composer">
<?php if ($canSend): ?>
<div class="bar"><small><?=demo()?'Simulation · no messages leave this device':h(left_text(wa_window_left($l))).' left to reply'?></small>
<?php if (ai_ready()) echo mini('draft',$id,'AI draft','bot'); ?></div>
<?=form('send',$id,'send')?><textarea name="body" rows="2" required maxlength="4000" aria-label="Reply" placeholder="Write a reply…"><?=h($draft)?></textarea><button class="primary" aria-label="Send reply"><?=icon('send')?></button></form>
<?php else: ?><small><?=$l['opted_out']?'Contact opted out.':($line?'Reply window closed. Wait for a new message.':'Replies are available after a customer messages a connected line.')?></small><?php endif ?>
</div></section>
<section id="details"><div class="bar"><h2>Details</h2><?=stage_badge($l['stage'])?></div>
<?=form('save',$id)?>
<?=select_box('stage','Stage',STAGES,$l['stage']).input('followup_at','Follow-up · '.tz()->getName(),local_time($l['followup_at'],'Y-m-d\TH:i'),'datetime-local')?>
<details><summary>Contact &amp; assignment</summary><?php fields($l,$admin); ?></details>
<?php if ($line && ai_ready() && !$l['opted_out']): ?><label><input type="checkbox" name="bot" <?=$l['bot']?'checked':''?>> AI auto-reply</label><?php endif ?>
<button class="primary">Save changes</button></form>
<h3>Private notes</h3>
<?=form('note',$id)?><textarea name="note" required rows="2" aria-label="Private note" placeholder="Add context for the team"></textarea><button>Add note</button></form>
<h3>Activity</h3>
<?php foreach(query('SELECT * FROM activity WHERE lead_id=? ORDER BY id DESC LIMIT 20',[$id]) as $a): ?>
<div class="event"><?=h($a['what'])?><small><?=h($owners[$a['user_id']??0]??'System')?> · <?=local_time($a['created_at'])?></small></div>
<?php endforeach ?></section>
<?php else: ?><div class="empty"><h2>No lead selected</h2><a href="?p=new">Create your first lead</a></div><?php endif ?>
</div>
<?php return;endif ?>
<section class="card">
<?php if ($p==='home'): ?><div class="bar"><h2>Recently updated</h2><a href="?p=leads">All leads <?=icon('chev-r')?></a></div>
<?php else: ?>
<form method="get" class="filters"><input type="hidden" name="p" value="<?=$p?>">
<?=input('q','Search',$search,'search',false,'Name, phone, interest or tag').select_box('stage','Stage',[''=>'All stages']+STAGES,$stage).select_box('pipe','Pipeline',[0=>'All pipelines']+pipelines(),$pipe)?>
<button><?=icon('search')?> Filter</button><a href="?p=<?=$p?>">Reset</a></form>
<?php endif ?>
<?php foreach ($rows as $l): ?>
<div class="leadrow"><?=preview($l)?><?=stage_badge($l['stage'])?><?=score_pill($l['score'])?>
<span><?=h($owners[$l['assigned_to']??0]??($l['assigned_to']?'Inactive':'Unassigned'))?></span>
<small class="<?=$l['followup_at'] && $l['followup_at']<=now()?'late':''?>"><?=h(local_time($l['followup_at'])?:'No reminder')?></small>
<?php if ($p==='followups') echo mini('done',$l['id'],'Done','check'); ?></div>
<?php endforeach;if (!$rows): ?><div class="empty"><?= $p==='followups'?'No follow-ups scheduled.':'No matching leads. ' ?><a href="?p=new">Add a lead</a></div><?php endif ?>
<?php if ($p!=='home') pager($page,$more); ?>
</section>
<?php if ($admin && $p==='leads'): ?>
<section class="card"><div class="bar"><h2>CSV transfer</h2><?=mini('export',0,'Export all','download')?></div>
<p>Include a phone column. Up to 1,000 rows per file. Duplicates are skipped.</p>
<?=form('import',0,'filters')?><input type="file" accept=".csv" name="csv" required aria-label="CSV file"><button><?=icon('upload')?> Import leads</button></form></section>
<?php endif ?>
