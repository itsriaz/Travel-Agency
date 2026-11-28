<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class SalaryAdvanceRepository extends BaseRepository
{
    public function tablesExist(): bool
    {
        return $this->tableExists('employee_salary_advances')
            && $this->columnExists('employee_salary_payments', 'salary_advance_id');
    }

    public function rows(array $branchIds): array
    {
        if ($branchIds === [] || ! $this->tablesExist()) {
            return [];
        }
        $scope = implode(', ', array_fill(0, count($branchIds), '?'));
        $statement = $this->db->prepare(
            "SELECT a.*, bs.name AS employee_name, b.name AS branch_name, ta.account_name AS treasury_account_name,
                    COALESCE(x.used_amount, 0) AS used_amount,
                    ROUND(a.amount - COALESCE(x.used_amount, 0), 2) AS available_amount
             FROM employee_salary_advances a
             INNER JOIN business_sources bs ON bs.id = a.business_source_id
             INNER JOIN branches b ON b.id = a.branch_id
             INNER JOIN treasury_accounts ta ON ta.id = a.treasury_account_id
             LEFT JOIN (
                SELECT salary_advance_id, SUM(paid_amount) AS used_amount
                FROM employee_salary_payments
                WHERE salary_advance_id IS NOT NULL AND status = 'posted'
                GROUP BY salary_advance_id
             ) x ON x.salary_advance_id = a.id
             WHERE a.branch_id IN ({$scope})
             ORDER BY a.advance_date DESC, a.id DESC"
        );
        $statement->execute(array_map('intval', $branchIds));
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function reportRows(
        array $branchIds, ?string $dateFrom, ?string $dateTo, string $currency,
        int $employeeId, string $employeeName, string $status
    ): array {
        if ($branchIds === [] || ! $this->tablesExist()) {
            return [];
        }
        $scope = implode(', ', array_fill(0, count($branchIds), '?'));
        $conditions = ["a.branch_id IN ({$scope})"];
        $params = array_map('intval', $branchIds);
        if ($dateFrom !== null && $dateFrom !== '') {
            $conditions[] = 'a.advance_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== null && $dateTo !== '') {
            $conditions[] = 'a.advance_date <= ?';
            $params[] = $dateTo;
        }
        if ($currency !== '') {
            $conditions[] = 'a.currency = ?';
            $params[] = $currency;
        }
        if ($employeeId > 0) {
            $conditions[] = 'a.business_source_id = ?';
            $params[] = $employeeId;
        }
        if ($employeeName !== '') {
            $conditions[] = 'bs.name LIKE ?';
            $params[] = '%' . $employeeName . '%';
        }
        if ($status !== 'all') {
            $conditions[] = 'a.status = ?';
            $params[] = $status;
        }
        $statement = $this->db->prepare(
            'SELECT a.id, a.business_source_id, a.branch_id, a.advance_date, a.currency,
                    a.amount, a.status, a.reference_number, a.remarks, a.payment_method,
                    bs.name AS employee_name, b.name AS branch_name, ta.account_name AS treasury_account_name,
                    COALESCE(x.used_amount, 0) AS used_amount,
                    CASE WHEN a.status = "posted" THEN ROUND(a.amount - COALESCE(x.used_amount, 0), 2)
                         ELSE 0 END AS available_amount
             FROM employee_salary_advances a
             INNER JOIN business_sources bs ON bs.id = a.business_source_id
             INNER JOIN branches b ON b.id = a.branch_id
             INNER JOIN treasury_accounts ta ON ta.id = a.treasury_account_id
             LEFT JOIN (
                SELECT salary_advance_id, SUM(paid_amount) AS used_amount
                FROM employee_salary_payments
                WHERE salary_advance_id IS NOT NULL AND status = "posted"
                GROUP BY salary_advance_id
             ) x ON x.salary_advance_id = a.id
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY a.advance_date DESC, a.id DESC'
        );
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $applications = $this->db->prepare(
            "SELECT p.salary_advance_id, p.payment_date, p.paid_amount, r.salary_month
             FROM employee_salary_payments p
             INNER JOIN employee_salary_records r ON r.id = p.salary_record_id
             WHERE p.status = 'posted' AND p.salary_advance_id IN ({$placeholders})
             ORDER BY p.payment_date, p.id"
        );
        $applications->execute($ids);
        $details = [];
        foreach ($applications->fetchAll(PDO::FETCH_ASSOC) as $application) {
            $id = (int) $application['salary_advance_id'];
            $details[$id][] = date('M Y', strtotime((string) $application['salary_month']))
                . ' (' . date('d/m/Y', strtotime((string) $application['payment_date'])) . '): '
                . number_format((float) $application['paid_amount'], 2);
        }
        foreach ($rows as &$row) {
            $row['salary_covered_detail'] = implode('; ', $details[(int) $row['id']] ?? []);
        }
        unset($row);
        return $rows;
    }

    public function locked(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT a.*, COALESCE((SELECT SUM(p.paid_amount) FROM employee_salary_payments p
                 WHERE p.salary_advance_id = a.id AND p.status = "posted"), 0) AS used_amount
             FROM employee_salary_advances a WHERE a.id = ? FOR UPDATE'
        );
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function lockedSalaryRecord(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM employee_salary_records WHERE id = ? FOR UPDATE');
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function create(array $data): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO employee_salary_advances
             (business_source_id, branch_id, currency, advance_date, amount, treasury_account_id,
              payment_method, reference_number, remarks, entered_by_user_id)
             VALUES (:business_source_id, :branch_id, :currency, :advance_date, :amount,
                     :treasury_account_id, :payment_method, :reference_number, :remarks, :entered_by_user_id)'
        );
        $statement->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function linkPayment(int $paymentId, int $advanceId): void
    {
        $statement = $this->db->prepare(
            'UPDATE employee_salary_payments SET salary_advance_id = ? WHERE id = ? AND salary_advance_id IS NULL'
        );
        $statement->execute([$advanceId, $paymentId]);
        if ($statement->rowCount() !== 1) {
            throw new \RuntimeException('Could not link the salary advance allocation.');
        }
    }

    public function activePaymentIds(int $advanceId): array
    {
        $statement = $this->db->prepare(
            'SELECT id FROM employee_salary_payments WHERE salary_advance_id = ? AND status = "posted" ORDER BY id'
        );
        $statement->execute([$advanceId]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function eligibleForSalary(int $employeeId, int $branchId, string $currency, string $date): array
    {
        $statement = $this->db->prepare(
            'SELECT a.id, a.advance_date, a.amount,
                    COALESCE((SELECT SUM(p.paid_amount) FROM employee_salary_payments p
                        WHERE p.salary_advance_id = a.id AND p.status = "posted"), 0) AS used_amount
             FROM employee_salary_advances a
             WHERE a.business_source_id = ? AND a.branch_id = ? AND a.currency = ?
                 AND a.status = "posted" AND a.advance_date <= ?
             ORDER BY a.advance_date, a.id'
        );
        $statement->execute([$employeeId, $branchId, $currency, $date]);
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function activeApplicationsNewestFirst(int $advanceId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, salary_record_id, paid_amount FROM employee_salary_payments
             WHERE salary_advance_id = ? AND status = "posted" ORDER BY payment_date DESC, id DESC FOR UPDATE'
        );
        $statement->execute([$advanceId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function correctAmount(int $advanceId, float $amount): void
    {
        $statement = $this->db->prepare(
            'UPDATE employee_salary_advances SET amount = ? WHERE id = ? AND status = "posted"'
        );
        $statement->execute([$amount, $advanceId]);
        if ($statement->rowCount() !== 1) {
            throw new \RuntimeException('Salary advance amount could not be corrected.');
        }
    }

    public function reduceApplication(int $paymentId, float $amount, int $actorId): void
    {
        $statement = $this->db->prepare(
            'UPDATE employee_salary_payments SET paid_amount = ?, updated_by_user_id = ?
             WHERE id = ? AND salary_advance_id IS NOT NULL AND status = "posted"'
        );
        $statement->execute([$amount, $actorId, $paymentId]);
        if ($statement->rowCount() !== 1) {
            throw new \RuntimeException('Salary advance application could not be corrected.');
        }
    }

    public function void(int $advanceId, string $reason, int $actorId): void
    {
        $statement = $this->db->prepare(
            'UPDATE employee_salary_advances SET status = "void", void_reason = ?, voided_by_user_id = ?
             WHERE id = ? AND status = "posted"'
        );
        $statement->execute([$reason, $actorId, $advanceId]);
        if ($statement->rowCount() !== 1) {
            throw new \RuntimeException('Salary advance was already voided.');
        }
    }
}
