<p align="center"><img src="docs/og.png" alt="PaySlip.tech: payslips anyone can verify in seconds" width="820"></p>

<h1 align="center">PaySlip.tech</h1>

<p align="center"><b>Payroll for small teams, with payslips anyone can verify in seconds.</b><br>
Run payroll, issue QR-signed payslips in 20 currencies, and let banks, landlords and embassies check them for free.</p>

<p align="center">
  <a href="https://payslip.tech">Live site</a> ·
  <a href="https://payslip.tech/demo">One-click demo</a> ·
  <a href="https://payslip.tech/verify">Verify a payslip</a> ·
  <a href="https://payslip.tech/developers">Verification API</a> ·
  <a href="https://payslip.tech/blog">Guides</a>
</p>

<p align="center">
  <a href="https://github.com/bashir-hasan/payslip-tech/actions"><img src="https://github.com/bashir-hasan/payslip-tech/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777bb4" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/version-2.2.0-0b7a70" alt="Version 2.2.0">
  <a href="ROADMAP.md"><img src="https://img.shields.io/badge/roadmap-public-blue" alt="Roadmap"></a>
</p>

---

## The problem

A payslip is the most common proof of income, and anyone can edit one in minutes. Small businesses make payslips in Word or Excel, so lenders, landlords and embassies fall back on bank statements and phone calls to confirm a salary. Honest employees wait days, and employers' names end up on edited copies.

## The solution

Every payslip issued on PaySlip.tech carries a unique code, a QR code and an HMAC-SHA256 signature over its contents. Anyone can scan it or enter the code at [payslip.tech/verify](https://payslip.tech/verify) and see the payslip exactly as the employer issued it, for free and without an account.

| Result | Meaning |
|---|---|
| **Genuine** | Issued by the employer and unchanged |
| **Revoked** | Cancelled by the employer, usually replaced by a corrected payslip |
| **Altered** | The data no longer matches its signature |
| **Not found** | No payslip has that code |

## Features

**Employers**
- Monthly payroll with bonuses, overtime, advances, loans and unpaid days
- Payslips in 20 currencies, with local terms (payslip, pay stub, salary slip)
- **Verified letters and certificates**: employment letters, salary certificates and yearly income statements with their own QR code, verified like payslips
- **Proof of income links**: employees send a bank or embassy one link with several months of payslips checked live, choosing to show full amounts, only "net pay at least X", or no amounts, with an expiry date and an off switch
- **Employer trust on every check**: verifiers see whether the employer proved it owns its domain, was checked by PaySlip.tech, and how long it has run payroll, so fake companies stand out
- **Team roles and payroll approval**: HR prepares payroll, the accountant or owner approves and issues it, each with their own sign-in
- **Leave and attendance**: leave balances, requests from the employee portal and a monthly attendance sheet; approved unpaid leave flows into payroll
- **Loans and salary advances**: add once with a monthly instalment, deducted automatically until repaid
- **Festival bonus in one click, paste from Excel, checks before issuing**: the monthly payroll chores small offices actually do
- **Bank, mobile-money and Wise payment files, QuickBooks and Xero journals** and **WhatsApp payslip sending**, so salaries reach people without retyping
- **Increments, tax deduction certificates and final settlement statements**, each issued as a verified document
- **Reports and Excel exports**: monthly cost, salary register, department and yearly totals
- **Installable phone app** for employees, with light and dark themes
- **GDPR ready**: cookie consent before any analytics, self-hosted fonts, Data Processing Agreement, data export and account deletion, automatic retention clean-up
- **WCAG 2.2 AA**: skip links, labelled forms, keyboard focus, contrast in light and dark mode; 0 axe-core violations on the main pages
- **AI agent ready**: AGENTS.md, Markdown pages via `Accept: text/markdown`, OpenAPI 3.1, API catalog, an MCP server and an A2A agent for verifying documents
- **Auto payroll**: drafts prepared before pay day, payslips issued and emailed on pay day
- **Smart assistant**: plain-English commands (`Maria bonus 500, Sam 2 unpaid days`), always previewed before anything changes; runs on the server with no external AI API
- **Smart import**: any Excel or CSV staff or salary sheet, columns matched automatically
- Custom fields, company branding, revocation and re-issue, verification log

**Employees**
- Self-service portal with every payslip, PDF download and a plain-language "explain my payslip" view

**Verifiers**
- Free web verification and a JSON API (`GET /api/v1/verify/{CODE}`); bank account numbers are never exposed
- **Bulk verification**: `POST /api/v1/verify/bulk` checks up to 50 codes per request
- **Signed offline verification**: `/v/{CODE}/bundle.json` returns an Ed25519-signed bundle, public keys live at `/.well-known/payslip-keys.json`, and anyone can verify in the browser at `/verify-offline` or with `tools/verify-bundle.php` ([spec](docs/SPEC-offline-verification.md))
- **Lender watch and badge**: `POST /api/v1/watch` sends a signed webhook if a payslip is revoked; `/badge/{CODE}.svg` is an embeddable verified badge
- **Payslip file checker** at `/check`: upload a PDF or a photo of the QR code and the code is found and verified
- **Income API**: lenders read an employee's proof-of-income link as JSON (`GET /api/v1/income/{token}`), limited to what the employee chose to share

**Automation (v2.2)**
- Company API keys (read-only) and signed webhooks: `payroll.finalized`, `payslip.issued`, `payslip.revoked`, `payslip.verified`
- AI payroll review using the company's own OpenAI, Anthropic or Gemini key; only employee codes and amounts are sent
- Accounting journal CSV export for every finalised payroll

**Platform**
- Free plan plus paid plans billed through Polar, with monthly limits per plan
- Live chat with a trainable answer bot, hand-off to a human and WhatsApp
- Blog with an SEO checklist, Article/FAQ schema, sitemap, RSS and `llms.txt` for AI search
- Light and dark themes, fully responsive and English interface

## Screenshots

| | |
|---|---|
| <img src="docs/screenshots/home_light.jpg" alt="Home page"> | <img src="docs/screenshots/home_dark.jpg" alt="Home page in dark mode"> |
| <img src="docs/screenshots/dash_light.jpg" alt="Employer dashboard"> | <img src="docs/screenshots/doc_d.jpg" alt="Payslip with QR code"> |
| <img src="docs/screenshots/verify_d.jpg" alt="Verification result"> | <img src="docs/screenshots/assistant.jpg" alt="Smart assistant"> |
| <img src="docs/screenshots/chat_light.jpg" alt="Live chat bot"> | <img src="docs/screenshots/post_light.jpg" alt="Blog article"> |

## Project

[Roadmap](ROADMAP.md) · [Changelog](CHANGELOG.md) · [Contributing](CONTRIBUTING.md) · [Security policy](SECURITY.md) · [What's new](https://payslip.tech/whats-new)

## Security

- HMAC-SHA256 signature on every payslip; any edit is detected
- CSRF protection on every form, strict Content Security Policy and security headers
- TOTP two-factor login with recovery codes, login lockout, hardened sessions
- Secrets encrypted at rest (AES-256-GCM), uploaded images re-encoded, audit log
- Designed to run behind Cloudflare; real client IPs taken only from Cloudflare ranges

Found a security issue? Please email **contact@payslip.tech** instead of opening a public issue.

## Tech stack

Plain PHP 8.1+ (no framework, no Composer) · MySQL / MariaDB · vanilla JavaScript · runs on ordinary shared hosting (cPanel, LiteSpeed or Apache). Database changes apply automatically on upgrade.

## Self-hosting

See **[INSTALL.md](INSTALL.md)** for installation, upgrades, email (SMTP), cron, Cloudflare, Polar billing and SEO setup.

## Author

Built by **Md Bashir Hasan Saikat**, a web developer in Dhaka, Bangladesh. [payslip.tech](https://payslip.tech) · [bashirhasan.com](https://bashirhasan.com)

## License

Open core. The verification and signing core is **MIT** (`LICENSE`); business modules are **source-available** (`LICENSE-COMMERCIAL.md`). See `LICENSING.md` for the exact file map. This is not legal advice. Third-party components keep their own licenses (see INSTALL.md).
