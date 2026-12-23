# Security

Report vulnerabilities privately to support@easysendsms.com. Do not post API keys, message text, phone numbers, or account details publicly.

API keys belong in server-side configuration or a secret manager. Never commit real credentials. The channel uses a fixed HTTPS endpoint, certificate verification, and does not follow redirects or automatically retry SMS requests. Review Laravel HTTP debugging, request listeners, and logging so that credentials, recipients, and SMS content are never recorded. Use only authorized recipients.
