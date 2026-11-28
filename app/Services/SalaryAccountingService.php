<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Repositories\AccountingRepository;
use App\Repositories\SalaryAccountingRepository;
use PDO;
use RuntimeException;

/** Keeps salary source rows and their cash/expense journals in the same transaction. */
final class SalaryAccountingService
{
    private PDO $db;
    private AccountingRepository $accounting;
    private SalaryAccountingRepository $repository;

    public function __construct(App $app)
    {
        $this->db = $app->get('db');
        $this->accounting = new AccountingRepository($app);
        $this->repository = new SalaryAccountingRepository($app);
    }

    public function syncRecord(int $recordId, int $actorId, bool $replace = true): void
    {
        $this->requireTransaction();
        $record = $this->repository->record($recordId);
        if ($record === null) {
            throw new RuntimeException('Salary record not found for journal posting.');
        }
        if (! $this->prepareSource('record', $recordId, $actorId, $replace)) {
            return;
        }
        if (strtolower((string) $record['status']) === 'void') {
            return;
        }
        $amount = round((float) $record['gross_debit_amount'], 2);
        if ($amount <= 0) {
            return;
        }
        $this->link('record', $recordId, $this->post(
            (int) $record['branch_id'], (string) $record['record_date'], (string) $record['currency'],
            'salary_record_posted', 'SALREC-' . $recordId, $actorId,
            [
                $this->line('SALARY_EXPENSE', $amount, 0, 'Salary expense recognized'),
                $this->line('SALARY_PAYABLE', 0, $amount, 'Salary owed to employee'),
            ]
        ));
    }

    public function syncPayment(int $paymentId, int $actorId, bool $replace = true): void
    {
        $this->requireTransaction();
        $payment = $this->repository->payment($paymentId);
        if ($payment === null) {
            throw new RuntimeException('Salary payment not found for journal posting.');
        }
        if (! $this->prepareSource('payment', $paymentId, $actorId, $replace)) {
            return;
        }
        if (strtolower((string) $payment['status']) === 'void') {
            return;
        }

        $salaryCurrency = (string) $payment['salary_currency'];
        $salaryBranch = (int) $payment['salary_branch_id'];
        $paymentCurrency = (string) ($payment['payment_currency'] ?: $payment['currency']);
        $paid = round((float) $payment['paid_amount'], 2);
        $sourcePaid = round((float) ($payment['source_paid_amount'] ?? $paid), 2);
        $deduction = round((float) $payment['deduction_amount'], 2);
        $date = (string) $payment['payment_date'];
        $reference = 'SALPAY-' . $paymentId;
        $historicalSettlement = (int) ($payment['historical_cash_settled'] ?? 0) === 1;

        $advanceId = (int) ($payment['salary_advance_id'] ?? 0);
        if ($advanceId > 0) {
            if ($historicalSettlement) {
                throw new RuntimeException('Advance applications cannot be historical cash settlements.');
            }
            $advance = $this->repository->advance($advanceId);
            if ($advance === null || (string) $advance['status'] !== 'posted'
                || (int) $advance['business_source_id'] !== (int) $payment['salary_employee_id']
                || (int) $advance['branch_id'] !== $salaryBranch
                || (string) $advance['currency'] !== $salaryCurrency
                || $sourcePaid > 0.005 || $deduction > 0.005) {
                throw new RuntimeException('Salary advance allocation does not match the employee, branch, or currency.');
            }
            $this->link('payment', $paymentId, $this->post(
                $salaryBranch, $date, $salaryCurrency, 'salary_advance_applied', $reference, $actorId,
                [
                    $this->line('SALARY_PAYABLE', $paid, 0, 'Salary due settled from advance'),
                    $this->line('SALARY_ADVANCES', 0, $paid, 'Employee advance applied to salary'),
                ]
            ));
            return;
        }

        if ($paid > 0) {
            $cash = $this->repository->cashAccount((int) $payment['treasury_account_id']);
            if ($cash === null || (string) $cash['currency'] !== $paymentCurrency
                || (int) $cash['branch_id'] !== (int) $payment['branch_id']
                || (string) $cash['account_code'] !== (string) $cash['linked_code']) {
                throw new RuntimeException('Salary payment cash account does not match its saved branch or currency.');
            }
            if ($salaryCurrency === $paymentCurrency && abs($paid - $sourcePaid) > 0.005) {
                throw new RuntimeException('Same-currency salary payment has unequal source and settlement amounts.');
            }
            if ($historicalSettlement && $salaryCurrency !== $paymentCurrency) {
                throw new RuntimeException('Historical salary settlement requires the same salary and payment currency.');
            }
            $this->link('payment', $paymentId, $this->post(
                $salaryBranch, $date, $salaryCurrency,
                $historicalSettlement ? 'salary_payment_historical_settled' : 'salary_payment_settled',
                $reference, $actorId,
                [
                    $this->line('SALARY_PAYABLE', $paid, 0, 'Salary due settled'),
                    $this->line(
                        $historicalSettlement ? 'SALARY_HISTORICAL_SETTLEMENT'
                            : ($salaryCurrency === $paymentCurrency ? (string) $cash['account_code'] : 'SALARY_FX_CLEARING'),
                        0, $paid,
                        $historicalSettlement ? 'Historical salary cash included before payroll accounting cutover'
                            : ($salaryCurrency === $paymentCurrency ? 'Salary paid from treasury' : 'Salary currency settlement bridge')
                    ),
                ]
            ));
            if ($salaryCurrency !== $paymentCurrency) {
                $this->link('payment', $paymentId, $this->post(
                    (int) $payment['branch_id'], $date, $paymentCurrency, 'salary_payment_cash_outflow', $reference, $actorId,
                    [
                        $this->line('SALARY_FX_CLEARING', $sourcePaid, 0, 'Payment currency settlement bridge'),
                        $this->line((string) $cash['account_code'], 0, $sourcePaid, 'Salary paid from treasury'),
                    ]
                ));
            }
        }
        if ($deduction > 0) {
            $this->link('payment', $paymentId, $this->post(
                $salaryBranch, $date, $salaryCurrency, 'salary_deduction_posted', $reference, $actorId,
                [
                    $this->line('SALARY_PAYABLE', $deduction, 0, 'Salary deduction settled'),
                    $this->line('SALARY_EXPENSE', 0, $deduction, 'Salary deduction reduces expense'),
                ]
            ));
        }
    }

    public function syncAdvance(int $advanceId, int $actorId, bool $replace = true): void
    {
        $this->requireTransaction();
        $advance = $this->repository->advance($advanceId);
        if ($advance === null) {
            throw new RuntimeException('Salary advance not found for journal posting.');
        }
        if (! $this->prepareSource('advance', $advanceId, $actorId, $replace)) {
            return;
        }
        if ((string) $advance['status'] === 'void') {
            return;
        }
        $cash = $this->repository->cashAccount((int) $advance['treasury_account_id']);
        if ($cash === null || (int) $cash['branch_id'] !== (int) $advance['branch_id']
            || (string) $cash['currency'] !== (string) $advance['currency']
            || (string) $cash['account_code'] !== (string) $cash['linked_code']) {
            throw new RuntimeException('Salary advance cash account does not match its saved branch or currency.');
        }
        $amount = round((float) $advance['amount'], 2);
        $this->link('advance', $advanceId, $this->post(
            (int) $advance['branch_id'], (string) $advance['advance_date'], (string) $advance['currency'],
            'salary_advance_paid', 'SALADV-' . $advanceId, $actorId,
            [
                $this->line('SALARY_ADVANCES', $amount, 0, 'Advance paid to employee'),
                $this->line((string) $cash['account_code'], 0, $amount, 'Advance paid from treasury'),
            ]
        ));
    }

    private function prepareSource(string $kind, int $id, int $actorId, bool $replace): bool
    {
        $links = $this->repository->activeLinks($kind, $id);
        if ($links !== [] && ! $replace) {
            return false;
        }
        foreach ($links as $link) {
            $journalId = (int) $link['journal_entry_id'];
            $this->accounting->reverseJournalEntry($journalId, [
                'source_type' => 'salary_journal_reversed',
                'source_reference' => 'SALREV-' . $kind . '-' . $id . '-' . $journalId,
                'entry_date' => date('Y-m-d'),
                'actor_user_id' => $actorId,
            ]);
            $this->repository->deactivateLink((int) $link['id']);
        }
        return true;
    }

    private function post(int $branch, string $date, string $currency, string $type, string $reference, int $actorId, array $lines): int
    {
        return $this->accounting->postJournalEntry([
            'branch_id' => $branch,
            'booking_reference' => null,
            'source_type' => $type,
            'source_reference' => $reference,
            'entry_date' => $date,
            'currency' => $currency,
            'narration' => $type . ' ' . $reference,
            'actor_user_id' => $actorId,
        ], $lines);
    }

    private function link(string $kind, int $id, int $journalId): void
    {
        $this->repository->link($kind, $id, $journalId);
    }

    private function line(string $code, float $debit, float $credit, string $description): array
    {
        return [
            'account_code' => $code,
            'debit_amount' => $debit,
            'credit_amount' => $credit,
            'line_description' => $description,
        ];
    }

    private function requireTransaction(): void
    {
        if (! $this->db->inTransaction()) {
            throw new RuntimeException('Salary accounting must run inside the salary transaction.');
        }
        $this->repository->ensureAccounts();
    }
}
