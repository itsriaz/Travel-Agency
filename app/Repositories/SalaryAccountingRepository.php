<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class SalaryAccountingRepository extends BaseRepository
{
    public function record(int $id): ?array
    {
        return $this->one('SELECT * FROM employee_salary_records WHERE id = ?', [$id]);
    }

    public function payment(int $id): ?array
    {
        return $this->one(
            'SELECT p.*, r.currency AS salary_currency, r.branch_id AS salary_branch_id,
                    r.business_source_id AS salary_employee_id
             FROM employee_salary_payments p
             INNER JOIN employee_salary_records r ON r.id = p.salary_record_id
             WHERE p.id = ?', [$id]
        );
    }

    public function advance(int $id): ?array
    {
        return $this->one('SELECT * FROM employee_salary_advances WHERE id = ?', [$id]);
    }

    public function cashAccount(int $id): ?array
    {
        return $this->one(
            'SELECT ta.branch_id, ta.currency, ta.account_code, coa.code AS linked_code
             FROM treasury_accounts ta
             INNER JOIN chart_of_accounts coa ON coa.id = ta.linked_account_id
             WHERE ta.id = ?', [$id]
        );
    }

    public function activeLinks(string $kind, int $id): array
    {
        $statement = $this->db->prepare(
            'SELECT id, journal_entry_id FROM employee_salary_journal_links
             WHERE source_kind = ? AND source_id = ? AND is_active = 1 ORDER BY id FOR UPDATE'
        );
        $statement->execute([$kind, $id]);
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function deactivateLink(int $id): void
    {
        $statement = $this->db->prepare('UPDATE employee_salary_journal_links SET is_active = 0 WHERE id = ?');
        $statement->execute([$id]);
    }

    public function link(string $kind, int $sourceId, int $journalId): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO employee_salary_journal_links (source_kind, source_id, journal_entry_id) VALUES (?, ?, ?)'
        );
        $statement->execute([$kind, $sourceId, $journalId]);
    }

    public function ensureAccounts(): void
    {
        $statement = $this->db->prepare(
            'INSERT IGNORE INTO chart_of_accounts (code, name, account_type, normal_balance, is_system, is_active)
             VALUES (?, ?, ?, ?, 1, 1)'
        );
        foreach ([
            ['SALARY_EXPENSE', 'Salary Expense', 'expense', 'debit'],
            ['SALARY_PAYABLE', 'Salary Payable', 'liability', 'credit'],
            ['SALARY_FX_CLEARING', 'Salary FX Clearing', 'asset', 'debit'],
            ['SALARY_ADVANCES', 'Employee Salary Advances', 'asset', 'debit'],
            ['SALARY_HISTORICAL_SETTLEMENT', 'Historical Salary Settlement Reconciliation', 'equity', 'credit'],
        ] as $account) {
            $statement->execute($account);
        }
    }

    private function one(string $sql, array $params): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
