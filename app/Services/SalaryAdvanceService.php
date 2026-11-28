<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\AuditLog;
use App\Repositories\MasterDataRepository;
use App\Repositories\SalaryAdvanceRepository;
use App\Repositories\SalaryRepository;
use App\Repositories\TreasuryRepository;
use PDO;
use RuntimeException;

final class SalaryAdvanceService extends Service
{
    public function pay(array $input, int $actorId, array $branchIds): int
    {
        $branchId = (int) ($input['branch_id'] ?? 0);
        $employeeId = (int) ($input['business_source_id'] ?? 0);
        $currency = strtoupper(trim((string) ($input['currency'] ?? '')));
        $amount = round((float) ($input['amount'] ?? 0), 2);
        $date = $this->date((string) ($input['advance_date'] ?? ''));
        $method = strtolower(trim((string) ($input['payment_method'] ?? '')));
        $accountId = (int) ($input['treasury_account_id'] ?? 0);
        $master = new MasterDataRepository($this->app);
        if (! in_array($branchId, $branchIds, true)) {
            throw new RuntimeException('Select an accessible branch for the salary advance.');
        }
        $employee = $master->find('business_sources', $employeeId);
        if ($employee === null || (int) ($employee['is_active'] ?? 0) !== 1) {
            throw new RuntimeException('Select an active employee account for the advance.');
        }
        if (! in_array($currency, array_column($master->rows('currencies'), 'code'), true)) {
            throw new RuntimeException('Select a valid advance currency.');
        }
        if ($amount <= 0.005 || $amount !== round($amount)) {
            throw new RuntimeException('Enter a positive whole advance amount.');
        }
        if (! in_array($method, array_column($master->rows('payment_methods'), 'code'), true)) {
            throw new RuntimeException('Select a valid payment method.');
        }
        (new TreasuryRepository($this->app))->validatePaymentTreasuryAccount(
            $accountId, $branchId, $currency, $method, false, false, true, true
        );

        /** @var PDO $db */
        $db = $this->app->get('db');
        $startedTransaction = ! $db->inTransaction();
        if ($startedTransaction) {
            $db->beginTransaction();
        }
        try {
            $advanceId = (new SalaryAdvanceRepository($this->app))->create([
                'business_source_id' => $employeeId,
                'branch_id' => $branchId,
                'currency' => $currency,
                'advance_date' => $date,
                'amount' => $amount,
                'treasury_account_id' => $accountId,
                'payment_method' => $method,
                'reference_number' => $this->note($input['reference_number'] ?? '', 120),
                'remarks' => $this->note($input['remarks'] ?? '', 4000),
                'entered_by_user_id' => $actorId,
            ]);
            (new SalaryAccountingService($this->app))->syncAdvance($advanceId, $actorId);
            $this->audit('salary.advance.paid', $actorId, [
                'advance_id' => $advanceId, 'employee_id' => $employeeId, 'branch_id' => $branchId,
                'currency' => $currency, 'amount' => $amount, 'treasury_account_id' => $accountId,
            ]);
            if ($startedTransaction) {
                $db->commit();
            }
            return $advanceId;
        } catch (\Throwable $e) {
            if ($startedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public function apply(array $input, int $actorId, array $branchIds): int
    {
        $advanceId = (int) ($input['advance_id'] ?? 0);
        $recordId = (int) ($input['salary_record_id'] ?? 0);
        $date = $this->date((string) ($input['applied_date'] ?? date('Y-m-d')));
        /** @var PDO $db */
        $db = $this->app->get('db');
        $startedTransaction = ! $db->inTransaction();
        if ($startedTransaction) {
            $db->beginTransaction();
        }
        try {
            $repository = new SalaryAdvanceRepository($this->app);
            $advance = $repository->locked($advanceId);
            $record = $repository->lockedSalaryRecord($recordId);
            if ($advance === null || $record === null || ! in_array((int) $advance['branch_id'], $branchIds, true)
                || ! in_array((int) $record['branch_id'], $branchIds, true)
                || (string) $advance['status'] !== 'posted' || (string) $record['status'] === 'void'
                || (int) $advance['business_source_id'] !== (int) $record['business_source_id']
                || (int) $advance['branch_id'] !== (int) $record['branch_id']
                || (string) $advance['currency'] !== (string) $record['currency']) {
                throw new RuntimeException('Advance and salary must belong to the same employee, branch, and currency.');
            }
            if ($date < (string) $advance['advance_date'] || $date < (string) $record['record_date']) {
                throw new RuntimeException('Apply the advance on or after both the advance payment and salary record dates.');
            }
            $available = round((float) $advance['amount'] - (float) $advance['used_amount'], 2);
            $outstanding = round((float) $record['outstanding_amount'], 2);
            $requested = trim((string) ($input['amount'] ?? ''));
            $amount = $requested === '' ? min($available, $outstanding) : round((float) $requested, 2);
            if ($amount <= 0.005 || $amount !== round($amount) || $amount > $available + 0.005
                || $amount > $outstanding + 0.005) {
                throw new RuntimeException('Advance applied must be a positive whole amount within available credit and salary due.');
            }
            $salary = new SalaryRepository($this->app);
            $paymentId = $salary->createPayment([
                'salary_record_id' => $recordId,
                'payment_date' => $date,
                'branch_id' => (int) $record['branch_id'],
                'currency' => (string) $record['currency'],
                'payment_currency' => (string) $record['currency'],
                'payment_method' => 'salary_advance',
                'treasury_account_id' => null,
                'paid_amount' => $amount,
                'source_paid_amount' => 0,
                'exchange_rate_to_salary' => null,
                'deduction_amount' => 0,
                'deduction_reason' => null,
                'reference_number' => 'SALADV-' . $advanceId,
                'remarks' => 'Salary advance applied',
                'status' => 'posted',
                'entered_by_user_id' => $actorId,
                'updated_by_user_id' => $actorId,
            ]);
            $repository->linkPayment($paymentId, $advanceId);
            $salary->refreshRecordTotals($recordId);
            (new SalaryAccountingService($this->app))->syncPayment($paymentId, $actorId);
            $this->audit('salary.advance.applied', $actorId, [
                'advance_id' => $advanceId, 'salary_record_id' => $recordId,
                'salary_payment_id' => $paymentId, 'currency' => $advance['currency'], 'amount' => $amount,
            ]);
            if ($startedTransaction) {
                $db->commit();
            }
            return $paymentId;
        } catch (\Throwable $e) {
            if ($startedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public function correctAmount(array $input, int $actorId, array $branchIds): void
    {
        $advanceId = (int) ($input['advance_id'] ?? 0);
        $rawAmount = trim((string) ($input['amount'] ?? ''));
        $reason = $this->note($input['correction_reason'] ?? '', 500);
        if (! preg_match('/^[0-9]+$/', $rawAmount) || (float) $rawAmount <= 0) {
            throw new RuntimeException('Enter the corrected positive whole advance amount. Use Void to cancel it.');
        }
        if ($reason === null || mb_strlen($reason) < 5) {
            throw new RuntimeException('Enter a correction reason of at least five characters.');
        }
        $newAmount = (float) $rawAmount;
        /** @var PDO $db */
        $db = $this->app->get('db');
        $startedTransaction = ! $db->inTransaction();
        $savepoint = $startedTransaction ? null : 'salary_advance_correction_' . bin2hex(random_bytes(6));
        if ($startedTransaction) {
            $db->beginTransaction();
        } else {
            $db->exec('SAVEPOINT ' . $savepoint);
        }
        try {
            $repository = new SalaryAdvanceRepository($this->app);
            $advance = $repository->locked($advanceId);
            if ($advance === null || ! in_array((int) $advance['branch_id'], $branchIds, true)
                || (string) $advance['status'] !== 'posted') {
                throw new RuntimeException('The selected salary advance is not available to correct.');
            }
            $oldAmount = round((float) $advance['amount'], 2);
            if (abs($oldAmount - $newAmount) < 0.005) {
                throw new RuntimeException('The corrected amount matches the saved amount.');
            }
            $salary = new SalaryRepository($this->app);
            $accounting = new SalaryAccountingService($this->app);
            $toRelease = max(0, round((float) $advance['used_amount'] - $newAmount, 2));
            $changedApplications = [];
            if ($toRelease > 0.005) {
                foreach ($repository->activeApplicationsNewestFirst($advanceId) as $application) {
                    if ($toRelease <= 0.005) {
                        break;
                    }
                    $paymentId = (int) $application['id'];
                    $recordId = (int) $application['salary_record_id'];
                    $record = $repository->lockedSalaryRecord($recordId);
                    if ($record === null || ! in_array((int) $record['branch_id'], $branchIds, true)) {
                        throw new RuntimeException('An applied salary is outside your accessible branches.');
                    }
                    $oldApplied = round((float) $application['paid_amount'], 2);
                    $released = min($oldApplied, $toRelease);
                    $remaining = round($oldApplied - $released, 2);
                    if ($remaining <= 0.005) {
                        $salary->voidPayment($paymentId, $reason, $actorId);
                    } else {
                        $repository->reduceApplication($paymentId, $remaining, $actorId);
                    }
                    $salary->refreshRecordTotals($recordId);
                    $accounting->syncPayment($paymentId, $actorId);
                    $changedApplications[] = [
                        'salary_payment_id' => $paymentId, 'salary_record_id' => $recordId,
                        'applied_before' => $oldApplied, 'applied_after' => $remaining,
                    ];
                    $toRelease = round($toRelease - $released, 2);
                }
                if ($toRelease > 0.005) {
                    throw new RuntimeException('Could not release enough salary applications for this correction.');
                }
            }
            $repository->correctAmount($advanceId, $newAmount);
            $accounting->syncAdvance($advanceId, $actorId);
            $this->audit('salary.advance.amount_corrected', $actorId, [
                'advance_id' => $advanceId, 'amount_before' => $oldAmount,
                'amount_after' => $newAmount, 'currency' => $advance['currency'],
                'treasury_account_id' => $advance['treasury_account_id'],
                'applications_changed' => $changedApplications, 'reason' => $reason,
            ]);
            if ($startedTransaction) {
                $db->commit();
            } else {
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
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

    public function void(array $input, int $actorId, array $branchIds): void
    {
        $advanceId = (int) ($input['advance_id'] ?? 0);
        $reason = $this->note($input['void_reason'] ?? '', 500);
        if ($reason === null || mb_strlen($reason) < 5) {
            throw new RuntimeException('Enter a reason of at least five characters to void the advance.');
        }
        /** @var PDO $db */
        $db = $this->app->get('db');
        $startedTransaction = ! $db->inTransaction();
        if ($startedTransaction) {
            $db->beginTransaction();
        }
        try {
            $repository = new SalaryAdvanceRepository($this->app);
            $advance = $repository->locked($advanceId);
            if ($advance === null || ! in_array((int) $advance['branch_id'], $branchIds, true)
                || (string) $advance['status'] !== 'posted') {
                throw new RuntimeException('The selected salary advance is not available to void.');
            }
            $salary = new SalaryRepository($this->app);
            $accounting = new SalaryAccountingService($this->app);
            $reopened = [];
            foreach ($repository->activePaymentIds($advanceId) as $paymentId) {
                $payment = $salary->findPayment($paymentId, $branchIds);
                if ($payment === null) {
                    throw new RuntimeException('An advance allocation is outside your accessible branches.');
                }
                $salary->voidPayment($paymentId, $reason, $actorId);
                $accounting->syncPayment($paymentId, $actorId);
                $recordId = (int) $payment['salary_record_id'];
                $salary->refreshRecordTotals($recordId);
                $reopened[$recordId] = true;
            }
            $repository->void($advanceId, $reason, $actorId);
            $accounting->syncAdvance($advanceId, $actorId);
            $this->audit('salary.advance.voided', $actorId, [
                'advance_id' => $advanceId, 'currency' => $advance['currency'],
                'amount' => (float) $advance['amount'], 'reopened_salary_record_ids' => array_keys($reopened),
                'reason' => $reason,
            ]);
            if ($startedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($startedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private function date(string $value): string
    {
        $value = trim($value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new RuntimeException('Select a valid date.');
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        if (! checkdate($month, $day, $year)) {
            throw new RuntimeException('Select a valid date.');
        }
        return $value;
    }

    private function note(mixed $value, int $length): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : mb_substr($value, 0, $length);
    }

    private function audit(string $event, int $actorId, array $details): void
    {
        AuditLog::recordRequired($this->app, $event, [
            'user_id' => $actorId, 'request_id' => app_request_id(), 'details' => $details,
        ]);
    }
}
