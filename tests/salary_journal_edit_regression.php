<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Helpers/functions.php';
require BASE_PATH . '/app/Core/bootstrap.php';

$app = \App\Core\App::bootstrap(BASE_PATH);
/** @var PDO $db */
$db = $app->get('db');
$actor = (int) $db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
$employee = (int) $db->query('SELECT id FROM business_sources WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
};
$net = static function (string $code, string $currency) use ($db): float {
    $statement = $db->prepare(
        'SELECT ROUND(COALESCE(SUM(jel.debit_amount - jel.credit_amount), 0), 2)
         FROM journal_entry_lines jel
         INNER JOIN journal_entries je ON je.id = jel.journal_entry_id
         INNER JOIN chart_of_accounts coa ON coa.id = jel.account_id
         WHERE coa.code = ? AND je.currency = ?'
    );
    $statement->execute([$code, $currency]);
    return round((float) $statement->fetchColumn(), 2);
};
$cash = $net('CASH_CASH_SWT_PKR_PKR', 'PKR');
$expense = $net('SALARY_EXPENSE', 'PKR');
$payable = $net('SALARY_PAYABLE', 'PKR');
$salary = new \App\Services\SalaryAdminService($app);
$db->beginTransaction();
try {
    $record = (int) $salary->record([
        'branch_id' => 1, 'business_source_id' => $employee, 'currency' => 'PKR',
        'salary_month' => '2099-10', 'record_date' => '2026-11-13',
        'basic_salary_amount' => 1000, 'bonus_amount' => 0,
    ], $actor, [1])['salary_record_id'];
    $check(abs($net('SALARY_EXPENSE', 'PKR') - ($expense + 1000)) < 0.005
        && abs($net('SALARY_PAYABLE', 'PKR') - ($payable - 1000)) < 0.005,
        'Salary record accrues one expense and payable');
    $base = [
        'salary_record_id' => $record, 'payment_date' => '2026-11-13',
        'payment_currency' => 'PKR', 'payment_method' => 'cash',
        'treasury_account_id' => 33, 'deduction_amount' => 0,
    ];
    $payment = (int) $salary->pay($base + ['paid_amount' => 500], $actor, [1])['salary_payment_id'];
    $check(abs($net('CASH_CASH_SWT_PKR_PKR', 'PKR') - ($cash - 500)) < 0.005
        && abs($net('SALARY_PAYABLE', 'PKR') - ($payable - 500)) < 0.005,
        'Partial salary payment reduces cash and payable once');
    $salary->updatePayment($base + ['salary_payment_id' => $payment, 'paid_amount' => 600], $actor, [1]);
    $check(abs($net('CASH_CASH_SWT_PKR_PKR', 'PKR') - ($cash - 600)) < 0.005,
        'Increasing saved payment posts only the resulting net cash change');
    $salary->updatePayment($base + ['salary_payment_id' => $payment, 'paid_amount' => 400], $actor, [1]);
    $check(abs($net('CASH_CASH_SWT_PKR_PKR', 'PKR') - ($cash - 400)) < 0.005,
        'Decreasing saved payment restores the cash difference');
    $salary->voidPayment([
        'salary_payment_id' => $payment, 'void_reason' => 'Regression salary payment reversal',
    ], $actor, [1]);
    $check(abs($net('CASH_CASH_SWT_PKR_PKR', 'PKR') - $cash) < 0.005,
        'Voiding payment restores all cash without touching salary expense');
    $salary->updateRecord([
        'salary_record_id' => $record, 'branch_id' => 1, 'business_source_id' => $employee,
        'currency' => 'PKR', 'salary_month' => '2099-10', 'record_date' => '2026-11-13',
        'basic_salary_amount' => 1200, 'bonus_amount' => 0,
    ], $actor, [1]);
    $check(abs($net('SALARY_EXPENSE', 'PKR') - ($expense + 1200)) < 0.005,
        'Editing salary amount replaces the accrual');
    $salary->voidRecord([
        'salary_record_id' => $record, 'void_reason' => 'Regression salary record reversal',
    ], $actor, [1]);
    $check(abs($net('SALARY_EXPENSE', 'PKR') - $expense) < 0.005
        && abs($net('SALARY_PAYABLE', 'PKR') - $payable) < 0.005,
        'Voiding salary reverses expense and payable');

    $aedCash = $net('CASH_CASH_NOBLE_AED_AED', 'AED');
    $fxRecord = (int) $salary->record([
        'branch_id' => 1, 'business_source_id' => $employee, 'currency' => 'PKR',
        'salary_month' => '2099-09', 'record_date' => '2026-11-13',
        'basic_salary_amount' => 1000, 'bonus_amount' => 0,
    ], $actor, [1])['salary_record_id'];
    $fxPayment = (int) $salary->pay([
        'salary_record_id' => $fxRecord, 'payment_date' => '2026-11-13',
        'payment_currency' => 'AED', 'paid_amount' => 10,
        'exchange_rate_to_salary' => 100, 'payment_method' => 'cash',
        'treasury_account_id' => 34, 'deduction_amount' => 0,
    ], $actor, [1])['salary_payment_id'];
    $check(abs($net('CASH_CASH_NOBLE_AED_AED', 'AED') - ($aedCash - 10)) < 0.005
        && abs($net('SALARY_PAYABLE', 'PKR') - $payable) < 0.005,
        'AED cash payment settles the entered PKR salary equivalent');
    $salary->updatePayment([
        'salary_payment_id' => $fxPayment, 'salary_record_id' => $fxRecord,
        'payment_date' => '2026-11-13', 'payment_currency' => 'AED',
        'paid_amount' => 9, 'exchange_rate_to_salary' => 100,
        'payment_method' => 'cash', 'treasury_account_id' => 34, 'deduction_amount' => 0,
    ], $actor, [1]);
    $check(abs($net('CASH_CASH_NOBLE_AED_AED', 'AED') - ($aedCash - 9)) < 0.005
        && abs($net('SALARY_PAYABLE', 'PKR') - ($payable - 100)) < 0.005,
        'Cross-branch AED correction updates cash and PKR salary due together');
    $salary->voidAll([
        'salary_record_id' => $fxRecord, 'salary_payment_id' => $fxPayment,
        'void_reason' => 'Regression cross currency reversal',
    ], $actor, [1]);
    $check(abs($net('CASH_CASH_NOBLE_AED_AED', 'AED') - $aedCash) < 0.005,
        'Cross-currency salary void restores AED cash');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}
$check(abs($net('CASH_CASH_SWT_PKR_PKR', 'PKR') - $cash) < 0.005,
    'Regression rolls back every journal and salary source write');
