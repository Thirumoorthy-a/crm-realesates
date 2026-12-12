# Development progress - 6 November 2026

## Latest user decisions
- Keep the CRM local. At the owner's request, the other PHP web-server instances and the old CRM port were closed; only this CRM web server now runs at http://127.0.0.1:8000.
- Enquiries currently arrive in the WhatsApp Business app on the user's phone.
- Capture FUTURE enquiries only. Do not import old WhatsApp chats, disconnect the phone number, change the ad campaign or enable history synchronization.

## Working implementation
- Laravel 12, Blade, Livewire 4/Alpine, compiled Tailwind utilities and colorful AdminLTE shell with fixed desktop sidebar and mobile navigation.
- Existing database and account retained; additive migrations applied. Local runtime remains PHP 8.2.12 and SQLite.
- Authentication, active-account checks, throttled password resets, profile/password changes, role permissions, scoped lead/project access, company/branches, teams, employees and audit history.
- Admin/Super Admin company scope; managers can manage assigned branches, teams and allowed employee roles; leaders can assign within their team; executives own leads; receptionist walk-in routing and own visitor register.
- Multiple managed branches, Super Admin permission editor and explicit audited console bootstrap command. No account was silently promoted.
- Customer directory/edit, alternate contacts, immutable original lead snapshots, audited identity merge without deleting source records, multiple independent project enquiries and a unique open customer/project key.
- Lead numbers, stages, disposition, priority, budgets/preferences, lost reasons/reopening, enquiry attribution, call notes and completed activity history.
- Initial assignment history, manual/round-robin/least-active routing, capacity/availability/project checks, all-or-nothing bulk transfers, task/visit ownership transfer and opt-in inactivity reassignment.
- Follow-up queues/history, next follow-ups, site visits/feedback/transport, weekly calendar, visitor and referral records.
- Private PDF/image documents on leads/projects/plots/bookings with scoped downloads, booking PDF statements and instalment schedules. Company logo upload has separate public-branding delivery and authorization tests.
- Plot inventory with reservation/block/release controls; transactional booking uniqueness; decimal currency collections/refunds; marking Sold requires full collection and sets CLOSED_WON. Sold plots cannot be released by ordinary booking cancellation.
- Database notifications with optional queued email, assignment/booking/visit notifications, due/overdue escalation, visit reminders, configurable company SLA and assignment settings.
- Scoped CSV and real XLSX exports (user values are inline strings, not formulas); operational analytics, lead aging, team/project/executive breakdowns, date-dimension definitions, marketing spend/CPL/cost-per-booking and explicit WhatsApp ad-to-campaign mapping.
- Website endpoint: bearer authentication, encrypted inbox, attribution, queues, retries and deduplication.
- WhatsApp: future-only signed Cloud API message receiver, WABA/phone-number checks, verification challenge, encrypted message bodies/events, idempotent processing, ad referrals/click IDs, no new lead per follow-on message, opt-out recognition, configurable retention, scoped inbox and connection configuration/pause UI. Receipt/history/echo fields are not imported. No QR scraping or outbound messaging.
- Google Ads lead-form receiver: secret-key validation, official payload mapping, duplicate lead-ID handling and test-event isolation. This applies to supported lead-form assets, not all Google campaigns.
- Development-only sample seeder; random unshared passwords. No sample data was inserted into the user's database.

## Verification
- Final full suite: 45 tests / 359 assertions passed.
- FinalWorkflowTest: 5 tests / 40 assertions passed, covering public company branding authorization, future-only WhatsApp configuration/secret handling, sold plot safeguards, call notes/tasks/reminders and message retention/replays.
- New contract tests cover signed WhatsApp fixtures, duplicate messages, future cutoff, receipt/history filtering, WABA/number scope, opt-out and correct retry job; Google test events never create production leads.
- Customer, private document, PDF, schedule, campaign/spend, Excel, multi-branch manager restrictions, permission changes, receptionist routing, bulk rollback and inactivity checks are tested.
- Browser: 20 authenticated pages HTTP 200 on port 8000, no JavaScript errors, fixed desktop sidebar and mobile menu verified. Images in storage/app/ui-checks.
- Frontend build and Blade compilation passed. Pint applied. Final lint and build passed. Local queue worker and scheduler restarted using this CRM's database and code.

## External blockers and unfinished scope
The full production specification is NOT certified complete.
- Live WhatsApp requires a public HTTPS endpoint plus eligible official Business App coexistence onboarding, Meta app/WABA/phone-number IDs and app secret configured by the owner. Localhost is unreachable from Meta. No real phone number, subscription, campaign or account was changed. No messages have been imported from the live account.
- Website/Google live delivery, SMTP and Meta/WhatsApp credentials have not been supplied or tested externally. Fixture tests are not evidence of a connected provider.
- Native Meta Lead Ads Graph-fetch adapter, authorized portal APIs/email parsing, provider-specific contract fixtures, field-mapping UI, outbound WhatsApp approved-template/consent workflows and automated connection/token-expiry probes remain pending. Portal CSV/XLSX import is available; no unsupported provider endpoint or scraping was introduced.
- Project image gallery presentation, optional 2FA, some advanced response-time/cohort reports and role-specific dashboard refinements remain pending. General activity data and core operational metrics are implemented.
- Domain events/listeners, API resource coverage and Form Request extraction are incomplete in some modules; existing controllers retain some inline validation.
- Real MySQL 8 concurrency testing, PHP 8.3+ runtime, production deployment, backup/restore/load/security/accessibility testing and database-level immutable-ledger permissions remain unverified. SQLite tests do not prove production row-lock behavior or high-value decimal storage precision.

## Operations
Use README and docs/WHATSAPP_SETUP.md. Never run migrate:fresh on existing data. Start the web server on 8000, a supervised queue worker and one scheduler. Inactivity reassignment defaults to disabled. Email defaults to disabled. Super Admin bootstrap is explicit: php artisan crm:grant-super-admin email@example.com, with interactive confirmation and audit history; this was NOT executed.

## MySQL migration preparation - 6 November 2026
- Created a consistent private SQLite backup and a full 42-table SQL export with 20 migration records and the existing administrator. Seven runtime tables are intentionally empty; remember-me tokens are cleared only in the export.
- Applied migrations to a new isolated MySQL-compatible database, copied and verified all 35 durable tables using row counts/content hashes and foreign-key checks, preserved ID sequence floors, dumped SQL, restored into a second empty database and verified again. Local engine: XAMPP MariaDB 10.4.32; actual MySQL 8 server smoke/concurrency tests remain required.
- Fixed an overlong MySQL unique-index name in integration field mappings. Existing SQLite data is preserved.
- Added explicit DB_TIMEZONE=+05:30, a production environment template and docs/MYSQL_LIVE_MIGRATION.md. Corrected deployment instructions to retain the existing APP_KEY for imported encrypted data instead of generating a replacement.
- Latest package: storage/app/private/exports/live_20261106_115442_18322c/mysql-live-server-package.zip. Full SQL, schema-only review copy, checksum/row manifest, environment template and guide are included; no APP_KEY or database password is included.
- Added safe transfer tests for credential/hash preservation, excluded sessions, rejection of nonempty targets and rollback on broken foreign keys. Full current test suite: 53 tests, 405 assertions passing.
- Local CRM remains on SQLite and responds on port 8000. No live server was accessed or changed. Use the guide to import into a new empty MySQL database.

## cPanel deployment preparation - 6 November 2026
- User selected cPanel/shared hosting but has not supplied an actual domain/subdomain or connected upload/server access. No live hosting was accessed or modified.
- Built a private upload archive: storage/app/private/deployments/crm-cpanel-upload_20261106_120537.zip (16,158,301 bytes; 7,326 files; 84 production Composer packages). Dependencies were installed from composer.lock in an isolated release directory, leaving the local vendor directory unchanged.
- Production package discovery, route listing and composer platform requirements passed. Compiled frontend assets, MySQL import/checksum manifest, production environment template and deployment instructions are included.
- Local .env, APP_KEY, SQLite databases, node_modules, application tests, sessions, logs and caches are excluded; development Composer dependencies are excluded. Private business uploads are retained when present. The separate SQL export contains the intended durable database/account data and must remain private.
- Added docs/LIVE_DEPLOYMENT.md and an optional split-public cPanel index template for hosts whose domain root is fixed at public_html. The template requires the actual private server application path and returns 503 until configured.
- Archive contents/checksum and required public assets were verified. Hosting PHP/extensions, domain SSL, database import, environment configuration, worker/cron setup and live smoke tests await the actual hosting destination/access.

## cPanel root directory listing fix - 6 November 2026
- The owner screenshot showed the Laravel project root being publicly listed at crm.muruganlanddevelopers.com. Prepared a root .htaccess fallback to disable listings, deny dotfiles/exports and route every remaining request through public while retaining public/.htaccess. Preferred deployment remains a document root pointing directly to public.
- Verified on an isolated Apache 2.4 instance: home/login/lead route requests resolve to the public front controller, public CSS/AdminLTE assets work, .env/SQLite/SQL paths are 403 and private app/vendor files do not leak. Test server was stopped afterward; the CRM remains on port 8000.
- Files prepared locally; no remote cPanel files were changed. Preserve any hosting-managed PHP handler block when updating an existing remote .htaccess.
