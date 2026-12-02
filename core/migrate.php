<?php
declare(strict_types=1);

/**
 * Lightweight automatic database migrations.
 * Runs once per version bump; safe to run repeatedly (every step checks before altering).
 */
const DB_VERSION = 16;

function column_exists(string $table, string $column): bool
{
    return (bool)db_val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
}

function run_migrations(): void
{
    $current = (int)(db_val("SELECT v FROM settings WHERE k = 'db_version'") ?? 1);
    if ($current >= DB_VERSION) return;

    if ($current < 2) {
        $add = [
            ['employees', 'custom', 'LONGTEXT NULL'],
            ['users', 'totp_secret', 'VARCHAR(255) NULL'],
            ['users', 'totp_recovery', 'TEXT NULL'],
            ['users', 'failed_logins', 'INT UNSIGNED NOT NULL DEFAULT 0'],
            ['users', 'locked_until', 'DATETIME NULL'],
            ['users', 'session_version', 'INT UNSIGNED NOT NULL DEFAULT 1'],
            ['activity', 'ip', 'VARCHAR(64) NULL'],
            ['verifications', 'country', 'CHAR(2) NULL'],
        ];
        foreach ($add as [$t, $c, $def]) {
            if (!column_exists($t, $c)) db()->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def");
        }
    }
    if ($current < 3) {
        $add = [
            ['companies', 'country', "CHAR(2) NOT NULL DEFAULT 'US'"],
            ['companies', 'currency', "CHAR(3) NOT NULL DEFAULT 'USD'"],
            ['companies', 'labels', 'LONGTEXT NULL'],
            ['companies', 'plan', "VARCHAR(20) NOT NULL DEFAULT 'free'"],
            ['companies', 'plan_status', 'VARCHAR(20) NULL'],
            ['companies', 'plan_renews_at', 'DATETIME NULL'],
            ['companies', 'plan_cancel_at_end', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['companies', 'polar_customer_id', 'VARCHAR(64) NULL'],
            ['companies', 'polar_subscription_id', 'VARCHAR(64) NULL'],
        ];
        foreach ($add as [$t, $c, $def]) {
            if (!column_exists($t, $c)) db()->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def");
        }
        db()->exec("CREATE TABLE IF NOT EXISTS billing_events (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            event_id VARCHAR(100) NOT NULL,
            type VARCHAR(60) NOT NULL,
            company_id INT UNSIGNED NULL,
            payload LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_billing_event (event_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Default plans (editable in Admin → Billing & plans)
        if (!db_val("SELECT 1 FROM settings WHERE k = 'plans'")) {
            db_exec("INSERT INTO settings (k, v) VALUES ('plans', ?)", [json_encode(default_plans())]);
        }
    }
    if ($current < 4) {
        if (!column_exists('companies', 'automation')) db()->exec('ALTER TABLE `companies` ADD COLUMN `automation` LONGTEXT NULL');
        db()->exec("CREATE TABLE IF NOT EXISTS smart_usage (
            company_id INT UNSIGNED NOT NULL,
            ym CHAR(7) NOT NULL,
            used INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (company_id, ym)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS chat_sessions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            token CHAR(40) NOT NULL,
            user_id INT UNSIGNED NULL,
            visitor_name VARCHAR(120) NULL,
            visitor_email VARCHAR(190) NULL,
            page VARCHAR(255) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'bot',
            lang VARCHAR(5) NOT NULL DEFAULT 'en',
            ip VARCHAR(64) NULL,
            country CHAR(2) NULL,
            unread_admin INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_chat_token (token),
            KEY idx_chat_status (status, updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS chat_messages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            sender VARCHAR(10) NOT NULL,
            body TEXT NOT NULL,
            kb_id INT UNSIGNED NULL,
            unanswered TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            KEY idx_msg_session (session_id, id),
            KEY idx_msg_unanswered (unanswered)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS kb_entries (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            question VARCHAR(255) NOT NULL,
            answer TEXT NOT NULL,
            keywords VARCHAR(500) NULL,
            lang VARCHAR(5) NOT NULL DEFAULT 'en',
            link VARCHAR(255) NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!(int)db_val('SELECT COUNT(*) FROM kb_entries')) seed_knowledge_base();
        foreach (['chat_enabled' => '1', 'chat_greeting' => "Hi! I'm the PaySlip.tech assistant. Ask me anything about payroll, payslips, verification or pricing."] as $k => $v) {
            if (db_val('SELECT 1 FROM settings WHERE k = ?', [$k]) === null) db_exec('INSERT INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
        }
    }
    if ($current < 5) {
        db()->exec("CREATE TABLE IF NOT EXISTS posts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(160) NOT NULL,
            lang VARCHAR(5) NOT NULL DEFAULT 'en',
            title VARCHAR(200) NOT NULL,
            excerpt VARCHAR(400) NULL,
            body LONGTEXT NOT NULL,
            faq LONGTEXT NULL,
            cover VARCHAR(255) NULL,
            meta_title VARCHAR(200) NULL,
            meta_description VARCHAR(300) NULL,
            keyword VARCHAR(120) NULL,
            category VARCHAR(80) NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'draft',
            author_id INT UNSIGNED NULL,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            published_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_post_slug (slug),
            KEY idx_post_pub (status, published_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!(int)db_val('SELECT COUNT(*) FROM posts')) seed_blog_posts();
    }
    if ($current < 6) {
        // Paid plans are live: drop "beta" wording from stored chatbot answers
        db_exec("UPDATE kb_entries SET answer = REPLACE(answer, 'It is free during the beta.', 'It is free and needs no key.') WHERE answer LIKE '%during the beta%'");
    }
    if ($current < 7) {
        // v1.5: team roles, payroll approval, loans, leave, verified documents, proof packs
        $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        if (!column_exists('users', 'company_role')) db()->exec("ALTER TABLE users ADD company_role VARCHAR(12) NULL AFTER company_id");
        db_exec("UPDATE users SET company_role = 'owner' WHERE role = 'employer' AND company_role IS NULL");
        if (!column_exists('payroll_runs', 'submitted_at')) db()->exec("ALTER TABLE payroll_runs ADD submitted_at DATETIME NULL, ADD submitted_by INT UNSIGNED NULL, ADD approved_by INT UNSIGNED NULL");
        if (!column_exists('companies', 'weekend')) db()->exec("ALTER TABLE companies ADD weekend VARCHAR(20) NULL");
        if (!column_exists('companies', 'domain')) db()->exec("ALTER TABLE companies ADD domain VARCHAR(190) NULL, ADD domain_verified_at DATETIME NULL, ADD business_verified_at DATETIME NULL");
        if (!column_exists('verifications', 'document_id')) db()->exec("ALTER TABLE verifications ADD document_id INT UNSIGNED NULL AFTER payslip_id");
        db()->exec("CREATE TABLE IF NOT EXISTS loans (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            title VARCHAR(120) NOT NULL,
            principal DECIMAL(14,2) NOT NULL,
            installment DECIMAL(14,2) NOT NULL,
            start_period CHAR(7) NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'active',
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            closed_at DATETIME NULL,
            KEY idx_loan_emp (company_id, employee_id, status)
        )$T");
        db()->exec("CREATE TABLE IF NOT EXISTS loan_payments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            loan_id INT UNSIGNED NOT NULL,
            payslip_id INT UNSIGNED NOT NULL,
            period CHAR(7) NOT NULL,
            amount DECIMAL(14,2) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_loan_slip (loan_id, payslip_id)
        )$T");
        db()->exec("CREATE TABLE IF NOT EXISTS leave_types (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            name VARCHAR(60) NOT NULL,
            days_per_year DECIMAL(5,1) NOT NULL DEFAULT 0,
            paid TINYINT(1) NOT NULL DEFAULT 1,
            active TINYINT(1) NOT NULL DEFAULT 1,
            KEY idx_lt_co (company_id)
        )$T");
        db()->exec("CREATE TABLE IF NOT EXISTS leave_requests (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            type_id INT UNSIGNED NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            days DECIMAL(5,1) NOT NULL,
            reason VARCHAR(300) NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            requested_by INT UNSIGNED NULL,
            decided_by INT UNSIGNED NULL,
            decided_at DATETIME NULL,
            decision_note VARCHAR(200) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_lr_co (company_id, status),
            KEY idx_lr_emp (employee_id, start_date)
        )$T");
        db()->exec("CREATE TABLE IF NOT EXISTS documents (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            type VARCHAR(30) NOT NULL,
            code VARCHAR(20) NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'requested',
            addressed_to VARCHAR(200) NULL,
            purpose VARCHAR(200) NULL,
            year SMALLINT UNSIGNED NULL,
            snapshot LONGTEXT NULL,
            hash CHAR(64) NULL,
            requested_by INT UNSIGNED NULL,
            issued_by INT UNSIGNED NULL,
            issued_at DATETIME NULL,
            revoked_at DATETIME NULL,
            revoke_reason VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_doc_code (code),
            KEY idx_doc_co (company_id, status),
            KEY idx_doc_emp (employee_id)
        )$T");
        db()->exec("CREATE TABLE IF NOT EXISTS shares (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            token_enc VARCHAR(255) NOT NULL,
            label VARCHAR(120) NULL,
            items LONGTEXT NOT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            revoked_at DATETIME NULL,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            last_viewed_at DATETIME NULL,
            UNIQUE KEY uq_share_tok (token_hash),
            KEY idx_share_emp (employee_id)
        )$T");
        $kb = [
            ['Can I get a salary certificate or employment letter?', 'Yes. Employees request an employment letter or salary certificate from My documents, and the employer issues it in one click. Each one has a QR code and a DC- code that banks and embassies can verify, just like a payslip. Employees can also create a yearly income statement instantly.', 'salary certificate, employment letter, experience, noc, visa letter, income statement, document', '/verify'],
            ['How do I share proof of income with a bank or embassy?', 'Open Proof of income in the employee portal, choose the last 3, 6 or 12 months and how long the link should work, then send the link. The bank sees every payslip checked live. You can show full amounts, only confirm that net pay is above an amount, or hide amounts. You can switch the link off at any time.', 'proof of income, bank statement, loan, share payslips, link, landlord, embassy', '/verify'],
            ['Can HR and the accountant have their own logins?', 'Yes. On Starter and Business plans the owner can invite an HR manager and an accountant from Team. HR prepares payroll and submits it, the accountant approves and issues the payslips. Each person has their own sign-in.', 'team, roles, hr, accountant, approval, users, multiple logins', '/#pricing'],
            ['Does PaySlip handle leave and salary advances?', 'Yes. Employees request leave from their portal and HR approves it. Approved unpaid leave is deducted in that month automatically. Salary advances and loans are added once with a monthly instalment that PaySlip deducts until it is repaid.', 'leave, attendance, holiday, absence, advance, loan, instalment, kisti', '/#features'],
            ['How do I know the employer on a payslip is real?', 'The verification page shows an About this employer panel: whether the company proved it owns its web domain, whether PaySlip.tech checked its business documents, and how many months of payroll it has issued. New employers are clearly marked so you can take extra care.', 'fake company, real employer, trust, verified employer, domain, scam', '/verify'],
        ];
        foreach ($kb as [$q, $a, $k, $l]) {
            if (!db_val('SELECT 1 FROM kb_entries WHERE question = ?', [$q])) db_insert('kb_entries', ['question' => $q, 'answer' => $a, 'keywords' => $k, 'lang' => 'en', 'link' => $l, 'hits' => 0, 'active' => 1, 'created_at' => now()]);
        }
    }
    if ($current < 8) {
        // v1.6: increments, company seal & signature, reminders
        $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        if (!column_exists('companies', 'signature_img')) db()->exec("ALTER TABLE companies ADD signature_img VARCHAR(120) NULL, ADD stamp_img VARCHAR(120) NULL");
        db()->exec("CREATE TABLE IF NOT EXISTS salary_changes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            effective_period CHAR(7) NOT NULL,
            old_salary TEXT NOT NULL,
            new_salary TEXT NOT NULL,
            new_designation VARCHAR(190) NULL,
            reason VARCHAR(255) NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'applied',
            document_id INT UNSIGNED NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            applied_at DATETIME NULL,
            KEY idx_sc_emp (employee_id, effective_period),
            KEY idx_sc_pending (company_id, status)
        )$T");
    }
    if ($current < 9) {
        // v1.8.1: show the new plan features on the pricing table (names, prices and limits you set are kept)
        $saved = json_decode((string)setting('plans', ''), true);
        if (is_array($saved) && $saved) {
            foreach (default_plans() as $k => $d) if (isset($saved[$k])) { $saved[$k]['features'] = $d['features']; $saved[$k]['team'] = $saved[$k]['team'] ?? $d['team']; }
            db_exec("REPLACE INTO settings (k, v) VALUES ('plans', ?)", [json_encode($saved, JSON_UNESCAPED_UNICODE)]);
        }
        if (!function_exists('enrich_demo')) require_once APP . '/seed.php';
        try { enrich_demo(); } catch (Throwable $e) { error_log('enrich_demo: ' . $e->getMessage()); }
    }
    if ($current < 10) {
        // v2.0: first-party, cookieless analytics (no raw IPs stored)
        $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        db()->exec("CREATE TABLE IF NOT EXISTS analytics_hits (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ts DATETIME NOT NULL,
            last_seen DATETIME NOT NULL,
            day DATE NOT NULL,
            kind VARCHAR(10) NOT NULL DEFAULT 'pageview',
            event VARCHAR(60) NULL,
            meta VARCHAR(255) NULL,
            visitor CHAR(16) NOT NULL,
            session CHAR(16) NOT NULL,
            is_new TINYINT(1) NOT NULL DEFAULT 0,
            path VARCHAR(255) NOT NULL,
            title VARCHAR(200) NULL,
            ref_host VARCHAR(120) NULL,
            referrer VARCHAR(255) NULL,
            utm_source VARCHAR(80) NULL,
            utm_medium VARCHAR(80) NULL,
            utm_campaign VARCHAR(80) NULL,
            country CHAR(2) NULL,
            region VARCHAR(80) NULL,
            city VARCHAR(80) NULL,
            device VARCHAR(10) NULL,
            browser VARCHAR(30) NULL,
            os VARCHAR(30) NULL,
            lang VARCHAR(12) NULL,
            screen_w SMALLINT UNSIGNED NULL,
            user_id INT UNSIGNED NULL,
            role VARCHAR(12) NULL,
            duration INT UNSIGNED NOT NULL DEFAULT 0,
            scroll TINYINT UNSIGNED NOT NULL DEFAULT 0,
            KEY idx_ah_ts (ts),
            KEY idx_ah_seen (last_seen),
            KEY idx_ah_day (day, kind),
            KEY idx_ah_visitor (visitor, ts),
            KEY idx_ah_session (session)
        )$T");
        db()->exec("CREATE TABLE IF NOT EXISTS analytics_bots (
            day DATE NOT NULL,
            bot VARCHAR(40) NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            last_path VARCHAR(255) NULL,
            last_at DATETIME NULL,
            PRIMARY KEY (day, bot)
        )$T");
    }
    if ($current < 11) {
        // v2.2: company API keys, webhooks, payroll audit settings
        $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        db()->exec("CREATE TABLE IF NOT EXISTS api_keys (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            name VARCHAR(80) NOT NULL,
            prefix VARCHAR(16) NOT NULL,
            key_hash CHAR(64) NOT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            last_used_at DATETIME NULL,
            revoked_at DATETIME NULL,
            UNIQUE KEY uq_api_key (key_hash),
            KEY idx_api_company (company_id)
        )$T");
        db()->exec("CREATE TABLE IF NOT EXISTS webhooks (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            url VARCHAR(500) NOT NULL,
            secret_enc VARCHAR(255) NOT NULL,
            events VARCHAR(255) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            KEY idx_wh_company (company_id)
        )$T");
        db()->exec("CREATE TABLE IF NOT EXISTS webhook_deliveries (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            webhook_id INT UNSIGNED NOT NULL,
            company_id INT UNSIGNED NOT NULL,
            event VARCHAR(40) NOT NULL,
            event_id VARCHAR(40) NOT NULL,
            payload MEDIUMTEXT NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            last_code SMALLINT NULL,
            last_error VARCHAR(255) NULL,
            next_attempt_at DATETIME NOT NULL,
            delivered_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            KEY idx_wd_due (status, next_attempt_at),
            KEY idx_wd_company (company_id, id)
        )$T");
        if (!column_exists('companies', 'audit_ai')) db()->exec('ALTER TABLE `companies` ADD COLUMN `audit_ai` TEXT NULL');
    }
    if ($current < 12) {
        // v2.3: key scopes, lender watches, messaging and accounting settings
        $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        if (!column_exists('api_keys', 'scope')) db()->exec("ALTER TABLE `api_keys` ADD COLUMN `scope` VARCHAR(10) NOT NULL DEFAULT 'read'");
        db()->exec("CREATE TABLE IF NOT EXISTS watches (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(20) NOT NULL,
            url VARCHAR(500) NOT NULL,
            secret_enc VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_watch_code (code)
        )$T");
        db()->exec('ALTER TABLE `webhook_deliveries` MODIFY `webhook_id` INT NOT NULL');
        if (!column_exists('companies', 'messaging')) db()->exec('ALTER TABLE `companies` ADD COLUMN `messaging` TEXT NULL');
        if (!column_exists('companies', 'acct_map')) db()->exec('ALTER TABLE `companies` ADD COLUMN `acct_map` TEXT NULL');
    }
    if ($current < 13) {
        // English only, generic mobile money: fold regional wallet names into one method, drop non-English content
        db()->exec("UPDATE employees SET payment_method = 'wallet' WHERE payment_method IN ('bkash', 'nagad', 'rocket')");
        db()->exec("UPDATE companies SET payslip_lang = 'en'");
        db()->exec("UPDATE users SET lang = 'en'");
        db()->exec("DELETE FROM kb_entries WHERE lang <> 'en'");
        db()->exec("DELETE FROM posts WHERE lang <> 'en'");
        db()->exec("UPDATE kb_entries SET answer = REPLACE(answer, ' bKash and Nagad are not supported yet. Most Bangladeshi bank debit cards with international payments switched on work.', '') WHERE answer LIKE '%bKash%'");
        db()->exec("DELETE FROM settings WHERE k LIKE 'seo\\_%\\_bn'");
        db()->exec("DELETE FROM settings WHERE k = 'seo_default_description_bn'");
    }
    if ($current < 14) {
        // Refresh plan feature lists saved before the English-only change (names, prices and limits you set are kept)
        $saved = json_decode((string)setting('plans', ''), true);
        if (is_array($saved) && $saved) {
            foreach (default_plans() as $k => $d) if (isset($saved[$k])) $saved[$k]['features'] = $d['features'];
            db_exec("REPLACE INTO settings (k, v) VALUES ('plans', ?)", [json_encode($saved, JSON_UNESCAPED_UNICODE)]);
        }
    }
    if ($current < 15) {
        // Replace the old demo company with the international one. Only the company that owns the demo login and is labelled (Demo).
        $demo = db_one("SELECT id, company_id FROM users WHERE email = 'demo@payslip.tech' AND role = 'employer'");
        $dname = $demo && $demo['company_id'] ? (string)db_val('SELECT name FROM companies WHERE id = ?', [$demo['company_id']]) : '';
        if ($dname !== '' && strpos($dname, '(Demo)') !== false && strpos($dname, 'Brightline') === false) {
            if (!function_exists('company_erase')) require_once APP . '/controllers/privacy.php';
            try {
                foreach (['api_keys', 'webhooks', 'watches'] as $t) { try { db_exec("DELETE FROM $t WHERE company_id = ?", [$demo['company_id']]); } catch (Throwable $e) {} }
                company_erase((int)$demo['company_id']);
                if (!function_exists('enrich_demo')) require_once APP . '/seed.php';
                seed_demo();
                enrich_demo();
            } catch (Throwable $e) {
                error_log('demo reseed: ' . $e->getMessage());
                try { if (db()->inTransaction()) db()->rollBack(); } catch (Throwable $e2) {}
            }
        }
    }
    if ($current < 16) {
        // Fill the demo company's leave, loans, letters and salary history if they are missing (safe to repeat)
        if (!function_exists('enrich_demo')) require_once APP . '/seed.php';
        try { enrich_demo(); } catch (Throwable $e) { error_log('enrich_demo: ' . $e->getMessage()); }
    }
    db_exec("REPLACE INTO settings (k, v) VALUES ('db_version', ?)", [(string)DB_VERSION]);
}
