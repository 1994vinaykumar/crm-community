# Contributing

Start with a reproducible example using fictional leads. Keep changes focused and document user-visible behaviour. For database changes append a migration and test new and existing installations. Preserve agent scoping, opt-outs and the separation between demo and live data.

Run these commands from the project root.

```sh
php bin/check.php
find app public bin tests -name '*.php' -exec php -l {} \;
php tests/run.php
python3 tests/http_check.py
```

The PHP suite uses SQLite in memory. HTTP tests start a disposable loopback server in an isolated directory. The optional browser suite requires Python 3.10+ and Playwright.

```sh
python3 -m venv /tmp/community-ui
. /tmp/community-ui/bin/activate
pip install playwright
python -m playwright install chromium
SHOTS=1 python tests/browser.py
```

This captures the seeded overview and inbox under docs/. The optional GitHub Actions template in [docs/checks.yml.example](docs/checks.yml.example) checks PHP versions, container startup and browser layouts, then uploads the demo screenshots as build artifacts. A repository maintainer with workflow permissions can review it and install it as .github/workflows/checks.yml. It is inactive by default. Review screenshots for private content before sharing. Include mobile checks and a short test summary in pull requests. By contributing, you agree to license your contributions under AGPL-3.0-only.
