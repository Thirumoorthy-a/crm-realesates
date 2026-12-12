# WhatsApp ads to CRM - future enquiries only

## Your chosen setup
You currently use WhatsApp Business on your phone. You want future enquiries only and are keeping the CRM on this computer for now. The CRM is running at http://127.0.0.1:8000/whatsapp after closing the other PHP web-server instances at your request.

The receiver and inbox are implemented and fixture-tested. There is NO live WhatsApp connection yet. No account, number, campaign, phone app or chat history has been changed.

## What is possible now
Open the WhatsApp enquiries page to review the setup form and connection status. Existing lead import remains available for other authorized CSV/XLSX data, but no old WhatsApp chats will be imported under your current choice.

Future messages from ads can retain the referral source ID, URL, headline and ctwa_clid when Meta includes them. A source ID is not automatically a campaign name. On Marketing performance, create a campaign with source WhatsApp and explicitly map the incoming ad ID to it. New matching enquiries will then use that campaign. Unknown attribution remains unknown.

## Required before live capture
1. Deploy the CRM behind a public HTTPS URL. Meta cannot connect to 127.0.0.1, a private LAN address or a local-only PHP server. No public tunnel or deployment was started automatically.
2. Confirm your current number's eligibility for official WhatsApp Business App coexistence through Meta or an eligible provider. Use a flow that retains the Business app and current number. This CRM does not provide Embedded Signup or register/migrate numbers. Do not delete the account or disconnect the app as an onboarding shortcut.
3. Obtain the authorized WABA ID, phone-number ID and Meta app secret. Enter them on the CRM's WhatsApp connection form over HTTPS. Do not paste secrets into chat. The phone-number ID is different from the telephone number.
4. Select an available executive in an active team, choose ad-only or all qualifying inbound capture, and a retention interval. Saving config sets the future capture cutoff to that moment. The CRM encrypts its stored app secret.
5. Copy the callback URL and verify token shown once into your Meta WhatsApp webhook configuration. Subscribe the app to messages for the correct WABA/number through the authorized Meta/provider setup.
6. Verify a new real ad enquiry. The CRM status changes from AWAITING_WEBHOOK to WEBHOOK_VERIFIED after challenge verification and RECEIVING only after a signed event is processed. A successful challenge alone is not proof of live message delivery.
7. Check the event inbox, lead assignment, message/ad attribution and test that follow-on messages do not create duplicate leads.

## Capture behavior
- GET /webhooks/whatsapp/{account}: token-verified subscription challenge.
- POST same URL: X-Hub-Signature-256 HMAC verification over the exact raw body, then WABA/phone-number matching and payload validation.
- Messages before the configured capture cutoff are ignored. history and outgoing echo events are ignored. Delivery/read receipts do not create enquiries.
- Queue processing is idempotent by message ID. Incoming bodies and event payloads are encrypted. Text/captions are retained; media is not downloaded.
- Ad-referred messages can create a lead; ordinary follow-on messages attach to the existing lead. Organic new-lead creation is separately configurable. Original acquisition source and ownership are preserved on repeated enquiries.
- STOP/UNSUBSCRIBE/CANCEL/STOP ALL records opt-out against a matched customer. No marketing opt-in is inferred from an incoming enquiry. Outbound messages/templates are not enabled.
- A background worker is required. Unavailable executives/capacity failures become retryable failed events; admins can retry after fixing routing.
- Daily crm:purge-whatsapp removes old inbox messages and purges old event payloads according to retention settings. CRM customer, enquiry and initial lead-note records have a separate business-record retention policy and are not erased by chat-message retention.

## Local commands
```powershell
php artisan serve --host=127.0.0.1 --port=8000 --no-reload
php artisan queue:work --tries=3 --timeout=60
php artisan schedule:work
```

Production must use Nginx/PHP-FPM, a supervised worker and one cron scheduler with HTTPS, backups and restricted secrets. See README.

## Sources
- Meta's official CTWA sample describes referral click IDs: https://github.com/fbsamples/lead-ads-webhook-sample/blob/main/postman/FB%20Conversions%20API%20%28Part%201%20-%20online%29.postman_collection.json
- WhatsApp Business Platform webhook reference collection: https://www.postman.com/meta/whatsapp-business-platform/collection/wlk6lh4/whatsapp-cloud-api
- Provider documentation on Business App coexistence and eligibility: https://docs.360dialog.com/docs/resources/phone-numbers/coexistence
- Meta onboarding reference (availability must be checked for your account): https://developers.facebook.com/docs/whatsapp/embedded-signup/custom-flows/onboarding-business-app-users
- Google Ads lead-form contract (separate integration): https://developers.google.com/google-ads/webhook/docs/implementation
