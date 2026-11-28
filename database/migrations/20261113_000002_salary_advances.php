<?php

declare(strict_types=1);

return [
    'up' => [
        'CREATE TABLE IF NOT EXISTS employee_salary_advances (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            business_source_id INT UNSIGNED NOT NULL,
            branch_id INT UNSIGNED NOT NULL,
            currency CHAR(3) NOT NULL,
            advance_date DATE NOT NULL,
            amount DECIMAL(18,2) NOT NULL,
            treasury_account_id BIGINT UNSIGNED NOT NULL,
            payment_method VARCHAR(50) NOT NULL,
            reference_number VARCHAR(120) NULL,
            remarks TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT "posted",
            void_reason VARCHAR(500) NULL,
            entered_by_user_id INT UNSIGNED NOT NULL,
            voided_by_user_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_salary_advance_employee (business_source_id, branch_id, currency, status),
            KEY idx_salary_advance_treasury (treasury_account_id),
            CONSTRAINT fk_salary_advance_employee FOREIGN KEY (business_source_id) REFERENCES business_sources (id),
            CONSTRAINT fk_salary_advance_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
            CONSTRAINT fk_salary_advance_treasury FOREIGN KEY (treasury_account_id) REFERENCES treasury_accounts (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'ALTER TABLE employee_salary_payments
            ADD COLUMN salary_advance_id BIGINT UNSIGNED NULL AFTER salary_record_id,
            ADD KEY idx_salary_payment_advance (salary_advance_id),
            ADD CONSTRAINT fk_salary_payment_advance FOREIGN KEY (salary_advance_id) REFERENCES employee_salary_advances (id)',
    ],
    'down' => [
        'ALTER TABLE employee_salary_payments DROP FOREIGN KEY fk_salary_payment_advance,
            DROP KEY idx_salary_payment_advance, DROP COLUMN salary_advance_id',
        'DROP TABLE IF EXISTS employee_salary_advances',
    ],
];
