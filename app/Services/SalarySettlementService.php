<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SalaryAdvanceRepository;
use App\Repositories\SalaryRepository;
use PDO;
use RuntimeException;

/** Applies prior salary cash and any new payment as one settlement. */
final class SalarySettlementService extends Service
{
    public function pay(array $input, int $actorId, array $branchIds): array
    {
        $rawAdvance = trim((string) ($input['advance_amount'] ?? '0'));
        if ($rawAdvance === '') {
            $rawAdvance = '0';
        }
        if (! preg_match('/^[0-9]+$/', $rawAdvance)) {
            throw new RuntimeException('Enter a non-negative whole amount of salary advance to apply.');
        }
        $requested = (float) $rawAdvance;
        if ($requested <= 0) {
            return (new SalaryAdminService($this->app))->pay($input, $actorId, $branchIds);
        }

        /** @var PDO $db */
        $db = $this->app->get('db');
        $startedTransaction = ! $db->inTransaction();
        $savepoint = $startedTransaction ? null : 'salary_settlement_' . bin2hex(random_bytes(6));
        if ($startedTransaction) {
            $db->beginTransaction();
        } else {
            $db->exec('SAVEPOINT ' . $savepoint);
        }
        try {
            $recordId = (int) ($input['salary_record_id'] ?? 0);
            $repository = new SalaryAdvanceRepository($this->app);
            $record = $repository->lockedSalaryRecord($recordId);
            if ($record === null || ! in_array((int) $record['branch_id'], $branchIds, true)
                || (string) $record['status'] === 'void') {
                throw new RuntimeException('Select an accessible open salary record.');
            }
            $date = trim((string) ($input['payment_date'] ?? ''));
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < (string) $record['record_date']) {
                throw new RuntimeException('Select a valid payment date on or after the salary record date.');
            }
            [$year, $month, $day] = array_map('intval', explode('-', $date));
            if (! checkdate($month, $day, $year)) {
                throw new RuntimeException('Select a valid payment date.');
            }
            if ($requested > (float) $record['outstanding_amount'] + 0.005) {
                throw new RuntimeException('Advance to apply exceeds the salary due.');
            }
            $remaining = $requested;
            $advanceService = new SalaryAdvanceService($this->app);
            $applicationIds = [];
            foreach ($repository->eligibleForSalary(
                (int) $record['business_source_id'], (int) $record['branch_id'],
                (string) $record['currency'], $date
            ) as $advance) {
                $available = round((float) $advance['amount'] - (float) $advance['used_amount'], 2);
                if ($available <= 0.005) {
                    continue;
                }
                $applied = min($remaining, $available);
                $applicationIds[] = $advanceService->apply([
                    'advance_id' => (int) $advance['id'], 'salary_record_id' => $recordId,
                    'applied_date' => $date, 'amount' => $applied,
                ], $actorId, $branchIds);
                $remaining = round($remaining - $applied, 2);
                if ($remaining <= 0.005) {
                    break;
                }
            }
            if ($remaining > 0.005) {
                throw new RuntimeException('The available advance is less than the amount requested. No salary was changed.');
            }
            $cash = (float) ($input['paid_amount'] ?? 0);
            $deduction = (float) ($input['deduction_amount'] ?? 0);
            $result = ($cash > 0.005 || $deduction > 0.005 || $cash < 0 || $deduction < 0)
                ? (new SalaryAdminService($this->app))->pay($input, $actorId, $branchIds)
                : ['action' => 'advance_applied', 'salary_payment_id' => null];
            $result['advance_application_ids'] = $applicationIds;
            if ($startedTransaction) {
                $db->commit();
            } else {
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            return $result;
        } catch (\Throwable $e) {
            if ($startedTransaction && $db->inTransaction()) {
                $db->rollBack();
            } elseif ($savepoint !== null && $db->inTransaction()) {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
            throw $e;
        }
    }
}
