# Security policy

This is a preview release. Use test data until your installation and connected accounts have passed an independent review.

Report suspected issues privately through the repository's Security tab when private reporting is enabled, or use a private channel listed by the repository owner. If no private channel is available, ask the maintainer for one without disclosing sensitive details publicly. Provide the release version, expected behaviour, observed behaviour and a minimal example using fictional data.

Operators should keep PHP patched, use HTTPS, restrict the document root to public/, exclude secrets and personal data from logs, protect backups and review agent access regularly. The SQLite database contains readable customer conversations. Restrict filesystem permissions and use encrypted storage. Never publish the local demo or expose the PHP development server. Rotate any leaked credentials immediately.
