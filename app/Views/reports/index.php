<?php

$reportOptions = is_array($reportOptions ?? null) ? $reportOptions : [];
$branchOptions = is_array($branchOptions ?? null) ? $branchOptions : [];
$filters = is_array($filters ?? null) ? $filters : [];
$columns = is_array($columns ?? null) ? $columns : [];
$rows = is_array($rows ?? null) ? $rows : [];
$summaryCards = is_array($summaryCards ?? null) ? $summaryCards : [];
$groupedSummaryCards = [];
$regularSummaryCards = [];
foreach ($summaryCards as $summaryCard) {
    $groupKey = trim((string) ($summaryCard['group'] ?? ''));
    if ($groupKey === '') {
        $regularSummaryCards[] = $summaryCard;
        continue;
    }

    if (! isset($groupedSummaryCards[$groupKey])) {
        $groupedSummaryCards[$groupKey] = [
            'title' => (string) (($summaryCard['group_title'] ?? '') !== '' ? $summaryCard['group_title'] : $groupKey),
            'cards' => [],
        ];
    }

    $groupedSummaryCards[$groupKey]['cards'][] = $summaryCard;
}
$supplierCurrencyCards = [];
if (in_array(($selectedReport ?? ''), ['supplier_ledger', 'supplier_all_payments'], true)) {
    foreach ($regularSummaryCards as $summaryCard) {
        $label = (string) ($summaryCard['label'] ?? '');
        $currency = preg_match('/\/ ([A-Z]{3})$/', $label, $matches) === 1 ? $matches[1] : 'Other';
        $supplierCurrencyCards[$currency][] = $summaryCard;
    }
    $currencyOrder = ['AED' => 0, 'PKR' => 1, 'USD' => 2];
    uksort($supplierCurrencyCards, static fn (string $left, string $right): int =>
        (($currencyOrder[$left] ?? 99) <=> ($currencyOrder[$right] ?? 99)) ?: strcmp($left, $right));
}
$supplierAdvanceCurrencyCards = [];
if (($selectedReport ?? '') === 'prepaid_supplier_ledger') {
    foreach ($regularSummaryCards as $summaryCard) {
        $label = (string) ($summaryCard['label'] ?? '');
        $currency = preg_match('/\/ ([A-Z]{3})$/', $label, $matches) === 1 ? $matches[1] : 'Other';
        $supplierAdvanceCurrencyCards[$currency][] = $summaryCard;
    }
    $currencyOrder = ['PKR' => 0, 'AED' => 1, 'USD' => 2];
    uksort($supplierAdvanceCurrencyCards, static fn (string $left, string $right): int =>
        (($currencyOrder[$left] ?? 99) <=> ($currencyOrder[$right] ?? 99)) ?: strcmp($left, $right));
}
$serviceProfitCurrencyCards = [];
if (($selectedReport ?? '') === 'service_profit') {
    foreach ($regularSummaryCards as $summaryCard) {
        $label = (string) ($summaryCard['label'] ?? '');
        $currency = preg_match('/\/ ([A-Z]{3})$/', $label, $matches) === 1 ? $matches[1] : 'Other';
        $serviceProfitCurrencyCards[$currency][] = $summaryCard;
    }
    $currencyOrder = ['AED' => 0, 'PKR' => 1, 'USD' => 2];
    uksort($serviceProfitCurrencyCards, static fn (string $left, string $right): int =>
        (($currencyOrder[$left] ?? 99) <=> ($currencyOrder[$right] ?? 99)) ?: strcmp($left, $right));
}
$receivableAgingSummaryRows = is_array($receivableAgingSummaryRows ?? null) ? $receivableAgingSummaryRows : [];
$receivableAgingSummaryColumns = is_array($receivableAgingSummaryColumns ?? null) ? $receivableAgingSummaryColumns : [];
$customerOutstandingSummaryRows = is_array($customerOutstandingSummaryRows ?? null) ? $customerOutstandingSummaryRows : [];
$customerOutstandingSummaryColumns = is_array($customerOutstandingSummaryColumns ?? null) ? $customerOutstandingSummaryColumns : [];
$supplierAdvanceSummaryRows = is_array($supplierAdvanceSummaryRows ?? null) ? $supplierAdvanceSummaryRows : [];
$supplierAdvanceSummaryColumns = is_array($supplierAdvanceSummaryColumns ?? null) ? $supplierAdvanceSummaryColumns : [];
$businessSourceOptions = is_array($businessSourceOptions ?? null) ? $businessSourceOptions : [];
$expenseCategoryOptions = is_array($expenseCategoryOptions ?? null) ? $expenseCategoryOptions : [];
$customerOptions = is_array($customerOptions ?? null) ? $customerOptions : [];
$supplierOptions = is_array($supplierOptions ?? null) ? $supplierOptions : [];
$selectedReport = (string) ($selectedReport ?? 'receivable_aging');
$showTraceColumn = (bool) ($showTraceColumn ?? false);
$customerLedgerReports = ['customer_outstanding', 'customer_ledger', 'customer_detail_ledger'];
$accountFilteredReports = array_merge($customerLedgerReports, ['customer_advance_ledger', 'actual_money_voucher_ledger', 'booking_voucher_ledger', 'financial_correction_register', 'reversed_linked_adjustments', 'receivable_aging', 'payable_aging', 'supplier_ledger', 'supplier_outstanding', 'supplier_receivable', 'payable_refunds', 'service_profit', 'loss_report', 'salary_report', 'salary_advance_report', 'reminder_hub']);
$supplierFilteredReports = ['prepaid_supplier_ledger', 'supplier_postpaid_payments', 'supplier_prepaid_payments', 'supplier_all_payments', 'supplier_outstanding', 'supplier_receivable', 'payable_refunds', 'payable_aging', 'supplier_ledger', 'reversed_linked_adjustments', 'actual_money_voucher_ledger', 'booking_voucher_ledger', 'service_profit', 'loss_report'];
$debitCreditFilteredReports = ['money_in_out_ledger', 'cash_bank_ledger', 'customer_outstanding', 'customer_ledger', 'customer_detail_ledger', 'supplier_ledger', 'booking_voucher_ledger', 'actual_money_voucher_ledger'];
$customerFilteredReports = ['customer_outstanding', 'receivable_aging', 'customer_ledger', 'customer_detail_ledger', 'customer_advance_ledger', 'actual_money_voucher_ledger', 'booking_voucher_ledger', 'loss_report', 'reminder_hub'];
$wideViewReports = array_merge($customerLedgerReports, ['customer_advance_ledger', 'actual_money_voucher_ledger', 'booking_voucher_ledger', 'receivable_aging', 'airline_payable_report', 'supplier_receivable', 'payable_refunds', 'supplier_ledger', 'supplier_prepaid_payments', 'prepaid_supplier_ledger', 'financial_correction_register', 'reversed_linked_adjustments', 'expense_register', 'salary_report', 'salary_advance_report', 'money_in_out_ledger', 'internal_treasury_transfer', 'cash_bank_ledger', 'issue_reissue_refund_register', 'service_profit', 'loss_report', 'reminder_hub']);
$printableReportKeys = ['receivable_aging', 'customer_outstanding', 'customer_detail_ledger', 'customer_advance_ledger', 'actual_money_voucher_ledger', 'booking_voucher_ledger', 'customer_departure_register', 'expense_register', 'salary_report', 'salary_advance_report', 'money_in_out_ledger', 'internal_treasury_transfer', 'cash_bank_ledger', 'cash_flow', 'cash_bank_position', 'supplier_ledger', 'supplier_outstanding', 'supplier_receivable', 'payable_refunds', 'airline_payable_report', 'supplier_postpaid_payments', 'supplier_prepaid_payments', 'supplier_all_payments', 'prepaid_supplier_ledger', 'reversed_linked_adjustments', 'service_profit', 'loss_report'];
$canCorrectSupplierAdvances = \App\Helpers\Auth::isFinancialAdmin();
if ($selectedReport === 'prepaid_supplier_ledger' && ! $canCorrectSupplierAdvances) {
    $columns = array_values(array_filter($columns, static fn (array $column): bool => ($column['key'] ?? '') !== 'action'));
}

$formatReportDate = static function (?string $value): string {
    $date = trim((string) $value);
    if ($date === '') {
        return '';
    }

    $timestamp = strtotime($date);

    return $timestamp !== false ? date('d/m/Y', $timestamp) : $date;
};

$formatReportTableDate = static function (string $columnKey, string $value): string {
    $normalized = trim($value);
    if ($normalized === '' || $normalized === '-' || strtoupper($normalized) === 'N/A') {
        return $value;
    }

    if (! str_contains($columnKey, 'date') && ! str_ends_with($columnKey, '_at')) {
        return $value;
    }

    $timestamp = strtotime($normalized);
    if ($timestamp === false) {
        return $value;
    }

    return str_contains($normalized, ':')
        ? date('d/m/Y H:i', $timestamp)
        : date('d/m/Y', $timestamp);
};

$renderReportHeaderLabel = static function (string $reportKey, string $columnKey, string $label): string {
    if ($reportKey === 'customer_ledger' && in_array($columnKey, ['transaction_reference', 'debit_amount', 'credit_amount'], true)) {
        $parts = explode(' / ', $label, 2);
        if (count($parts) === 2) {
            return '<span class="report-header-stack">' . e($parts[0] . ' /') . '<br>' . e($parts[1]) . '</span>';
        }
    }

    if ($reportKey !== 'prepaid_supplier_ledger') {
        return e($label);
    }

    $stackedLabels = [
        'total_advance_paid' => 'Total Advance<br>Paid',
        'total_advance_used' => 'Advance Used<br>/ Spent',
        'remaining_advance_balance' => 'Available<br>Balance',
        'advance_payments_count' => 'Advance<br>Entries',
        'advance_uses_count' => 'Usage<br>Entries',
        'last_advance_date' => 'Last Advance<br>Date',
        'last_used_date' => 'Last Used<br>Date',
        'payment_date' => 'Payment<br>Date',
        'customer_name' => 'Customer',
        'booking_reference' => 'Booking',
        'deposit_amount' => 'Advance<br>Paid',
        'used_amount' => 'Advance<br>Used',
        'available_amount' => 'Available<br>Balance',
        'advance_no' => 'Advance<br>No.',
        'payment_method' => 'Payment<br>Method',
        'treasury_account_name' => 'Source<br>Account',
        'reference_no' => 'Reference',
    ];

    if (!isset($stackedLabels[$columnKey])) {
        return e($label);
    }

    return '<span class="report-header-stack">' . $stackedLabels[$columnKey] . '</span>';
};

$normalizePhoneDigits = static function (?string $value, ?string $branchName = null): string {
    $raw = trim((string) $value);
    if ($raw === '' || $raw === '-') {
        return '';
    }

    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if ($digits === '') {
        return '';
    }

    if (str_starts_with($digits, '00')) {
        $digits = substr($digits, 2);
    }

    if (str_starts_with($digits, '92') || str_starts_with($digits, '971') || str_starts_with($digits, '964')) {
        return $digits;
    }

    $branch = strtolower(trim((string) $branchName));
    $isUaeBranch = $branch !== '' && (str_contains($branch, 'noble') || str_contains($branch, 'dubai') || str_contains($branch, 'uae'));
    $isPakistanBranch = $branch !== '' && (str_contains($branch, 'imdad') || str_contains($branch, 'swat') || str_contains($branch, 'pakistan'));

    if (str_starts_with($digits, '0')) {
        $localDigits = ltrim($digits, '0');
        if ($localDigits === '') {
            return '';
        }

        if ($isUaeBranch) {
            return '971' . $localDigits;
        }

        if ($isPakistanBranch) {
            return '92' . $localDigits;
        }

        return $localDigits;
    }

    if ($isUaeBranch && strlen($digits) === 9 && str_starts_with($digits, '5')) {
        return '971' . $digits;
    }

    if ($isPakistanBranch && strlen($digits) === 10 && str_starts_with($digits, '3')) {
        return '92' . $digits;
    }

    return $digits;
};

$renderWhatsAppCell = static function (string $cellValue, array $row) use ($normalizePhoneDigits): string {
    if ($cellValue === '' || $cellValue === '-' || strtoupper($cellValue) === 'N/A') {
        return e($cellValue !== '' ? $cellValue : '-');
    }

    $phoneDigits = $normalizePhoneDigits($cellValue, (string) ($row['branch_name'] ?? ''));
    $phoneLabel = e($cellValue);

    if ($phoneDigits === '') {
        return $phoneLabel;
    }

    return '<span class="reminder-contact-actions">'
        . '<span class="reminder-contact-call">' . $phoneLabel . '</span>'
        . '<a class="reminder-contact-quicklink reminder-contact-quicklink--whatsapp" href="'
        . e('https://wa.me/' . $phoneDigits)
        . '" target="_blank" rel="noopener">WhatsApp</a></span>';
};

$dateFrom = (string) ($filters['dateFrom'] ?? '');
$dateTo = (string) ($filters['dateTo'] ?? '');
$asOfDate = (string) ($filters['asOfDate'] ?? date('Y-m-d'));
$selectedBranchId = (int) ($filters['branchId'] ?? 0);
$selectedCurrency = (string) ($filters['currency'] ?? '');
$selectedBusinessSourceId = (int) ($filters['businessSourceId'] ?? 0);
$selectedExpenseCategoryId = (int) ($filters['expenseCategoryId'] ?? 0);
$selectedCustomerName = (string) ($filters['customerName'] ?? '');
$selectedSupplierId = (int) ($filters['supplierId'] ?? 0);
$selectedAirline = (string) ($filters['airline'] ?? '');
$selectedBookingReference = (string) ($filters['bookingReference'] ?? '');
$selectedCashBankReference = (string) ($filters['cashBankReference'] ?? '');
$selectedTicketRegisterType = (string) ($filters['ticketRegisterType'] ?? 'all');
$advanceBalanceView = (string) ($filters['advanceBalanceView'] ?? 'all');
$reminderStatus = (string) ($filters['reminderStatus'] ?? 'active');
$reminderType = (string) ($filters['reminderType'] ?? '');
$reminderServiceType = (string) ($filters['reminderServiceType'] ?? '');
$reminderPriority = (string) ($filters['reminderPriority'] ?? '');
$reminderSearch = (string) ($filters['reminderSearch'] ?? '');
$reminderStatusOptions = is_array($reminderStatusOptions ?? null) ? $reminderStatusOptions : [];
$reminderPriorityOptions = is_array($reminderPriorityOptions ?? null) ? $reminderPriorityOptions : [];
$reminderTypeFilterOptions = is_array($reminderTypeFilterOptions ?? null) ? $reminderTypeFilterOptions : [];
$reminderServiceTypeOptions = is_array($reminderServiceTypeOptions ?? null) ? $reminderServiceTypeOptions : [];
$treasurySourceTypeOptions = is_array($treasurySourceTypeOptions ?? null) ? $treasurySourceTypeOptions : [];
$treasuryTransferTypeOptions = is_array($treasuryTransferTypeOptions ?? null) ? $treasuryTransferTypeOptions : [];
$treasuryTransferStatusOptions = is_array($treasuryTransferStatusOptions ?? null) ? $treasuryTransferStatusOptions : [];
$treasuryAccountOptions = is_array($treasuryAccountOptions ?? null) ? $treasuryAccountOptions : [];
$showAdvanceBalanceViewFilter = in_array($selectedReport, ['prepaid_supplier_ledger', 'supplier_postpaid_payments', 'supplier_prepaid_payments', 'supplier_all_payments'], true);
$selectedTreasurySourceType = (string) ($filters['treasurySourceType'] ?? 'all');
$selectedTreasuryTransferType = (string) ($filters['treasuryTransferType'] ?? 'all');
$selectedTreasuryTransferStatus = (string) ($filters['treasuryTransferStatus'] ?? 'all');
$selectedSourceTreasuryAccountId = (int) ($filters['sourceTreasuryAccountId'] ?? 0);
$selectedDestinationTreasuryAccountId = (int) ($filters['destinationTreasuryAccountId'] ?? 0);
$selectedTreasuryAccountId = (int) ($filters['treasuryAccountId'] ?? 0);
$selectedSourceCurrency = (string) ($filters['sourceCurrency'] ?? '');
$selectedDestinationCurrency = (string) ($filters['destinationCurrency'] ?? '');
$selectedTreasuryTransferSearch = (string) ($filters['treasuryTransferSearch'] ?? '');
$selectedCashBankAmount = $filters['cashBankAmount'] ?? null;
$selectedDebitAmount = $filters['debitAmount'] ?? null;
$selectedCreditAmount = $filters['creditAmount'] ?? null;
$selectedBranchLabel = 'All Accessible Branches';
$selectedBusinessSourceLabel = 'All Accounts';
$selectedExpenseCategoryLabel = 'All Categories';
$selectedCustomerLabel = 'All Customers';
$selectedSupplierLabel = 'All Suppliers';
$selectedTreasuryAccountLabel = 'All Treasury Accounts';
foreach ($treasuryAccountOptions as $treasuryAccountOption) {
    if ((int) ($treasuryAccountOption['id'] ?? 0) === $selectedTreasuryAccountId && $selectedTreasuryAccountId > 0) {
        $selectedTreasuryAccountLabel = (string) ($treasuryAccountOption['account_name'] ?? 'Treasury Account');
        break;
    }
}

if ($selectedBranchId > 0) {
    foreach ($branchOptions as $branchOption) {
        if ((int) ($branchOption['id'] ?? 0) !== $selectedBranchId) {
            continue;
        }

        $selectedBranchLabel = (string) ($branchOption['name'] ?? 'Selected Branch');
        if (! empty($branchOption['city'])) {
            $selectedBranchLabel .= ' - ' . (string) $branchOption['city'];
        }
        break;
    }
}

if ($selectedBusinessSourceId > 0) {
    foreach ($businessSourceOptions as $businessSourceOption) {
        if ((int) ($businessSourceOption['id'] ?? 0) !== $selectedBusinessSourceId) {
            continue;
        }

        $selectedBusinessSourceLabel = (string) ($businessSourceOption['name'] ?? 'Selected Account');
        break;
    }
}

if ($selectedExpenseCategoryId > 0) {
    foreach ($expenseCategoryOptions as $expenseCategoryOption) {
        if ((int) ($expenseCategoryOption['id'] ?? 0) !== $selectedExpenseCategoryId) {
            continue;
        }

        $selectedExpenseCategoryLabel = (string) ($expenseCategoryOption['name'] ?? 'Selected Category');
        break;
    }
}

if ($selectedCustomerName !== '') {
    $selectedCustomerLabel = $selectedCustomerName;
}

if ($selectedSupplierId > 0) {
    foreach ($supplierOptions as $supplierOption) {
        if ((int) ($supplierOption['id'] ?? 0) !== $selectedSupplierId) {
            continue;
        }

        $selectedSupplierLabel = (string) ($supplierOption['name'] ?? 'Selected Supplier');
        break;
    }
}

if ($dateFrom !== '' && $dateTo !== '') {
    $reportPeriodLabel = $formatReportDate($dateFrom) . ' to ' . $formatReportDate($dateTo);
} elseif ($dateFrom !== '') {
    $reportPeriodLabel = 'From ' . $formatReportDate($dateFrom);
} elseif ($dateTo !== '') {
    $reportPeriodLabel = 'Up to ' . $formatReportDate($dateTo);
} else {
    $reportPeriodLabel = 'All dates';
}

$formattedAsOfDate = $formatReportDate($asOfDate);

if ($selectedReport === 'receivable_aging') {
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | As of: ' . $formattedAsOfDate
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Basis: Aging by due date';
} elseif ($selectedReport === 'prepaid_supplier_ledger') {
    $balanceViewLabel = match ($advanceBalanceView) {
        'only_available' => 'Only available balance',
        'fully_used' => 'Only fully used advances',
        default => 'All advance suppliers',
    };
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Balance view: ' . $balanceViewLabel
        . ' | Shows prepaid supplier advances, used/spent amounts, and remaining supplier advance balances grouped by supplier, branch, and currency.';
} elseif (in_array($selectedReport, ['supplier_postpaid_payments', 'supplier_prepaid_payments', 'supplier_all_payments'], true)) {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $scopeLabel = match ($selectedReport) {
        'supplier_postpaid_payments' => 'Supplier payment allocation register',
        'supplier_prepaid_payments' => 'Supplier advance register',
        default => 'Combined supplier payment register',
    };
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: ' . $scopeLabel;
} elseif ($selectedReport === 'unallocated_money') {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: Customer receipt credits, unallocated supplier payments, and available supplier advances. Click a receipt/payment number to open the source document.';
} elseif ($selectedReport === 'void_reversal_register') {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: Voided customer receipts and supplier payments with reversal references, reasons, users, and journal linkage where available.';
} elseif ($selectedReport === 'reversed_linked_adjustments') {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Account: ' . $selectedBusinessSourceLabel
        . ' | Supplier: ' . $selectedSupplierLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: Historical linked adjustments and their reversals only. Both entries remain visible when either date matches. No amount here changes a current ledger balance.';
} elseif ($selectedReport === 'finance_audit_trail') {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: Finance-related audit events for receipts, supplier payments, supplier advances, allocations, metadata edits, and void actions.';
} elseif ($selectedReport === 'reminder_hub') {
    $reportContextLine = 'Due window: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Scope: Global follow-up queue across reminders. Click customer for profile details, or use booking/open for the booking file.';
} elseif ($selectedReport === 'accounting_integrity') {
    $reportContextLine = 'Branch: ' . $selectedBranchLabel
        . ' | Scope: Read-only accounting exception checks for journals, receivables, payables, receipts, supplier payments, and supplier advances.';
} elseif ($selectedReport === 'customer_departure_register') {
    $reportContextLine = 'Departure window: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Scope: Passenger-wise departure list with booking, customer contact, route, PNR, and ticket reference.';
} elseif ($selectedReport === 'customer_outstanding') {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Account: ' . $selectedBusinessSourceLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: Customer ledger summary first, then invoice/service-level outstanding detail.';
} elseif ($selectedReport === 'customer_ledger') {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Account: ' . $selectedBusinessSourceLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: Customer ledger summary first, then all invoice/service detail, including paid and open invoices.';
} elseif ($selectedReport === 'customer_detail_ledger') {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Account: ' . $selectedBusinessSourceLabel
        . ' | Customer: ' . $selectedCustomerLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: Customer-wise detailed ledger with booking links, passenger, route, debit, credit, and balance.';
} elseif ($selectedReport === 'financial_correction_register') {
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Account: ' . $selectedBusinessSourceLabel
        . ' | Scope: Audit register for after-sale pricing corrections with old and new values plus release impact.';
} elseif ($selectedReport === 'expense_register') {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Category: ' . $selectedExpenseCategoryLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Scope: Posted business-expense register with branch, category, payment method, reference, and entered-by trail.';
} elseif (in_array($selectedReport, ['money_in_out_ledger', 'cash_bank_ledger', 'actual_money_voucher_ledger', 'booking_voucher_ledger'], true)) {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $sourceLabel = (string) ($treasurySourceTypeOptions[$selectedTreasurySourceType] ?? 'All Sources');
    $moneyHolderId = (int) ($_GET['money_account_holder_id'] ?? 0);
    $moneyHolderLabel = $moneyHolderId === -1 ? 'No Account Holder' : 'All Account Holders / Other';
    foreach (($moneyAccountHolderOptions ?? []) as $holder) {
        if ($moneyHolderId > 0 && (int) ($holder['id'] ?? 0) === $moneyHolderId) {
            $moneyHolderLabel = (string) ($holder['name'] ?? 'Account Holder');
            break;
        }
    }
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Currency: ' . $currencyLabel
        . ($selectedReport === 'cash_bank_ledger' ? ' | Treasury account: ' . $selectedTreasuryAccountLabel : '')
        . ($selectedReport === 'cash_bank_ledger' ? ' | Source: ' . $sourceLabel : '')
        . ($selectedReport === 'cash_bank_ledger' && $selectedCashBankReference !== '' ? ' | Reference: ' . $selectedCashBankReference : '')
        . ($selectedReport === 'money_in_out_ledger'
            ? ' | Account Holder: ' . $moneyHolderLabel
            : '')
        . (! in_array($selectedReport, ['cash_bank_ledger', 'money_in_out_ledger'], true)
            ? ' | Account: ' . $selectedBusinessSourceLabel . ' | Supplier: ' . $selectedSupplierLabel
            : '')
        . ($selectedReport === 'cash_bank_ledger' && $selectedCashBankAmount !== null
            ? ' | Amount: ' . number_format((float) $selectedCashBankAmount, 2)
            : '')
        . ($selectedDebitAmount !== null
            ? ' | Debit: ' . number_format((float) $selectedDebitAmount, 2)
            : '')
        . ($selectedCreditAmount !== null
            ? ' | Credit: ' . number_format((float) $selectedCreditAmount, 2)
            : '')
        . ($selectedReport === 'cash_bank_ledger' ? ' | Date order: Newest first' : '')
        . ' | Scope: Financial entries with debit, credit, and running balance.';
} elseif ($selectedReport === 'internal_treasury_transfer') {
    $sourceCurrencyLabel = $selectedSourceCurrency !== '' ? $selectedSourceCurrency : 'All source currencies';
    $destinationCurrencyLabel = $selectedDestinationCurrency !== '' ? $selectedDestinationCurrency : 'All destination currencies';
    $transferTypeLabel = (string) (($treasuryTransferTypeOptions[$selectedTreasuryTransferType] ?? 'All Transfer Types'));
    $transferStatusLabel = (string) (($treasuryTransferStatusOptions[$selectedTreasuryTransferStatus] ?? 'All Statuses'));
    $transferSearchLabel = $selectedTreasuryTransferSearch !== '' ? $selectedTreasuryTransferSearch : 'All references and remarks';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Type: ' . $transferTypeLabel
        . ' | Status: ' . $transferStatusLabel
        . ' | Sent Currency: ' . $sourceCurrencyLabel
        . ' | Received Currency: ' . $destinationCurrencyLabel
        . ' | Search: ' . $transferSearchLabel
        . ' | Scope: Internal treasury transfers with source account, destination account, currencies, FX rate, and audit trail.';
} elseif (in_array($selectedReport, ['supplier_receivable', 'supplier_ledger'], true)) {
    $currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
    $airlineLabel = $selectedAirline !== '' ? $selectedAirline : 'All airlines';
    $bookingLabel = $selectedBookingReference !== '' ? $selectedBookingReference : 'All bookings';
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Supplier: ' . $selectedSupplierLabel
        . ' | Account: ' . $selectedBusinessSourceLabel
        . ' | Currency: ' . $currencyLabel
        . ' | Airline: ' . $airlineLabel
        . ' | Booking: ' . $bookingLabel
        . ($selectedDebitAmount !== null
            ? ' | Debit: ' . number_format((float) $selectedDebitAmount, 2)
            : '')
        . ($selectedCreditAmount !== null
            ? ' | Credit: ' . number_format((float) $selectedCreditAmount, 2)
            : '')
        . ' | Scope: Supplier balances with booking links, passenger, route, debit, credit, and running balance.';
} elseif ($selectedReport === 'supplier_outstanding') {
    $reportContextLine = 'Period: ' . $reportPeriodLabel
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Supplier: ' . $selectedSupplierLabel
        . ' | Account: ' . $selectedBusinessSourceLabel
        . ' | Scope: Open supplier payables by booking with date-window filtering on booking date.';
} else {
    if ($selectedReport === 'management_summary') {
        $dateBasisLabel = $selectedBranchId > 0
            ? 'Single-branch view: branch-local P/L uses the branch base currency; group PKR consolidation is hidden.'
            : 'All-branch view: branch-local P/L cards are shown first, followed by original-currency totals, then separate Group PKR and Group AED consolidation.';
    } else {
        $dateBasisLabel = $selectedReport === 'branch_performance'
            ? 'Booking/service activity uses booking date. Receipts use receipt date. Supplier payments use payment date.'
            : 'Report-specific date filters are applied.';
    }

    $reportContextLine = 'Report period: ' . $reportPeriodLabel
        . ' | As of date: ' . $formattedAsOfDate
        . ' | Branch: ' . $selectedBranchLabel
        . ' | Date basis: ' . $dateBasisLabel;
}

$exportQuery = http_build_query([
    'report' => $selectedReport,
    'branch_id' => (int) ($filters['branchId'] ?? 0),
    'currency' => (string) ($filters['currency'] ?? ''),
    'business_source_id' => (int) ($filters['businessSourceId'] ?? 0),
    'salary_advance_name' => (string) ($filters['salaryAdvanceName'] ?? ''),
    'salary_advance_status' => (string) ($filters['salaryAdvanceStatus'] ?? 'posted'),
    'expense_category_id' => (int) ($filters['expenseCategoryId'] ?? 0),
    'customer_name' => (string) ($filters['customerName'] ?? ''),
    'supplier_id' => (int) ($filters['supplierId'] ?? 0),
    'airline' => (string) ($filters['airline'] ?? ''),
    'booking_reference' => (string) ($filters['bookingReference'] ?? ''),
    'cash_bank_reference' => (string) ($filters['cashBankReference'] ?? ''),
    'ticket_register_type' => (string) ($filters['ticketRegisterType'] ?? 'all'),
    'advance_balance_view' => (string) ($filters['advanceBalanceView'] ?? 'all'),
    'reminder_status' => (string) ($filters['reminderStatus'] ?? 'active'),
    'reminder_type' => (string) ($filters['reminderType'] ?? ''),
    'reminder_service_type' => (string) ($filters['reminderServiceType'] ?? ''),
    'reminder_priority' => (string) ($filters['reminderPriority'] ?? ''),
    'reminder_search' => (string) ($filters['reminderSearch'] ?? ''),
    'treasury_source_type' => (string) ($filters['treasurySourceType'] ?? 'all'),
    'cash_bank_amount' => ($filters['cashBankAmount'] ?? null) !== null ? (string) $filters['cashBankAmount'] : '',
    'debit_amount' => ($filters['debitAmount'] ?? null) !== null ? (string) $filters['debitAmount'] : '',
    'credit_amount' => ($filters['creditAmount'] ?? null) !== null ? (string) $filters['creditAmount'] : '',
    'date_from' => (string) ($filters['dateFrom'] ?? ''),
    'date_to' => (string) ($filters['dateTo'] ?? ''),
    'as_of_date' => (string) ($filters['asOfDate'] ?? date('Y-m-d')),
]);

$parseReportNumber = static function (string $value): ?float {
    $text = trim($value);
    if ($text === '' || strtoupper($text) === 'N/A' || $text === '-') {
        return null;
    }

    $negative = false;
    if (str_starts_with($text, '(') && str_ends_with($text, ')')) {
        $negative = true;
    }

    $numeric = preg_replace('/[^0-9.\-]/', '', $text) ?? '';
    if ($numeric === '' || $numeric === '-' || ! is_numeric($numeric)) {
        return null;
    }

    $amount = (float) $numeric;
    return $negative ? -1 * abs($amount) : $amount;
};

$formatReportTotal = static function (float $amount): string {
    return number_format($amount, 2);
};

$formatLedgerBalance = static function (string $value, string $report) use ($isLinkedPartyLedger): string {
    $text = trim($value);
    if ($text === '' || strtoupper($text) === 'N/A' || $text === '-') {
        return $value;
    }

    $numeric = preg_replace('/[^0-9.\-]/', '', $text) ?? '';
    if ($numeric === '' || $numeric === '-' || ! is_numeric($numeric)) {
        return $value;
    }

    $amount = (float) $numeric;
    $precision = in_array($report, ['supplier_ledger', 'customer_ledger'], true) ? 0 : 2;
    if ($report === 'customer_ledger' ? round($amount) === 0.0 : abs($amount) < 0.005) {
        return number_format(0, $precision);
    }

    if ($report === 'supplier_ledger') {
        if ($isLinkedPartyLedger) {
            return number_format(abs($amount), $precision) . ($amount > 0 ? ' Payable' : ' Receivable');
        }
        $isAdvance = stripos($text, 'advance') !== false || ($amount < 0 && stripos($text, 'payable') === false);

        return number_format(abs($amount), $precision) . ($isAdvance ? ' Advance' : ' Payable');
    }

    $suffix = $amount > 0 ? 'Dr' : 'Cr';

    return number_format(abs($amount), $precision) . ' ' . $suffix;
};

$summableColumnKeys = [
    'actual_amount',
    'advance_applied_amount',
    'available_amount',
    'balance',
    'balance_amount',
    'cash_in_amount',
    'cash_out_amount',
    'commission',
    'credit_amount',
    'current_bucket',
    'customer_outstanding',
    'debit_amount',
    'deposit_amount',
    'difference_amount',
    'discount_amount',
    'expected_amount',
    'gross_amount',
    'net_cash_movement',
    'net_profit',
    'paid_amount',
    'payable_amount',
    'pkr_cash_in_amount',
    'pkr_cash_out_amount',
    'pkr_customer_outstanding',
    'pkr_net_cash_movement',
    'pkr_outstanding',
    'pkr_payable_amount',
    'pkr_profit_snapshot',
    'pkr_receivable_amount',
    'profit_snapshot',
    'receivable_amount',
    'remaining_advance_balance',
    'total_allocated',
    'total_credit',
    'total_debit',
    'total_expenses',
    'total_gross',
    'total_outstanding',
    'total_payable',
    'total_received',
    'total_receivable',
    'total_supplier_paid',
    'used_amount',
];

$reportFooterRows = is_array($footerRows ?? null) ? $footerRows : [];
if ($selectedReport === 'receivable_aging') {
    $agingFooterByCurrency = [];
    $agingAmountKeys = [
        'current_bucket',
        'bucket_1_30',
        'bucket_31_60',
        'bucket_61_90',
        'bucket_91_plus',
        'total_outstanding',
        'pkr_outstanding',
    ];

    foreach ($rows as $row) {
        $currency = strtoupper(trim((string) ($row['currency'] ?? 'PKR')));
        if ($currency === '') {
            $currency = 'PKR';
        }

        if (! isset($agingFooterByCurrency[$currency])) {
            $agingFooterByCurrency[$currency] = array_fill_keys($agingAmountKeys, 0.0);
            $agingFooterByCurrency[$currency]['pkr_conversion_complete'] = true;
        }

        foreach ($agingAmountKeys as $amountKey) {
            $amount = $parseReportNumber((string) ($row[$amountKey] ?? ''));
            if ($amount === null) {
                if ($amountKey === 'pkr_outstanding') {
                    $agingFooterByCurrency[$currency]['pkr_conversion_complete'] = false;
                }
                continue;
            }

            $agingFooterByCurrency[$currency][$amountKey] += $amount;
        }
    }

    ksort($agingFooterByCurrency);
    foreach ($agingFooterByCurrency as $currency => $totals) {
        $footerRow = [
            '_label' => ($linkedAgingNetShown ?? false) ? 'Invoice Total ' . $currency : 'Total ' . $currency,
            'currency' => $currency,
        ];
        foreach (array_slice($agingAmountKeys, 0, 6) as $amountKey) {
            $footerRow[$amountKey] = $formatReportTotal((float) $totals[$amountKey]);
        }
        $footerRow['pkr_outstanding'] = (bool) $totals['pkr_conversion_complete']
            ? $formatReportTotal((float) $totals['pkr_outstanding'])
            : 'N/A';
        $reportFooterRows[] = $footerRow;
    }
} elseif ($selectedReport === 'customer_advance_ledger') {
    foreach ($summaryCards as $summaryCard) {
        $label = (string) ($summaryCard['label'] ?? '');
        if (! str_starts_with($label, 'Total Available / ')) {
            continue;
        }
        $currency = substr($label, strlen('Total Available / '));
        $closingBalance = $parseReportNumber((string) ($summaryCard['value'] ?? '')) ?? 0.0;
        $reportFooterRows[] = [
            '_label' => 'Available Now ' . $currency,
            'currency' => $currency,
            'balance_amount' => $formatReportTotal($closingBalance),
        ];
    }
} elseif (in_array($selectedReport, ['cash_bank_ledger', 'actual_money_voucher_ledger', 'booking_voucher_ledger'], true)) {
    $ledgerTotalsByCurrency = [];
    foreach ($rows as $row) {
        if ((int) ($row['exclude_from_footer_totals'] ?? 0) === 1) {
            continue;
        }

        $currency = strtoupper(trim((string) ($row['currency'] ?? '')));
        if ($currency === '') {
            $currency = 'PKR';
        }

        if (! isset($ledgerTotalsByCurrency[$currency])) {
            $ledgerTotalsByCurrency[$currency] = [
                'debit_amount' => 0.0,
                'credit_amount' => 0.0,
            ];
        }

        $debitAmount = $parseReportNumber((string) ($row['debit_amount'] ?? ''));
        $creditAmount = $parseReportNumber((string) ($row['credit_amount'] ?? ''));
        $ledgerTotalsByCurrency[$currency]['debit_amount'] += $debitAmount ?? 0.0;
        $ledgerTotalsByCurrency[$currency]['credit_amount'] += $creditAmount ?? 0.0;
    }

    ksort($ledgerTotalsByCurrency);
    foreach ($ledgerTotalsByCurrency as $currency => $totals) {
        $debitTotal = (float) ($totals['debit_amount'] ?? 0.0);
        $creditTotal = (float) ($totals['credit_amount'] ?? 0.0);
        $reportFooterRows[] = [
            '_label' => 'Total ' . $currency,
            'currency' => $currency,
            'debit_amount' => $formatReportTotal($debitTotal),
            'credit_amount' => $formatReportTotal($creditTotal),
            'balance_amount' => $formatReportTotal($debitTotal - $creditTotal),
        ];
    }
} elseif (in_array($selectedReport, ['money_in_out_ledger', 'service_profit', 'loss_report', 'supplier_all_payments'], true)) {
    // Currency-aware footer rows are prepared by ReportService.
} elseif (! in_array($selectedReport, ['supplier_ledger', 'customer_ledger', 'customer_detail_ledger'], true)) {
    $reportFooterTotals = [];
    foreach ($columns as $column) {
        $columnKey = (string) ($column['key'] ?? '');
        if (! in_array($columnKey, $summableColumnKeys, true)) {
            continue;
        }

        $total = 0.0;
        $hasTotal = false;
        foreach ($rows as $row) {
            if ((int) ($row['exclude_from_footer_totals'] ?? 0) === 1) {
                continue;
            }

            $amount = $parseReportNumber((string) ($row[$columnKey] ?? ''));
            if ($amount === null) {
                continue;
            }

            $total += $amount;
            $hasTotal = true;
        }

        if ($hasTotal) {
            $reportFooterTotals[$columnKey] = $formatReportTotal($total);
        }
    }

    if ($reportFooterTotals !== []) {
        $reportFooterRows[] = ['_label' => 'Totals'] + $reportFooterTotals;
    }
}
?>

<style>
    .report-stat-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 8px;
        margin-bottom: 10px;
    }

    .report-stat-grid--journal-voucher {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .report-stat-grid--supplier-ledger {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .report-stat-grid--supplier-advance {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .report-stat-grid--service-profit {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .report-stat-grid--customer-advance {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .report-stat-grid--customer-advance .stat-card {
        min-width: 0;
        min-height: 50px;
        padding: 7px 10px 6px 12px;
    }

    .report-stat-grid .stat-card,
    .report-summary-group .report-stat-grid .stat-card,
    .linked-account-summary-grid .stat-card {
        min-height: 54px;
        padding: 8px 12px 7px 14px;
        border-radius: 10px;
        box-shadow: 0 4px 12px rgba(34, 46, 139, 0.06);
    }

    .report-stat-grid .stat-label,
    .report-summary-group .report-stat-grid .stat-label {
        font-size: 9px;
        line-height: 1.1;
        letter-spacing: 0.055em;
        font-weight: 800;
    }

    .report-stat-grid .stat-value,
    .report-summary-group .report-stat-grid .stat-value {
        margin: 5px 0 0;
        color: #092a4d;
        font-size: 15px;
        font-variant-numeric: tabular-nums;
        line-height: 1.08;
        font-weight: 800;
    }

    .report-stat-grid .stat-note,
    .report-summary-group .report-stat-grid .stat-note {
        margin-top: 3px;
        font-size: 9px;
        line-height: 1.15;
    }

    .report-stat-grid .stat-ledger-lines {
        gap: 3px;
        margin: 4px 0 0;
    }

    .report-stat-grid .stat-ledger-line strong,
    .report-summary-group .report-stat-grid .stat-ledger-line strong {
        font-size: 12px;
        font-weight: 800;
    }

    .report-summary-group .panel-header {
        padding-bottom: 6px;
        margin-bottom: 8px;
    }

    .report-summary-group .panel-header h2 {
        font-size: 15px;
    }

    .report-filter-panel--reminder-hub {
        border-color: #cfe0f4;
        background: linear-gradient(180deg, rgba(246, 250, 255, 0.96) 0%, rgba(255, 255, 255, 0.98) 100%);
        box-shadow: 0 14px 32px rgba(20, 52, 94, 0.08);
    }

    .reminder-hub-filter-grid {
        align-items: end;
        gap: 0.75rem 1rem;
    }

    .reminder-hub-stat-grid .stat-card {
        border: 1px solid #dbe7f5;
        box-shadow: 0 14px 30px rgba(15, 48, 90, 0.08);
        background: linear-gradient(180deg, #ffffff 0%, #f7fbff 100%);
    }

    .reminder-hub-stat-grid .stat-card .stat-label {
        letter-spacing: 0.04em;
    }

    .reminder-hub-stat-grid .stat-card--reminder-active {
        border-top: 4px solid #2563eb;
    }

    .reminder-hub-stat-grid .stat-card--reminder-due {
        border-top: 4px solid #d97706;
    }

    .reminder-hub-stat-grid .stat-card--reminder-overdue {
        border-top: 4px solid #dc2626;
    }

    .reminder-hub-stat-grid .stat-card--reminder-priority {
        border-top: 4px solid #7c3aed;
    }

    .reminder-hub-stat-grid .stat-card--reminder-passport {
        border-top: 4px solid #0f766e;
    }

    .report-panel--reminder-hub {
        border-color: #d6e3f2;
        box-shadow: 0 18px 40px rgba(13, 44, 84, 0.08);
    }

    .reminder-hub-table thead th {
        background: linear-gradient(180deg, #eff5fb 0%, #e3edf8 100%);
        border-bottom: 1px solid #d1dfef;
    }

    .reminder-hub-table th,
    .reminder-hub-table td {
        padding: 7px 9px;
    }

    .reminder-hub-table {
        min-width: 1680px;
        table-layout: auto;
    }

    .reminder-hub-table .reminder-column--title {
        min-width: 360px;
        width: 32%;
        white-space: nowrap;
    }

    .reminder-hub-table .reminder-column--customer_name,
    .reminder-hub-table .reminder-column--business_source_name {
        min-width: 170px;
    }

    .reminder-hub-table .reminder-column--due_at {
        min-width: 112px;
    }

    .reminder-hub-table .reminder-column--open_booking {
        min-width: 92px;
    }

    .reminder-hub-table tbody tr:hover {
        background: #f8fbff;
    }

    .reminder-hub-link {
        font-weight: 700;
        color: #123a66;
    }

    .reminder-hub-link--booking {
        font-weight: 600;
    }

    .reminder-hub-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 72px;
        padding: 0.45rem 0.8rem;
        border-radius: 999px;
        background: linear-gradient(180deg, #1d7aad 0%, #155d84 100%);
        color: #fff;
        text-decoration: none;
        font-weight: 700;
        box-shadow: 0 8px 18px rgba(20, 92, 132, 0.18);
    }

    .reminder-hub-action:hover,
    .reminder-hub-action:focus {
        color: #fff;
        text-decoration: none;
        filter: brightness(1.03);
    }

    .reminder-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.28rem 0.7rem;
        border-radius: 999px;
        border: 1px solid #d7e3f1;
        background: #f7fbff;
        color: #204b73;
        font-size: 0.92rem;
        font-weight: 700;
        line-height: 1.2;
        white-space: nowrap;
    }

    .reminder-pill--priority-high {
        background: #f5ecff;
        border-color: #dcc7ff;
        color: #6d28d9;
    }

    .reminder-pill--priority-normal {
        background: #eef7ff;
        border-color: #cfe1f5;
        color: #1d5f94;
    }

    .reminder-pill--status-overdue {
        background: #fff1f2;
        border-color: #fecdd3;
        color: #be123c;
    }

    .reminder-pill--status-due {
        background: #fff7ed;
        border-color: #fed7aa;
        color: #c2410c;
    }

    .reminder-pill--status-open {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1d4ed8;
    }

    .reminder-pill--status-completed {
        background: #ecfdf3;
        border-color: #bbf7d0;
        color: #15803d;
    }

    .reminder-pill--status-dismissed {
        background: #f4f4f5;
        border-color: #e4e4e7;
        color: #52525b;
    }

    .reminder-pill--type,
    .reminder-pill--service,
    .reminder-pill--linked {
        font-weight: 600;
    }

    .reminder-contact {
        color: #234b72;
        font-weight: 600;
    }

    .reminder-contact-actions {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        flex-wrap: wrap;
    }

    .reminder-contact-call {
        color: #123a66;
        font-weight: 700;
        text-decoration: none;
    }

    .reminder-contact-call:hover,
    .reminder-contact-call:focus {
        text-decoration: underline;
    }

    .reminder-contact-quicklink {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0.22rem 0.55rem;
        border-radius: 999px;
        border: 1px solid #cddfec;
        background: #ffffff;
        color: #1b4f78;
        font-size: 0.82rem;
        font-weight: 700;
        text-decoration: none;
        line-height: 1.1;
    }

    .reminder-contact-quicklink:hover,
    .reminder-contact-quicklink:focus {
        border-color: #0b6f9c;
        background: #f3f9fd;
        text-decoration: none;
    }

    .reminder-contact-quicklink--whatsapp {
        border-color: #bde5c8;
        color: #157347;
        background: #f2fff6;
    }

    .reminder-task {
        color: #102b46;
        font-weight: 600;
        line-height: 1.35;
    }

    .reminder-due-stack {
        display: inline-grid;
        gap: 0;
        min-width: 74px;
        line-height: 1.05;
    }

    .reminder-due-stack strong {
        color: #12324e;
        font-weight: 700;
    }

    .reminder-due-stack span {
        color: #5a7187;
        font-size: 0.88rem;
        font-weight: 600;
    }

    .report-booking-link {
        color: #0d6efd;
        text-decoration: underline;
    }

    .report-booking-link:visited {
        color: #6c757d;
        text-decoration: underline;
    }

    .report-booking-link:hover {
        text-decoration: underline;
    }

    .cash-bank-booking-ref {
        display: block;
        margin-top: 0.18rem;
        color: #526a80;
        white-space: nowrap;
    }

    .dense-table {
        border-collapse: separate;
        border-spacing: 0;
        width: 100%;
        background: #fff;
    }

    .admin-page-shell .report-results-panel .dense-table thead th {
        background: #e6edff;
        color: #263e7e;
        border-top: 1px solid #d1ddf8;
        border-bottom: 1px solid #bacaf0;
        white-space: nowrap;
    }

    .dense-table tbody td {
        border-bottom: 1px solid #e3edf7;
        vertical-align: middle;
    }

    .dense-table tbody tr:nth-child(odd) td {
        background: #ffffff;
    }

    .dense-table tbody tr:nth-child(even) td {
        background: #f8fbff;
    }

    .dense-table tbody tr:hover td {
        background: #eef6ff;
    }

    .dense-table tbody tr:last-child td {
        border-bottom-color: #d5e2ef;
    }

    .dense-table tbody tr.report-row--tomorrow td {
        background: #fff7cc !important;
        color: #7a5200;
        font-weight: 800;
        border-bottom-color: #f1d36d;
    }

    .dense-table tbody tr.report-row--tomorrow:hover td {
        background: #ffefad !important;
    }

    .dense-table tfoot td {
        border-top: 2px solid #9bcdbf;
        background: #e6f6ef;
        color: #164b41;
        font-weight: 800;
        white-space: nowrap;
    }

    .supplier-ledger-trace-table {
        width: max-content;
        min-width: 0;
        table-layout: auto;
    }

    .supplier-ledger-trace-table th,
    .supplier-ledger-trace-table td {
        padding: 6px 7px;
    }

    .supplier-ledger-trace-table [data-column-key="supplier_name"] {
        min-width: 175px;
        width: 175px;
        white-space: normal;
    }

    .supplier-ledger-trace-table [data-column-key="ledger_date"] {
        min-width: 96px;
        width: 96px;
    }

    .supplier-ledger-trace-table [data-column-key="booking_reference"] {
        min-width: 145px;
        width: 145px;
    }

    .supplier-ledger-trace-table [data-column-key="entry_type"] {
        min-width: 180px;
        width: 180px;
        white-space: normal;
        overflow-wrap: anywhere;
        line-height: 1.2;
    }

    .supplier-ledger-trace-table [data-column-key="passenger_name"] {
        min-width: 135px;
        width: 135px;
        white-space: normal;
    }

    .supplier-ledger-trace-table [data-column-key="route"] {
        min-width: 70px;
        width: 70px;
    }

    .supplier-ledger-trace-table [data-column-key="currency"] {
        min-width: 58px;
        width: 58px;
    }

    .supplier-ledger-trace-table [data-column-key="debit_amount"],
    .supplier-ledger-trace-table [data-column-key="credit_amount"] {
        min-width: 100px;
        width: 100px;
    }

    .supplier-ledger-trace-table [data-column-key="balance_amount"] {
        min-width: 125px;
        width: 125px;
        white-space: normal;
    }

    .supplier-ledger-trace-table [data-column-key="trace"] {
        min-width: 160px;
        width: 160px;
        white-space: normal;
        overflow-wrap: anywhere;
        line-height: 1.2;
    }

    .customer-advance-ledger-table {
        min-width: 1540px;
    }

    .customer-advance-ledger-table th:nth-last-child(2),
    .customer-advance-ledger-table td:nth-last-child(2) {
        box-sizing: border-box;
        min-width: 280px;
        width: 280px;
        white-space: nowrap;
    }

    .supplier-prepaid-report-table {
        min-width: 1360px;
        table-layout: fixed;
    }

    .supplier-prepaid-report-table th,
    .supplier-prepaid-report-table td {
        padding: 6px 6px;
        white-space: nowrap;
    }

    .supplier-prepaid-report-table th {
        white-space: normal;
        line-height: 1.1;
        word-break: keep-all;
        overflow-wrap: normal;
        hyphens: none;
    }

    .supplier-advance-summary-table th {
        white-space: normal;
        line-height: 1.12;
        word-break: keep-all;
        overflow-wrap: normal;
        hyphens: none;
        vertical-align: middle;
    }

    .supplier-advance-summary-table {
        table-layout: fixed;
        min-width: 1060px;
    }

    .supplier-advance-summary-table th,
    .supplier-advance-summary-table td {
        padding: 6px 7px;
    }

    .supplier-advance-summary-table th:nth-child(1),
    .supplier-advance-summary-table td:nth-child(1) {
        width: 150px;
        min-width: 150px;
        white-space: nowrap;
    }
    .supplier-advance-summary-table th:nth-child(2),
    .supplier-advance-summary-table td:nth-child(2) { width: 84px; }
    .supplier-advance-summary-table th:nth-child(3),
    .supplier-advance-summary-table td:nth-child(3),
    .supplier-advance-summary-table th:nth-child(4),
    .supplier-advance-summary-table td:nth-child(4),
    .supplier-advance-summary-table th:nth-child(5),
    .supplier-advance-summary-table td:nth-child(5) { width: 132px; }
    .supplier-advance-summary-table th:nth-child(6),
    .supplier-advance-summary-table td:nth-child(6),
    .supplier-advance-summary-table th:nth-child(7),
    .supplier-advance-summary-table td:nth-child(7) { width: 120px; }
    .supplier-advance-summary-table th:nth-child(8),
    .supplier-advance-summary-table td:nth-child(8),
    .supplier-advance-summary-table th:nth-child(9),
    .supplier-advance-summary-table td:nth-child(9) { width: 145px; }

    .report-header-stack {
        display: inline-block;
        white-space: normal;
        line-height: 1.05;
    }

    .supplier-prepaid-report-table th:nth-child(1),
    .supplier-prepaid-report-table td:nth-child(1) {
        min-width: 72px;
        width: 72px;
        white-space: normal;
    }

    .supplier-prepaid-report-table th:nth-child(2),
    .supplier-prepaid-report-table td:nth-child(2) {
        min-width: 88px;
        width: 88px;
    }

    .supplier-prepaid-report-table th:nth-child(3),
    .supplier-prepaid-report-table td:nth-child(3) {
        min-width: 150px;
        width: 150px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1.1;
    }

    .supplier-prepaid-report-table th:nth-child(4),
    .supplier-prepaid-report-table td:nth-child(4) {
        min-width: 104px;
        width: 104px;
    }

    .supplier-prepaid-report-table th:nth-child(5),
    .supplier-prepaid-report-table td:nth-child(5) {
        min-width: 84px;
        width: 84px;
    }

    .supplier-prepaid-report-table th:nth-child(6),
    .supplier-prepaid-report-table td:nth-child(6),
    .supplier-prepaid-report-table th:nth-child(7),
    .supplier-prepaid-report-table td:nth-child(7) {
        min-width: 68px;
        width: 68px;
    }

    .supplier-prepaid-report-table th:nth-child(8),
    .supplier-prepaid-report-table td:nth-child(8),
    .supplier-prepaid-report-table th:nth-child(9),
    .supplier-prepaid-report-table td:nth-child(9),
    .supplier-prepaid-report-table th:nth-child(10),
    .supplier-prepaid-report-table td:nth-child(10) {
        min-width: 84px;
        width: 84px;
    }

    .supplier-prepaid-report-table th:nth-child(11),
    .supplier-prepaid-report-table td:nth-child(11) {
        min-width: 82px;
        width: 82px;
    }

    .supplier-prepaid-report-table th:nth-child(12),
    .supplier-prepaid-report-table td:nth-child(12) {
        min-width: 96px;
        width: 96px;
    }

    .supplier-prepaid-report-table th:nth-child(13),
    .supplier-prepaid-report-table td:nth-child(13) {
        min-width: 170px;
        width: 170px;
    }

    .supplier-prepaid-report-table th:nth-child(14),
    .supplier-prepaid-report-table td:nth-child(14) {
        min-width: 84px;
        width: 84px;
    }

    .supplier-prepaid-report-table th:nth-child(15),
    .supplier-prepaid-report-table td:nth-child(15) {
        min-width: 190px;
        width: 190px;
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: break-word;
        line-height: 1.1;
    }

    .supplier-prepaid-report-table th:nth-child(16),
    .supplier-prepaid-report-table td:nth-child(16) {
        min-width: 64px;
        width: 64px;
    }

    .supplier-advance-ledger-table {
        min-width: 1540px;
    }

    .supplier-advance-ledger-table th[data-column-key="branch_name"],
    .supplier-advance-ledger-table td[data-column-key="branch_name"] {
        min-width: 110px;
        width: 110px;
        white-space: nowrap;
    }

    .supplier-advance-ledger-table th[data-column-key="currency"],
    .supplier-advance-ledger-table td[data-column-key="currency"] {
        min-width: 66px;
        width: 66px;
    }

    .supplier-advance-ledger-table th[data-column-key="reference_no"],
    .supplier-advance-ledger-table td[data-column-key="reference_no"] {
        min-width: 155px;
        width: 155px;
        white-space: nowrap;
    }

    .supplier-advance-ledger-table th[data-column-key="remarks"],
    .supplier-advance-ledger-table td[data-column-key="remarks"] {
        min-width: 395px;
        width: 395px;
        white-space: normal;
        overflow-wrap: break-word;
        word-break: normal;
        line-height: 1.25;
    }

    .supplier-advance-ledger-table th[data-column-key="action"],
    .supplier-advance-ledger-table td[data-column-key="action"] {
        min-width: 76px;
        width: 76px;
    }

    .supplier-all-payments-table {
        min-width: 1460px;
        table-layout: fixed;
    }

    .supplier-all-payments-table th,
    .supplier-all-payments-table td {
        padding: 8px 9px;
    }

    .supplier-all-payments-table th:nth-child(1),
    .supplier-all-payments-table td:nth-child(1) {
        min-width: 80px;
        width: 80px;
        white-space: nowrap;
    }

    .supplier-all-payments-table th:nth-child(2),
    .supplier-all-payments-table td:nth-child(2) {
        min-width: 90px;
        width: 90px;
        white-space: normal;
    }

    .supplier-all-payments-table th:nth-child(3),
    .supplier-all-payments-table td:nth-child(3) {
        min-width: 135px;
        width: 135px;
    }

    .supplier-all-payments-table th:nth-child(4),
    .supplier-all-payments-table td:nth-child(4) {
        min-width: 190px;
        width: 190px;
    }

    .supplier-all-payments-table th:nth-child(5),
    .supplier-all-payments-table td:nth-child(5) {
        min-width: 110px;
        width: 110px;
        white-space: nowrap;
    }

    .supplier-all-payments-table th:nth-child(6),
    .supplier-all-payments-table td:nth-child(6) {
        min-width: 210px;
        width: 210px;
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: break-word;
        line-height: 1.15;
    }

    .supplier-all-payments-table th:nth-child(7),
    .supplier-all-payments-table td:nth-child(7) {
        min-width: 90px;
        width: 90px;
        white-space: nowrap;
    }

    .supplier-all-payments-table th:nth-child(8),
    .supplier-all-payments-table td:nth-child(8),
    .supplier-all-payments-table th:nth-child(9),
    .supplier-all-payments-table td:nth-child(9),
    .supplier-all-payments-table th:nth-child(10),
    .supplier-all-payments-table td:nth-child(10) {
        min-width: 115px;
        width: 115px;
        white-space: nowrap;
    }

    .supplier-all-payments-table th:nth-child(11),
    .supplier-all-payments-table td:nth-child(11) {
        min-width: 110px;
        width: 110px;
        white-space: normal;
    }

    .supplier-all-payments-table th:nth-child(12),
    .supplier-all-payments-table td:nth-child(12) {
        min-width: 90px;
        width: 90px;
        white-space: nowrap;
    }

    .supplier-all-payments-table th:nth-child(13),
    .supplier-all-payments-table td:nth-child(13) {
        min-width: 100px;
        width: 100px;
        white-space: nowrap;
    }

    .supplier-all-payments-table th:nth-child(14),
    .supplier-all-payments-table td:nth-child(14) {
        min-width: 220px;
        width: 220px;
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: break-word;
        line-height: 1.15;
    }

    .report-total-row strong {
        font-weight: 900;
    }

    .supplier-prepaid-report-table .supplier-advance-footer-row > td,
    .supplier-all-payments-table .supplier-advance-footer-row > td {
        width: auto;
        min-width: 0;
        padding: 12px;
        white-space: normal;
    }

    .supplier-advance-footer-title {
        display: block;
        margin-bottom: 8px;
        font-weight: 800;
    }

    .supplier-advance-footer-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    .supplier-advance-footer-item {
        min-width: 0;
        padding: 9px 12px;
        border: 1px solid #cbddeb;
        border-radius: 8px;
        background: #fff;
    }

    .supplier-advance-footer-item span,
    .supplier-advance-footer-item strong {
        display: block;
    }

    .supplier-advance-footer-item span {
        margin-bottom: 4px;
        font-size: 11px;
    }

    @media (max-width: 1100px) {
        .admin-page-shell .main-grid:has(> .content-panel > .reports-page-head) {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    @media (max-width: 760px) {
        .supplier-advance-footer-grid {
            grid-template-columns: 1fr;
        }
    }

    .receivable-summary-drilldown-link {
        display: block;
        width: 100%;
        color: #0d6efd;
        text-align: left;
        text-decoration: underline;
        line-height: 1.35;
        overflow-wrap: anywhere;
        background: none;
        border: 0;
        padding: 0;
        font: inherit;
        cursor: pointer;
    }

    .receivable-summary-drilldown-link:hover {
        text-decoration: underline;
    }

    .receivable-aging-filter-bar {
        padding: 0.25rem 1rem 0.75rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .receivable-aging-filter-bar[hidden] {
        display: none;
    }

    .receivable-aging-detail-row[hidden] {
        display: none;
    }

    .receivable-aging-detail-section {
        scroll-margin-top: 1rem;
    }

    .customer-ledger-panel {
        margin-top: 0.65rem;
    }

    .customer-ledger-panel.is-expanded {
        position: fixed;
        inset: 1rem;
        z-index: 80;
        display: flex;
        flex-direction: column;
        margin: 0;
        max-width: none;
        overflow: hidden;
        border-radius: 24px;
        box-shadow: 0 24px 70px rgba(15, 36, 54, 0.28);
    }

    .customer-ledger-panel.is-expanded::before {
        content: '';
        position: fixed;
        inset: 0;
        z-index: -1;
        background: rgba(15, 23, 42, 0.42);
        backdrop-filter: blur(2px);
    }

    .customer-ledger-panel.is-expanded .dense-table-wrap {
        max-height: none;
    }

    .customer-ledger-panel.is-expanded #ledger-detail-section {
        flex: 1;
        min-height: 0;
        overflow: auto;
    }

    .customer-ledger-panel.is-expanded .customer-ledger-summary-wrap {
        max-height: 34vh;
        overflow: auto;
    }

    .customer-ledger-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.2rem 0 0.65rem;
    }

    .customer-ledger-toolbar h2 {
        margin: 0;
    }

    .customer-ledger-toolbar-actions {
        margin-left: auto;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }

    .customer-ledger-close {
        display: none;
    }

    .customer-ledger-panel.is-expanded .customer-ledger-close {
        display: inline-flex;
    }

    .customer-ledger-table {
        font-size: 0.9rem;
    }

    .customer-ledger-table th,
    .customer-ledger-table td {
        padding: 0.36rem 0.48rem;
        white-space: nowrap;
        vertical-align: middle;
    }

    .customer-ledger-table th:nth-child(6),
    .customer-ledger-table td:nth-child(6) {
        min-width: 126px;
        white-space: normal;
    }

    .account-ledger-summary-table,
    .account-ledger-detail-table {
        width: max-content;
    }

    .account-ledger-summary-wrap {
        width: fit-content;
        max-width: 100%;
        overflow-x: auto;
    }

    .account-ledger-summary-table th,
    .account-ledger-summary-table td,
    .customer-ledger-table.account-ledger-detail-table th,
    .customer-ledger-table.account-ledger-detail-table td {
        min-width: 0;
        padding: 0.42rem 0.65rem;
        white-space: nowrap;
    }

    .account-ledger-summary-table [data-column-key="lead_traveler_name"] { width: 210px; }
    .account-ledger-summary-table [data-column-key="contact_mobile"] { width: 130px; }
    .account-ledger-summary-table [data-column-key="currency"] { width: 62px; }
    .account-ledger-summary-table [data-column-key="recognized_profit_loss"],
    .account-ledger-summary-table [data-column-key="invoice_amount"],
    .account-ledger-summary-table [data-column-key="total_debit"],
    .account-ledger-summary-table [data-column-key="total_credit"],
    .account-ledger-summary-table [data-column-key="customer_paid"] { width: 112px; }
    .account-ledger-summary-table [data-column-key="outstanding_amount"] { width: 160px; }
    .account-ledger-summary-table [data-column-key="invoice_count"] { width: 82px; }

    .account-ledger-summary-wrap.linked-account-summary-wrap {
        width: 100%;
    }

    .account-ledger-summary-table.linked-account-summary-table {
        width: 100%;
        min-width: 900px;
        table-layout: fixed;
    }

    .linked-account-summary-table [data-column-key="lead_traveler_name"] { width: 24%; }
    .linked-account-summary-table [data-column-key="currency"] { width: 8%; }
    .linked-account-summary-table [data-column-key="invoice_amount"] { width: 16%; }
    .linked-account-summary-table [data-column-key="customer_paid"] { width: 18%; }
    .linked-account-summary-table [data-column-key="outstanding_amount"] { width: 23%; }
    .linked-account-summary-table [data-column-key="invoice_count"] { width: 11%; }

    .account-ledger-summary-table td[data-column-key="lead_traveler_name"],
    .account-ledger-detail-table td[data-column-key="transaction_reference"],
    .account-ledger-detail-table td[data-column-key="ledger_entry"],
    .account-ledger-detail-table td[data-column-key="counterparty"],
    .account-ledger-detail-table td[data-column-key="pnr"],
    .account-ledger-detail-table td[data-column-key="route"],
    .account-ledger-detail-table td[data-column-key="passenger_name"],
    .account-ledger-detail-table td[data-column-key="transaction_note"] {
        white-space: normal;
        overflow-wrap: anywhere;
    }

    .account-ledger-detail-table [data-column-key="branch_name"] { width: 118px; }
    .account-ledger-detail-table [data-column-key="booking_date"] { width: 104px; }
    .account-ledger-detail-table [data-column-key="booking_reference"] { width: 112px; }
    .account-ledger-detail-table [data-column-key="transaction_reference"] { width: 145px; }
    .account-ledger-detail-table [data-column-key="ledger_entry"] { width: 260px; }
    .account-ledger-detail-table [data-column-key="counterparty"],
    .account-ledger-detail-table [data-column-key="lead_traveler_name"] { width: 165px; }
    .account-ledger-detail-table [data-column-key="pnr"] { width: 100px; }
    .account-ledger-detail-table [data-column-key="route"] { width: 130px; }
    .account-ledger-detail-table [data-column-key="passenger_name"] { width: 165px; }
    .account-ledger-detail-table [data-column-key="currency"] { width: 64px; }
    .account-ledger-detail-table [data-column-key="settlement_status"] { width: 116px; }
    .account-ledger-detail-table [data-column-key="debit_amount"],
    .account-ledger-detail-table [data-column-key="credit_amount"] { width: 130px; }
    .account-ledger-detail-table [data-column-key="balance_amount"] { width: 130px; }
    .account-ledger-detail-table [data-column-key="transaction_note"] { width: 320px; }

    .account-ledger-detail-table th[data-column-key="transaction_reference"],
    .account-ledger-detail-table th[data-column-key="debit_amount"],
    .account-ledger-detail-table th[data-column-key="credit_amount"] {
        white-space: normal;
    }

    .advance-correction-modal[hidden] {
        display: none;
    }

    .advance-correction-modal {
        position: fixed;
        inset: 0;
        z-index: 95;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
        background: rgba(15, 23, 42, 0.42);
        backdrop-filter: blur(2px);
    }

    .advance-correction-dialog {
        width: min(1060px, 96vw);
        max-height: 92vh;
        overflow: auto;
        border: 1px solid #c9d9e8;
        border-radius: 18px;
        background: #f7fbff;
        box-shadow: 0 24px 70px rgba(15, 36, 54, 0.28);
    }

    .advance-correction-header,
    .advance-correction-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 16px;
        border-bottom: 1px solid #d7e4f1;
        background: linear-gradient(180deg, #eef6fd 0%, #e4f0fb 100%);
    }

    .advance-correction-header h2 {
        margin: 0;
        font-size: 20px;
    }

    .advance-correction-body {
        padding: 14px 16px 16px;
    }

    .advance-correction-grid {
        display: grid;
        grid-template-columns: 1.2fr 0.75fr 0.55fr 0.8fr 1fr;
        gap: 8px 10px;
        align-items: end;
    }

    .advance-correction-grid label {
        display: flex;
        flex-direction: column;
        gap: 3px;
        color: #244c70;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    .advance-correction-grid input,
    .advance-correction-grid select {
        width: 100%;
        min-height: 36px;
        padding: 6px 9px;
        border: 1px solid #b8c9dc;
        border-radius: 7px;
        background: #fff;
        color: #102b46;
        font-size: 14px;
        font-weight: 650;
    }

    .advance-correction-grid .advance-correction-wide {
        grid-column: span 2;
    }

    .advance-correction-actions {
        justify-content: flex-end;
        border-top: 1px solid #d7e4f1;
        border-bottom: 0;
        background: #f4f9fe;
    }

    .expense-register-table th,
    .expense-register-table td {
        padding: 0.34rem 0.42rem;
        vertical-align: middle;
    }

    .expense-register-table th:nth-child(1),
    .expense-register-table td:nth-child(1) {
        min-width: 108px;
        white-space: nowrap;
    }

    .expense-register-table th:nth-child(2),
    .expense-register-table td:nth-child(2) {
        min-width: 170px;
        white-space: nowrap;
    }

    .expense-register-table th:nth-child(4),
    .expense-register-table td:nth-child(4) {
        min-width: 210px;
        white-space: nowrap;
    }

    .expense-register-table th:nth-child(8),
    .expense-register-table td:nth-child(8) {
        min-width: 54px;
        width: 54px;
        padding-right: 0.18rem;
        text-align: center;
        white-space: nowrap;
    }

    .expense-register-table th:nth-child(9),
    .expense-register-table td:nth-child(9) {
        min-width: 88px;
        width: 88px;
        padding-left: 0.18rem;
        white-space: nowrap;
    }

    .report-context-line {
        padding: 0 1rem 0.85rem;
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    .admin-page-shell .reports-page-head {
        align-items: center;
        margin-bottom: 10px;
        padding: 10px 14px;
        border-color: #283f9b;
        border-radius: 12px;
        background: linear-gradient(105deg, #222e8b, #214ac5 58%, #08677d);
        box-shadow: 0 5px 14px rgba(34, 46, 139, 0.18);
    }

    .admin-page-shell .reports-page-head h1 {
        color: #fff;
        font-size: 20px;
        line-height: 1.2;
    }

    .reports-page-head .page-actions {
        align-self: center;
        gap: 8px;
    }

    .reports-page-head .btn {
        min-height: 30px;
        padding: 5px 10px;
        border-color: #acbde0;
        background: #fff;
        color: #2a4278;
        font-size: 11px;
    }

    .reports-page-head .btn:hover {
        border-color: #6f8add;
        background: #e9efff;
    }

    .reports-page-head .btn:focus-visible {
        outline: 2px solid #fff;
        outline-offset: 2px;
    }

    .admin-page-shell :is(.reports-filter-panel, .report-results-panel):not(.is-expanded) {
        min-width: 0;
        padding: 12px;
        border-color: #c2d0f0;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 4px 14px rgba(34, 46, 139, 0.07);
    }

    .reports-filter-panel {
        margin-bottom: 8px;
    }

    .admin-page-shell :is(.reports-filter-panel, .report-results-panel) .panel-header {
        align-items: center;
        flex-wrap: wrap;
        margin-bottom: 10px;
        padding: 7px 10px;
        border-bottom: 0;
        border-radius: 6px;
        background: #e6edff;
    }

    .admin-page-shell :is(.reports-filter-panel, .report-results-panel) .panel-header h2 {
        color: #223d99;
        font-size: 14px;
        line-height: 1.3;
    }

    .admin-page-shell .report-summary-group .panel-header h2 {
        position: relative;
        padding-left: 13px;
        color: #0c304f;
        font-size: 16px;
        font-weight: 850;
        letter-spacing: -0.01em;
    }

    .report-summary-group .panel-header h2::before {
        content: "";
        position: absolute;
        top: 50%;
        left: 0;
        width: 4px;
        height: 17px;
        border-radius: 999px;
        background: #214ac5;
        transform: translateY(-50%);
    }

    #reports-filter-form.reports-filter-grid {
        grid-template-columns: minmax(205px, 1.2fr) repeat(4, minmax(0, 1fr));
        gap: 8px 12px;
        align-items: end;
    }

    #reports-filter-form.reports-filter-grid.reports-filter-grid--money {
        grid-template-columns: minmax(220px, 1.2fr) repeat(5, minmax(0, 1fr));
    }

    #reports-filter-form.reports-filter-grid--money > .station-field,
    #reports-filter-form.reports-filter-grid--money > .report-filter-field {
        min-width: 0;
    }

    #reports-filter-form.reports-filter-grid--money > .report-filter-field > select {
        width: 100%;
        min-width: 0;
        box-sizing: border-box;
    }

    #reports-filter-form.reports-filter-grid .station-field {
        gap: 5px;
    }

    #reports-filter-form.reports-filter-grid :is(.station-field > span, .report-filter-field > label) {
        min-height: auto;
        color: #30456e;
        font-size: 10px;
        font-weight: 850;
        letter-spacing: 0.055em;
        text-transform: uppercase;
    }

    #reports-filter-form.reports-filter-grid .report-filter-field {
        display: grid;
        gap: 3px;
    }

    #reports-filter-form.reports-filter-grid :is(.station-field, .report-filter-field) :is(input, select) {
        min-height: 32px;
        padding: 5px 9px;
        border: 1px solid #aebfdf;
        border-radius: 6px;
        background: #fff;
        color: #172c40;
        font-size: 12px;
    }

    #reports-filter-form.reports-filter-grid select[name="report"] {
        border-color: #708bdf;
        background: #edf2ff;
        color: #203d94;
        font-weight: 700;
    }

    #reports-filter-form.reports-filter-grid :is(.station-field, .report-filter-field) :is(input, select):hover {
        border-color: #6f8add;
    }

    #reports-filter-form.reports-filter-grid :is(.station-field, .report-filter-field) :is(input, select):focus-visible,
    .reports-filter-actions .btn:focus-visible,
    .report-results-panel :is(a, button):focus-visible {
        outline: 2px solid #2855d6;
        outline-offset: 1px;
    }

    .reports-filter-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-top: 1px;
        padding-top: 8px;
        border-top: 1px solid #dce5f8;
    }

    .reports-filter-actions .btn {
        min-height: 30px;
        padding: 5px 10px;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 850;
    }

    .reports-filter-actions .btn-primary {
        border-color: #08796b;
        background: #08796b;
    }

    .reports-filter-actions .btn-primary:hover {
        border-color: #066357;
        background: #066357;
    }

    .admin-page-shell .report-results-panel .dense-table-wrap {
        border-color: #c2d0f0;
        border-radius: 8px;
    }

    .report-results-panel .customer-ledger-toolbar-actions {
        flex-wrap: wrap;
    }

    .report-summary-group {
        padding: 14px 16px;
        border-color: #d7e3ed;
        border-radius: 18px;
        background:
            radial-gradient(circle at 96% 15%, rgba(25, 151, 195, 0.075), transparent 25%),
            linear-gradient(180deg, #ffffff 0%, #f9fcff 100%);
        box-shadow: 0 11px 26px rgba(17, 53, 84, 0.065);
    }

    .report-summary-group .panel-header {
        margin-bottom: 10px;
        padding-bottom: 9px;
        border-bottom-color: #dfe8f0;
    }

    .report-summary-group .report-stat-grid {
        grid-template-columns: repeat(auto-fit, minmax(210px, 285px));
        justify-content: start;
        gap: 10px;
        margin-bottom: 0;
    }

    .report-summary-group--account_summary .report-stat-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        width: 100%;
    }

    .report-summary-group--customer-currency .report-stat-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        width: 100%;
    }

    .report-summary-group--linked_roles .report-stat-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        width: 100%;
    }

    .report-summary-group--linked_roles .report-stat-grid + .report-stat-grid {
        margin-top: 10px;
    }

    .cash-position-summary-groups {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 12px;
    }

    .cash-position-summary-groups .report-summary-group {
        min-width: 0;
        margin-bottom: 0;
    }

    .cash-position-summary-groups .report-stat-grid {
        grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        width: 100%;
    }

    .cash-position-summary-groups .report-summary-group--cash_position_net {
        border-color: #bfd8e8;
        background: linear-gradient(180deg, #f8fcff 0%, #eef7fc 100%);
    }

    .report-summary-group .report-stat-grid .stat-card {
        min-height: 65px;
        padding: 10px 13px 9px 16px;
        border-color: #d3e1ec;
        border-radius: 13px;
        background: linear-gradient(145deg, #ffffff 0%, #f3f9fd 100%);
        box-shadow: 0 7px 17px rgba(15, 57, 88, 0.07);
    }

    .report-summary-group .report-stat-grid .stat-card::before,
    .linked-account-summary-grid .stat-card::before {
        width: 4px;
        background: linear-gradient(180deg, #21a4d0 0%, #0d668f 100%);
    }

    .report-summary-group .report-stat-grid .stat-label,
    .linked-account-summary-grid .stat-label {
        color: #557087;
        font-size: 9px;
        letter-spacing: 0.07em;
    }

    .report-summary-group .report-stat-grid .stat-value,
    .linked-account-summary-grid .stat-value {
        margin-top: 6px;
        color: #092b4c;
        font-size: 17px;
    }

    .report-stat-grid.linked-account-summary-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        margin-bottom: 12px;
    }

    @media (max-width: 1180px) {
        #reports-filter-form.reports-filter-grid {
            grid-template-columns: repeat(3, minmax(170px, 1fr));
        }

        #reports-filter-form.reports-filter-grid.reports-filter-grid--money {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .report-summary-group--account_summary .report-stat-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 760px) {
        .cash-position-summary-groups {
            grid-template-columns: 1fr;
        }

        .report-summary-group--linked_roles .report-stat-grid {
            grid-template-columns: 1fr;
        }

        .report-stat-grid.linked-account-summary-grid {
            grid-template-columns: 1fr;
        }

        .report-stat-grid--supplier-ledger {
            grid-template-columns: 1fr;
        }

        .report-stat-grid--supplier-advance {
            grid-template-columns: 1fr;
        }

        .report-stat-grid--service-profit {
            grid-template-columns: 1fr;
        }

        .report-stat-grid--cash-bank-ledger {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .admin-page-shell .reports-page-head {
            align-items: stretch;
        }

        .reports-page-head .page-actions {
            align-self: auto;
        }

        #reports-filter-form.reports-filter-grid {
            grid-template-columns: 1fr;
        }

        #reports-filter-form.reports-filter-grid.reports-filter-grid--money {
            grid-template-columns: 1fr;
        }

        #reports-filter-form.reports-filter-grid > .span-3 {
            grid-column: span 1;
        }

        .report-summary-group--account_summary .report-stat-grid {
            grid-template-columns: 1fr;
        }
    }
    .admin-page-shell .report-panel--customer-ledger .account-ledger-main-header {
        padding: 8px 12px;
        background: linear-gradient(105deg, #2e2783, #244ac1 64%, #12688c);
    }

    .admin-page-shell .report-panel--customer-ledger .account-ledger-main-header h2 {
        color: #fff;
        font-size: 16px;
    }

    .report-panel--customer-ledger .account-ledger-main-header .btn {
        border-color: #c0cbed;
        background: #f9fbff;
        color: #273b76;
    }

    .report-panel--customer-ledger.is-expanded {
        inset: 10px;
        border-radius: 12px;
    }

    .report-panel--customer-ledger.is-expanded #customer-ledger-expand-button {
        display: none;
    }

    .report-panel--customer-ledger .account-ledger-wide-print {
        display: none;
    }

    .report-panel--customer-ledger.is-expanded .account-ledger-wide-print {
        display: inline-flex;
    }

    .account-ledger-section-title {
        margin: 8px 0 5px;
        color: #263e87;
        font-size: 13px;
        font-weight: 850;
    }

    .report-panel--customer-ledger :is(.account-ledger-summary-table, .account-ledger-detail-table) {
        min-width: 100%;
    }

    .report-panel--customer-ledger :is(th, td):is(
        [data-column-key="recognized_profit_loss"], [data-column-key="invoice_amount"],
        [data-column-key="total_debit"], [data-column-key="total_credit"], [data-column-key="customer_paid"],
        [data-column-key="outstanding_amount"], [data-column-key="debit_amount"], [data-column-key="credit_amount"],
        [data-column-key="invoice_count"], [data-column-key="balance_amount"]
    ) {
        text-align: right;
        font-variant-numeric: tabular-nums;
    }

    .report-panel--customer-ledger .account-ledger-summary-table td[data-column-key="outstanding_amount"] {
        background: #edf2ff;
        color: #263e87;
        font-weight: 800;
    }

    .account-ledger-balance {
        display: inline-block;
        padding: 2px 6px;
        border-radius: 4px;
        background: #f1f4fa;
        color: #495b75;
        font-weight: 800;
    }

    .account-ledger-balance--debit {
        background: #fff0d9;
        color: #7e440e;
    }

    .account-ledger-balance--credit {
        background: #dcf3ee;
        color: #135e50;
    }

    .report-panel--customer-ledger [tabindex="0"]:focus-visible {
        outline: 2px solid #365bd9;
        outline-offset: 1px;
    }
</style>

<section class="page-head reports-page-head">
    <div>
        <h1>Reports</h1>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" id="reports-export-link" data-report-csv-link href="<?= e(url('/reports/export.csv?' . $exportQuery)) ?>">Export CSV</a>
        <?php if ($selectedReport === 'customer_ledger'): ?>
            <a class="btn btn-sm" href="<?= e(url('/reports/account-ledger-print?' . $exportQuery)) ?>" target="_blank" rel="noopener">Print / PDF</a>
        <?php elseif (in_array($selectedReport, $printableReportKeys, true)): ?>
            <a class="btn btn-sm" href="<?= e(url('/reports/print?' . $exportQuery)) ?>" target="_blank" rel="noopener">Print / PDF</a>
        <?php endif; ?>
    </div>
</section>

<section class="panel compact-panel reports-filter-panel<?= $selectedReport === 'reminder_hub' ? ' report-filter-panel--reminder-hub' : '' ?>">
    <div class="panel-header">
        <h2>Filters</h2>
        <div class="panel-meta">
            <span id="reports-auto-status" aria-live="polite" hidden>Loading report...</span>
        </div>
    </div>
    <form
        id="reports-filter-form"
        method="get"
        action="<?= e(url('/reports')) ?>"
        class="station-form-grid station-form-grid--6 station-form-grid--inline reports-filter-grid<?= $selectedReport === 'reminder_hub' ? ' reminder-hub-filter-grid' : '' ?><?= $selectedReport === 'money_in_out_ledger' ? ' reports-filter-grid--money' : '' ?>"
        data-auto-submit="reports"
        data-export-url="<?= e(url('/reports/export.csv')) ?>"
    >
        <label class="station-field span-2">
            <span>Report</span>
            <select name="report" data-report-filter="immediate">
                <?php foreach ($reportOptions as $reportKey => $reportLabel): ?>
                    <option value="<?= e((string) $reportKey) ?>" <?= (string) $reportKey === $selectedReport ? 'selected' : '' ?>>
                        <?= e((string) $reportLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="station-field span-2">
            <span>Branch</span>
            <select name="branch_id" data-report-filter="immediate">
                <option value="0">All Accessible Branches</option>
                <?php foreach ($branchOptions as $branchOption): ?>
                    <option value="<?= e((string) $branchOption['id']) ?>" <?= (int) ($filters['branchId'] ?? 0) === (int) $branchOption['id'] ? 'selected' : '' ?>>
                        <?= e((string) $branchOption['name']) ?><?= ! empty($branchOption['city']) ? ' - ' . e((string) $branchOption['city']) : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="station-field span-2 report-date-field">
            <span>Date From</span>
            <input type="date" name="date_from" value="<?= e((string) ($filters['dateFrom'] ?? '')) ?>" data-report-filter="debounced-date">
        </label>
        <label class="station-field span-2 report-date-field">
            <span>Date To</span>
            <input type="date" name="date_to" value="<?= e((string) ($filters['dateTo'] ?? '')) ?>" data-report-filter="debounced-date">
        </label>
        <?php if ($selectedReport !== 'salary_advance_report'): ?>
            <label class="station-field span-2 report-date-field">
                <span>As Of Date</span>
                <input type="date" name="as_of_date" value="<?= e((string) ($filters['asOfDate'] ?? date('Y-m-d'))) ?>" data-report-filter="debounced-date">
            </label>
        <?php endif; ?>
        <label class="station-field span-1">
            <span>Currency</span>
            <select name="currency" data-report-filter="immediate">
                <option value="" <?= $selectedCurrency === '' ? 'selected' : '' ?>>All</option>
                <?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?>
                    <option value="<?= e($currencyOption) ?>" <?= $selectedCurrency === $currencyOption ? 'selected' : '' ?>><?= e($currencyOption) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if (in_array($selectedReport, $supplierFilteredReports, true)): ?>
            <label class="station-field span-2">
                <span>Supplier</span>
                <select name="supplier_id" data-report-filter="immediate">
                    <option value="0" <?= $selectedSupplierId <= 0 ? 'selected' : '' ?>>All Suppliers</option>
                    <?php foreach ($supplierOptions as $supplierOption): ?>
                        <option value="<?= e((string) ($supplierOption['id'] ?? 0)) ?>" <?= $selectedSupplierId === (int) ($supplierOption['id'] ?? 0) ? 'selected' : '' ?>>
                            <?= e((string) ($supplierOption['name'] ?? 'Supplier')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if (in_array($selectedReport, ['supplier_receivable', 'supplier_ledger'], true)): ?>
            <label class="station-field span-2">
                <span>Airline</span>
                <input
                    type="text"
                    name="airline"
                    value="<?= e($selectedAirline) ?>"
                    placeholder="All airlines"
                    data-report-filter="debounced-text"
                >
            </label>
        <?php endif; ?>
        <?php if (in_array($selectedReport, ['supplier_ledger', 'customer_ledger', 'customer_detail_ledger', 'receivable_aging', 'payable_aging', 'issue_reissue_refund_register', 'financial_correction_register', 'reversed_linked_adjustments', 'booking_voucher_ledger', 'actual_money_voucher_ledger', 'payable_refunds', 'service_profit', 'loss_report'], true)): ?>
            <label class="station-field span-2">
                <span>Booking Ref.</span>
                <input
                    type="text"
                    name="booking_reference"
                    value="<?= e($selectedBookingReference) ?>"
                    placeholder="BK-000001 or payment ref"
                    data-report-filter="debounced-reference"
                >
            </label>
        <?php endif; ?>
        <?php if (in_array($selectedReport, $accountFilteredReports, true)): ?>
            <label class="station-field span-2">
                <span><?= $selectedReport === 'salary_advance_report' ? 'Employee Account' : 'Account' ?></span>
                <select name="business_source_id" data-report-filter="immediate">
                    <option value="0" <?= $selectedBusinessSourceId <= 0 ? 'selected' : '' ?>><?= $selectedReport === 'salary_advance_report' ? 'All Employees' : 'All Accounts' ?></option>
                    <?php foreach ($businessSourceOptions as $businessSourceOption): ?>
                        <option value="<?= e((string) ($businessSourceOption['id'] ?? 0)) ?>" <?= $selectedBusinessSourceId === (int) ($businessSourceOption['id'] ?? 0) ? 'selected' : '' ?>>
                            <?= e((string) ($businessSourceOption['name'] ?? 'Account')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($selectedReport === 'salary_advance_report'): ?>
            <label class="station-field span-2">
                <span>Search Employee Name</span>
                <input type="text" name="salary_advance_name" maxlength="120" value="<?= e((string) ($filters['salaryAdvanceName'] ?? '')) ?>" placeholder="Type part of a name" data-report-filter="debounced-text">
            </label>
            <label class="station-field span-2">
                <span>Status</span>
                <select name="salary_advance_status" data-report-filter="immediate">
                    <option value="posted" <?= ($filters['salaryAdvanceStatus'] ?? 'posted') === 'posted' ? 'selected' : '' ?>>Active</option>
                    <option value="void" <?= ($filters['salaryAdvanceStatus'] ?? 'posted') === 'void' ? 'selected' : '' ?>>Voided</option>
                    <option value="all" <?= ($filters['salaryAdvanceStatus'] ?? 'posted') === 'all' ? 'selected' : '' ?>>All</option>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($selectedReport === 'expense_register'): ?>
            <label class="station-field span-2">
                <span>Expense Category</span>
                <select name="expense_category_id" data-report-filter="immediate">
                    <option value="0" <?= $selectedExpenseCategoryId <= 0 ? 'selected' : '' ?>>All Categories</option>
                    <?php foreach ($expenseCategoryOptions as $expenseCategoryOption): ?>
                        <option value="<?= e((string) ($expenseCategoryOption['id'] ?? 0)) ?>" <?= $selectedExpenseCategoryId === (int) ($expenseCategoryOption['id'] ?? 0) ? 'selected' : '' ?>>
                            <?= e((string) ($expenseCategoryOption['name'] ?? 'Category')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
<?php if ($selectedReport === 'money_in_out_ledger'): ?>
    <?php
    $selectedTreasuryAccountId = max(0, (int) ($_GET['treasury_account_id'] ?? 0));
    $selectedMoneyDirection = (string) ($_GET['money_direction'] ?? 'all');
    $selectedDirectTreasurySource = (string) ($_GET['direct_treasury_source'] ?? 'all');
    $selectedMoneyHolderId = (int) ($_GET['money_account_holder_id'] ?? 0);
    ?>
    <div class="report-filter-field">
        <label for="money_account_holder_id">Account Holder</label>
        <select id="money_account_holder_id" name="money_account_holder_id">
            <option value="0">All Account Holders / Other</option>
            <option value="-1" <?= $selectedMoneyHolderId === -1 ? 'selected' : '' ?>>No Account Holder</option>
            <?php foreach (($moneyAccountHolderOptions ?? []) as $holder): ?>
                <?php $holderId = (int) ($holder['id'] ?? 0); ?>
                <option value="<?= $holderId ?>" <?= $selectedMoneyHolderId === $holderId ? 'selected' : '' ?>><?= e((string) ($holder['name'] ?? 'Account Holder')) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="report-filter-field">
        <label for="treasury_account_id">Cash / Bank Account</label>
        <select id="treasury_account_id" name="treasury_account_id">
            <option value="0">All Cash / Bank Accounts</option>
            <?php foreach (($treasuryAccountOptions ?? []) as $accountOption): ?>
                <?php
                $accountId = (int) ($accountOption['id'] ?? 0);
                $accountLabel = trim((string) ($accountOption['account_name'] ?? ''));
                $accountCurrency = trim((string) ($accountOption['currency'] ?? ''));
                $accountBranch = trim((string) ($accountOption['branch_name'] ?? ''));
                ?>
                <option value="<?= $accountId ?>" <?= $selectedTreasuryAccountId === $accountId ? 'selected' : '' ?>>
                    <?= htmlspecialchars($accountLabel . ($accountCurrency !== '' ? ' / ' . $accountCurrency : '') . ($accountBranch !== '' ? ' / ' . $accountBranch : '')) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="report-filter-field">
        <label for="money_direction">Direction</label>
        <select id="money_direction" name="money_direction">
            <?php foreach (($moneyDirectionOptions ?? []) as $value => $label): ?>
                <option value="<?= htmlspecialchars((string) $value) ?>" <?= $selectedMoneyDirection === (string) $value ? 'selected' : '' ?>><?= htmlspecialchars((string) $label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="report-filter-field">
        <label for="direct_treasury_source">Entry Type</label>
        <select id="direct_treasury_source" name="direct_treasury_source">
            <?php foreach (($directTreasurySourceOptions ?? []) as $value => $label): ?>
                <option value="<?= htmlspecialchars((string) $value) ?>" <?= $selectedDirectTreasurySource === (string) $value ? 'selected' : '' ?>><?= htmlspecialchars((string) $label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>

<?php if ($selectedReport === 'internal_treasury_transfer'): ?>
    <label class="station-field span-2">
        <span>Transfer Type</span>
        <select name="treasury_transfer_type" data-report-filter="immediate">
            <?php foreach (($treasuryTransferTypeOptions ?? []) as $value => $label): ?>
                <option value="<?= e((string) $value) ?>" <?= $selectedTreasuryTransferType === (string) $value ? 'selected' : '' ?>>
                    <?= e((string) $label) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="station-field span-2">
        <span>Status</span>
        <select name="treasury_transfer_status" data-report-filter="immediate">
            <?php foreach (($treasuryTransferStatusOptions ?? []) as $value => $label): ?>
                <option value="<?= e((string) $value) ?>" <?= $selectedTreasuryTransferStatus === (string) $value ? 'selected' : '' ?>>
                    <?= e((string) $label) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="station-field span-2">
        <span>From Account</span>
        <select name="source_treasury_account_id" data-report-filter="immediate">
            <option value="0" <?= $selectedSourceTreasuryAccountId <= 0 ? 'selected' : '' ?>>All Source Accounts</option>
            <?php foreach (($treasuryAccountOptions ?? []) as $accountOption): ?>
                <?php
                $accountId = (int) ($accountOption['id'] ?? 0);
                $accountLabel = trim((string) ($accountOption['account_name'] ?? ''));
                $accountCurrency = trim((string) ($accountOption['currency'] ?? ''));
                $accountBranch = trim((string) ($accountOption['branch_name'] ?? ''));
                ?>
                <option value="<?= $accountId ?>" <?= $selectedSourceTreasuryAccountId === $accountId ? 'selected' : '' ?>>
                    <?= htmlspecialchars($accountLabel . ($accountCurrency !== '' ? ' / ' . $accountCurrency : '') . ($accountBranch !== '' ? ' / ' . $accountBranch : '')) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="station-field span-2">
        <span>To Account</span>
        <select name="destination_treasury_account_id" data-report-filter="immediate">
            <option value="0" <?= $selectedDestinationTreasuryAccountId <= 0 ? 'selected' : '' ?>>All Destination Accounts</option>
            <?php foreach (($treasuryAccountOptions ?? []) as $accountOption): ?>
                <?php
                $accountId = (int) ($accountOption['id'] ?? 0);
                $accountLabel = trim((string) ($accountOption['account_name'] ?? ''));
                $accountCurrency = trim((string) ($accountOption['currency'] ?? ''));
                $accountBranch = trim((string) ($accountOption['branch_name'] ?? ''));
                ?>
                <option value="<?= $accountId ?>" <?= $selectedDestinationTreasuryAccountId === $accountId ? 'selected' : '' ?>>
                    <?= htmlspecialchars($accountLabel . ($accountCurrency !== '' ? ' / ' . $accountCurrency : '') . ($accountBranch !== '' ? ' / ' . $accountBranch : '')) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="station-field span-1">
        <span>Sent Curr.</span>
        <select name="source_currency" data-report-filter="immediate">
            <option value="" <?= $selectedSourceCurrency === '' ? 'selected' : '' ?>>All</option>
            <?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?>
                <option value="<?= e($currencyOption) ?>" <?= $selectedSourceCurrency === $currencyOption ? 'selected' : '' ?>><?= e($currencyOption) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="station-field span-1">
        <span>Recv. Curr.</span>
        <select name="destination_currency" data-report-filter="immediate">
            <option value="" <?= $selectedDestinationCurrency === '' ? 'selected' : '' ?>>All</option>
            <?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?>
                <option value="<?= e($currencyOption) ?>" <?= $selectedDestinationCurrency === $currencyOption ? 'selected' : '' ?>><?= e($currencyOption) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="station-field span-2">
        <span>Search</span>
        <input
            type="text"
            name="treasury_transfer_search"
            value="<?= e($selectedTreasuryTransferSearch) ?>"
            placeholder="Reference, remarks, branch, account"
            data-report-filter="debounced-text"
        >
    </label>
<?php endif; ?>

<?php if ($selectedReport === 'cash_bank_ledger'): ?>
            <label class="station-field span-2"><span>Booking / Receipt / Ref.</span><input type="text" name="cash_bank_reference" value="<?= e($selectedCashBankReference) ?>" maxlength="120" placeholder="BK-000819 or RCPT-000873" data-report-filter="debounced-reference"></label>
            <label class="station-field span-2">
                <span>Cash / Bank Account</span>
                <select name="treasury_account_id" data-report-filter="immediate">
                    <option value="0" <?= $selectedTreasuryAccountId <= 0 ? 'selected' : '' ?>>All Treasury Accounts</option>
                    <?php foreach ($treasuryAccountOptions as $accountOption): ?>
                        <?php $accountId = (int) ($accountOption['id'] ?? 0); ?>
                        <option value="<?= $accountId ?>" <?= $selectedTreasuryAccountId === $accountId ? 'selected' : '' ?>>
                            <?= e((string) ($accountOption['account_name'] ?? 'Account') . ' / ' . (string) ($accountOption['currency'] ?? '') . ' / ' . (string) ($accountOption['branch_name'] ?? '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="station-field span-2">
                <span>Source</span>
                <select name="treasury_source_type" data-report-filter="immediate">
                    <?php foreach ($treasurySourceTypeOptions as $sourceKey => $sourceLabel): ?>
                        <option value="<?= e((string) $sourceKey) ?>" <?= $selectedTreasurySourceType === (string) $sourceKey ? 'selected' : '' ?>>
                            <?= e((string) $sourceLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if (in_array($selectedReport, $debitCreditFilteredReports, true)): ?>
            <label class="station-field span-2">
                <span>Debit Amount</span>
                <input
                    type="number"
                    name="debit_amount"
                    value="<?= $selectedDebitAmount !== null ? e(number_format((float) $selectedDebitAmount, 2, '.', '')) : '' ?>"
                    min="0.01"
                    max="999999999999.99"
                    step="0.01"
                    inputmode="decimal"
                    placeholder="Exact debit amount"
                    data-report-filter="debounced-amount"
                >
            </label>
            <label class="station-field span-2">
                <span>Credit Amount</span>
                <input
                    type="number"
                    name="credit_amount"
                    value="<?= $selectedCreditAmount !== null ? e(number_format((float) $selectedCreditAmount, 2, '.', '')) : '' ?>"
                    min="0.01"
                    max="999999999999.99"
                    step="0.01"
                    inputmode="decimal"
                    placeholder="Exact credit amount"
                    data-report-filter="debounced-amount"
                >
            </label>
        <?php endif; ?>
        <?php if ($selectedReport === 'issue_reissue_refund_register'): ?>
            <label class="station-field span-2">
                <span>Type</span>
                <select name="ticket_register_type" data-report-filter="immediate">
                    <option value="all" <?= $selectedTicketRegisterType === 'all' ? 'selected' : '' ?>>All issue / reissue / refund</option>
                    <option value="issue" <?= $selectedTicketRegisterType === 'issue' ? 'selected' : '' ?>>Issue</option>
                    <option value="reissue" <?= $selectedTicketRegisterType === 'reissue' ? 'selected' : '' ?>>Reissue</option>
                    <option value="refund" <?= $selectedTicketRegisterType === 'refund' ? 'selected' : '' ?>>Refund</option>
                </select>
            </label>
        <?php endif; ?>
        <?php if (in_array($selectedReport, $customerFilteredReports, true)): ?>
            <label class="station-field span-2">
                <span>Customer</span>
                <select name="customer_name" data-report-filter="immediate">
                    <option value="" <?= $selectedCustomerName === '' ? 'selected' : '' ?>>All Customers</option>
                    <?php foreach ($customerOptions as $customerOption): ?>
                        <?php $customerOptionName = trim((string) ($customerOption['customer_name'] ?? '')); ?>
                        <?php if ($customerOptionName === '') { continue; } ?>
                        <option value="<?= e($customerOptionName) ?>" <?= $selectedCustomerName === $customerOptionName ? 'selected' : '' ?>>
                            <?= e($customerOptionName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($showAdvanceBalanceViewFilter): ?>
            <label class="station-field span-2">
                <span>Balance View</span>
                <select name="advance_balance_view" data-report-filter="immediate">
                    <option value="all" <?= $advanceBalanceView === 'all' ? 'selected' : '' ?>>All advance suppliers</option>
                    <option value="only_available" <?= $advanceBalanceView === 'only_available' ? 'selected' : '' ?>>Only available balance</option>
                    <option value="fully_used" <?= $advanceBalanceView === 'fully_used' ? 'selected' : '' ?>>Only fully used advances</option>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($selectedReport === 'reminder_hub'): ?>
            <label class="station-field span-2">
                <span>Priority</span>
                <select name="reminder_priority" data-report-filter="immediate">
                    <option value="" <?= $reminderPriority === '' ? 'selected' : '' ?>>All priorities</option>
                    <?php foreach ($reminderPriorityOptions as $optionValue => $optionLabel): ?>
                        <option value="<?= e((string) $optionValue) ?>" <?= $reminderPriority === (string) $optionValue ? 'selected' : '' ?>><?= e((string) $optionLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="station-field span-2">
                <span>Status</span>
                <select name="reminder_status" data-report-filter="immediate">
                    <?php foreach ($reminderStatusOptions as $optionValue => $optionLabel): ?>
                        <option value="<?= e((string) $optionValue) ?>" <?= $reminderStatus === (string) $optionValue ? 'selected' : '' ?>><?= e((string) $optionLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="station-field span-2">
                <span>Reminder Type</span>
                <select name="reminder_type" data-report-filter="immediate">
                    <option value="" <?= $reminderType === '' ? 'selected' : '' ?>>All types</option>
                    <?php foreach ($reminderTypeFilterOptions as $optionValue => $optionLabel): ?>
                        <option value="<?= e((string) $optionValue) ?>" <?= $reminderType === (string) $optionValue ? 'selected' : '' ?>><?= e((string) $optionLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="station-field span-2">
                <span>Service</span>
                <select name="reminder_service_type" data-report-filter="immediate">
                    <option value="" <?= $reminderServiceType === '' ? 'selected' : '' ?>>All services</option>
                    <?php foreach ($reminderServiceTypeOptions as $optionValue => $optionLabel): ?>
                        <option value="<?= e((string) $optionValue) ?>" <?= $reminderServiceType === (string) $optionValue ? 'selected' : '' ?>><?= e((string) $optionLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="station-field span-3">
                <span>Search</span>
                <input type="text" name="reminder_search" value="<?= e($reminderSearch) ?>" placeholder="Customer / mobile / booking / task / supplier" data-report-filter="debounced-text">
            </label>
        <?php endif; ?>
        <div class="station-command-buttons span-6 top-gap reports-filter-actions">
            <button class="btn btn-primary btn-sm" type="submit" id="reports-run-button">Run Report</button>
            <a
                class="btn btn-sm"
                href="<?= e(url('/reports?' . http_build_query(['report' => $selectedReport]))) ?>"
            >Reset Filters</a>
            <?php if ($selectedReport === 'receivable_aging'): ?>
                <a class="btn btn-sm" href="<?= e(url('/customers/settlements/global')) ?>">Lumpsum Customer Payment</a>
            <?php endif; ?>
            <?php if ($selectedReport === 'payable_aging'): ?>
                <a class="btn btn-sm" href="<?= e(url('/suppliers/settlements/global')) ?>">Supplier Payment</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<?php if ($selectedReport === 'service_profit'): ?>
    <?php if ((int) ($filters['supplierId'] ?? 0) > 0 || (int) ($filters['businessSourceId'] ?? 0) > 0
        || (string) ($filters['customerName'] ?? '') !== '' || (string) ($filters['bookingReference'] ?? '') !== ''): ?>
        <p class="report-context-line">Expenses and the result after expenses are hidden because they cannot be matched to this supplier, account, customer, or booking filter.</p>
    <?php else: ?>
        <p class="report-context-line">Service profit includes service charges and dated cancellation adjustments. Recorded expenses are deducted once for the selected branches and dates.</p>
    <?php endif; ?>
<?php endif; ?>

<?php $renderSummaryCard = static function (array $summaryCard): void { ?>
    <?php $toneClass = trim((string) ($summaryCard['tone'] ?? '')); ?>
    <article class="stat-card <?= ! empty($summaryCard['lines']) ? 'stat-card--ledger' : '' ?> <?= $toneClass !== '' ? 'stat-card--' . e($toneClass) : '' ?> <?= $toneClass === 'converted' ? 'stat-card--converted' : '' ?> <?= $toneClass === 'branch-local' ? 'stat-card--branch-local' : '' ?>">
        <div class="stat-label"><?= e((string) ($summaryCard['label'] ?? 'Summary')) ?></div>
        <?php if (is_array($summaryCard['lines'] ?? null) && $summaryCard['lines'] !== []): ?>
            <div class="stat-ledger-lines">
                <?php foreach ($summaryCard['lines'] as $line): ?>
                    <div class="stat-ledger-line">
                        <span><?= e((string) ($line['currency'] ?? '')) ?></span>
                        <strong><?= e((string) ($line['amount'] ?? '0.00')) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="stat-value"><?= e((string) ($summaryCard['value'] ?? '')) ?></div>
        <?php endif; ?>
        <?php $summaryNote = (string) ($summaryCard['note'] ?? ''); ?>
        <?php if ($summaryNote !== ''): ?>
            <div class="stat-note"><?= e($summaryNote) ?></div>
        <?php endif; ?>
    </article>
<?php }; ?>

<?php if (in_array($selectedReport, ['supplier_ledger', 'supplier_all_payments'], true)): ?>
    <?php foreach ($supplierCurrencyCards as $currency => $currencyCards): ?>
        <section class="stat-grid report-stat-grid report-stat-grid--supplier-ledger" data-supplier-currency="<?= e($currency) ?>">
            <?php foreach ($currencyCards as $summaryCard): ?>
                <?php $renderSummaryCard($summaryCard); ?>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
<?php elseif ($selectedReport === 'prepaid_supplier_ledger'): ?>
    <?php foreach ($supplierAdvanceCurrencyCards as $currency => $currencyCards): ?>
        <section class="stat-grid report-stat-grid report-stat-grid--supplier-advance" data-supplier-advance-currency="<?= e($currency) ?>">
            <?php foreach ($currencyCards as $summaryCard): ?>
                <?php $renderSummaryCard($summaryCard); ?>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
<?php elseif ($selectedReport === 'service_profit'): ?>
    <?php foreach ($serviceProfitCurrencyCards as $currency => $currencyCards): ?>
        <section class="stat-grid report-stat-grid report-stat-grid--service-profit" data-service-profit-currency="<?= e($currency) ?>">
            <?php foreach ($currencyCards as $summaryCard): ?>
                <?php $renderSummaryCard($summaryCard); ?>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
<?php elseif ($selectedReport !== 'cash_bank_position' || $regularSummaryCards !== []): ?>
    <section class="stat-grid report-stat-grid<?= $selectedReport === 'reminder_hub' ? ' reminder-hub-stat-grid' : '' ?><?= in_array($selectedReport, ['actual_money_voucher_ledger', 'booking_voucher_ledger'], true) ? ' report-stat-grid--journal-voucher' : '' ?><?= $selectedReport === 'customer_advance_ledger' ? ' report-stat-grid--customer-advance' : '' ?><?= $selectedReport === 'cash_bank_ledger' ? ' report-stat-grid--cash-bank-ledger' : '' ?>">
        <?php foreach ($regularSummaryCards as $summaryCard): ?>
            <?php $renderSummaryCard($summaryCard); ?>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if ($groupedSummaryCards !== []): ?>
    <?php if ($selectedReport === 'cash_bank_position'): ?><div class="cash-position-summary-groups"><?php endif; ?>
    <?php foreach ($groupedSummaryCards as $groupKey => $groupSection): ?>
        <?php if (($groupSection['cards'] ?? []) === []): ?>
            <?php continue; ?>
        <?php endif; ?>
        <?php
        $linkedCurrencyRows = [];
        if ($groupKey === 'linked_roles') {
            foreach ($groupSection['cards'] as $summaryCard) {
                $linkedCurrencyRows[(string) ($summaryCard['linked_currency'] ?? '')][] = $summaryCard;
            }
            $currencyOrder = ['AED' => 0, 'PKR' => 1, 'USD' => 2];
            uksort($linkedCurrencyRows, static fn (string $left, string $right): int =>
                (($currencyOrder[$left] ?? 99) <=> ($currencyOrder[$right] ?? 99)) ?: strcmp($left, $right));
        }
        ?>
        <section class="panel compact-panel report-summary-group report-summary-group--<?= e((string) $groupKey) ?><?= $selectedReport === 'customer_detail_ledger' && str_starts_with((string) $groupKey, 'customer_detail_') ? ' report-summary-group--customer-currency' : '' ?>">
            <div class="panel-header">
                <h2><?= e((string) ($groupSection['title'] ?? 'Summary')) ?></h2>
            </div>
            <?php if ($groupKey === 'linked_roles'): ?>
                <?php foreach ($linkedCurrencyRows as $currency => $currencyCards): ?>
                    <div class="stat-grid stat-grid--group report-stat-grid linked-party-currency-row" data-linked-currency="<?= e($currency) ?>">
                        <?php foreach ($currencyCards as $summaryCard): ?>
                            <?php $renderSummaryCard($summaryCard); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="stat-grid stat-grid--group report-stat-grid">
                    <?php foreach ($groupSection['cards'] as $summaryCard): ?>
                        <?php $renderSummaryCard($summaryCard); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <?php if ($selectedReport === 'cash_bank_position'): ?></div><?php endif; ?>
<?php endif; ?>

<section class="panel compact-panel report-results-panel<?= $selectedReport === 'reminder_hub' ? ' report-panel--reminder-hub' : '' ?><?= $selectedReport === 'customer_ledger' ? ' report-panel--customer-ledger' : '' ?><?= in_array($selectedReport, $wideViewReports, true) ? ' customer-ledger-panel' : '' ?>">
    <?php if ($selectedReport === 'customer_ledger' || ! in_array($selectedReport, $customerLedgerReports, true) || ($selectedReport === 'customer_detail_ledger' && $customerOutstandingSummaryRows === [])): ?>
        <div class="panel-header<?= in_array($selectedReport, $wideViewReports, true) ? ' customer-ledger-toolbar' : '' ?><?= $selectedReport === 'customer_ledger' ? ' account-ledger-main-header' : '' ?>">
            <h2><?= e((string) ($reportOptions[$selectedReport] ?? 'Report')) ?></h2>
            <?php if (in_array($selectedReport, $wideViewReports, true)): ?>
                <div class="customer-ledger-toolbar-actions">
                    <?php if ($selectedReport === 'prepaid_supplier_ledger'): ?>
                        <a class="btn btn-sm" data-report-csv-link href="<?= e(url('/reports/export.csv?' . $exportQuery)) ?>">Export CSV</a>
                    <?php endif; ?>
                    <?php if ($selectedReport === 'customer_ledger'): ?>
                        <a class="btn btn-sm account-ledger-wide-print" href="<?= e(url('/reports/account-ledger-print?' . $exportQuery)) ?>" target="_blank" rel="noopener">Print / PDF</a>
                    <?php elseif (in_array($selectedReport, $printableReportKeys, true)): ?>
                        <a class="btn btn-sm" href="<?= e(url('/reports/print?' . $exportQuery)) ?>" target="_blank" rel="noopener">Print / PDF</a>
                    <?php endif; ?>
                    <button class="btn btn-sm" type="button" id="customer-ledger-expand-button"<?= $selectedReport === 'customer_ledger' ? ' aria-expanded="false"' : '' ?>>Open Wide View</button>
                    <button class="btn btn-sm customer-ledger-close" type="button" id="customer-ledger-close-button">Close Wide View</button>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($selectedReport === 'reversed_linked_adjustments'): ?>
        <p class="report-context-line"><?= e($reportContextLine) ?> Amounts are full adjustment totals, not individual invoice shares.</p>
    <?php endif; ?>
    <?php if ($selectedReport === 'salary_advance_report'): ?>
        <p class="report-context-line">Date filters select when advances were paid. Salary covered and advance remaining show current balances; voided payments are excluded from active totals.</p>
    <?php endif; ?>
    <?php if ($selectedReport === 'cash_bank_ledger'): ?>
        <p class="report-context-line">Money In and Money Out are posted journal movements. Account Balance includes the opening balance and earlier posted entries, even when filters hide them.</p>
        <?php if ((int) ($unjournaledTreasuryTransferCount ?? 0) > 0): ?>
            <p class="report-context-line">Attention: <?= e((string) $unjournaledTreasuryTransferCount) ?> historical transfer(s) without cash journals are excluded pending verification.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($selectedReport === 'receivable_aging' && ($linkedAgingNetShown ?? false)): ?>
        <p class="report-context-line">Invoice details show each unpaid invoice. The summary subtracts what we owe a linked supplier to show the amount left to collect from that account.</p>
    <?php endif; ?>
    <?php if ($selectedReport === 'receivable_aging' && $receivableAgingSummaryRows !== []): ?>
        <div class="dense-table-wrap customer-ledger-summary-wrap">
            <table class="dense-table supplier-advance-summary-table">
                <thead>
                    <tr>
                        <?php foreach ($receivableAgingSummaryColumns as $column): ?>
                            <th><?= e((string) $column['label']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($receivableAgingSummaryRows as $row): ?>
                        <tr>
                            <?php foreach ($receivableAgingSummaryColumns as $column): ?>
                                <?php
                                $summaryColumnKey = (string) ($column['key'] ?? '');
                                $summaryCellValue = (string) ($row[$summaryColumnKey] ?? '');
                                $summaryDisplayValue = $formatReportTableDate($summaryColumnKey, $summaryCellValue);
                                ?>
                                <td>
                                    <?php if ($summaryColumnKey === 'lead_traveler_name' && (string) ($row['summary_drilldown_key'] ?? '') !== ''): ?>
                                        <button
                                            type="button"
                                            class="receivable-summary-drilldown-link"
                                            data-receivable-summary-drilldown="<?= e((string) ($row['summary_drilldown_key'] ?? '')) ?>"
                                            data-receivable-summary-label="<?= e((string) ($row['summary_drilldown_label'] ?? '')) ?>"
                                        >
                                            <?= e($summaryDisplayValue) ?>
                                        </button>
                                    <?php elseif ($summaryColumnKey === 'contact_mobile'): ?>
                                        <?= $renderWhatsAppCell($summaryCellValue, $row) ?>
                                    <?php else: ?>
                                        <?= e($summaryDisplayValue) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if (in_array($selectedReport, $customerLedgerReports, true) && $customerOutstandingSummaryRows !== []): ?>
        <?php if ($selectedReport === 'customer_ledger'): ?>
            <h3 class="account-ledger-section-title" id="account-ledger-summary-title"><?= ($isLinkedPartyLedger ?? false) ? 'Account Summary' : 'Account Ledger Summary' ?></h3>
        <?php else: ?>
        <div class="panel-header customer-ledger-toolbar" style="padding-top: 0.15rem;">
            <h2>Customer Ledger Summary</h2>
            <div class="customer-ledger-toolbar-actions">
                <button class="btn btn-sm" type="button" id="customer-ledger-expand-button">Open Wide View</button>
                <button class="btn btn-sm customer-ledger-close" type="button" id="customer-ledger-close-button">Close Wide View</button>
            </div>
        </div>
        <?php endif; ?>
        <div class="dense-table-wrap customer-ledger-summary-wrap<?= $selectedReport === 'customer_ledger' ? ' account-ledger-summary-wrap' : '' ?><?= $selectedReport === 'customer_ledger' && ($isLinkedPartyLedger ?? false) ? ' linked-account-summary-wrap' : '' ?>"<?= $selectedReport === 'customer_ledger' ? ' role="region" tabindex="0" aria-labelledby="account-ledger-summary-title"' : '' ?>>
            <table class="dense-table<?= $selectedReport === 'customer_ledger' ? ' account-ledger-summary-table' : '' ?><?= $selectedReport === 'customer_ledger' && ($isLinkedPartyLedger ?? false) ? ' linked-account-summary-table' : '' ?>">
                <thead>
                    <tr>
                        <?php foreach ($customerOutstandingSummaryColumns as $column): ?>
                            <?php $summaryColumnKey = (string) ($column['key'] ?? ''); ?>
                            <th data-column-key="<?= e($summaryColumnKey) ?>"><?= e((string) $column['label']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customerOutstandingSummaryRows as $row): ?>
                        <tr>
                            <?php foreach ($customerOutstandingSummaryColumns as $column): ?>
                                <?php
                                $summaryColumnKey = (string) ($column['key'] ?? '');
                                $summaryCellValue = (string) ($row[$summaryColumnKey] ?? '');
                                $summaryDisplayValue = $formatReportTableDate($summaryColumnKey, $summaryCellValue);
                                ?>
                                <td data-column-key="<?= e($summaryColumnKey) ?>">
                                    <?php if ($summaryColumnKey === 'lead_traveler_name' && (string) ($row['summary_drilldown_key'] ?? '') !== ''): ?>
                                        <button
                                            type="button"
                                            class="receivable-summary-drilldown-link"
                                            data-ledger-summary-drilldown="<?= e((string) ($row['summary_drilldown_key'] ?? '')) ?>"
                                            data-ledger-summary-label="<?= e((string) ($row['summary_drilldown_label'] ?? '')) ?>"
                                        >
                                            <?= e($summaryDisplayValue) ?>
                                        </button>
                                    <?php elseif ($summaryColumnKey === 'contact_mobile'): ?>
                                        <?= $renderWhatsAppCell($summaryCellValue, $row) ?>
                                    <?php else: ?>
                                        <?= e($summaryDisplayValue) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($selectedReport === 'prepaid_supplier_ledger' && $supplierAdvanceSummaryRows !== []): ?>
        <p class="report-context-note">Supplier account advance above follows the Supplier Ledger. The entries below show individual advance records and their usage.</p>
        <div class="dense-table-wrap customer-ledger-summary-wrap">
            <table class="dense-table supplier-advance-summary-table">
                <thead>
                    <tr>
                        <?php foreach ($supplierAdvanceSummaryColumns as $column): ?>
                            <th><?= $renderReportHeaderLabel($selectedReport, (string) ($column['key'] ?? ''), (string) ($column['label'] ?? '')) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($supplierAdvanceSummaryRows as $row): ?>
                        <tr>
                            <?php foreach ($supplierAdvanceSummaryColumns as $column): ?>
                                <?php
                                $summaryColumnKey = (string) ($column['key'] ?? '');
                                $summaryCellValue = (string) ($row[$summaryColumnKey] ?? '');
                                $summaryDisplayValue = $formatReportTableDate($summaryColumnKey, $summaryCellValue);
                                ?>
                                <td><?= e($summaryDisplayValue) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if (in_array($selectedReport, array_merge(['receivable_aging'], $customerLedgerReports), true) && $rows !== []): ?>
        <div class="receivable-aging-filter-bar" id="ledger-detail-filter-bar" hidden>
            <span id="ledger-detail-filter-text">Showing pending invoices for:</span>
            <button type="button" class="btn btn-sm" id="receivable-aging-filter-clear"><?= e(in_array($selectedReport, $customerLedgerReports, true) ? 'Show All Details' : 'Show All Invoices') ?></button>
        </div>
    <?php endif; ?>
    <?php if ($selectedReport === 'supplier_all_payments'): ?>
        <p class="report-context-note">Supplier account balance above follows the Supplier Ledger. Payment rows below show each payment's recorded allocation and remaining source credit.</p>
    <?php endif; ?>
    <?php if ($selectedReport === 'customer_ledger'): ?>
        <h3 class="account-ledger-section-title" id="account-ledger-history-title">Transaction History</h3>
    <?php endif; ?>
    <div class="dense-table-wrap receivable-aging-detail-section" id="ledger-detail-section"<?= $selectedReport === 'customer_ledger' ? ' role="region" tabindex="0" aria-labelledby="account-ledger-history-title"' : '' ?>>
        <table class="dense-table<?= $selectedReport === 'reminder_hub' ? ' reminder-hub-table' : '' ?><?= in_array($selectedReport, $customerLedgerReports, true) ? ' customer-ledger-table' : '' ?><?= $selectedReport === 'customer_ledger' ? ' account-ledger-detail-table' : '' ?><?= $selectedReport === 'customer_advance_ledger' ? ' customer-advance-ledger-table' : '' ?><?= $selectedReport === 'expense_register' ? ' expense-register-table' : '' ?><?= in_array($selectedReport, ['prepaid_supplier_ledger', 'supplier_prepaid_payments'], true) ? ' supplier-prepaid-report-table' : '' ?><?= $selectedReport === 'prepaid_supplier_ledger' ? ' supplier-advance-ledger-table' : '' ?><?= $selectedReport === 'supplier_all_payments' ? ' supplier-all-payments-table' : '' ?><?= $showTraceColumn ? ' supplier-ledger-trace-table' : '' ?>">
            <thead>
                <tr>
                    <?php foreach ($columns as $column): ?>
                        <th data-column-key="<?= e((string) ($column['key'] ?? '')) ?>"<?= $selectedReport === 'reminder_hub' ? ' class="reminder-column--' . e((string) ($column['key'] ?? '')) . '"' : '' ?>><?= $renderReportHeaderLabel($selectedReport, (string) ($column['key'] ?? ''), (string) ($column['label'] ?? '')) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="<?= e((string) max(1, count($columns))) ?>" class="empty-cell">No rows matched the selected report filters.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $rowClasses = [];
                    if ((string) ($row['row_class'] ?? '') !== '') {
                        $rowClasses[] = (string) $row['row_class'];
                    }
                    if ($selectedReport === 'receivable_aging' && (string) ($row['summary_drilldown_key'] ?? '') !== '') {
                        $rowClasses[] = 'receivable-aging-detail-row';
                    } elseif (in_array($selectedReport, $customerLedgerReports, true) && (string) ($row['summary_drilldown_key'] ?? '') !== '') {
                        $rowClasses[] = 'receivable-aging-detail-row';
                    }
                    ?>
                    <tr
                        <?php if ($rowClasses !== []): ?>
                            class="<?= e(implode(' ', $rowClasses)) ?>"
                        <?php endif; ?>
                        <?php if (in_array($selectedReport, array_merge(['receivable_aging'], $customerLedgerReports), true) && (string) ($row['summary_drilldown_key'] ?? '') !== ''): ?>
                            data-ledger-detail-key="<?= e((string) ($row['summary_drilldown_key'] ?? '')) ?>"
                        <?php endif; ?>
                    >
                        <?php foreach ($columns as $column): ?>
                            <td data-column-key="<?= e((string) ($column['key'] ?? '')) ?>"<?= $selectedReport === 'reminder_hub' ? ' class="reminder-column--' . e((string) ($column['key'] ?? '')) . '"' : '' ?>>
                                <?php
                                $columnKey = (string) ($column['key'] ?? '');
                                $cellValue = (string) ($row[$columnKey] ?? '');
                                $cellHref = (string) ($row[$columnKey . '_href'] ?? '');
                                $displayCellValue = $formatReportTableDate($columnKey, $cellValue);
                                if (
                                    $columnKey === 'balance_amount'
                                    && in_array($selectedReport, ['customer_ledger', 'customer_detail_ledger', 'supplier_ledger'], true)
                                ) {
                                    $displayCellValue = $formatLedgerBalance($cellValue, $selectedReport);
                                }
                                ?>
                                <?php if ($selectedReport === 'money_in_out_ledger' && $columnKey === 'action' && ! empty($row['can_correct'])): ?>
                                    <a class="btn btn-sm" href="<?= e(url('/treasury/accounts?' . http_build_query([
                                        'edit_transaction_id' => (int) ($row['treasury_transaction_id'] ?? 0),
                                        'return_to' => (string) ($_SERVER['REQUEST_URI'] ?? '/reports?report=money_in_out_ledger'),
                                    ]))) ?>">Correct</a>
                                <?php elseif ($selectedReport === 'money_in_out_ledger' && $columnKey === 'action'): ?>
                                    <span class="muted">—</span>
                                <?php elseif (in_array($selectedReport, ['prepaid_supplier_ledger', 'supplier_prepaid_payments'], true) && $columnKey === 'action' && $cellValue !== '' && $canCorrectSupplierAdvances): ?>
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        data-supplier-advance-correction-open
                                        data-advance-id="<?= e((string) ((int) ($row['supplier_advance_id'] ?? 0))) ?>"
                                        data-branch-id="<?= e((string) ((int) ($row['branch_id'] ?? 0))) ?>"
                                        data-branch-name="<?= e((string) ($row['branch_name'] ?? '')) ?>"
                                        data-supplier-name="<?= e((string) ($row['supplier_name'] ?? 'Supplier')) ?>"
                                        data-payment-date="<?= e((string) ($row['raw_payment_date'] ?? '')) ?>"
                                        data-currency="<?= e((string) ($row['currency'] ?? 'PKR')) ?>"
                                        data-amount="<?= e((string) ((float) ($row['raw_deposit_amount'] ?? 0))) ?>"
                                        data-payment-method="<?= e((string) ($row['raw_payment_method'] ?? 'cash')) ?>"
                                        data-treasury-account-id="<?= e((string) ((int) ($row['treasury_account_id'] ?? 0))) ?>"
                                        data-reference="<?= e((string) ($row['raw_reference_no'] ?? '')) ?>"
                                        data-remarks="<?= e((string) ($row['raw_remarks'] ?? '')) ?>"
                                    >Edit</button>
                                <?php elseif (in_array($selectedReport, ['prepaid_supplier_ledger', 'supplier_prepaid_payments'], true) && $columnKey === 'action'): ?>
                                    <span class="muted">—</span>
                                <?php elseif ($selectedReport === 'internal_treasury_transfer' && $columnKey === 'action' && $cellValue !== '' && $cellValue !== '—'): ?>
                                    <a
                                        class="btn btn-sm"
                                        href="<?= e(url('/treasury/accounts?' . http_build_query([
                                            'edit_transaction_id' => (int) ($row['treasury_transaction_id'] ?? 0),
                                            'return_to' => (string) ($_SERVER['REQUEST_URI'] ?? '/reports?report=internal_treasury_transfer'),
                                        ]))) ?>"
                                    >
                                        Edit
                                    </a>
                                <?php elseif ($selectedReport === 'internal_treasury_transfer' && $columnKey === 'action'): ?>
                                    <span class="muted">—</span>
                                <?php elseif ($selectedReport === 'customer_advance_ledger' && $columnKey === 'action' && $cellValue !== ''): ?>
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        data-advance-correction-open
                                        data-entry-type="<?= e((string) ($row['entry_type'] ?? '')) ?>"
                                        data-branch-id="<?= e((string) ((int) ($row['branch_id'] ?? 0))) ?>"
                                        data-traveler-id="<?= e((string) ((int) ($row['traveler_id'] ?? 0))) ?>"
                                        data-receipt-id="<?= e((string) ((int) ($row['receipt_id'] ?? 0))) ?>"
                                        data-refund-id="<?= e((string) ((int) ($row['row_id'] ?? 0))) ?>"
                                        data-customer-name="<?= e((string) ($row['customer_name'] ?? 'Customer')) ?>"
                                        data-entry-date="<?= e((string) ($row['raw_entry_date'] ?? '')) ?>"
                                        data-currency="<?= e((string) ($row['currency'] ?? 'PKR')) ?>"
                                        data-amount="<?= e((string) ((string) ($row['entry_type'] ?? '') === 'Customer Advance Returned' ? (float) ($row['raw_returned_amount'] ?? 0) : (float) ($row['raw_received_amount'] ?? 0))) ?>"
                                        data-payment-method="<?= e((string) ($row['raw_payment_method'] ?? 'cash')) ?>"
                                        data-treasury-account-id="<?= e((string) ((int) ($row['treasury_account_id'] ?? 0))) ?>"
                                        data-reference-number="<?= e((string) ($row['raw_reference_number'] ?? '')) ?>"
                                        data-remarks="<?= e((string) ($row['raw_remarks'] ?? '')) ?>"
                                    >
                                        Edit
                                    </button>
                                <?php elseif (in_array($selectedReport, array_merge(['receivable_aging', 'payable_aging', 'airline_payable_report', 'supplier_receivable', 'payable_refunds', 'supplier_ledger', 'financial_correction_register', 'supplier_postpaid_payments', 'supplier_all_payments'], $customerLedgerReports), true)
                                    && $columnKey === 'booking_reference'
                                    && (int) ($row['booking_id'] ?? 0) > 0): ?>
                                    <a
                                        class="report-booking-link"
                                        href="<?= e($selectedReport === 'payable_aging' || $selectedReport === 'airline_payable_report' || $selectedReport === 'supplier_postpaid_payments' || $selectedReport === 'supplier_all_payments'
                                            ? url('/workspace?booking_id=' . (int) $row['booking_id'] . '#dock-panel-suppliers')
                                            : url('/workspace?booking_id=' . (int) $row['booking_id'])) ?>"
                                    >
                                        <?= e($displayCellValue) ?>
                                    </a>
                                <?php elseif ($selectedReport === 'reminder_hub' && $columnKey === 'open_booking' && $cellHref !== ''): ?>
                                    <a class="reminder-hub-action" href="<?= e($cellHref) ?>">
                                        <?= e($displayCellValue) ?>
                                    </a>
                                <?php elseif ($selectedReport === 'reminder_hub' && $columnKey === 'priority'): ?>
                                    <span class="reminder-pill reminder-pill--priority-<?= e(strtolower($cellValue)) ?>"><?= e($cellValue) ?></span>
                                <?php elseif ($selectedReport === 'reminder_hub' && $columnKey === 'due_at'): ?>
                                    <?php
                                    $dueTimestamp = strtotime($cellValue);
                                    $dueDateLabel = $dueTimestamp !== false ? date('d/m/Y', $dueTimestamp) : $cellValue;
                                    $dueTimeLabel = $dueTimestamp !== false ? date('H:i', $dueTimestamp) : '';
                                    ?>
                                    <span class="reminder-due-stack">
                                        <strong><?= e($dueDateLabel) ?></strong>
                                        <?php if ($dueTimeLabel !== ''): ?>
                                            <span><?= e($dueTimeLabel) ?></span>
                                        <?php endif; ?>
                                    </span>
                                <?php elseif ($selectedReport === 'reminder_hub' && $columnKey === 'status'): ?>
                                    <?php
                                    $statusValue = strtolower($cellValue);
                                    $statusTone = $statusValue;
                                    if ($statusValue === 'open' && strtotime((string) ($row['due_at'] ?? '')) !== false && strtotime((string) ($row['due_at'] ?? '')) < time()) {
                                        $statusTone = 'overdue';
                                    }
                                    ?>
                                    <span class="reminder-pill reminder-pill--status-<?= e($statusTone) ?>"><?= e($cellValue) ?></span>
                                <?php elseif ($selectedReport === 'reminder_hub' && $columnKey === 'reminder_type'): ?>
                                    <span class="reminder-pill reminder-pill--type"><?= e($cellValue) ?></span>
                                <?php elseif ($selectedReport === 'reminder_hub' && $columnKey === 'service_type' && $cellValue !== '-'): ?>
                                    <span class="reminder-pill reminder-pill--service"><?= e($cellValue) ?></span>
                                <?php elseif ($selectedReport === 'reminder_hub' && $columnKey === 'linked_to'): ?>
                                    <span class="reminder-pill reminder-pill--linked"><?= e($cellValue) ?></span>
                                <?php elseif (in_array($selectedReport, array_merge(['reminder_hub', 'receivable_aging', 'customer_departure_register'], $customerLedgerReports), true) && $columnKey === 'contact_mobile'): ?>
                                    <?= $renderWhatsAppCell($cellValue, $row) ?>
                                <?php elseif ($selectedReport === 'reminder_hub' && $columnKey === 'title'): ?>
                                    <span class="reminder-task"><?= e($displayCellValue) ?></span>
                                <?php elseif ($selectedReport === 'reminder_hub' && $cellHref !== ''): ?>
                                    <a class="report-booking-link reminder-hub-link<?= $columnKey === 'booking_reference' ? ' reminder-hub-link--booking' : '' ?>" href="<?= e($cellHref) ?>">
                                        <?= e($displayCellValue) ?>
                                    </a>
                                <?php elseif ($selectedReport === 'cash_bank_ledger' && $columnKey === 'reference'): ?>
                                    <?php if ($cellHref !== ''): ?><a class="report-booking-link" href="<?= e($cellHref) ?>" target="_blank" rel="noopener"><?= e($displayCellValue) ?></a><?php else: ?><?= e($displayCellValue) ?><?php endif; ?>
                                    <?php if ((string) ($row['booking_reference'] ?? '') !== ''): ?>
                                        <small class="cash-bank-booking-ref">Booking: <?php if ((string) ($row['booking_reference_href'] ?? '') !== ''): ?><a class="report-booking-link" href="<?= e((string) $row['booking_reference_href']) ?>" target="_blank" rel="noopener"><?= e((string) $row['booking_reference']) ?></a><?php else: ?><?= e((string) $row['booking_reference']) ?><?php endif; ?></small>
                                    <?php endif; ?>
                                <?php elseif ($selectedReport === 'customer_ledger' && $columnKey === 'balance_amount' && $cellHref === '' && $displayCellValue !== ''): ?>
                                    <span class="account-ledger-balance<?= str_ends_with($displayCellValue, ' Dr') ? ' account-ledger-balance--debit' : (str_ends_with($displayCellValue, ' Cr') ? ' account-ledger-balance--credit' : '') ?>"><?= e($displayCellValue) ?></span>
                                <?php elseif ($cellHref !== ''): ?>
                                    <a class="report-booking-link" href="<?= e($cellHref) ?>">
                                        <?= e($displayCellValue) ?>
                                    </a>
                                <?php else: ?>
                                    <?= e($displayCellValue) ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($reportFooterRows !== [] && ! in_array($selectedReport, ['customer_ledger', 'customer_detail_ledger'], true)): ?>
                <tfoot>
                    <?php foreach ($reportFooterRows as $footerRow): ?>
                        <?php if (in_array($selectedReport, ['prepaid_supplier_ledger', 'supplier_all_payments'], true)): ?>
                            <?php $footerCurrency = (string) ($footerRow['currency'] ?? 'PKR'); ?>
                            <tr class="report-total-row supplier-advance-footer-row">
                                <td colspan="<?= count($columns) ?>">
                                    <span class="supplier-advance-footer-title"><?= e($footerCurrency) ?> supplier account totals</span>
                                    <div class="supplier-advance-footer-grid">
                                        <?php $footerAmounts = $selectedReport === 'supplier_all_payments'
                                            ? ['ledger_payments' => 'Supplier ledger payments', 'ledger_bills' => 'Supplier bills and adjustments', 'account_balance' => 'Supplier account balance']
                                            : ['ledger_payments' => 'Supplier ledger payments', 'ledger_bills' => 'Supplier bills and adjustments', 'account_advance' => 'Supplier account advance']; ?>
                                        <?php foreach ($footerAmounts as $amountKey => $amountLabel): ?>
                                            <div class="supplier-advance-footer-item">
                                                <span><?= e($amountLabel) ?></span>
                                                <strong><?= e($footerCurrency . ' ' . (string) ($footerRow[$amountKey] ?? '0.00')) ?></strong>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php continue; ?>
                        <?php endif; ?>
                        <tr class="report-total-row">
                            <?php $totalLabelPrinted = false; ?>
                            <?php foreach ($columns as $column): ?>
                                <?php
                                $columnKey = (string) ($column['key'] ?? '');
                                $totalValue = (string) ($footerRow[$columnKey] ?? '');
                                ?>
                                <td data-column-key="<?= e($columnKey) ?>">
                                    <?php if ($totalValue !== ''): ?>
                                        <strong><?= e($totalValue) ?></strong>
                                    <?php elseif (! $totalLabelPrinted): ?>
                                        <?php $totalLabelPrinted = true; ?>
                                        <strong><?= e((string) ($footerRow['_label'] ?? 'Totals')) ?></strong>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>

<?php require __DIR__ . '/partials/ledger_closing_summary.php'; ?>

<?php if (in_array($selectedReport, ['prepaid_supplier_ledger', 'supplier_prepaid_payments'], true) && $canCorrectSupplierAdvances): ?>
    <section class="advance-correction-modal" data-supplier-advance-correction-modal hidden aria-hidden="true">
        <div class="advance-correction-dialog" role="dialog" aria-modal="true" aria-labelledby="supplier-advance-correction-title">
            <header class="advance-correction-header">
                <div>
                    <h2 id="supplier-advance-correction-title">Edit Prepaid Supplier Payment</h2>
                    <span data-supplier-advance-correction-subtitle>Correct payment details without losing allocations.</span>
                </div>
                <button type="button" class="btn btn-sm" data-supplier-advance-correction-close>Close</button>
            </header>
            <form method="post" action="<?= e(url('/suppliers/advances/correct')) ?>" data-supplier-advance-correction-form>
                <?= \App\Helpers\Csrf::input() ?>
                <input type="hidden" name="return_to" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '/reports?report=prepaid_supplier_ledger')) ?>">
                <input type="hidden" name="supplier_advance_id" data-sac-advance-id>
                <input type="hidden" data-sac-branch-id>
                
                <div class="advance-correction-body">
                    <div class="advance-correction-grid">
                        <label>Supplier<input type="text" data-sac-supplier readonly></label>
                        <label>Branch<input type="text" data-sac-branch readonly></label>
                        <label>Currency<select name="advance_currency" data-sac-currency required><option value="PKR">PKR</option><option value="AED">AED</option><option value="USD">USD</option></select></label>
                        <label>Payment Date<input type="date" name="advance_date" data-sac-date required></label>
                        <label>Amount Paid<input type="number" name="advance_amount" min="0.01" step="0.01" data-sac-amount required></label>
                        <label>Payment Method<select name="advance_payment_method" data-sac-method required><option value="cash">Cash</option><option value="bank_transfer">Bank Transfer</option></select></label>
                        <label class="advance-correction-wide">Source Account<select name="advance_treasury_account_id" data-sac-account required><option value="">Select source account</option></select></label>
                        <label>Reference<input type="text" name="advance_reference_number" maxlength="100" data-sac-reference></label>
                        <label class="advance-correction-wide">Remarks<input type="text" name="advance_remarks" maxlength="4000" data-sac-remarks></label>
                        <label class="advance-correction-wide">Reason for Edit<input type="text" name="correction_reason" maxlength="1000" placeholder="Example: wrong bank account selected" required data-sac-reason></label>
                    </div>
                </div>
                <div class="advance-correction-actions">
                    <button type="button" class="btn btn-sm" data-supplier-advance-correction-close>Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </section>
    <script>
        (() => {
            const modal = document.querySelector('[data-supplier-advance-correction-modal]');
            const form = document.querySelector('[data-supplier-advance-correction-form]');
            const buttons = document.querySelectorAll('[data-supplier-advance-correction-open]');
            if (!modal || !form || buttons.length === 0) return;

            let treasuryAccounts = [];
            const accountSelect = form.querySelector('[data-sac-account]');
            const methodSelect = form.querySelector('[data-sac-method]');
            const branchIdInput = form.querySelector('[data-sac-branch-id]');
            const currencyInput = form.querySelector('[data-sac-currency]');
            let requestedAccountId = '';

            const syncAccounts = () => {
                const branchId = Number.parseInt(branchIdInput?.value || '0', 10) || 0;
                const currency = String(currencyInput?.value || '').toUpperCase();
                const method = String(methodSelect?.value || 'cash');
                const types = method === 'bank_transfer' ? ['bank'] : ['cash'];
                const eligible = treasuryAccounts.filter((row) =>
                    Number.parseInt(String(row.branchId || 0), 10) === branchId
                    && String(row.currency || '').toUpperCase() === currency
                    && types.includes(String(row.accountType || ''))
                );
                accountSelect.innerHTML = '<option value="">Select source account</option>';
                eligible.forEach((row) => {
                    const option = document.createElement('option');
                    option.value = String(row.id || '');
                    option.textContent = `${row.label || row.accountName || 'Account'} (${row.currency || currency})`;
                    accountSelect.appendChild(option);
                });
                if (eligible.some((row) => String(row.id || '') === requestedAccountId)) {
                    accountSelect.value = requestedAccountId;
                } else if (eligible.length === 1 || eligible.some((row) => row.isDefault)) {
                    const preferred = eligible.find((row) => row.isDefault) || eligible[0];
                    accountSelect.value = String(preferred.id || '');
                }
            };

            fetch('<?= e(url('/workspace/payments/treasury-accounts')) ?>', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }).then((response) => response.json()).then((payload) => {
                treasuryAccounts = Array.isArray(payload.accounts) ? payload.accounts : [];
                syncAccounts();
            }).catch(() => {});

            buttons.forEach((button) => button.addEventListener('click', () => {
                form.querySelector('[data-sac-advance-id]').value = button.dataset.advanceId || '';
                branchIdInput.value = button.dataset.branchId || '';
                currencyInput.disabled = false;
                currencyInput.value = button.dataset.currency || '';
                form.querySelector('[data-sac-supplier]').value = button.dataset.supplierName || 'Supplier';
                form.querySelector('[data-sac-branch]').value = button.dataset.branchName || '';
                form.querySelector('[data-sac-date]').value = button.dataset.paymentDate || '';
                form.querySelector('[data-sac-amount]').value = button.dataset.amount || '0';
                methodSelect.value = button.dataset.paymentMethod || 'cash';
                form.querySelector('[data-sac-reference]').value = button.dataset.reference || '';
                form.querySelector('[data-sac-remarks]').value = button.dataset.remarks || '';
                form.querySelector('[data-sac-reason]').value = '';
                requestedAccountId = button.dataset.treasuryAccountId || '';
                syncAccounts();
                modal.hidden = false;
                modal.setAttribute('aria-hidden', 'false');
                form.querySelector('[data-sac-date]').focus();
            }));

            methodSelect.addEventListener('change', () => {
                requestedAccountId = '';
                syncAccounts();
            });
            currencyInput.addEventListener('change', () => {
                requestedAccountId = '';
                syncAccounts();
            });
            document.querySelectorAll('[data-supplier-advance-correction-close]').forEach((button) => {
                button.addEventListener('click', () => {
                    modal.hidden = true;
                    modal.setAttribute('aria-hidden', 'true');
                });
            });
        })();
    </script>
<?php endif; ?>

<?php if ($selectedReport === 'customer_advance_ledger'): ?>
    <?php $advanceCorrectionReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? '/reports?report=customer_advance_ledger'); ?>
    <section class="advance-correction-modal" data-advance-correction-modal hidden aria-hidden="true">
        <div class="advance-correction-dialog" role="dialog" aria-modal="true" aria-labelledby="advance-correction-title">
            <header class="advance-correction-header">
                <div>
                    <h2 id="advance-correction-title">Edit Customer Advance</h2>
                    <span data-advance-correction-subtitle>Correct the selected advance entry.</span>
                </div>
                <button type="button" class="btn btn-sm" data-advance-correction-close>Close</button>
            </header>
            <form method="post" action="<?= e(url('/customers/advances/correct')) ?>" data-advance-correction-form>
                <?= \App\Helpers\Csrf::input() ?>
                <input type="hidden" name="return_to" value="<?= e($advanceCorrectionReturnTo) ?>">
                <input type="hidden" name="customer_receipt_id" data-advance-correction-receipt-id value="">
                <input type="hidden" name="customer_advance_refund_id" data-advance-correction-refund-id value="">
                <input type="hidden" name="branch_id" data-advance-correction-branch-id value="">
                <input type="hidden" name="traveler_id" data-advance-correction-traveler-id value="">
                
                <div class="advance-correction-body">
                    <div class="advance-correction-grid">
                        <label>
                            Customer
                            <input type="text" data-advance-correction-customer readonly>
                        </label>
                        <label>
                            Date
                            <input type="date" name="entry_date" data-advance-correction-date required>
                        </label>
                        <label>
                            Currency
                            <select name="currency" data-advance-correction-currency required>
                                <option value="PKR">PKR</option>
                                <option value="AED">AED</option>
                                <option value="USD">USD</option>
                            </select>
                        </label>
                        <label>
                            Amount
                            <input type="number" name="amount" data-advance-correction-amount min="0.01" step="0.01" required>
                        </label>
                        <label>
                            Method
                            <select name="payment_method" data-advance-correction-method required>
                                <option value="cash">Cash</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="debit_card">Debit Card</option>
                                <option value="credit_card">Credit Card</option>
                            </select>
                        </label>
                        <label class="advance-correction-wide">
                            Treasury Account
                            <select name="treasury_account_id" data-advance-correction-account required></select>
                        </label>
                        <label>
                            Reference
                            <input type="text" name="reference_number" data-advance-correction-reference maxlength="100">
                        </label>
                        <label class="advance-correction-wide">
                            Remarks
                            <input type="text" name="remarks" data-advance-correction-remarks maxlength="4000">
                        </label>
                        <label class="advance-correction-wide">
                            Correction Reason
                            <input type="text" name="correction_reason" data-advance-correction-reason maxlength="1000" required>
                        </label>
                    </div>
                </div>
                <div class="advance-correction-actions">
                    <button type="button" class="btn btn-sm" data-advance-correction-close>Cancel</button>
                    <button type="submit" class="btn btn-primary" data-advance-correction-submit>Save Correction</button>
                </div>
            </form>
        </div>
    </section>

    <script>
        (function () {
            const modal = document.querySelector('[data-advance-correction-modal]');
            const form = document.querySelector('[data-advance-correction-form]');
            const openButtons = document.querySelectorAll('[data-advance-correction-open]');

            if (!modal || !form || openButtons.length === 0) {
                return;
            }

            const endpoints = {
                received: <?= json_encode(url('/customers/advances/correct')) ?>,
                returned: <?= json_encode(url('/customers/advances/refund/correct')) ?>,
                accounts: <?= json_encode(url('/workspace/payments/treasury-accounts')) ?>,
            };

            const fields = {
                title: document.getElementById('advance-correction-title'),
                subtitle: document.querySelector('[data-advance-correction-subtitle]'),
                receiptId: form.querySelector('[data-advance-correction-receipt-id]'),
                refundId: form.querySelector('[data-advance-correction-refund-id]'),
                branchId: form.querySelector('[data-advance-correction-branch-id]'),
                travelerId: form.querySelector('[data-advance-correction-traveler-id]'),
                customer: form.querySelector('[data-advance-correction-customer]'),
                date: form.querySelector('[data-advance-correction-date]'),
                currency: form.querySelector('[data-advance-correction-currency]'),
                amount: form.querySelector('[data-advance-correction-amount]'),
                method: form.querySelector('[data-advance-correction-method]'),
                account: form.querySelector('[data-advance-correction-account]'),
                reference: form.querySelector('[data-advance-correction-reference]'),
                remarks: form.querySelector('[data-advance-correction-remarks]'),
                reason: form.querySelector('[data-advance-correction-reason]'),
                submit: form.querySelector('[data-advance-correction-submit]'),
            };

            let treasuryAccountsPromise = null;
            let currentAccountId = 0;

            const accountTypesForMethod = function (method) {
                if (method === 'cash') {
                    return ['cash'];
                }
                if (method === 'bank_transfer') {
                    return ['bank'];
                }
                if (method === 'debit_card' || method === 'credit_card') {
                    return ['card_clearing', 'bank_clearing', 'bank'];
                }
                return ['cash', 'bank', 'wallet', 'card_clearing', 'bank_clearing'];
            };

            const loadTreasuryAccounts = function () {
                if (!treasuryAccountsPromise) {
                    treasuryAccountsPromise = fetch(endpoints.accounts, {
                        headers: { 'Accept': 'application/json' },
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Treasury accounts could not be loaded.');
                            }
                            return response.json();
                        })
                        .then(function (payload) {
                            return Array.isArray(payload.accounts) ? payload.accounts : [];
                        });
                }

                return treasuryAccountsPromise;
            };

            const refreshAccountOptions = function () {
                const branchId = Number(fields.branchId.value || 0);
                const currency = String(fields.currency.value || '').toUpperCase();
                const method = String(fields.method.value || 'cash');
                const acceptedTypes = accountTypesForMethod(method);

                fields.account.innerHTML = '<option value="">Loading accounts...</option>';

                loadTreasuryAccounts()
                    .then(function (accounts) {
                        const eligible = accounts.filter(function (account) {
                            const accountId = Number(account.id || 0);
                            const accountBranch = Number(account.branchId || account.branch_id || 0);
                            const accountCurrency = String(account.currency || '').toUpperCase();
                            const accountType = String(account.accountType || account.account_type || '').toLowerCase();

                            return accountId === currentAccountId
                                || (accountBranch === branchId && accountCurrency === currency && acceptedTypes.includes(accountType));
                        });

                        fields.account.innerHTML = '';
                        if (eligible.length === 0) {
                            const emptyOption = document.createElement('option');
                            emptyOption.value = '';
                            emptyOption.textContent = 'No eligible account configured';
                            fields.account.appendChild(emptyOption);
                            return;
                        }

                        eligible.forEach(function (account) {
                            const option = document.createElement('option');
                            option.value = String(account.id || '');
                            option.textContent = String(account.label || account.accountName || account.account_name || 'Treasury Account');
                            fields.account.appendChild(option);
                        });

                        if (currentAccountId > 0) {
                            fields.account.value = String(currentAccountId);
                        }
                    })
                    .catch(function () {
                        fields.account.innerHTML = '<option value="">Accounts could not be loaded</option>';
                    });
            };

            const closeModal = function () {
                modal.hidden = true;
                modal.setAttribute('aria-hidden', 'true');
            };

            const openModal = function (button) {
                const entryType = String(button.dataset.entryType || '');
                const isReturn = entryType === 'Customer Advance Returned';
                currentAccountId = Number(button.dataset.treasuryAccountId || 0);

                form.action = isReturn ? endpoints.returned : endpoints.received;
                fields.title.textContent = isReturn ? 'Edit Returned Customer Advance' : 'Edit Customer Advance Received';
                fields.subtitle.textContent = isReturn
                    ? 'Correct a returned advance entry with audit history.'
                    : 'Correct a received advance entry with audit history.';
                fields.submit.textContent = isReturn ? 'Save Returned Advance Correction' : 'Save Advance Correction';
                fields.amount.min = isReturn ? '0' : '0.01';

                fields.receiptId.value = String(button.dataset.receiptId || '');
                fields.refundId.value = isReturn ? String(button.dataset.refundId || '') : '';
                fields.branchId.value = String(button.dataset.branchId || '');
                fields.travelerId.value = String(button.dataset.travelerId || '');
                fields.customer.value = String(button.dataset.customerName || 'Customer');
                fields.date.value = String(button.dataset.entryDate || '');
                fields.currency.value = String(button.dataset.currency || 'PKR').toUpperCase();
                fields.amount.value = String(button.dataset.amount || '0');
                fields.method.value = String(button.dataset.paymentMethod || 'cash');
                fields.reference.value = String(button.dataset.referenceNumber || '');
                fields.remarks.value = String(button.dataset.remarks || '');
                fields.reason.value = '';

                refreshAccountOptions();
                modal.hidden = false;
                modal.setAttribute('aria-hidden', 'false');
                setTimeout(function () {
                    fields.amount.focus();
                    fields.amount.select();
                }, 0);
            };

            openButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    openModal(button);
                });
            });

            fields.method.addEventListener('change', refreshAccountOptions);
            fields.currency.addEventListener('change', refreshAccountOptions);
            modal.querySelectorAll('[data-advance-correction-close]').forEach(function (button) {
                button.addEventListener('click', closeModal);
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !modal.hidden) {
                    closeModal();
                }
            });
        }());
    </script>
<?php endif; ?>

<?php if (in_array($selectedReport, array_merge(['receivable_aging'], $customerLedgerReports), true) && ($receivableAgingSummaryRows !== [] || $customerOutstandingSummaryRows !== []) && $rows !== []): ?>
    <script>
        (function () {
            const filterBar = document.getElementById('ledger-detail-filter-bar');
            const filterText = document.getElementById('ledger-detail-filter-text');
            const clearButton = document.getElementById('receivable-aging-filter-clear');
            const detailSection = document.getElementById('ledger-detail-section');
            const summaryLinks = document.querySelectorAll('[data-receivable-summary-drilldown], [data-ledger-summary-drilldown]');
            const detailRows = document.querySelectorAll('[data-ledger-detail-key]');

            if (!filterBar || !filterText || !clearButton || !detailSection || summaryLinks.length === 0 || detailRows.length === 0) {
                return;
            }

            const baseFilterLabel = <?= json_encode(in_array($selectedReport, $customerLedgerReports, true) ? 'Showing ledger details for:' : 'Showing pending invoices for:') ?>;

            const showAllRows = function () {
                detailRows.forEach(function (row) {
                    row.hidden = false;
                });
                filterText.textContent = baseFilterLabel;
                filterBar.hidden = true;
            };

            const applyFilter = function (drilldownKey, label) {
                detailRows.forEach(function (row) {
                    row.hidden = row.getAttribute('data-ledger-detail-key') !== drilldownKey;
                });
                filterText.textContent = baseFilterLabel + ' ' + label;
                filterBar.hidden = false;
                detailSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            };

            summaryLinks.forEach(function (link) {
                link.addEventListener('click', function () {
                    const drilldownKey = link.getAttribute('data-receivable-summary-drilldown') || link.getAttribute('data-ledger-summary-drilldown') || '';
                    const label = link.getAttribute('data-receivable-summary-label') || link.getAttribute('data-ledger-summary-label') || '';
                    if (drilldownKey === '') {
                        return;
                    }
                    applyFilter(drilldownKey, label);
                });
            });

            clearButton.addEventListener('click', function () {
                showAllRows();
            });
        }());
    </script>
<?php endif; ?>

<?php if (in_array($selectedReport, $wideViewReports, true)): ?>
    <script>
        (function () {
            const panel = document.querySelector('.customer-ledger-panel');
            const openButton = document.getElementById('customer-ledger-expand-button');
            const closeButton = document.getElementById('customer-ledger-close-button');

            if (!panel || !openButton || !closeButton) {
                return;
            }

            const openWideView = function () {
                panel.classList.add('is-expanded');
                if (openButton.hasAttribute('aria-expanded')) {
                    openButton.setAttribute('aria-expanded', 'true');
                }
                document.body.style.overflow = 'hidden';
                closeButton.focus();
            };

            const closeWideView = function () {
                panel.classList.remove('is-expanded');
                if (openButton.hasAttribute('aria-expanded')) {
                    openButton.setAttribute('aria-expanded', 'false');
                }
                document.body.style.overflow = '';
                openButton.focus();
            };

            openButton.addEventListener('click', openWideView);
            closeButton.addEventListener('click', closeWideView);
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && panel.classList.contains('is-expanded')) {
                    closeWideView();
                }
            });
        }());
    </script>
<?php endif; ?>
