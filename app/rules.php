<?php
declare(strict_types=1);

const STAGES = [
  'new' => 'New', 'qualifying' => 'Qualifying', 'qualified' => 'Qualified', 'contacted' => 'Contacted',
  'quoted' => 'Quoted', 'paying' => 'Closing', 'won' => 'Won', 'lost' => 'Lost',
];
const OPEN_STAGES = ['new', 'qualifying', 'qualified', 'contacted', 'quoted', 'paying'];
const SOURCES = [
  'whatsapp' => 'WhatsApp', 'whatsapp_ad' => 'WhatsApp ad', 'website' => 'Website form', 'meta_form' => 'Meta lead form',
  'manual'=>'Manual', 'call'=>'Phone call', 'import'=>'CSV import', 'referral'=>'Referral', 'api'=>'API'
];

function stage_label(string $s): string { return STAGES[$s] ?? ucfirst($s); }
/* Built-in sources + the owner's own ones from Settings → Lead capture (one per line, e.g. Referral, Walk-in). */
function sources_all(): array {
  static $all = null; if ($all !== null) return $all;
  $all = SOURCES;
  foreach (preg_split('/\r?\n/', (string)setting('custom_sources')) as $l) { $l = trim(mb_substr($l, 0, 40)); if ($l === '') continue; $k = 'c_' . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($l)), '_'); if ($k !== 'c_') $all[$k] = $l; }
  return $all;
}
function source_label(?string $s): string { return sources_all()[$s] ?? ucfirst(str_replace('_', ' ', (string)$s)); }
function activity(int $leadId, string $what, ?int $userId = null): void {
  db()->prepare('INSERT INTO activity (lead_id, user_id, what, created_at) VALUES (?, ?, ?, ?)')->execute([$leadId, $userId, $what, now()]);
}
function wa_window_open(array $lead): bool {
  return !empty($lead['last_in_at']) && strtotime($lead['last_in_at']) > time() - 24 * 3600 + 60;
}
/* Seconds left in the 24h service window (0 = closed). */
function wa_window_left(array $lead): int { return empty($lead['last_in_at']) ? 0 : max(0, strtotime($lead['last_in_at']) + 24 * 3600 - 60 - time()); }
function left_text(int $sec): string { return $sec >= 3600 ? floor($sec / 3600) . 'h ' . floor($sec % 3600 / 60) . 'm' : floor($sec / 60) . 'm'; }
/* Guess which CSV column is which lead field. Returns [field => column index]. */
function leads_import_guess(array $head): array {
  $isWaExport = in_array('contact number', $head, true) && in_array('no of pax', $head, true);
  $map = $isWaExport
    ? ['name' => ['name', 'whatsapp name'], 'phone' => ['contact number'], 'email' => ['email', 'e-mail'], 'callback_pref' => ['call back or now']]
    : ['name' => ['name', 'full name', 'full_name', 'customer', 'customer name', 'whatsapp name', 'lead name'], 'phone' => ['phone', 'mobile', 'whatsapp', 'number', 'phone_number', 'phone number', 'mobile number', 'contact', 'contact number', 'whatsapp number'],
       'email' => ['email', 'e-mail', 'email address'], 'destination' => ['destination', 'place', 'trip', 'location','interest'], 'travel_dates' => ['dates', 'travel date', 'travel dates', 'travel_dates', 'date'],
       'travellers' => ['people', 'pax', 'travellers', 'guests', 'no of pax'], 'budget' => ['budget'], 'departure_city' => ['city', 'from', 'departure_city', 'departure city'], 'notes' => ['notes', 'message', 'remarks', 'comment'],
       'duration' => ['trip length', 'duration', 'nights'], 'ai_summary' => ['summary', 'ai summary', 'agent pointers'], 'score' => ['score', 'quality'], 'chat' => ['chat', 'chat text', 'conversation', 'messages']];
  $col = [];
  foreach ($map as $f => $names) foreach ($names as $cand) { $i = array_search($cand, $head, true); if ($i !== false && !isset($col[$f]) && !in_array($i, $col, true)) { $col[$f] = $i; break; } }
  return $col;
}
const SCORES = ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'];

function score_pill(?string $s): string { return $s && isset(SCORES[$s]) ? '<span class="pill sc-' . $s . '">' . SCORES[$s] . '</span>' : ''; }

/* ---------- tags (stored as ",tag one,tag two,") ---------- */
function tags_list(?string $raw): array { return array_values(array_filter(array_map('trim', explode(',', (string)$raw)), 'strlen')); }
function tags_store(array $tags): string {
  $clean = [];
  foreach ($tags as $t) { $t = mb_strtolower(trim(preg_replace('/[,\s]+/', ' ', (string)$t))); if ($t !== '' && mb_strlen($t) <= 30) $clean[$t] = true; }
  return $clean ? ',' . implode(',', array_keys($clean)) . ',' : '';
}
/* ---------- pipelines ---------- */
function pipelines(): array {
  static $p = null;
  if ($p === null) { $p = []; foreach (db()->query('SELECT * FROM pipelines ORDER BY position, id') as $r) $p[(int)$r['id']] = $r['name']; }
  return $p;
}
const RULE_FIELDS = ['source' => 'Source is', 'destination' => 'Destination contains', 'tag' => 'Has tag', 'channel' => 'Channel is',
  'pax_min' => 'People at least', 'budget_min' => 'Budget at least (local currency)', 'number' => 'WhatsApp number ends with'];
/* First whole number in free text ("4 adults" → 4). */
function text_int(?string $t): int { return preg_match('/\d+/', (string)$t, $m) ? (int)$m[0] : 0; }
/* Rupee amount from free text: "25k", "1.5 lakh", "40,000". */
function text_amount(?string $t): float {
  $t = mb_strtolower(str_replace(',', '', (string)$t));
  if (!preg_match('/(\d+(?:\.\d+)?)\s*(k|thousand|l|lakh|lac)?/', $t, $m)) return 0;
  $n = (float)$m[1]; $u = $m[2] ?? '';
  return $n * ($u === 'k' || $u === 'thousand' ? 1000 : (in_array($u, ['l', 'lakh', 'lac'], true) ? 100000 : 1));
}
function rule_match(array $lead): ?int {
  $rules = db()->query('SELECT r.* FROM assign_rules r JOIN users u ON u.id = r.user_id AND u.active = 1 AND u.available = 1 ORDER BY r.position, r.id')->fetchAll();
  $numPhone = '';
  if (!empty($lead['number_id'])) { $st = db()->prepare('SELECT phone FROM wa_numbers WHERE id = ?'); $st->execute([(int)$lead['number_id']]); $numPhone = preg_replace('/\D/', '', (string)$st->fetchColumn()); }
  foreach ($rules as $r) {
    $v = mb_strtolower(trim($r['value']));
    $hit = match ($r['field']) {
      'source' => $lead['source'] === $v,
      'channel' => $lead['channel'] === $v,
      'destination' => $v !== '' && str_contains(mb_strtolower((string)$lead['destination']), $v),
      'tag' => in_array($v, tags_list($lead['tags']), true),
      'pax_min' => text_int($lead['travellers']) >= max(1, (int)$v),
      'budget_min' => text_amount($lead['budget']) >= max(1, (float)$v),
      'number' => $numPhone !== '' && ($d = preg_replace('/\D/', '', $v)) !== '' && str_ends_with($numPhone, $d),
      default => false,
    };
    if ($hit) return (int)$r['user_id'];
  }
  return null;
}
function auto_conds_ok(array $a, array $lead): bool {
  $c = json_decode((string)$a['conds'], true) ?: [];
  if (!empty($c['source']) && $lead['source'] !== $c['source']) return false;
  if (!empty($c['score']) && $lead['score'] !== $c['score']) return false;
  if (!empty($c['tag']) && !in_array(mb_strtolower($c['tag']), tags_list($lead['tags']), true)) return false;
  if (!empty($c['destination']) && !str_contains(mb_strtolower((string)$lead['destination']), mb_strtolower($c['destination']))) return false;
  if (!empty($c['pipeline']) && (int)$lead['pipeline_id'] !== (int)$c['pipeline']) return false;
  return true;
}
function wa_in_text(array $m): string {
  switch ($m['type'] ?? '') {
    case 'text': return (string)($m['text']['body'] ?? '');
    case 'button': return (string)($m['button']['text'] ?? '');
    case 'interactive': return (string)($m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '[reply]');
    case 'location': return '[Location] ' . ($m['location']['name'] ?? '') . ' ' . ($m['location']['latitude'] ?? '') . ',' . ($m['location']['longitude'] ?? '');
    case 'image': case 'video': case 'document': case 'audio': case 'sticker':
      return '[' . ucfirst($m['type']) . ']' . (isset($m[$m['type']]['caption']) ? ' ' . $m[$m['type']]['caption'] : '');
    case 'reaction': return 'Reacted ' . ($m['reaction']['emoji'] ?? '') . ' to a message';
    case 'contacts': return '[Contact] ' . ($m['contacts'][0]['name']['formatted_name'] ?? '') . ' ' . ($m['contacts'][0]['phones'][0]['phone'] ?? '');
    case 'order': return '[Order from catalogue]';
    default: return '[' . ($m['type'] ?? 'message') . ']';
  }
}
