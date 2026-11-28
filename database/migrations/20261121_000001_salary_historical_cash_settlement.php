<?php

declare(strict_types=1);

return [
    'up' => [
        'ALTER TABLE employee_salary_payments
            ADD COLUMN historical_cash_settled TINYINT(1) NOT NULL DEFAULT 0 AFTER salary_advance_id,
            ADD COLUMN historical_cash_settled_at DATETIME NULL AFTER historical_cash_settled,
            ADD COLUMN historical_cash_settled_by_user_id INT UNSIGNED NULL AFTER historical_cash_settled_at',
        'INSERT IGNORE INTO chart_of_accounts
            (code, name, account_type, normal_balance, is_system, is_active)
            VALUES ("SALARY_HISTORICAL_SETTLEMENT", "Historical Salary Settlement Reconciliation", "equity", "credit", 1, 1)',
    ],
    'down' => [
        'ALTER TABLE employee_salary_payments
            DROP COLUMN historical_cash_settled_by_user_id,
            DROP COLUMN historical_cash_settled_at,
            DROP COLUMN historical_cash_settled',
        'DELETE FROM chart_of_accounts WHERE code = "SALARY_HISTORICAL_SETTLEMENT"
            AND NOT EXISTS (SELECT 1 FROM journal_entry_lines WHERE account_id = chart_of_accounts.id)',
    ],
];
