<?php
// Public changelog shown at /whats-new. Newest first. [version, date, title, items[]]
function changelog(): array
{
    return [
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
