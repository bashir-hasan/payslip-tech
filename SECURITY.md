# Security policy

PaySlip.tech issues payslips that banks, landlords and embassies rely on, so we treat security reports as the highest priority.

## Reporting a vulnerability

Email **contact@payslip.tech** with the subject `SECURITY`. Please do not open a public issue.

Include what you found, how to reproduce it, and the version (shown on [payslip.tech/whats-new](https://payslip.tech/whats-new)).

- We acknowledge reports within 3 days.
- We aim to fix confirmed high-severity issues within 14 days and credit you in the changelog if you wish.
- Please give us reasonable time to fix before disclosing, and do not access other people's data.

## Supported versions

Only the latest release receives security fixes.

## Design notes

- HMAC-SHA256 signature on every payslip and document; any edit is detected.
- CSRF protection, strict Content Security Policy, hardened sessions, optional TOTP two-factor login.
- Secrets encrypted at rest (AES-256-GCM). Bank account numbers are masked and never exposed to verifiers.
