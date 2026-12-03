# System architecture

## Scope and application layers

The application is a native PHP application served by Apache in XAMPP. Shared configuration and helpers live in `config/` and `includes/`; portal routes are separated under `modules/`; static presentation assets live in `assets/`; MySQL schema work is reserved for `database/`.

The root `index.php` is a portal selector. It does not authenticate users or complete orders. Portal routes currently display explicit scaffold notices.

## Portal boundaries

| Portal | Route root | Intended users | Planned boundary |
|---|---|---|---|
| B2C | `modules/b2c/` | Retail customers | Retail catalog, cart, checkout, customer orders, and profile |
| B2B | `modules/b2b/` | Approved business partners and branches | Business pricing, ordering, payment management, delivery documents, and business profile |
| Admin | `modules/admin/` | Internal staff | Operational management, approvals, reporting, and administration |

B2C and B2B must use separate workflows, prices, and authorization checks. Do not infer business-partner access from a retail customer identity. Admin routes must be protected by authentication and permission checks before any operational data or actions are added. Those controls are not active yet.

## Initial RBAC policy

`includes/permissions.php` contains a provisional capability map and helper functions. Unknown roles, missing users, and unknown permission keys are denied. The `super_admin` role has the wildcard capability; the other roles have separate least-privilege capability lists:

- `admin`: general operations, products, inventory, delivery, documents, user viewing, analytics, and reports.
- `finance_department`: order viewing, payments, documents, analytics, and reports.
- `marketing_admin`: products and analytics.
- `commissary_staff`: inventory, delivery, and document viewing.

The exact business permission matrix requires stakeholder approval. `includes/auth.php` reads an authenticated identity from a server-side session slot, but no code creates or verifies a login session. Never populate that slot from request data. The Admin portal is therefore not a secured or usable administration system yet.

## Inventory separation

Keep raw materials and finished products as separate domain concepts when database design begins:

- **Raw materials:** ingredients, components, purchasing, and warehouse stock.
- **Finished products:** customer-facing catalog items, separate B2C/B2B availability or pricing, and sellable-product data.

Do not treat ingredients/components as sellable finished products or combine their stock and pricing rules.

## Security and integration rules

- Use the centralized PDO factory in `config/database.php`; use parameterized prepared statements for queries.
- Keep credentials in the Apache/PHP environment, not source files.
- Escape HTML output with `e()` and validate values at the boundary where they enter a workflow.
- Start sessions through `start_secure_session()`. Authentication and authorization must be enforced server-side for every protected route and action.
- Treat the role map as provisional until approved. B2C, B2B, and Admin permission namespaces must remain distinct.
- Do not add portal features, payment processing, or persistence until their business rules are approved.

## Image inventory

The retained source folder `pictures and logo/` remains unchanged. The MKI logo (`mkilogo.jpg`), Top Tokyo Grocers logo (`toptokyologo.png`), and the Bulldog, Kewpie, Kikkoman, Mizkan, Mt. Fuji, and Suntory marks are copied to `assets/images/logos/`. The `hero-banner.jpg` storefront photograph is copied to `assets/images/banners/`. No product photographs were present, so `assets/images/products/` is intentionally empty.

The retained `toptokyologo.png` contains AVIF data and `hero-banner.jpg` contains WebP data despite their extensions. The integrated browser successfully rendered both copied images without renaming them.
