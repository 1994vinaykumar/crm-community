<?php
/* Database migrations. Add new steps at the end. Never edit an old step. */

function crm_migrate(PDO $pdo): void {
  $pdo->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
  $v = (int)($pdo->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn() ?: 0);
  $steps = crm_migrations();
  if ($v >= count($steps)) return;
  $pdo->exec('BEGIN IMMEDIATE');
  try {
    $v = (int)$pdo->query("SELECT v FROM settings WHERE k='schema_version'")->fetchColumn();
    for ($i = $v; $i < count($steps); $i++) $pdo->exec($steps[$i]);
    $pdo->prepare("INSERT INTO settings (k, v) VALUES ('schema_version', ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v")->execute([count($steps)]);
    $pdo->exec('COMMIT');
  } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
}

function crm_migrations(): array {
  return [
    <<<'SQL'
CREATE TABLE users (
 id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT UNIQUE COLLATE NOCASE NOT NULL,
 password TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('admin','agent')),
 active INTEGER NOT NULL DEFAULT 1, available INTEGER NOT NULL DEFAULT 1, revision INTEGER DEFAULT 1
);
CREATE TABLE pipelines (id INTEGER PRIMARY KEY, name TEXT UNIQUE COLLATE NOCASE, position INTEGER DEFAULT 0);
INSERT INTO pipelines(name) VALUES('Sales');
CREATE TABLE wa_numbers (id INTEGER PRIMARY KEY, label TEXT, phone TEXT, remote_id TEXT UNIQUE);
CREATE TABLE leads (
 id INTEGER PRIMARY KEY, name TEXT NOT NULL, phone TEXT NOT NULL, email TEXT DEFAULT '',
 destination TEXT DEFAULT '', budget TEXT DEFAULT '', travellers TEXT DEFAULT '', tags TEXT DEFAULT '',
 score TEXT DEFAULT 'warm', stage TEXT DEFAULT 'new', source TEXT NOT NULL, channel TEXT NOT NULL,
 pipeline_id INTEGER NOT NULL REFERENCES pipelines, assigned_to INTEGER REFERENCES users,
 number_id INTEGER REFERENCES wa_numbers, followup_at TEXT, created_at TEXT NOT NULL,
 updated_at TEXT NOT NULL, last_in_at TEXT, bot INTEGER DEFAULT 0, opted_out INTEGER DEFAULT 0
);
CREATE UNIQUE INDEX contact_line ON leads(phone,ifnull(number_id,0));
CREATE INDEX lead_list ON leads(assigned_to,updated_at);
CREATE INDEX due ON leads(followup_at);
CREATE TABLE activity (
 id INTEGER PRIMARY KEY, lead_id INTEGER REFERENCES leads, user_id INTEGER REFERENCES users,
 what TEXT NOT NULL, created_at TEXT NOT NULL
);
CREATE INDEX history ON activity(lead_id,id);
CREATE TABLE messages (
 id INTEGER PRIMARY KEY, lead_id INTEGER REFERENCES leads, dir TEXT, body TEXT NOT NULL,
 user_id INTEGER REFERENCES users, remote_id TEXT UNIQUE, status TEXT, created_at TEXT NOT NULL
);
CREATE INDEX thread ON messages(lead_id,id);
CREATE TABLE assign_rules (
 id INTEGER PRIMARY KEY, field TEXT, value TEXT, user_id INTEGER REFERENCES users, position INTEGER DEFAULT 0
);
CREATE TABLE automations (
 id INTEGER PRIMARY KEY, event TEXT, conds TEXT, action TEXT, value TEXT
);
CREATE TABLE attempts (ip TEXT, at INTEGER);
CREATE INDEX attempts_by_ip ON attempts(ip,at);
CREATE TABLE jobs (message_id INTEGER PRIMARY KEY REFERENCES messages, state TEXT DEFAULT 'pending');
SQL
  ];
}
