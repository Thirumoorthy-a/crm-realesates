> Update 6 November 2026: WhatsApp future-only capture and Google lead-form receivers are now implemented and fixture-tested, but not live-connected. See [WhatsApp setup](WHATSAPP_SETUP.md) and the latest development progress. The historical scope below predates these additions.

# Integration setup and operational limits

## Website endpoint (implemented; configure and test before use)

Run `php artisan crm:website-integration` and choose an active executive in an active team. The command prints a generated bearer token once. Keep it on the submitting website's backend and in a secret manager. The CRM stores its hash inside an encrypted credential field. Each website receives its own account/token. Preserve APP_KEY securely; encrypted payloads cannot be read without it.

POST JSON to `/webhooks/website/{account}` with `Authorization: Bearer <token>` and `Accept: application/json`. Required fields: `external_id` (stable unique ID for this website submission), `name`, `phone`. Optional: email, campaign, inquiry, utm_source/medium/campaign/term/content, gclid. The optional `website` honeypot field must be empty. Send only from an authorized backend; rate limiting is 30 requests per minute per IP. Apply CAPTCHA or equivalent bot protection at the website boundary.

Example body:
```json
{"external_id":"your-form-submission-123","name":"Customer name","phone":"+91 98765 43210","utm_campaign":"launch"}
```

A 202 response acknowledges receipt, not completed processing. Monitor the event inbox. Duplicate external IDs do not enqueue another job. Repeated enquiries for existing phones append attribution while preserving original acquisition source and executive. Queue processing requires an available assigned executive with capacity; failures retry three times and then appear as FAILED with an administrator retry action.

Optional allowed origins require an exact matching Origin header. This is an additional check, not token protection or CORS support. The endpoint is designed for backend-to-backend submissions and does not enable browser CORS. Never embed the bearer token in HTML/JavaScript.

Run a supervised worker: `php artisan queue:work --tries=3 --timeout=60`. Run scheduler each minute: `* * * * * cd /var/www/crm && php artisan schedule:run >> /dev/null 2>&1`. Use one scheduler process or shared cache locks. Due reminders run every five minutes; escalation defaults to 24 hours and requires a configured active team leader. Scheduled commands do not run themselves under `artisan serve`.

The endpoint is CSRF-exempt by path and uses bearer authentication; other browser mutations retain Laravel CSRF protection. Payloads are encrypted at rest, but derived attribution/customer records are ordinary CRM data. Establish retention and access policies before handling production personal data.

## External providers (NOT implemented/connected)

Meta Facebook/Instagram, Google Ads, WhatsApp, IndiaMART, Justdial, Magicbricks, 99acres and Nithra Bhoomi require separate approved provider adapters and real authorization. No unsupported endpoints, scraping or automatic connections were created. `App\Integrations\LeadProvider` is the boundary for implementing provider authorization and validated payload extraction. WebsiteProvider is the tested reference implementation; it must not be used as a substitute for provider signature checks.

For each provider, implement and fixture-test its current official webhook contract, signature/key verification, field mapping, permissions/token expiry handling and retries before enabling it. Meta leadgen requires authorized Graph access to fetch lead details; Google lead-form webhooks apply only to supported lead-form assets; WhatsApp requires consent, opt-out, approved templates and a retention policy. Portal APIs/email parsing need an authorized vendor agreement and samples. Until then, use authorized CSV/XLSX imports and show the source correctly.

## Mail / reset passwords

Configure MAIL_* with your SMTP provider and validate delivery in a nonproduction environment. Default log mail records links locally; it does not deliver email. Reset links contain secrets: restrict access to application logs. Password reset tokens expire according to config/auth.php. No SMTP or external provider credential was supplied or tested in this workspace.

## Reference documentation
- Laravel queues: https://laravel.com/docs/12.x/queues
- Laravel scheduler: https://laravel.com/docs/12.x/scheduling
- Livewire installation: https://livewire.laravel.com/docs/4.x/installation
- AdminLTE source/license: https://github.com/ColorlibHQ/AdminLTE
