<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Helpers/functions.php';
require BASE_PATH . '/app/Core/bootstrap.php';

$app = \App\Core\App::bootstrap(BASE_PATH);
/** @var PDO $db */
$db = $app->get('db');
$branchId = (int) $db->query('SELECT branch_id FROM treasury_accounts WHERE id = 33')->fetchColumn();
$employee = $db->query('SELECT id, name FROM business_sources WHERE is_active = 1 ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$actorId = (int) $db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
if ($branchId <= 0 || ! is_array($employee) || $actorId <= 0) {
    throw new RuntimeException('Salary advance report regression needs an active branch, employee account, and user.');
}
$assert = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
};
$before = (int) $db->query('SELECT COUNT(*) FROM employee_salary_advances')->fetchColumn();
$db->beginTransaction();
try {
    $salary = new \App\Services\SalaryAdminService($app);
    $advances = new \App\Services\SalaryAdvanceService($app);
    $reports = new \App\Services\ReportService($app);
    $recordId = (int) $salary->record([
        'branch_id' => $branchId, 'business_source_id' => (int) $employee['id'],
        'currency' => 'PKR', 'salary_month' => '2097-03', 'record_date' => '2026-11-20',
        'basic_salary_amount' => 5000, 'bonus_amount' => 0,
    ], $actorId, [$branchId])['salary_record_id'];
    $advanceId = $advances->pay([
        'branch_id' => $branchId, 'business_source_id' => (int) $employee['id'],
        'currency' => 'PKR', 'advance_date' => '2026-11-20', 'amount' => 5000,
        'payment_method' => 'cash', 'treasury_account_id' => 33,
        'reference_number' => 'REPORT-CHECK',
    ], $actorId, [$branchId]);
    $advances->apply([
        'advance_id' => $advanceId, 'salary_record_id' => $recordId,
        'applied_date' => '2026-11-20', 'amount' => 2000,
    ], $actorId, [$branchId]);
    $base = [
        'report' => 'salary_advance_report', 'branch_id' => $branchId,
        'business_source_id' => (int) $employee['id'], 'currency' => 'PKR',
        'date_from' => '2026-11-20', 'date_to' => '2026-11-20',
    ];
    $state = $reports->reportState($base, [$branchId], $actorId);
    $matched = array_values(array_filter($state['rows'], static fn (array $row): bool =>
        ($row['advance_reference'] ?? '') === 'SALADV-' . $advanceId
    ));
    $assert(count($matched) === 1 && (float) $matched[0]['advance_paid'] === 5000.0
        && (float) $matched[0]['salary_covered'] === 2000.0
        && (float) $matched[0]['advance_remaining'] === 3000.0,
        'Report shows paid, salary covered, and remaining from saved advance');
    $assert(str_contains($matched[0]['salary_covered_detail'], 'Mar 2097')
        && ($matched[0]['reference_number'] ?? '') === 'REPORT-CHECK',
        'Report traces the salary month and payment reference');
    $cardValues = [];
    foreach ($state['summaryCards'] as $card) {
        $cardValues[(string) $card['label']] = (float) preg_replace('/[^0-9.\-]/', '', (string) $card['value']);
    }
    $paidTotal = array_sum(array_map(static fn (array $row): float => (float) $row['advance_paid'], $state['rows']));
    $coveredTotal = array_sum(array_map(static fn (array $row): float => (float) $row['salary_covered'], $state['rows']));
    $remainingTotal = array_sum(array_map(static fn (array $row): float => (float) $row['advance_remaining'], $state['rows']));
    $assert(abs(($cardValues['Active Advance Paid / PKR'] ?? -1) - $paidTotal) < 0.005
        && abs(($cardValues['Salary Covered by Advance / PKR'] ?? -1) - $coveredTotal) < 0.005
        && abs(($cardValues['Advance Remaining / PKR'] ?? -1) - $remainingTotal) < 0.005,
        'Summary cards reconcile to displayed active PKR advances');
    $name = mb_substr((string) $employee['name'], 0, 4);
    $named = $reports->reportState($base + ['salary_advance_name' => $name], [$branchId], $actorId);
    $assert(count(array_filter($named['rows'], static fn (array $row): bool =>
        ($row['advance_reference'] ?? '') === 'SALADV-' . $advanceId
    )) === 1, 'Employee name search finds the saved advance');
    foreach ([
        ['date_from' => '2026-11-21', 'date_to' => '2026-11-21'],
        ['salary_advance_name' => 'NO_MATCH_SALARY_ADVANCE_9988'],
        ['currency' => 'AED'],
    ] as $filter) {
        $filtered = $reports->reportState(array_replace($base, $filter), [$branchId], $actorId);
        $assert(count(array_filter($filtered['rows'], static fn (array $row): bool =>
            ($row['advance_reference'] ?? '') === 'SALADV-' . $advanceId
        )) === 0, 'Date, name, or currency filter excludes nonmatching advance');
    }
    foreach (['csv', 'print'] as $mode) {
        $export = $reports->reportState($base, [$branchId], $actorId, $mode);
        $assert(count(array_filter($export['rows'], static fn (array $row): bool =>
            ($row['advance_reference'] ?? '') === 'SALADV-' . $advanceId
        )) === 1, strtoupper($mode) . ' uses the same filtered report row');
    }
    $advances->void(['advance_id' => $advanceId, 'void_reason' => 'Regression report void'], $actorId, [$branchId]);
    $active = $reports->reportState($base, [$branchId], $actorId);
    $voided = $reports->reportState($base + ['salary_advance_status' => 'void'], [$branchId], $actorId);
    $assert(count(array_filter($active['rows'], static fn (array $row): bool =>
        ($row['advance_reference'] ?? '') === 'SALADV-' . $advanceId
    )) === 0, 'Active report excludes voided advance');
    $assert(count(array_filter($voided['rows'], static fn (array $row): bool =>
        ($row['advance_reference'] ?? '') === 'SALADV-' . $advanceId
        && ($row['status_label'] ?? '') === 'Voided' && (float) $row['advance_remaining'] === 0.0
    )) === 1, 'Voided filter shows the reversed payment with no remaining credit');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}
$assert((int) $db->query('SELECT COUNT(*) FROM employee_salary_advances')->fetchColumn() === $before,
    'Report regression leaves saved advances unchanged');
