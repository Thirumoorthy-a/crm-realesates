# Murugan CRM

Real estate sales management website and employee Android/iOS application.

## Projects

- `online-crm/`: Laravel CRM, mobile API, lead capture, employee/team management, follow-ups, site visits, bookings, integrations and call reports.
- `crm-mobile/`: Flutter employee application with lead management, reminders, notes and employee-confirmed call reports.

See each project's README and `docs/` directory for setup and deployment instructions. PHP and Flutter dependencies must be installed locally from the included lock files.

The website's public AdminLTE CSS/JavaScript (with its license) and Vite production assets/manifest are included under `online-crm/public/`. Rebuild frontend assets with `npm ci` and `npm run build` in `online-crm/` after changing frontend source, and commit the resulting `public/build/` files. Composer dependencies and `node_modules/` remain excluded.

## Configuration

Copy the supplied environment/configuration examples and provide your own database, Firebase and integration configuration privately. Generate a Laravel application key for a new installation; preserve the existing key when moving an existing encrypted database.

Production credentials, customer exports, databases, private uploads, Firebase configuration, signing keys and compiled release files are excluded from this repository. Android release signing requires your existing private upload key; never commit it.

## Call reports

The website and mobile app support dial attempts, call history, employee-confirmed results and talk duration. This does not automatically read SIM call logs or record calls. Existing deployments require the current server files and `online-crm/docs/CALL_REPORTS_SETUP.sql`.

## Integrations

Facebook Lead Ads, ad-referred WhatsApp enquiries, supported portal email formats and authenticated portal webhooks use configured accounts. External portal delivery requires provider activation and compatible payload mapping.

Run tests only against isolated test databases. Review maintenance/reset SQL before use; never run reset scripts on live data as part of a normal deployment.
