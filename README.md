# Metro Kitchen Innovations Inc. (Top Tokyo Grocers) System

This repository contains the initial architecture and portal-selection foundation for the Metro Kitchen Innovations Inc. system. It uses native PHP, MySQL/PDO, HTML, CSS, and JavaScript with no application framework.

## Local development

Open the project at:

`http://localhost/WebDev/SAD%20SYSTEM%20FOR%20MKI/`

The application expects the project to remain in the configured XAMPP document-root location. Apache should allow the project's `.htaccess` rules. Set `APP_BASE_URL` only if the project is served from a different URL path.

For the URL above to resolve, the active Apache configuration must expose `C:\xamppwebdev\htdocs` as its document root (or map that directory to `/WebDev`). This project does not change Apache configuration outside its authorized directory.

Configure the MySQL connection in the Apache/PHP environment with `DB_USER` and, when needed, `DB_PASS`. Optional `DB_HOST` and `DB_NAME` default to `127.0.0.1` and `metro_kitchen_db`. The PDO connection is created only when `get_pdo_connection()` is called; no database schema or tables have been created.

## Current scope

- The root page links to separate B2C, B2B, and Admin scaffold routes.
- Portal routes are explicit not-implemented notices; they do not represent working workflows.
- No login, user provisioning, business data, or database tables are implemented.
- Admin role permissions are a provisional deny-by-default policy foundation, not an active authentication system.

See [documentation/README.md](documentation/README.md) for the architecture and database notes.
