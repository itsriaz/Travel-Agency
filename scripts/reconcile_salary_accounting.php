<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Helpers/functions.php';
require BASE_PATH . '/app/Core/bootstrap.php';

$app = \App\Core\App::bootstrap(BASE_PATH);
/** @var PDO $db */
$db = $app->get('db');
$mode = (string) ($argv[1] ?? 'dry-run');
$actorId = (int) ($argv[2] ?? 0);
if (! in_array($mode, ['dry-run', 'apply'], true) || $actorId <= 0) {
    fwrite(STDERR, "Usage: php scripts/reconcile_salary_accounting.php dry-run|apply ACTOR_ID\n");
    exit(1);
}

$salary = new \App\Services\SalaryAccountingService($app);
$db->beginTransaction();
try {
    $sourceSnapshot = static function () use ($db): string {
        $records = $db->query('SELECT * FROM employee_salary_records ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $payments = $db->query('SELECT * FROM employee_salary_payments ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        return hash('sha256', json_encode([$records, $payments], JSON_THROW_ON_ERROR));
    };
    $sourceBefore = $sourceSnapshot();
    $records = $db->query('SELECT id, status FROM employee_salary_records ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $payments = $db->query(
        'SELECT p.id, p.status, p.payment_date, p.payment_currency, p.source_paid_amount,
                p.treasury_account_id, ta.linked_account_id
         FROM employee_salary_payments p
         LEFT JOIN treasury_accounts ta ON ta.id = p.treasury_account_id
         ORDER BY p.id'
    )->fetchAll(PDO::FETCH_ASSOC);

    $check = $db->prepare(
        'SELECT je.id, je.source_type, je.source_reference
         FROM journal_entries je
         INNER JOIN journal_entry_lines jel ON jel.journal_entry_id = je.id
         WHERE je.entry_date = ? AND je.currency = ? AND jel.account_id = ?
           AND ABS(jel.credit_amount - ?) < 0.005
           AND je.source_type NOT LIKE \'salary_%\'
         LIMIT 1'
    );
    $existing = $db->prepare(
        'SELECT COUNT(*) FROM employee_salary_journal_links
         WHERE source_kind = ? AND source_id = ? AND is_active = 1'
    );
    $recordCount = 0;
    $paymentCount = 0;
    $plannedExpense = [];
    $plannedCash = [];
    foreach ($records as $row) {
        $id = (int) $row['id'];
        $existing->execute(['record', $id]);
        if ((int) $existing->fetchColumn() > 0 || strtolower((string) $row['status']) === 'void') {
            continue;
        }
        $salary->syncRecord($id, $actorId, false);
        ++$recordCount;
        $detail = $db->prepare('SELECT branch_id, currency, gross_debit_amount FROM employee_salary_records WHERE id = ?');
        $detail->execute([$id]);
        $recordDetail = $detail->fetch(PDO::FETCH_ASSOC);
        $key = (int) $recordDetail['branch_id'] . '/' . (string) $recordDetail['currency'];
        $plannedExpense[$key] = round(($plannedExpense[$key] ?? 0) + (float) $recordDetail['gross_debit_amount'], 2);
    }
    foreach ($payments as $row) {
        $id = (int) $row['id'];
        $existing->execute(['payment', $id]);
        if ((int) $existing->fetchColumn() > 0 || strtolower((string) $row['status']) === 'void') {
            continue;
        }
        $amount = round((float) $row['source_paid_amount'], 2);
        if ($amount > 0) {
            if ((int) $row['linked_account_id'] <= 0) {
                throw new RuntimeException("Salary payment {$id} has no linked cash account.");
            }
            $check->execute([$row['payment_date'], $row['payment_currency'], $row['linked_account_id'], $amount]);
            $match = $check->fetch(PDO::FETCH_ASSOC);
            if ($match !== false) {
                throw new RuntimeException(
                    "Salary payment {$id} may duplicate cash journal {$match['id']} ({$match['source_type']} / {$match['source_reference']})."
                );
            }
        }
        $salary->syncPayment($id, $actorId, false);
        ++$paymentCount;
        if ($amount > 0) {
            $key = (int) $row['treasury_account_id'] . '/' . (string) $row['payment_currency'];
            $plannedCash[$key] = round(($plannedCash[$key] ?? 0) + $amount, 2);
        }
    }
    if ($sourceBefore !== $sourceSnapshot()) {
        throw new RuntimeException('Salary source rows changed during the reconciliation; rolling back.');
    }
    $result = [
        'mode' => $mode,
        'records_posted' => $recordCount,
        'payments_posted' => $paymentCount,
        'planned_expense_by_branch_currency' => $plannedExpense,
        'planned_cash_out_by_treasury_id_currency' => $plannedCash,
        'salary_source_rows_changed' => 0,
        'new_journal_links' => (int) $db->query('SELECT COUNT(*) FROM employee_salary_journal_links')->fetchColumn(),
    ];
    if ($mode === 'apply') {
        $db->commit();
    } else {
        $db->rollBack();
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
