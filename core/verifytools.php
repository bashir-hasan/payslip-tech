<?php
declare(strict_types=1);

/** Pull payslip / document codes out of any text (codes, verify links, noisy PDF text). */
function extract_codes(string $text, int $max = 25): array
{
    $text = strtoupper($text);
    preg_match_all('/\b((?:PS|DC)-[A-Z0-9]{4}-[A-Z0-9]{4})\b/', $text, $m);
    return array_slice(array_values(array_unique($m[1] ?? [])), 0, $max);
}

/** POST /api/v1/verify/bulk  {"codes":["PS-...","DC-..."],"verifier":"bank"} — up to 50 codes per request. */
function api_verify_bulk(): void
{
    if (!rate_limit('apibulk:' . client_ip(), 30, 3600)) {
        header('Retry-After: 3600');
        problem_out(429, 'Too many requests', 'The limit is 30 bulk requests per hour per IP address.', ['ok' => false, 'error' => 'rate_limited']);
    }
    $body = json_decode((string)file_get_contents('php://input'), true);
    $codes = is_array($body['codes'] ?? null) ? $body['codes'] : [];
    $codes = array_values(array_unique(array_filter(array_map(fn($c) => is_string($c) ? strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $c)) : '', $codes))));
    if (!$codes) problem_out(400, 'No codes', 'Send JSON like {"codes":["PS-XXXX-XXXX"]}.', ['ok' => false]);
    if (count($codes) > 50) problem_out(413, 'Too many codes', 'Send at most 50 codes per request.', ['ok' => false]);
    $v = isset($body['verifier']) && is_string($body['verifier']) && array_key_exists($body['verifier'], verifier_types()) ? $body['verifier'] : null;
    $results = array_map(fn($c) => verify_summary($c, 'api_bulk', $v), $codes);
    $count = ['valid' => 0, 'revoked' => 0, 'tampered' => 0, 'not_found' => 0];
    foreach ($results as $r) $count[$r['result']] = ($count[$r['result']] ?? 0) + 1;
    json_out(['ok' => true, 'checked_at' => date('c'), 'count' => count($results), 'summary' => $count, 'results' => $results]);
}

/** Read text from an uploaded payslip (PDF via pdftotext when the host has it, or a text file). */
function checker_read_upload(array $f): array
{
    if (($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) return ['', 'Upload failed. Try again.'];
    if ((int)$f['size'] > 5 * 1024 * 1024) return ['', 'File is too large (5 MB maximum).'];
    $head = (string)file_get_contents((string)$f['tmp_name'], false, null, 0, 8);
    if (str_starts_with($head, '%PDF')) {
        $bin = null;
        foreach (['/usr/bin/pdftotext', '/usr/local/bin/pdftotext'] as $p) if (is_executable($p)) { $bin = $p; break; }
        if ($bin && function_exists('proc_open')) {
            $cmd = [$bin, '-q', '-l', '5', (string)$f['tmp_name'], '-'];
            $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (is_resource($proc)) {
                $out = (string)stream_get_contents($pipes[1]);
                fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
                return [$out, ''];
            }
        }
        // Fallback: look for the code or verify link in the PDF's plain bytes (works for PDFs that keep text uncompressed)
        return [(string)file_get_contents((string)$f['tmp_name']), ''];
    }
    if (preg_match('/^(?:\x89PNG|\xFF\xD8\xFF|GIF8|RIFF)/', $head)) return ['', 'IMAGE'];
    return [(string)file_get_contents((string)$f['tmp_name'], false, null, 0, 300000), ''];
}

function public_check_form(): void
{
    render('public/check', [
        'title' => t('Check a payslip file'),
        'seo_page' => 'check',
        'description' => t('Upload a payslip PDF or paste its text. We find the verification code and check it against what the employer issued. Free, no account.'),
        'results' => null, 'note' => '',
    ]);
}

function public_check_submit(): void
{
    if (!rate_limit('check:' . client_ip(), 40, 3600)) {
        http_response_code(429);
        render('public/error', ['code' => 429, 'title' => t('Too many checks'), 'message' => t('Please wait a while before verifying more payslips.')], 'public');
        return;
    }
    $text = (string)input('text');
    $note = '';
    if (!empty($_FILES['file']['name'])) {
        [$t2, $err] = checker_read_upload($_FILES['file']);
        if ($err === 'IMAGE') $note = t('This is an image. Photos are read by your browser, so use the camera or image option on this page. If that fails, type the code printed under the QR code.');
        elseif ($err !== '') $note = $err;
        else $text .= "\n" . $t2;
    }
    $codes = extract_codes($text);
    $results = null;
    if ($codes) {
        $v = (string)input('verifier_type');
        $results = array_map(fn($c) => verify_summary($c, 'file_check', array_key_exists($v, verifier_types()) ? $v : null), $codes);
    } elseif ($note === '') {
        $note = t('No PaySlip.tech code found. If this payslip was not issued through PaySlip.tech, it cannot be verified here. Ask the employer for the code printed under the QR code.');
    }
    render('public/check', [
        'title' => t('Check a payslip file'), 'seo_page' => 'check', 'description' => '', 'results' => $results, 'note' => $note, 'noindex' => true,
    ]);
}
