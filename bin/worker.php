<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/core.php';
if (!ai_ready() || !installed()) exit;
// Claim once. Never retry an uncertain delivery automatically.
function eligible(int $id,int $mid): ?array {
    $l=one('SELECT * FROM leads WHERE id=? AND bot=1 AND opted_out=0',[$id]);
    if (!$l || !wa_window_open($l) || $mid!==(int)scalar('SELECT max(id) FROM messages WHERE lead_id=?',[$id])) return null;
    return $l;
}
for ($i=0;$i<10;$i++) {
    $job=atomic(function(){
        $row=one("SELECT j.message_id,m.lead_id FROM jobs j JOIN messages m ON m.id=j.message_id WHERE state='pending' ORDER BY j.message_id LIMIT 1");
        if ($row) query("UPDATE jobs SET state='claimed' WHERE message_id=?",[$row['message_id']]);
        return $row;
    });
    if (!$job) break;
    $id=$job['lead_id'];$mid=$job['message_id'];
    $status='skipped';
    try {
        if ($l=eligible($id,$mid)) {
            $draft=ai_draft($l);
            if ($l=eligible($id,$mid)) {
                send_reply($l,$draft,null);
                $status='sent';
            }
        }
    } catch(Throwable $e) {
        $status='failed';
        activity($id,'Automatic reply failed. Review conversation before replying.');
        query('UPDATE leads SET bot=0 WHERE id=?',[$id]);
    }
    query('UPDATE jobs SET state=? WHERE message_id=?',[$status,$mid]);
}
