<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Helpers/functions.php';
require BASE_PATH . '/app/Core/bootstrap.php';

$app = \App\Core\App::bootstrap(BASE_PATH);
/** @var PDO $db */
$db = $app->get('db');
$errors = [];
$amount = static fn (mixed $value): float => round((float) $value, 2);
$same = static fn (float $left, float $right): bool => abs($left - $right) < 0.005;
$journal = $db->prepare(
    'SELECT coa.code, je.currency, ROUND(SUM(jel.debit_amount), 2) AS debit,
            ROUND(SUM(jel.credit_amount), 2) AS credit
     FROM employee_salary_journal_links l
     INNER JOIN journal_entries je ON je.id = l.journal_entry_id
     INNER JOIN journal_entry_lines jel ON jel.journal_entry_id = je.id
     INNER JOIN chart_of_accounts coa ON coa.id = jel.account_id
     WHERE l.source_kind = ? AND l.source_id = ? AND l.is_active = 1
     GROUP BY coa.code, je.currency'
);
$totals = static function (string $kind, int $id) use ($journal): array {
    $journal->execute([$kind, $id]);
    $result = [];
    foreach ($journal->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $result[(string) $row['code'] . '|' . (string) $row['currency']] = [
            'debit' => round((float) $row['debit'], 2),
            'credit' => round((float) $row['credit'], 2),
        ];
    }
    return $result;
};
$side = static fn (array $journalTotals, string $code, string $currency, string $side): float =>
    (float) ($journalTotals[$code . '|' . $currency][$side] ?? 0);
$issue = static function (string $kind, int $id, string $reason, array $evidence = []) use (&$errors): void {
    $errors[] = ['kind' => $kind, 'id' => $id, 'reason' => $reason, 'evidence' => $evidence];
};

$records = $db->query('SELECT * FROM employee_salary_records ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$payments = $db->query(
    'SELECT p.*, r.currency AS salary_currency, r.business_source_id AS salary_employee_id,
            r.branch_id AS salary_branch_id, ta.account_code AS cash_code
     FROM employee_salary_payments p
     INNER JOIN employee_salary_records r ON r.id = p.salary_record_id
     LEFT JOIN treasury_accounts ta ON ta.id = p.treasury_account_id
     ORDER BY p.id'
)->fetchAll(PDO::FETCH_ASSOC);
$advances = $db->query(
    'SELECT a.*, ta.account_code AS cash_code FROM employee_salary_advances a
     INNER JOIN treasury_accounts ta ON ta.id = a.treasury_account_id ORDER BY a.id'
)->fetchAll(PDO::FETCH_ASSOC);

$paidByRecord = [];
$deductedByRecord = [];
$usedByAdvance = [];
foreach ($payments as $payment) {
    $id = (int) $payment['id'];
    $recordId = (int) $payment['salary_record_id'];
    $advanceId = (int) ($payment['salary_advance_id'] ?? 0);
    $posted = (string) $payment['status'] === 'posted';
    $tot = $totals('payment', $id);
    if (! $posted) {
        if ($tot !== []) {
            $issue('payment', $id, 'Voided salary payment still has an active journal', $tot);
        }
        continue;
    }
    $paid = $amount($payment['paid_amount']);
    $source = $amount($payment['source_paid_amount']);
    $deduction = $amount($payment['deduction_amount']);
    $salaryCurrency = (string) $payment['salary_currency'];
    $paymentCurrency = (string) $payment['payment_currency'];
    $paidByRecord[$recordId] = ($paidByRecord[$recordId] ?? 0) + $paid;
    $deductedByRecord[$recordId] = ($deductedByRecord[$recordId] ?? 0) + $deduction;
    if ($advanceId > 0) {
        $usedByAdvance[$advanceId] = ($usedByAdvance[$advanceId] ?? 0) + $paid;
    }
    $expectedPayable = $paid + $deduction;
    $actualPayable = $side($tot, 'SALARY_PAYABLE', $salaryCurrency, 'debit');
    if (! $same($expectedPayable, $actualPayable)) {
        $issue('payment', $id, 'Salary payable settlement differs', [
            'currency' => $salaryCurrency, 'expected' => $expectedPayable, 'actual' => $actualPayable,
        ]);
    }
    if ($advanceId > 0) {
        $actual = $side($tot, 'SALARY_ADVANCES', $salaryCurrency, 'credit');
        if (! $same($paid, $actual) || $source > 0.005) {
            $issue('payment', $id, 'Advance application differs or moved cash', [
                'currency' => $salaryCurrency, 'expected_credit' => $paid, 'actual_credit' => $actual,
                'source_paid' => $source,
            ]);
        }
    } elseif ($source > 0.005) {
        $historical = (int) ($payment['historical_cash_settled'] ?? 0) === 1;
        $accountCode = $historical ? 'SALARY_HISTORICAL_SETTLEMENT' : (string) $payment['cash_code'];
        $actual = $side($tot, $accountCode, $paymentCurrency, 'credit');
        $cashCredit = $side($tot, (string) $payment['cash_code'], $paymentCurrency, 'credit');
        if (! $same($source, $actual)) {
            $issue('payment', $id, 'Salary settlement journal differs', [
                'branch_id' => (int) $payment['branch_id'], 'currency' => $paymentCurrency,
                'account' => $accountCode, 'expected_credit' => $source, 'actual_credit' => $actual,
            ]);
        }
        if ($historical && ! $same(0, $cashCredit)) {
            $issue('payment', $id, 'Historical settlement moved cash again', ['cash_credit' => $cashCredit]);
        }
    }
    $actualDeduction = $side($tot, 'SALARY_EXPENSE', $salaryCurrency, 'credit');
    if (! $same($deduction, $actualDeduction)) {
        $issue('payment', $id, 'Salary deduction journal differs', [
            'currency' => $salaryCurrency, 'expected_credit' => $deduction, 'actual_credit' => $actualDeduction,
        ]);
    }
}

foreach ($records as $record) {
    $id = (int) $record['id'];
    $currency = (string) $record['currency'];
    $tot = $totals('record', $id);
    if ((string) $record['status'] === 'void') {
        if ($tot !== []) {
            $issue('record', $id, 'Voided salary still has an active expense journal', $tot);
        }
        continue;
    }
    $gross = $amount($record['gross_debit_amount']);
    $expense = $side($tot, 'SALARY_EXPENSE', $currency, 'debit');
    $payable = $side($tot, 'SALARY_PAYABLE', $currency, 'credit');
    if (! $same($gross, $expense) || ! $same($gross, $payable)) {
        $issue('record', $id, 'Salary accrual differs', [
            'branch_id' => (int) $record['branch_id'], 'currency' => $currency,
            'expected' => $gross, 'expense_debit' => $expense, 'payable_credit' => $payable,
        ]);
    }
    $paid = $amount($paidByRecord[$id] ?? 0);
    $deducted = $amount($deductedByRecord[$id] ?? 0);
    $due = $amount($record['outstanding_amount']);
    if (! $same($gross, $paid + $deducted + $due)
        || ! $same($paid, $amount($record['paid_credit_amount']))
        || ! $same($deducted, $amount($record['deduction_credit_amount']))) {
        $issue('record', $id, 'Salary source due equation differs', [
            'currency' => $currency, 'gross' => $gross, 'paid' => $paid,
            'deducted' => $deducted, 'due' => $due,
        ]);
    }
}

foreach ($advances as $advance) {
    $id = (int) $advance['id'];
    $currency = (string) $advance['currency'];
    $tot = $totals('advance', $id);
    $used = $amount($usedByAdvance[$id] ?? 0);
    $original = $amount($advance['amount']);
    if ((string) $advance['status'] === 'void') {
        if ($tot !== [] || $used > 0.005) {
            $issue('advance', $id, 'Voided advance still has journal or active usage', [
                'currency' => $currency, 'used' => $used, 'journal' => $tot,
            ]);
        }
        continue;
    }
    $asset = $side($tot, 'SALARY_ADVANCES', $currency, 'debit');
    $cash = $side($tot, (string) $advance['cash_code'], $currency, 'credit');
    if (! $same($original, $asset) || ! $same($original, $cash) || $used > $original + 0.005) {
        $issue('advance', $id, 'Advance source, cash, or usage differs', [
            'branch_id' => (int) $advance['branch_id'], 'currency' => $currency,
            'amount' => $original, 'asset_debit' => $asset, 'cash_credit' => $cash,
            'used' => $used,
        ]);
    }
}

echo 'Salary financial audit: ' . count($records) . ' records, ' . count($payments)
    . ' payments, ' . count($advances) . ' advances' . PHP_EOL;
if ($errors !== []) {
    echo json_encode($errors, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(1);
}
echo '[PASS] Salary sources, cash journals, accruals, advances and applications reconcile.' . PHP_EOL;
