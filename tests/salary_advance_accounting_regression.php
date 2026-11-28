<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Helpers/functions.php';
require BASE_PATH . '/app/Core/bootstrap.php';

$app = \App\Core\App::bootstrap(BASE_PATH);
/** @var PDO $db */
$db = $app->get('db');
$branchId = (int) $db->query("SELECT branch_id FROM treasury_accounts WHERE id = 33")->fetchColumn();
$employeeId = (int) $db->query("SELECT id FROM business_sources WHERE is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();
$otherEmployeeId = (int) $db->query("SELECT id FROM business_sources WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetchColumn();
$actorId = (int) $db->query("SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();
if ($branchId <= 0 || $employeeId <= 0 || $actorId <= 0) {
    throw new RuntimeException('Salary advance regression needs an active branch, account, and user.');
}

$cashBalance = static function () use ($db): float {
    $statement = $db->query(
        'SELECT ROUND(COALESCE(SUM(jel.debit_amount - jel.credit_amount), 0), 2)
         FROM journal_entry_lines jel
         INNER JOIN journal_entries je ON je.id = jel.journal_entry_id
         INNER JOIN treasury_accounts ta ON ta.linked_account_id = jel.account_id
         WHERE ta.id = 33 AND je.currency = "PKR"'
    );
    return round((float) $statement->fetchColumn(), 2);
};
$check = static function (bool $ok, string $message): void {
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
};

$beforeCash = $cashBalance();
$beforeSourceCount = (int) $db->query('SELECT COUNT(*) FROM employee_salary_advances')->fetchColumn();
$db->beginTransaction();
try {
    $salary = new \App\Services\SalaryAdminService($app);
    $advances = new \App\Services\SalaryAdvanceService($app);
    $repo = new \App\Repositories\SalaryRepository($app);
    $advanceRepo = new \App\Repositories\SalaryAdvanceRepository($app);
    $recordId = (int) $salary->record([
        'branch_id' => $branchId,
        'business_source_id' => $employeeId,
        'currency' => 'PKR',
        'salary_month' => '2099-11',
        'record_date' => '2026-11-13',
        'basic_salary_amount' => 1000,
        'bonus_amount' => 0,
    ], $actorId, [$branchId])['salary_record_id'];
    $advanceId = $advances->pay([
        'branch_id' => $branchId,
        'business_source_id' => $employeeId,
        'currency' => 'PKR',
        'advance_date' => '2026-11-13',
        'amount' => 600,
        'payment_method' => 'cash',
        'treasury_account_id' => 33,
    ], $actorId, [$branchId]);
    $check(abs($cashBalance() - ($beforeCash - 600)) < 0.005, 'Advance pays PKR 600 from cash exactly once');
    $cashRows = (new \App\Repositories\ReportRepository($app))->cashBankLedger(
        [$branchId], '2026-11-13', '2026-11-13', 'PKR', 'all', null, 33
    );
    $check(count(array_filter($cashRows, static fn (array $row): bool =>
        (string) ($row['source_type'] ?? '') === 'salary_advance_paid'
        && (string) ($row['reference'] ?? '') === 'SALADV-' . $advanceId
    )) === 1, 'Cash account ledger shows the salary advance once');
    $otherRecord = (int) $salary->record([
        'branch_id' => $branchId, 'business_source_id' => $otherEmployeeId, 'currency' => 'PKR',
        'salary_month' => '2099-11', 'record_date' => '2026-11-13',
        'basic_salary_amount' => 1000, 'bonus_amount' => 0,
    ], $actorId, [$branchId])['salary_record_id'];
    try {
        $advances->apply([
            'advance_id' => $advanceId, 'salary_record_id' => $otherRecord,
            'applied_date' => '2026-11-13', 'amount' => 100,
        ], $actorId, [$branchId]);
        throw new RuntimeException('Wrong employee advance application was accepted.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'same employee'),
            'Advance cannot settle another employee salary');
    }
    $firstPaymentId = $advances->apply([
        'advance_id' => $advanceId,
        'salary_record_id' => $recordId,
        'applied_date' => '2026-11-13',
        'amount' => 400,
    ], $actorId, [$branchId]);
    $check(abs((float) $repo->findRecord($recordId, [$branchId])['outstanding_amount'] - 600) < 0.005,
        'Partial application settles only PKR 400 salary due');
    $check(abs((float) $advanceRepo->locked($advanceId)['used_amount'] - 400) < 0.005,
        'Advance usage is tied to the allocation row');
    $check(abs($cashBalance() - ($beforeCash - 600)) < 0.005,
        'Applying credit does not move cash a second time');

    try {
        $advances->apply([
            'advance_id' => $advanceId, 'salary_record_id' => $recordId,
            'applied_date' => '2026-11-13', 'amount' => 300,
        ], $actorId, [$branchId]);
        throw new RuntimeException('Excess advance application was accepted.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'within available credit'),
            'Cannot apply more than the remaining PKR 200 advance');
    }
    $salary->voidPayment([
        'salary_payment_id' => $firstPaymentId,
        'void_reason' => 'Regression reversal of allocation',
    ], $actorId, [$branchId]);
    $check(abs((float) $repo->findRecord($recordId, [$branchId])['outstanding_amount'] - 1000) < 0.005,
        'Voiding an allocation reopens salary due');
    $check(abs((float) $advanceRepo->locked($advanceId)['used_amount']) < 0.005,
        'Voiding an allocation restores the advance');
    $advances->apply([
        'advance_id' => $advanceId, 'salary_record_id' => $recordId,
        'applied_date' => '2026-11-13', 'amount' => 600,
    ], $actorId, [$branchId]);
    $advances->void([
        'advance_id' => $advanceId,
        'void_reason' => 'Regression void of advance payment',
    ], $actorId, [$branchId]);
    $check(abs((float) $repo->findRecord($recordId, [$branchId])['outstanding_amount'] - 1000) < 0.005,
        'Voiding advance reopens the salary it covered');
    $check(abs($cashBalance() - $beforeCash) < 0.005,
        'Voiding advance reverses the cash outflow exactly once');
    $secondAdvance = $advances->pay([
        'branch_id' => $branchId, 'business_source_id' => $employeeId, 'currency' => 'PKR',
        'advance_date' => '2026-11-13', 'amount' => 600, 'payment_method' => 'cash',
        'treasury_account_id' => 33,
    ], $actorId, [$branchId]);
    $settlement = (new \App\Services\SalarySettlementService($app))->pay([
        'salary_record_id' => $recordId, 'payment_date' => '2026-11-13',
        'advance_amount' => '400', 'paid_amount' => 600, 'deduction_amount' => 0,
        'payment_currency' => 'PKR', 'payment_method' => 'cash', 'treasury_account_id' => 33,
    ], $actorId, [$branchId]);
    $check(count($settlement['advance_application_ids']) === 1
        && abs((float) $repo->findRecord($recordId, [$branchId])['outstanding_amount']) < 0.005,
        'Pay Salary combines PKR 400 advance and PKR 600 cash once');
    $check(abs($cashBalance() - ($beforeCash - 1200)) < 0.005,
        'Combined settlement moves only the PKR 600 new cash plus PKR 600 original advance');
    $advances->correctAmount([
        'advance_id' => $secondAdvance, 'amount' => 250,
        'correction_reason' => 'Correct entered amount',
    ], $actorId, [$branchId]);
    $check(abs((float) $repo->findRecord($recordId, [$branchId])['outstanding_amount'] - 150) < 0.005
        && abs((float) $advanceRepo->locked($secondAdvance)['used_amount'] - 250) < 0.005,
        'Reducing a used advance releases excess salary application');
    $check(abs($cashBalance() - ($beforeCash - 850)) < 0.005,
        'Advance correction updates treasury by the exact PKR 350 difference');
    $advances->correctAmount([
        'advance_id' => $secondAdvance, 'amount' => 500,
        'correction_reason' => 'Verified paid amount',
    ], $actorId, [$branchId]);
    $check(abs((float) $advanceRepo->locked($secondAdvance)['used_amount'] - 250) < 0.005
        && abs($cashBalance() - ($beforeCash - 1100)) < 0.005,
        'Increasing corrected advance leaves prior applications and updates cash');
    (new \App\Services\SalarySettlementService($app))->pay([
        'salary_record_id' => $recordId, 'payment_date' => '2026-11-13',
        'advance_amount' => '150', 'paid_amount' => 0, 'deduction_amount' => 0,
    ], $actorId, [$branchId]);
    $check(abs((float) $repo->findRecord($recordId, [$branchId])['outstanding_amount']) < 0.005
        && abs((float) $advanceRepo->locked($secondAdvance)['used_amount'] - 400) < 0.005
        && abs($cashBalance() - ($beforeCash - 1100)) < 0.005,
        'Advance-only salary settlement leaves PKR 100 credit and moves no cash');
    $nextRecord = (int) $salary->record([
        'branch_id' => $branchId, 'business_source_id' => $employeeId, 'currency' => 'PKR',
        'salary_month' => '2099-12', 'record_date' => '2026-11-13',
        'basic_salary_amount' => 200, 'bonus_amount' => 0,
    ], $actorId, [$branchId])['salary_record_id'];
    try {
        (new \App\Services\SalarySettlementService($app))->pay([
            'salary_record_id' => $nextRecord, 'payment_date' => '2026-11-13',
            'advance_amount' => '50', 'paid_amount' => 100, 'deduction_amount' => 0,
            'payment_currency' => 'PKR', 'payment_method' => 'cash', 'treasury_account_id' => 0,
        ], $actorId, [$branchId]);
        throw new RuntimeException('Invalid cash account was accepted.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'cash or bank account'), 'Failed cash payment rejects the combined settlement');
    }
    $check(abs((float) $advanceRepo->locked($secondAdvance)['used_amount'] - 400) < 0.005
        && abs((float) $repo->findRecord($nextRecord, [$branchId])['outstanding_amount'] - 200) < 0.005,
        'Failed combined settlement rolls back its advance application');
    $thirdAdvance = $advances->pay([
        'branch_id' => $branchId, 'business_source_id' => $employeeId, 'currency' => 'PKR',
        'advance_date' => '2026-11-13', 'amount' => 100, 'payment_method' => 'cash',
        'treasury_account_id' => 33,
    ], $actorId, [$branchId]);
    $split = (new \App\Services\SalarySettlementService($app))->pay([
        'salary_record_id' => $nextRecord, 'payment_date' => '2026-11-13',
        'advance_amount' => '150', 'paid_amount' => 0, 'deduction_amount' => 0,
    ], $actorId, [$branchId]);
    $check(count($split['advance_application_ids']) === 2
        && abs((float) $advanceRepo->locked($secondAdvance)['used_amount'] - 500) < 0.005
        && abs((float) $advanceRepo->locked($thirdAdvance)['used_amount'] - 50) < 0.005
        && abs((float) $repo->findRecord($nextRecord, [$branchId])['outstanding_amount'] - 50) < 0.005,
        'Salary settlement uses older advance first and tracks each remaining credit');
    $advances->correctAmount([
        'advance_id' => $secondAdvance, 'amount' => 420,
        'correction_reason' => 'Correct after multiple salary applications',
    ], $actorId, [$branchId]);
    $check(abs((float) $repo->findRecord($recordId, [$branchId])['outstanding_amount']) < 0.005
        && abs((float) $repo->findRecord($nextRecord, [$branchId])['outstanding_amount'] - 130) < 0.005
        && abs((float) $advanceRepo->locked($secondAdvance)['used_amount'] - 420) < 0.005,
        'Correction releases the newest application first and preserves earlier settled salary');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}
$check((int) $db->query('SELECT COUNT(*) FROM employee_salary_advances')->fetchColumn() === $beforeSourceCount,
    'Regression leaves the local database unchanged');
