# Optional integrations

The CRM works locally with every integration switched off. Set credentials in the server environment. Never commit them, embed them in screenshots or paste them into an issue. Use distinct credentials per installation.

## WhatsApp Cloud API

Use a [Meta developer app](https://developers.facebook.com/docs/whatsapp/cloud-api/) and a test number first. One app can serve multiple registered phone number IDs in the same workspace.

| Variable | Purpose |
| --- | --- |
| WA_APP_SECRET | App secret used to verify signed incoming requests |
| WA_VERIFY_TOKEN | Private verification string chosen by the operator for webhook subscription |
| WA_TOKEN | Access token with permission to send for the connected lines |
| WA_TOKEN_ followed by the phone number ID | Optional per-line token overriding the shared one |
| WA_VERSION | Graph version supported by your app, defaults to v25.0 |

1. Add the variables and reload the web service. Set **Settings → WhatsApp lines** with the display number including country code, line label and Meta phone number ID. The ID differs from the business account ID.
2. Configure the app's HTTPS callback at `/webhook.php`, supply the matching verify token and subscribe to messages for the relevant business account. See [Meta webhooks](https://developers.facebook.com/docs/graph-api/webhooks/getting-started).
3. Send a message from a test phone. Refresh Inbox, check the owner, send one text reply and confirm receipt on the phone. Verify status updates. “Accepted” indicates provider acceptance, not final delivery.
4. Verify STOP blocks replies and START restores eligibility. The CRM stops free-form replies one minute before the 24-hour customer service window ends. Honour consent and provider policy independently.

Only registered line IDs are processed. Each line has its own contact thread. An existing offline lead with the same phone can become the first thread. Repeated message IDs are ignored. Signed payloads over 2 MB are rejected. Avoid logging verification strings or customer payloads.

## AI drafts and automatic replies

Set CRM_AI_PROVIDER to `openai` or `anthropic`, CRM_AI_MODEL to a model supported by the selected provider's Chat Completions or Messages endpoint, and CRM_AI_KEY to that provider's key. Restart the process. A ChatGPT subscription does not provide the application's API credentials.

**AI draft** sends up to ten recent messages and the business instructions to the provider. The agent reviews the draft before sending. Only include information approved for external processing. Establish spending limits in the provider account.

Automatic replies require explicit activation in conversation details or the workspace default for newly created WhatsApp contacts. A single scheduled worker must receive the same private environment as the web process. Run once per minute using the same service user, for example via a scheduler invoking `php /path/to/community/bin/worker.php` or `docker compose exec -T --user www-data crm php bin/worker.php`.

The worker processes up to ten pending jobs at a time. It skips superseded messages and closed windows. Manual replies turn off automation on that conversation. Check the thread following a provider error or interrupted job. Uncertain sends are not automatically retried. Test with fictional conversations and human review before enabling automation for customers.
