<?php
declare(strict_types=1);
if ($p==='profile'): ?>
<section class="card narrow"><h2><?=h($u['name'])?></h2><p><?=h($u['email'])?></p>
<?php if (demo()): ?><p>The local demo uses fictional contacts. Messages are simulated. Use a normal installation for private work.</p>
<?php else: ?>
<?=form('password').input('old','Current password','','password',true).input('password','New password','','password',true,'12–72 characters')?><button>Change password</button></form>
<?php endif ?></section>
<?php return; endif;
if (!$admin) exit;
if ($p==='team'): ?>
<section class="card"><h2>People</h2><p>Agents see their own leads. Pausing skips new assignments. Deactivation ends access.</p>
<?php foreach (query('SELECT id,name,email,role,active,available FROM users ORDER BY name') as $m): ?>
<div class="row"><div class="person"><?=avatar($m['name'])?><span><?=h($m['name'])?><small><?=h($m['email'])?></small></span></div>
<?=h(ucfirst($m['role']))?>
<?php if ($m['role']==='agent'):
if ($m['active']) echo mini('available',$m['id'],$m['available']?'Pause assignments':'Resume');
echo mini('active',$m['id'],$m['active']?'Deactivate':'Activate');endif ?>
</div><?php endforeach ?></section>
<?php if (!demo()): ?><section class="card narrow"><h2>Add agent</h2>
<?=form('member').input('name','Full name','','text',true).credentials()?><button class="primary">Create agent</button></form></section>
<?php endif;elseif ($p==='automation'): ?>
<div class="columns">
<section class="card"><h2>Lead assignment</h2><p>The first matching rule wins. Other new leads rotate between available agents.</p>
<?=form('route').select_box('field','Condition',RULE_FIELDS).input('value','Match value','','text',true,'e.g. whatsapp or design').select_box('assigned_to','Assign to',members())?>
<button class="primary">Add assignment rule</button></form>
<h3>Routing order</h3>
<?php foreach (query('SELECT r.*,u.name FROM assign_rules r JOIN users u ON u.id=r.user_id ORDER BY position,r.id') as $r): ?>
<div class="row"><?=h(RULE_FIELDS[$r['field']].' '.$r['value'].' → '.$r['name'])?><?=mini('unroute',$r['id'],'Remove')?></div>
<?php endforeach ?><small>Fallback · Round robin</small>
</section>
<section class="card"><h2>Workflow builder</h2><p>Every matching rule runs in order. Internal updates only.</p>
<?=form('auto').select_box('event','When',EVENTS).select_box('source','Source',[''=>'Any source']+sources_all()).
select_box('pipeline_id','Pipeline',[0=>'All pipelines']+pipelines()).input('tag','Required tag (optional)').
select_box('action_type','Then',ACTIONS).input('value','Action value','','text',true,'Tag, hours, or hot / warm / cold')?>
<button class="primary">Enable workflow</button></form>
<?php foreach (query('SELECT * FROM automations ORDER BY id') as $r):
$c=json_decode($r['conds'],true); ?>
<div class="row"><span><?=h(EVENTS[$r['event']].' → '.ACTIONS[$r['action']].' · '.$r['value'])?>
<small><?=h(implode(' · ',array_filter([$c['source'],$c['tag'],pipelines()[$c['pipeline']]??''])))?></small></span>
<?=mini('unauto',$r['id'],'Remove')?></div>
<?php endforeach ?></section></div>
<?php elseif ($p==='settings'): ?>
<div class="columns">
<section class="card"><h2>Workspace</h2>
<?=form('settings')?><?php brand_fields(); ?>
<?=area('custom_sources','Custom sources · one per line',setting('custom_sources'))?>
<h3>AI assistant</h3>
<p><?=ai_ready()?'Draft replies are enabled. AI requests share the latest ten messages with the configured provider.':'Optional. Set provider credentials on your server to enable drafts.'?></p>
<?=area('instructions','Business information',setting('instructions'),'Only include information you want customers to see.')?>
<?php if (ai_ready()): ?><label><input type="checkbox" name="bot_default" <?=setting('bot_default')==='1'?'checked':''?>> Auto-reply to new WhatsApp leads via worker</label><?php endif ?>
<button class="primary">Save settings</button></form></section>
<div><section class="card"><h2>WhatsApp lines</h2>
<p><?=demo()?'Demo replies stay on this device.':'Connect the Meta Cloud API using webhook.php and server environment variables. See the integration guide.'?></p>
<?php foreach(query('SELECT * FROM wa_numbers') as $line): ?>
<div class="row"><b><?=h($line['label'])?></b><span>+<?=h($line['phone'])?></span><small><?=demo()?'Simulated':(line_token($line) && getenv('WA_APP_SECRET') && getenv('WA_VERIFY_TOKEN')?'Credentials set':'Setup incomplete')?></small></div>
<?php endforeach;if (!demo()): ?>
<?=form('line').input('label','Line name','','text',true).input('phone','WhatsApp number','','tel',true).input('remote_id','Meta phone number ID','','text',true)?>
<button>Add line</button></form>
<?php endif ?></section>
<section class="card"><h2>Pipelines</h2><p><?=h(implode(' · ',pipelines()))?></p>
<?=form('pipeline').input('name','New pipeline name','','text',true)?><button>Add pipeline</button></form></section>
</div></div>
<?php endif ?>
