# Changelog

The same list is public at [payslip.tech/whats-new](https://payslip.tech/whats-new). Newest first.

## 2.3.4
- Plan feature lists no longer mention regional wallets.
- Existing installs replace the old demo company with the international Brightline Studio, with leave, loans and letters filled in.
- Upgrades no longer hit a redeclare error when replacing the demo.
- `.cpanel.yml` for cPanel Git deploys (keeps config.php and uploads, sets safe permissions).
- tests, tools, docs, error_log and the deploy file are blocked from the web.
- New English demo video and refreshed screenshots.

## 2.3.0
- Write API with scoped keys (read, write, payroll): create employees, create and finalise payroll runs. REST hooks for Zapier and Make.
- Signed offline verification (Ed25519 bundles, public keys, browser and CLI verifiers) with a public spec.
- Lender watch alerts and an embeddable verified badge.
- Messaging with your own accounts: Twilio WhatsApp/SMS payslip links, Telegram approval, Slack notifications.
- Ask your payroll and HR letter writer on your own AI key. QuickBooks, Xero, Wise and mobile-money export files.
- English only and worldwide defaults (US demo, USD, generic mobile money). Bangla and regional wallet names removed.
- MIT open core plus source-available commercial modules. Test suite and CI.

## 2.2.0
- Bulk verification API (`POST /api/v1/verify/bulk`) with per-request audit trail.
- Payslip file checker: upload a payslip PDF or paste text and we find and verify its code.
- Company API keys, read endpoints, and signed outgoing webhooks.
- Consent-based income API for proof-of-income links.
- Payroll auditor: anomaly checks before finalising, optional AI explanation with your own key.
- Accounting journal CSV export.

## 2.1.0
- Public "What's new" page, version band and demo video on the homepage, sample verify link.

## 2.0.0
- Admin analytics: live visitors, sources, countries, devices, funnel. Cookieless and first-party.

## 1.9.0
- New dashboard with plans and upgrade buttons, compact menu, mobile live chat sheet.
