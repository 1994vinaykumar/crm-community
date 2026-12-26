# CRM Community

A self-hosted WhatsApp inbox and lead tracker for small teams. Run it on PHP and SQLite. Start with a spreadsheet or a handful of manual contacts, then connect WhatsApp when you need it.

**0.1.0 · Preview release**  ·  [Installation](docs/INSTALL.md)  ·  [WhatsApp and AI](docs/INTEGRATIONS.md)  ·  [Contributing](CONTRIBUTING.md)  ·  [Security](SECURITY.md)

## Try it in a minute

With PHP 8.2 or newer, PDO SQLite, mbstring, cURL and sessions enabled, run these commands from the repository root.

```sh
php bin/check.php
./bin/demo.sh
```

Open [the local demo](http://127.0.0.1:8088) on the same computer. On Windows PowerShell, run `$env:CRM_DEMO='1'` and then `php -S 127.0.0.1:8088 -t public`. No external account or build step is needed.

1. Open **Inbox** and select Maya Chen. Reply to her question about a design meeting. The demo simulates delivery.
2. Choose **Details** on a phone. Change the stage, set a follow-up and save.
3. Add a private note. Check **Follow-ups** and **Reports** to see how the team view changes.
4. In **Automation**, create a workflow that tags new leads, then add a new contact to test it.

The demo signs in as a fictional administrator and stores edits in a separate local sandbox. Never expose it through a proxy or use real contacts. Stop it with Ctrl+C. Move `var/sandbox.sqlite` aside while stopped for a fresh sample workspace.

## What you can do

| Area | Included |
| --- | --- |
| Inbox | Multiple WhatsApp Cloud API lines, text replies, delivery states, opt-outs and a separate activity timeline |
| Sales | Search by contact or topic, create pipelines, track stages and schedule reminders |
| Team | Admin and agent accounts, assignment rules, round robin and pause controls |
| Workflows | Match new contacts, incoming messages or stage changes and update tags, priority or reminders |
| Reports | Review stages, lead sources, ownership and won leads within your access scope |
| Portability | CSV import and admin export, custom sources, timezone, business name and accent colour |
| Optional AI | Draft replies with OpenAI or Anthropic. Enable automatic replies separately with a worker |

## Use your own workspace

Point the web server at **public/** only. The setup screen stays locked until the operator supplies a random setup key. Follow [the installation guide](docs/INSTALL.md) for PHP, shared hosting or Docker Compose. The application starts with an empty database. It does not need a separate business portal, booking engine or customer database.

## Limits of this preview

- One organisation per installation. Agents can view full contact information for assigned leads. Admins can see the entire workspace.
- Pipelines share the same stages. Reminders appear inside the CRM. Reload the inbox to see new messages. The thread view shows the most recent 100 messages.
- Reply to incoming WhatsApp messages with text. Media appears as a description. There is no attachment download, outbound template campaign or automatic number onboarding.
- External account setup, provider approvals and usage charges are separate. Verify delivery with a test number before using real data.
- Native apps, payments, bookings and itinerary authoring are outside this repository.

## Development and licence

Run `php tests/run.php` and `python3 tests/http_check.py`. See [CONTRIBUTING.md](CONTRIBUTING.md) for browser checks and screenshot generation. [Release notes](CHANGELOG.md) describe the current scope.

The application is licensed under [AGPL-3.0-only](LICENSE). Keep the [third-party notices](NOTICE.md) with redistributed copies.
