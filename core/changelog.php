<?php
// Public changelog shown at /whats-new. Newest first. [version, date, title, items[]]
function changelog(): array
{
    return [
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
