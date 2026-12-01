# Licensing map

PaySlip.tech is **open core**:

- **MIT** (see `LICENSE`): the parts that make a payslip verifiable and the code a bank, lender or auditor needs to trust. Anyone can use, copy, change and sell them.
- **Commercial, source-available** (see `LICENSE-COMMERCIAL.md`): the business features around it. You can read and self-host them for your own use, but not resell them or run them as a service for others.

A file not listed here follows the folder it sits in. If unsure, ask: contact@payslip.tech.

| Area | Files | License |
|---|---|---|
| Verification core | `core/payroll.php`, `core/verifytools.php`, `core/security.php`, `core/documents.php` | MIT |
| Signing and offline verification | `core/api2.php` (signing, bundle, keys, watch), `tools/`, `assets/js/offline.js`, `docs/SPEC-offline-verification.md` | MIT |
| Foundation | `core/db.php`, `core/helpers.php`, `core/i18n.php`, `core/locale.php`, `core/bootstrap.php`, `core/migrate.php`, `core/schema.sql`, `index.php`, `install.php` | MIT |
| Public verify pages | `core/views/public/verify*`, `core/views/public/check.php`, `core/views/public/offline.php`, `core/views/public/developers.php`, `assets/js/check.js` | MIT |
| Tests and tooling | `tests/`, `.github/` | MIT |
| Billing and plans | `core/billing.php` | Commercial |
| Analytics and admin | `core/analytics.php`, `core/controllers/admin.php`, `core/views/admin/` | Commercial |
| Integrations and webhooks | `core/integrations.php`, `core/agents.php`, REST hooks in `core/api2.php` | Commercial |
| AI tools and audit | `core/audit.php`, `core/ai2.php`, `core/smart.php`, `core/chatbot.php` | Commercial |
| Messaging | `core/msg.php` | Commercial |
| Payroll automation and HR | `core/automation.php`, `core/hr.php`, `core/team.php`, `core/extras.php` | Commercial |
| Marketing, SEO and blog | `core/seo.php`, `core/blog.php`, `core/views/public/home.php`, `core/views/public/blog*`, `assets/media/` | Commercial |
| Employer and employee app | `core/controllers/`, `core/views/app/`, `core/views/me/` (except where listed above) | Commercial |

## Why this split
Trust has to be open: if you can read exactly how a payslip is fingerprinted and signed, you do not have to trust us. The conveniences around it are how the project pays for itself.

## Contributing
Pull requests are welcome on both parts. See `CONTRIBUTING.md`.

*This is a plain-language guide, not legal advice.*
