# Database documentation

## Current status

No database tables, migrations, seeds, or production schema have been designed. `database/metro_kitchen_db.sql` is intentionally comment-only. Do not import it expecting a working application database.

The application exposes one lazy PDO connection factory, `get_pdo_connection()`. It uses MySQL with `utf8mb4`, exception error reporting, associative result fetching, and native prepared statements. The connection is not opened until a caller requests it.

## Environment configuration

Provide database settings to Apache/PHP through environment variables:

| Variable | Required | Default |
|---|---:|---|
| `DB_USER` | Yes | None |
| `DB_PASS` | No | Empty string |
| `DB_HOST` | No | `127.0.0.1` |
| `DB_NAME` | No | `metro_kitchen_db` |

Use an appropriately restricted MySQL account. Never place passwords in PHP source or commit local credential files. `APP_BASE_URL` optionally overrides the default local URL path.

## Schema design constraints for the next phase

- Do not mix B2C retail and B2B business-partner identities, order workflows, or pricing rules.
- Model raw materials and finished products as separate concepts with separately governed stock and purchasing/catalog behavior.
- Establish approved entities, relationships, constraints, indexes, retention, and audit requirements before writing migrations or seeds.
- Use versioned migrations for schema changes and explicit seed data for development-only fixtures.
- Parameterize values with PDO prepared statements; validate and authorize all writes in application code.
- Decide transaction boundaries for multi-record order, inventory, and payment operations before implementation.

No entities or columns are specified here because the project is currently at the architecture-foundation stage.
