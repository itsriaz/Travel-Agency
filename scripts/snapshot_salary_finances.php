<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Helpers/functions.php';
require BASE_PATH . '/app/Core/bootstrap.php';

$app = \App\Core\App::bootstrap(BASE_PATH);
/** @var PDO $db */
$db = $app->get('db');
$snapshot = [
    'salary_records_by_branch_currency' => $db->query(
        'SELECT branch_id, currency, COUNT(*) AS row_count,
                ROUND(SUM(gross_debit_amount), 2) AS gross,
                ROUND(SUM(paid_credit_amount), 2) AS paid,
                ROUND(SUM(deduction_credit_amount), 2) AS deductions,
                ROUND(SUM(outstanding_amount), 2) AS outstanding
         FROM employee_salary_records WHERE status <> "void"
         GROUP BY branch_id, currency ORDER BY branch_id, currency'
    )->fetchAll(PDO::FETCH_ASSOC),
    'salary_payments_by_branch_currency' => $db->query(
        'SELECT branch_id, payment_currency AS currency, COUNT(*) AS row_count,
                ROUND(SUM(source_paid_amount), 2) AS cash_paid,
                ROUND(SUM(paid_amount), 2) AS salary_settled,
                ROUND(SUM(deduction_amount), 2) AS deductions
         FROM employee_salary_payments WHERE status = "posted"
         GROUP BY branch_id, payment_currency ORDER BY branch_id, payment_currency'
    )->fetchAll(PDO::FETCH_ASSOC),
    'salary_journal_links' => $db->query(
        'SELECT source_kind, COUNT(*) AS row_count FROM employee_salary_journal_links
         WHERE is_active = 1 GROUP BY source_kind ORDER BY source_kind'
    )->fetchAll(PDO::FETCH_ASSOC),
    'salary_treasury_accounts' => $db->query(
        'SELECT ta.id, ta.branch_id, ta.account_name, ta.currency, ta.opening_balance,
                ROUND(COALESCE(SUM(CASE WHEN je.currency = ta.currency
                    THEN jel.debit_amount - jel.credit_amount ELSE 0 END), 0), 2) AS journal_net
         FROM treasury_accounts ta
         INNER JOIN (
             SELECT DISTINCT treasury_account_id AS id FROM employee_salary_payments
             WHERE treasury_account_id IS NOT NULL AND source_paid_amount > 0
             UNION
             SELECT DISTINCT treasury_account_id AS id FROM employee_salary_advances
         ) used_accounts ON used_accounts.id = ta.id
         LEFT JOIN journal_entry_lines jel ON jel.account_id = ta.linked_account_id
         LEFT JOIN journal_entries je ON je.id = jel.journal_entry_id
         GROUP BY ta.id ORDER BY ta.id'
    )->fetchAll(PDO::FETCH_ASSOC),
];

echo json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
