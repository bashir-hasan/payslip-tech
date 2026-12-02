<?php
// Public changelog shown at /whats-new. Newest first. [version, date, title, items[]]
function changelog(): array
{
    return [
        ['2.3.4', '2026-12-02', 'Plans and demo company updated', [
            'Pricing plans no longer mention regional wallets; features now read Bank & mobile-money payment files.',
            'The demo company is now the international Brightline Studio on existing installs, with leave, loans and letters filled in.',
            'One-click deploys with cPanel Git, and test and tool folders are blocked from the web.',
            'New English demo video and refreshed screenshots.',
        ]],
        ['2.3.0', '2026-12-02', 'Write API, signed offline verification, messaging and open core', [
            'Write API: create and update employees, create and finalise payroll runs with scoped API keys (read, write, payroll).',
            'Zapier and Make friendly: subscribe to events with REST hooks and get sample payloads.',
            'Signed offline verification: every genuine payslip has an Ed25519-signed bundle and a public key set. Verify in the browser or with the command-line tool.',
            'Lender alerts: watch a payslip code and get a signed webhook if it is revoked. Embeddable verified badge.',
            'Messaging with your own accounts: payslip links by WhatsApp or SMS (Twilio), payroll approval from Telegram, Slack notifications.',
            'Ask your payroll and an HR letter writer, using your own AI key. Names never leave your server.',
            'Export files for QuickBooks, Xero, Wise batch payments and mobile money batches.',
            'English only and worldwide: generic mobile-money payments, US demo company, USD default.',
            'MIT open core with source-available commercial modules, plus a test suite and CI.',
        ]],
        ['2.2.0', '2026-12-02', 'Automation: API keys, webhooks, bulk verify and AI review', [
            'Bulk verification API: check up to 50 codes in one request, free for lenders and HR teams.',
            'Check a payslip file: upload a PDF or a photo of the QR code and we find and verify the code.',
            'Company API keys with read-only access to employees, payroll runs and payslips.',
            'Signed webhooks for payroll.finalized, payslip.issued, payslip.revoked and payslip.verified, with automatic retries.',
            'Income API: lenders can read an employee\'s proof-of-income link as JSON, only as much as the employee allows.',
            'AI payroll review with your own OpenAI, Anthropic or Gemini key. Only employee codes and amounts are sent.',
            'More checks before issuing: shared bank accounts and big swings in total pay. Accounting journal CSV export.',
        ]],
        ['2.1.0', '2026-12-02', 'Proof and story on the homepage', [
            'New public "What\'s new" page (this one) so you can see every release.',
            'Homepage band showing the live version and last update date.',
            '84-second product video with voiceover, right on the homepage.',
            'One-click "Verify a sample payslip" from the hero.',
        ]],
        ['2.0.0', '2026-11-27', 'Live analytics for the admin', [
            'Admin → Analytics: live visitors, pages, sources, countries, devices and a signup funnel.',
            'Cookieless, first-party counting. No IP addresses stored, Do Not Track respected.',
            'Search and AI bot crawl tracking.',
            'Google Analytics 4 and Search Console connected.',
        ]],
        ['1.9.0', '2026-11', 'New dashboard and easier upgrades', [
            'Rebuilt dashboard with a getting-started strip and a "Needs attention" list.',
            'Plans and upgrade buttons right on the dashboard, checkout through Polar.',
            'Compact collapsible menu, sticky page actions and a back-to-top button.',
            'Mobile live chat is now a full-screen sheet.',
        ]],
    ];
}
