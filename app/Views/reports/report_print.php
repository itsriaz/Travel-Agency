<?php

$reportOptions = is_array($reportOptions ?? null) ? $reportOptions : [];
$columns = is_array($columns ?? null) ? $columns : [];
$rows = is_array($rows ?? null) ? $rows : [];
$summaryCards = is_array($summaryCards ?? null) ? $summaryCards : [];
$filters = is_array($filters ?? null) ? $filters : [];
$branchOptions = is_array($branchOptions ?? null) ? $branchOptions : [];
$expenseCategoryOptions = is_array($expenseCategoryOptions ?? null) ? $expenseCategoryOptions : [];
$supplierOptions = is_array($supplierOptions ?? null) ? $supplierOptions : [];
$treasurySourceTypeOptions = is_array($treasurySourceTypeOptions ?? null) ? $treasurySourceTypeOptions : [];
$treasuryAccountOptions = is_array($treasuryAccountOptions ?? null) ? $treasuryAccountOptions : [];

$selectedReport = (string) ($selectedReport ?? ($filters['report'] ?? ''));
$isLinkedPartyLedger = (bool) ($isLinkedPartyLedger ?? false);
$selectedReportLabel = (string) ($reportOptions[$selectedReport] ?? 'Report');
$selectedBranchId = (int) ($filters['branchId'] ?? 0);
$selectedCategoryId = (int) ($filters['expenseCategoryId'] ?? 0);
$selectedSupplierId = (int) ($filters['supplierId'] ?? 0);
$selectedCustomerName = trim((string) ($filters['customerName'] ?? ''));
$selectedCurrency = strtoupper(trim((string) ($filters['currency'] ?? '')));
$selectedSourceType = (string) ($filters['treasurySourceType'] ?? 'all');
$showTraceColumn = (bool) ($showTraceColumn ?? false);
$dateFrom = trim((string) ($filters['dateFrom'] ?? ''));
$dateTo = trim((string) ($filters['dateTo'] ?? ''));
$asOfDate = trim((string) ($filters['asOfDate'] ?? ''));

$formatDate = static function (string $value): string {
    $value = trim($value);
    if ($value === '' || strtoupper($value) === 'N/A') {
        return $value !== '' ? $value : 'N/A';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return $value;
    }

    return str_contains($value, ':')
        ? date('d/m/Y H:i', $timestamp)
        : date('d/m/Y', $timestamp);
};

$optionLabel = static function (array $options, int $selectedId, string $default): string {
    if ($selectedId <= 0) {
        return $default;
    }

    foreach ($options as $option) {
        if ((int) ($option['id'] ?? 0) === $selectedId) {
            return (string) ($option['name'] ?? $default);
        }
    }

    return $default;
};

$selectedBranchLabel = $optionLabel($branchOptions, $selectedBranchId, 'All Accessible Branches');
$selectedCategoryLabel = $optionLabel($expenseCategoryOptions, $selectedCategoryId, 'All Categories');
$selectedSupplierLabel = $optionLabel($supplierOptions, $selectedSupplierId, 'All Suppliers');
$selectedCustomerLabel = $selectedCustomerName !== '' ? $selectedCustomerName : 'All Customers';
$selectedSourceLabel = (string) ($treasurySourceTypeOptions[$selectedSourceType] ?? 'All Sources');

$periodLabel = 'All dates';
if ($dateFrom !== '' && $dateTo !== '') {
    $periodLabel = $formatDate($dateFrom) . ' to ' . $formatDate($dateTo);
} elseif ($dateFrom !== '') {
    $periodLabel = 'From ' . $formatDate($dateFrom);
} elseif ($dateTo !== '') {
    $periodLabel = 'Up to ' . $formatDate($dateTo);
} elseif ($asOfDate !== '') {
    $periodLabel = 'As of ' . $formatDate($asOfDate);
}
if ($selectedReport === 'salary_advance_report' && $dateFrom === '' && $dateTo === '') {
    $periodLabel = 'All advance payment dates';
}

$currencyLabel = $selectedCurrency !== '' ? $selectedCurrency : 'All currencies';
$generatedAt = date('d/m/Y H:i');

$metaCards = [
    ['label' => 'Branch', 'value' => $selectedBranchLabel],
    ['label' => 'Period', 'value' => $periodLabel],
    ['label' => 'Currency', 'value' => $currencyLabel],
];

if (in_array($selectedReport, ['actual_money_voucher_ledger', 'booking_voucher_ledger'], true)) {
    $metaCards[] = ['label' => 'Rows', 'value' => (string) count($rows)];
}

if ($selectedReport === 'expense_register') {
    $metaCards[] = ['label' => 'Category', 'value' => $selectedCategoryLabel];
}

if (in_array($selectedReport, ['supplier_ledger', 'supplier_outstanding', 'supplier_receivable', 'payable_refunds', 'airline_payable_report'], true)) {
    $metaCards[] = ['label' => 'Supplier', 'value' => $selectedSupplierLabel];
}

if ($selectedReport === 'customer_advance_ledger') {
    $metaCards[] = ['label' => 'Customer', 'value' => $selectedCustomerLabel];
}

if ($selectedReport === 'cash_bank_ledger') {
    $metaCards[] = ['label' => 'Source', 'value' => $selectedSourceLabel];
    if (trim((string) ($filters['cashBankReference'] ?? '')) !== '') {
        $metaCards[] = ['label' => 'Reference / Booking / Receipt', 'value' => (string) $filters['cashBankReference']];
    }
    $selectedTreasuryAccountId = (int) ($filters['treasuryAccountId'] ?? 0);
    $selectedTreasuryAccountLabel = 'All Treasury Accounts';
    foreach ($treasuryAccountOptions as $treasuryAccountOption) {
        if ((int) ($treasuryAccountOption['id'] ?? 0) === $selectedTreasuryAccountId && $selectedTreasuryAccountId > 0) {
            $selectedTreasuryAccountLabel = (string) ($treasuryAccountOption['account_name'] ?? 'Treasury Account');
            break;
        }
    }
    $metaCards[] = ['label' => 'Cash / Bank Account', 'value' => $selectedTreasuryAccountLabel];
}

$hasBookingColumn = static function (string $columnKey): bool {
    return in_array($columnKey, ['booking_reference', 'booking_invoice', 'booking_no'], true);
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
    $precision = $report === 'supplier_ledger' ? 0 : 2;
    if (abs($amount) < 0.005) {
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

    return number_format(abs($amount), 2) . ' ' . $suffix;
};

$displayValue = static function (array $row, array $column) use ($formatDate, $formatLedgerBalance, $selectedReport): string {
    $columnKey = (string) ($column['key'] ?? '');
    $value = (string) ($row[$columnKey] ?? '');

    if (
        $columnKey === 'balance_amount'
        && in_array($selectedReport, ['customer_ledger', 'customer_detail_ledger', 'supplier_ledger'], true)
    ) {
        return $formatLedgerBalance($value, $selectedReport);
    }

    if ($value !== '' && (str_contains($columnKey, 'date') || str_ends_with($columnKey, '_at'))) {
        return $formatDate($value);
    }

    return $value !== '' ? $value : '-';
};
$supplierPrintColumnWeights = [
    'supplier_name' => 12, 'ledger_date' => 6, 'booking_reference' => 9,
    'entry_type' => 14, 'passenger_name' => 10, 'route' => 6,
    'currency' => 4, 'debit_amount' => 8, 'credit_amount' => 8,
    'balance_amount' => 9, 'trace' => 12,
];
$supplierPrintColumnTotal = $selectedReport === 'supplier_ledger' ? array_sum(array_map(
    static fn (array $column): int => $supplierPrintColumnWeights[(string) ($column['key'] ?? '')] ?? 8,
    $columns
)) : 0;
?>
<style>
    .report-print-shell {
        max-width: 1240px;
        margin: 0 auto;
        padding: 18px 22px 24px;
        background: #eef4fb;
        color: #102f4f;
    }

    .report-print-card {
        overflow: hidden;
        border: 1px solid #d5e2ef;
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 14px 36px rgba(16, 47, 79, 0.08);
    }

    .report-print-header {
        display: flex;
        justify-content: space-between;
        gap: 16px;
        align-items: flex-start;
        padding: 20px 24px 16px;
        border-bottom: 1px solid #e2ebf4;
        background: linear-gradient(135deg, #f9fbfe 0%, #edf5fc 100%);
    }

    .report-print-title {
        margin: 0;
        font-size: 28px;
        line-height: 1.1;
        font-weight: 900;
        letter-spacing: -0.02em;
        color: #123456;
    }

    .report-print-subtitle {
        margin-top: 7px;
        color: #607a96;
        font-size: 13px;
        font-weight: 600;
    }

    .report-print-actions {
        display: flex;
        gap: 10px;
        align-items: center;
        white-space: nowrap;
    }

    .report-print-meta {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 8px;
        padding: 12px 20px;
        background: #f8fbfe;
        border-bottom: 1px solid #e2ebf4;
    }

    .report-print-meta-card,
    .report-print-summary-card {
        border: 1px solid #dce8f4;
        border-radius: 12px;
        background: #fff;
        padding: 9px 11px;
    }

    .report-print-meta-label,
    .report-print-summary-card span {
        display: block;
        margin-bottom: 5px;
        color: #5f7894;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }

    .report-print-meta-value {
        color: #123456;
        font-size: 13px;
        line-height: 1.25;
        font-weight: 800;
    }

    .report-print-summary {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 8px;
        padding: 12px 20px 2px;
    }

    .report-print-summary--journal-voucher {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .report-print-summary-card {
        background: linear-gradient(180deg, #fff 0%, #f7fbff 100%);
    }

    .report-print-summary-card strong {
        color: #092a4d;
        font-size: 16px;
        line-height: 1.15;
        font-weight: 800;
    }

    .report-print-table-wrap {
        padding: 16px 24px 20px;
    }

    .supplier-ledger-trace-table {
        min-width: 1180px;
        table-layout: fixed;
    }

    .supplier-ledger-trace-table th,
    .supplier-ledger-trace-table td {
        padding: 7px 8px;
    }

    .supplier-ledger-trace-table th:nth-child(1),
    .supplier-ledger-trace-table td:nth-child(1) {
        min-width: 210px;
        width: 210px;
    }

    .supplier-ledger-trace-table th:nth-child(2),
    .supplier-ledger-trace-table td:nth-child(2) {
        min-width: 96px;
        width: 96px;
    }

    .supplier-ledger-trace-table th:nth-child(3),
    .supplier-ledger-trace-table td:nth-child(3) {
        min-width: 130px;
        width: 130px;
    }

    .supplier-ledger-trace-table th:nth-child(4),
    .supplier-ledger-trace-table td:nth-child(4) {
        min-width: 220px;
        width: 220px;
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: break-word;
        line-height: 1.2;
    }

    .supplier-ledger-trace-table th:nth-child(5),
    .supplier-ledger-trace-table td:nth-child(5) {
        min-width: 105px;
        width: 105px;
    }

    .supplier-ledger-trace-table th:nth-child(6),
    .supplier-ledger-trace-table td:nth-child(6) {
        min-width: 82px;
        width: 82px;
    }

    .supplier-ledger-trace-table th:nth-child(7),
    .supplier-ledger-trace-table td:nth-child(7) {
        min-width: 58px;
        width: 58px;
    }

    .supplier-ledger-trace-table th:nth-child(8),
    .supplier-ledger-trace-table td:nth-child(8),
    .supplier-ledger-trace-table th:nth-child(9),
    .supplier-ledger-trace-table td:nth-child(9),
    .supplier-ledger-trace-table th:nth-child(10),
    .supplier-ledger-trace-table td:nth-child(10) {
        min-width: 88px;
        width: 88px;
    }

    .supplier-ledger-trace-table th:last-child,
    .supplier-ledger-trace-table td:last-child {
        box-sizing: border-box;
        min-width: 150px;
        width: 150px;
        max-width: 150px;
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: break-word;
        line-height: 1.2;
    }

    .report-print-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #d6e3f0;
        background: #fff;
    }

    .report-print-table th {
        padding: 9px 10px;
        border: 1px solid #d4e1ef;
        background: #eaf2fa;
        color: #405f7d;
        font-size: 11px;
        font-weight: 900;
        text-align: left;
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }

    .report-print-table td {
        padding: 8px 10px;
        border: 1px solid #dce6f1;
        color: #153656;
        font-size: 12px;
        line-height: 1.25;
        vertical-align: top;
    }

    .report-print-table tbody tr:nth-child(even) td {
        background: #f8fbfe;
    }

    .report-print-booking {
        color: #075fbd;
        font-weight: 850;
        text-decoration: none;
    }

    .report-print-booking:hover {
        text-decoration: underline;
    }

    .report-print-footer {
        display: flex;
        justify-content: space-between;
        gap: 16px;
        padding: 14px 24px 18px;
        border-top: 1px solid #e2ebf4;
        color: #5f7894;
        font-size: 12px;
        font-weight: 650;
    }

    @media print {
        @page {
            size: A4 landscape;
            margin: 9mm;
        }

        body.print-shell {
            background: #fff;
        }

        .report-print-shell {
            width: 100%;
            max-width: none;
            padding: 0;
            background: #fff;
        }

        .report-print-card {
            border: none;
            border-radius: 0;
            box-shadow: none;
            overflow: visible;
        }

        .report-print-table-wrap {
            width: 100%;
            padding: 2mm 0 0;
            overflow: visible;
        }

        .supplier-ledger-trace-table {
            width: 100%;
            min-width: 0;
            table-layout: fixed;
        }

        .supplier-ledger-trace-table th,
        .supplier-ledger-trace-table td {
            box-sizing: border-box;
            min-width: 0 !important;
            width: auto !important;
            max-width: none !important;
            padding: 1mm 0.8mm;
            font-size: 8px;
            line-height: 1.15;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .report-print-table thead {
            display: table-header-group;
        }

        .report-print-table tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .no-print {
            display: none !important;
        }
    }
</style>

<section class="report-print-shell">
    <article class="report-print-card">
        <header class="report-print-header">
            <div>
                <h1 class="report-print-title"><?= e($selectedReportLabel) ?></h1>
            </div>
            <div class="report-print-actions no-print">
                <button class="btn btn-primary btn-sm" type="button" onclick="window.print()">Print / Save PDF</button>
                <button class="btn btn-sm" type="button" onclick="window.close()">Close</button>
            </div>
        </header>
        <?php if ($selectedReport === 'reversed_linked_adjustments'): ?>
            <p>Historical reference only. Amounts are full adjustment totals, not invoice shares, and do not change current ledger balances. Original and reversal entries are shown together when either date matches the filter.</p>
        <?php endif; ?>
        <?php if ($selectedReport === 'salary_advance_report'): ?>
            <p>Date filters select advance payment dates. Salary covered and advance remaining are current balances.</p>
        <?php endif; ?>

        <section class="report-print-meta">
            <?php foreach ($metaCards as $metaCard): ?>
                <div class="report-print-meta-card">
                    <span class="report-print-meta-label"><?= e((string) $metaCard['label']) ?></span>
                    <div class="report-print-meta-value"><?= e((string) $metaCard['value']) ?></div>
                </div>
            <?php endforeach; ?>
        </section>
        <?php if ($selectedReport === 'cash_bank_ledger' && (int) ($unjournaledTreasuryTransferCount ?? 0) > 0): ?>
            <p>Attention: <?= e((string) $unjournaledTreasuryTransferCount) ?> historical transfer(s) without cash journals are excluded pending verification.</p>
        <?php endif; ?>

        <section class="report-print-summary<?= in_array($selectedReport, ['actual_money_voucher_ledger', 'booking_voucher_ledger'], true) ? ' report-print-summary--journal-voucher' : '' ?>">
            <?php if (! in_array($selectedReport, ['actual_money_voucher_ledger', 'booking_voucher_ledger'], true)): ?>
                <div class="report-print-summary-card">
                    <span>Rows</span>
                    <strong><?= e((string) count($rows)) ?></strong>
                </div>
            <?php endif; ?>
            <?php foreach (($selectedReport === 'cash_bank_ledger' || $selectedReport === 'salary_advance_report' || $isLinkedPartyLedger) ? $summaryCards : array_slice($summaryCards, 0, 7) as $summaryCard): ?>
                <div class="report-print-summary-card">
                    <span><?= e((string) ($summaryCard['label'] ?? 'Summary')) ?></span>
                    <strong><?= e((string) ($summaryCard['value'] ?? '-')) ?></strong>
                </div>
            <?php endforeach; ?>
        </section>

        <div class="report-print-table-wrap">
            <table class="report-print-table<?= $showTraceColumn ? ' supplier-ledger-trace-table' : '' ?>">
                <?php if ($selectedReport === 'supplier_ledger'): ?>
                    <colgroup>
                        <?php foreach ($columns as $column): ?>
                            <col style="width: <?= e(number_format(100 * ($supplierPrintColumnWeights[(string) ($column['key'] ?? '')] ?? 8) / max(1, $supplierPrintColumnTotal), 3, '.', '')) ?>%">
                        <?php endforeach; ?>
                    </colgroup>
                <?php endif; ?>
                <thead>
                    <tr>
                        <?php foreach ($columns as $column): ?>
                            <th><?= e((string) ($column['label'] ?? '')) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows === []): ?>
                        <tr>
                            <td colspan="<?= e((string) max(1, count($columns))) ?>">No records matched the selected filters.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($columns as $column): ?>
                                <?php
                                $columnKey = (string) ($column['key'] ?? '');
                                $cellValue = $displayValue($row, $column);
                                $bookingId = (int) ($row['booking_id'] ?? 0);
                                ?>
                                <td>
                                    <?php if ($selectedReport === 'cash_bank_ledger' && $columnKey === 'reference'): ?>
                                        <?php if ((string) ($row['reference_href'] ?? '') !== ''): ?><a class="report-print-booking" href="<?= e((string) $row['reference_href']) ?>"><?= e($cellValue) ?></a><?php else: ?><?= e($cellValue) ?><?php endif; ?>
                                        <?php if ((string) ($row['booking_reference'] ?? '') !== ''): ?><br><small>Booking: <?php if ((string) ($row['booking_reference_href'] ?? '') !== ''): ?><a class="report-print-booking" href="<?= e((string) $row['booking_reference_href']) ?>"><?= e((string) $row['booking_reference']) ?></a><?php else: ?><?= e((string) $row['booking_reference']) ?><?php endif; ?></small><?php endif; ?>
                                    <?php elseif ($bookingId > 0 && $hasBookingColumn($columnKey)): ?>
                                        <a class="report-print-booking" href="<?= e(url('/workspace?booking_id=' . $bookingId)) ?>"><?= e($cellValue) ?></a>
                                    <?php else: ?>
                                        <?= e($cellValue) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php require __DIR__ . '/partials/ledger_closing_summary.php'; ?>

        <footer class="report-print-footer">
            <div>Generated on <?= e($generatedAt) ?></div>
            <div><?= e($selectedReportLabel) ?> | <?= e($selectedBranchLabel) ?></div>
        </footer>
    </article>
</section>
