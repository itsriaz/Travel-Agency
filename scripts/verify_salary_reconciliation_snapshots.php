<?php

declare(strict_types=1);

if (count($argv) !== 4) {
    fwrite(STDERR, "Usage: php scripts/verify_salary_reconciliation_snapshots.php BEFORE.json DRY-RUN.json AFTER.json\n");
    exit(1);
}

$read = static function (string $path): array {
    if (! is_file($path)) {
        throw new RuntimeException('Snapshot file not found: ' . $path);
    }
    return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
};

try {
    $before = $read($argv[1]);
    $plan = $read($argv[2]);
    $after = $read($argv[3]);
    if (($plan['mode'] ?? null) !== 'dry-run') {
        throw new RuntimeException('The middle file must be the dry-run output.');
    }
    foreach (['salary_records_by_branch_currency', 'salary_payments_by_branch_currency'] as $key) {
        if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
            throw new RuntimeException('Salary source totals changed: ' . $key);
        }
    }
    $beforeAccounts = [];
    foreach (($before['salary_treasury_accounts'] ?? []) as $row) {
        $beforeAccounts[(int) $row['id'] . '/' . (string) $row['currency']] = $row;
    }
    $afterAccounts = [];
    foreach (($after['salary_treasury_accounts'] ?? []) as $row) {
        $afterAccounts[(int) $row['id'] . '/' . (string) $row['currency']] = $row;
    }
    if (array_keys($beforeAccounts) !== array_keys($afterAccounts)) {
        throw new RuntimeException('Salary treasury account set changed during reconciliation.');
    }
    foreach ($beforeAccounts as $key => $row) {
        $expectedOut = round((float) ($plan['planned_cash_out_by_treasury_id_currency'][$key] ?? 0), 2);
        $actualOut = round((float) $row['journal_net'] - (float) $afterAccounts[$key]['journal_net'], 2);
        if (abs($expectedOut - $actualOut) > 0.005) {
            throw new RuntimeException(sprintf(
                'Cash mismatch for %s: expected out %.2f, actual out %.2f', $key, $expectedOut, $actualOut
            ));
        }
    }
    echo '[PASS] Salary source totals unchanged; each treasury cash change matches the reviewed dry run.' . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
