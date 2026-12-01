<?php
declare(strict_types=1);

/**
 * AI tools that run on the company's OWN AI key (set under Developers): ask questions about payroll,
 * draft HR letters. Employee names never leave the server: the model sees codes (E1, E2 …) and placeholders.
 * Plus accounting / payout CSV exports (QuickBooks Online, Xero, Wise batch, mobile-money batch).
 */

/** Compact payroll facts for the last months, keyed by anonymous codes. Returns [data, code => name]. */
function ask_dataset(array $c): array
{
    $runs = db_all("SELECT id, period FROM payroll_runs WHERE company_id = ? AND status = 'finalized' ORDER BY period DESC LIMIT 12", [$c['id']]);
    $emps = db_all("SELECT id, name, designation, department, join_date, status FROM employees WHERE company_id = ? ORDER BY id LIMIT 300", [$c['id']]);
    $codes = [];
    $names = [];
    $people = [];
    foreach ($emps as $i => $e) {
        $k = 'E' . ($i + 1);
        $codes[(int)$e['id']] = $k;
        $names[$k] = $e['name'];
        $people[] = ['code' => $k, 'title' => $e['designation'], 'department' => $e['department'], 'joined' => $e['join_date'], 'status' => $e['status']];
    }
    $months = [];
    foreach ($runs as $r) {
        $rows = [];
        foreach (db_all("SELECT employee_id, gross, total_deductions, net FROM payslips WHERE run_id = ? AND status <> 'revoked'", [$r['id']]) as $p) {
            $rows[] = ['e' => $codes[(int)$p['employee_id']] ?? '?', 'gross' => (float)$p['gross'], 'deductions' => (float)$p['total_deductions'], 'net' => (float)$p['net']];
        }
        $months[] = ['period' => $r['period'], 'payslips' => $rows];
    }
    return [['currency' => $c['currency'], 'employees' => $people, 'months' => $months], $names];
}

/** Replaces codes in the answer with real names and returns safe HTML (bold, bullets, paragraphs only). */
function ask_render(string $text, array $names): string
{
    $text = preg_replace_callback('/\bE-?(\d{1,3})\b/', fn($m) => $names['E' . $m[1]] ?? $m[0], $text);
    $h = e($text);
    $h = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $h);
    $out = [];
    $list = false;
    foreach (preg_split('/\R/', $h) as $line) {
        if (preg_match('/^\s*[-*•]\s+(.*)$/', $line, $m)) { if (!$list) { $out[] = '<ul>'; $list = true; } $out[] = '<li>' . $m[1] . '</li>'; continue; }
        if ($list) { $out[] = '</ul>'; $list = false; }
        if (trim($line) !== '') $out[] = '<p>' . $line . '</p>';
    }
    if ($list) $out[] = '</ul>';
    return implode("\n", $out);
}

function emp_ask(): void
{
    $c = my_company();
    $cfg = ai_settings($c);
    $res = $_SESSION['_ask'] ?? null;
    unset($_SESSION['_ask']);
    render('app/ask', ['title' => t('Ask your payroll'), 'nav' => 'ask', 'c' => $c, 'ai' => $cfg, 'res' => $res, 'employees' => db_all("SELECT id, name FROM employees WHERE company_id = ? AND status = 'active' ORDER BY name LIMIT 300", [$c['id']])], 'app');
}

function emp_ask_submit(): void
{
    $c = my_company();
    $cfg = ai_settings($c);
    if (!$cfg) { flash('error', t('Add your own AI key first, under Developers.')); redirect('/app/ask'); }
    if (!rate_limit('ask:' . $c['id'], 40, 3600)) { flash('error', t('Too many questions this hour. Try again later.')); redirect('/app/ask'); }
    $q = trim(mb_substr((string)input('question'), 0, 400));
    if ($q === '') redirect('/app/ask');
    [$data, $names] = ask_dataset($c);
    $system = 'You answer questions about a small company\'s payroll using ONLY the JSON data given. Employees appear as codes like E1. Refer to people by code. Do the arithmetic carefully and state the period and currency. If the data cannot answer the question, say so plainly. Be brief: a short answer first, then at most five bullet points of detail. Never invent numbers.';
    [$text, $err] = ai_complete($cfg, $system, "DATA:\n" . json_encode($data) . "\n\nQUESTION: " . $q);
    $_SESSION['_ask'] = ['q' => $q, 'html' => $err ? '' : ask_render($text, $names), 'error' => $err, 'kind' => 'answer'];
    redirect('/app/ask');
}

function letter_kinds(): array
{
    return ['reference' => 'Reference letter', 'experience' => 'Experience letter', 'offer' => 'Job offer letter', 'promotion' => 'Promotion announcement', 'warning' => 'Written warning', 'termination' => 'Termination notice', 'appreciation' => 'Appreciation letter'];
}

function emp_ask_letter(): void
{
    $c = my_company();
    $cfg = ai_settings($c);
    if (!$cfg) { flash('error', t('Add your own AI key first, under Developers.')); redirect('/app/ask'); }
    if (!rate_limit('letter:' . $c['id'], 30, 3600)) { flash('error', t('Too many letters this hour. Try again later.')); redirect('/app/ask'); }
    $kind = (string)input('kind');
    if (!isset(letter_kinds()[$kind])) redirect('/app/ask');
    $e = db_one('SELECT * FROM employees WHERE id = ? AND company_id = ?', [(int)input('employee_id'), $c['id']]);
    if (!$e) { flash('error', t('Choose an employee.')); redirect('/app/ask'); }
    $notes = trim(mb_substr((string)input('notes'), 0, 600));
    $system = 'You write short, professional HR letters in plain business English. Use the placeholders exactly as given: [EMPLOYEE], [COMPANY], [SIGNATORY], [TITLE_OF_SIGNATORY], [DATE]. Never invent facts, salaries or dates that are not in the input. Keep it under 250 words. Output only the letter text.';
    $user = sprintf("Letter type: %s\nJob title: %s\nDepartment: %s\nStart date: %s\nNotes from the manager: %s", letter_kinds()[$kind], $e['designation'], $e['department'], $e['join_date'], $notes !== '' ? $notes : 'none');
    [$text, $err] = ai_complete($cfg, $system, $user);
    if (!$err) $text = strtr($text, ['[EMPLOYEE]' => $e['name'], '[COMPANY]' => $c['name'], '[SIGNATORY]' => (string)($c['signatory_name'] ?? ''), '[TITLE_OF_SIGNATORY]' => (string)($c['signatory_title'] ?? ''), '[DATE]' => date('j F Y')]);
    $_SESSION['_ask'] = ['q' => letter_kinds()[$kind] . ' for ' . $e['name'], 'letter' => $err ? '' : $text, 'error' => $err, 'kind' => 'letter'];
    redirect('/app/ask#letter');
}

/* ---------------- Exports: accounting and payouts ---------------- */

function acct_map(array $c): array
{
    $m = json_decode((string)($c['acct_map'] ?? ''), true);
    return is_array($m) ? $m : [];
}

function emp_acct_save(): void
{
    $c = my_company();
    if (is_demo_company($c)) { flash('info', t('Not available in the demo account.')); redirect('/app/developers#accounting'); }
    $m = [];
    foreach (['expense', 'payable', 'deductions'] as $k) $m[$k] = mb_substr(trim((string)input('acct_' . $k)), 0, 80);
    $m['tax_rate'] = mb_substr(trim((string)input('acct_tax_rate')), 0, 40);
    db_update('companies', ['acct_map' => json_encode($m)], 'id = ?', [$c['id']]);
    flash('success', t('Saved.'));
    redirect('/app/developers#accounting');
}

/** Totals of a finalised run: earnings, deductions by line and net. */
function run_totals(array $run): array
{
    $earn = []; $ded = []; $net = 0.0;
    foreach (db_all("SELECT breakdown, net FROM payslips WHERE run_id = ? AND status IN ('issued','revoked')", [$run['id']]) as $p) {
        $b = json_decode((string)$p['breakdown'], true) ?: [];
        foreach ($b['earnings'] ?? [] as $k => $v) $earn[$k] = ($earn[$k] ?? 0) + (float)$v;
        foreach ($b['deductions'] ?? [] as $k => $v) $ded[$k] = ($ded[$k] ?? 0) + (float)$v;
        $net += (float)$p['net'];
    }
    return [$earn, $ded, $net];
}

function emp_run_export_fmt(string $id, string $fmt): void
{
    $c = my_company();
    $run = db_one("SELECT * FROM payroll_runs WHERE id = ? AND company_id = ? AND status = 'finalized'", [(int)$id, $c['id']]);
    if (!$run) abort(404);
    $f = fn($v) => number_format(round((float)$v, 2), 2, '.', '');
    $safe = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v;
    $date = $run['pay_date'] ?: date('Y-m-t', strtotime($run['period'] . '-01'));
    $cur = $c['currency'];
    $out = null;
    $open = function (string $file) use (&$out) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        $out = fopen('php://output', 'w');
    };
    if ($fmt === 'quickbooks' || $fmt === 'xero') {
        [$earn, $ded, $net] = run_totals($run);
        $am = acct_map($c);
        $lbl = company_labels($c);
        $nm = fn($k) => (string)($lbl[$k] ?? ucfirst(str_replace('_', ' ', (string)$k)));
        $exp = ($am['expense'] ?? '') !== '' ? $am['expense'] : 'Salaries and wages';
        $pay = ($am['payable'] ?? '') !== '' ? $am['payable'] : 'Net salaries payable';
        $dedAcct = ($am['deductions'] ?? '') !== '' ? $am['deductions'] : 'Payroll liabilities';
        $lines = []; // [account, signed amount (debit +, credit -), description]
        $gross = array_sum($earn);
        $lines[] = [$exp, $gross, 'Gross pay'];
        foreach ($ded as $k => $v) if (round($v, 2) != 0) $lines[] = [$dedAcct, -$v, $nm($k)];
        $lines[] = [$pay, -$net, 'Net pay'];
        $diff = round(array_sum(array_column($lines, 1)), 2);
        if (abs($diff) >= 0.01) $lines[] = [$exp, -$diff, 'Rounding'];
        $narr = 'Payroll ' . $run['period'] . ' ' . $c['name'];
        if ($fmt === 'quickbooks') {
            $open('quickbooks-journal-' . $run['period'] . '.csv');
            fputcsv($out, ['JournalNo', 'JournalDate', 'AccountName', 'Debits', 'Credits', 'Description', 'Name', 'Currency']);
            foreach ($lines as [$a, $v, $d]) fputcsv($out, ['PAY-' . $run['period'], date('m/d/Y', strtotime($date)), $a, $v > 0 ? $f($v) : '', $v < 0 ? $f(-$v) : '', $d, '', $cur]);
        } else {
            $open('xero-manual-journal-' . $run['period'] . '.csv');
            fputcsv($out, ['*Narration', '*Date', 'Description', '*AccountCode', '*TaxRate', '*Amount']);
            $rate = ($am['tax_rate'] ?? '') !== '' ? $am['tax_rate'] : 'Tax Exempt';
            foreach ($lines as [$a, $v, $d]) fputcsv($out, [$narr, date('d/m/Y', strtotime($date)), $d, $a, $rate, $f($v)]);
        }
    } elseif ($fmt === 'wise' || $fmt === 'mobile') {
        $rows = db_all("SELECT p.net, p.code, e.name, e.email, e.bank_name, e.account_no, e.phone, e.payment_method FROM payslips p JOIN employees e ON e.id = p.employee_id WHERE p.run_id = ? AND p.status <> 'revoked' ORDER BY e.name", [$run['id']]);
        $ref = 'Salary ' . period_label($run['period']);
        if ($fmt === 'wise') {
            $open('wise-batch-' . $run['period'] . '.csv');
            fputcsv($out, ['name', 'recipientEmail', 'paymentReference', 'receiverType', 'amountCurrency', 'amount', 'sourceCurrency', 'targetCurrency', 'accountNumber']);
            foreach ($rows as $r) if ($r['payment_method'] === 'bank') fputcsv($out, array_map($safe, [$r['name'], $r['email'], $ref, 'PERSON', 'target', $f($r['net']), $cur, $cur, $r['account_no']]));
        } else {
            $open('mobile-money-batch-' . $run['period'] . '.csv');
            fputcsv($out, ['Name', 'Mobile number', 'Amount', 'Currency', 'Reference']);
            foreach ($rows as $r) if ($r['payment_method'] === 'wallet') fputcsv($out, array_map($safe, [$r['name'], $r['account_no'] ?: $r['phone'], $f($r['net']), $cur, $ref]));
        }
    } else abort(404);
    log_activity((int)$c['id'], 'Exported ' . $fmt . ' file for ' . $run['period']);
    fclose($out);
    exit;
}
