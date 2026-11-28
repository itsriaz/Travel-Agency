<?php

$requestedServiceId = (int) ($requestedServiceId ?? 0);
$activeServiceIndex = 0;
if ($requestedServiceId > 0) {
    foreach ($serviceLines as $serviceLineIndex => $serviceLine) {
        if ((int) ($serviceLine['serviceId'] ?? 0) === $requestedServiceId) {
            $activeServiceIndex = (int) $serviceLineIndex;
            break;
        }
    }
}
$activeService = $serviceLines[$activeServiceIndex] ?? ($serviceLines[0] ?? []);
$outgoingBookingCredits = (array) ($customerPaymentFoundation['outgoingBookingCredits'] ?? []);
$passengerSummaryRows = is_array($passengerSummaryRows ?? null) ? $passengerSummaryRows : [];
if ($passengerSummaryRows === []) {
    foreach ($serviceLines as $serviceLine) {
        $passengerName = trim((string) ($serviceLine['passengerName'] ?? ''));
        if ($passengerName === '') {
            continue;
        }

        $route = trim((string) ($serviceLine['sectorFrom'] ?? ''));
        $sectorTo = trim((string) ($serviceLine['sectorTo'] ?? ''));
        if ($route !== '' && $sectorTo !== '') {
            $route .= ' / ' . $sectorTo;
        } elseif ($route === '' && $sectorTo !== '') {
            $route = $sectorTo;
        }
        if ($route === '') {
            $route = 'N/A';
        }

        $lineReceivable = round((float) ($serviceLine['rowReceivable'] ?? $serviceLine['finalSalePrice'] ?? 0), 2);
        if (
            ! array_key_exists('outstandingAmount', $serviceLine)
            && (bool) ($serviceLine['latestCancelFinanciallySettled'] ?? false)
        ) {
            $lineReceivable = round(max((float) ($serviceLine['latestCancelCustomerFinalChargeAmount'] ?? 0), 0), 2);
        }
        $linePaid = round((float) ($serviceLine['allocatedAmount'] ?? 0), 2);
        if (
            (bool) ($serviceLine['latestCancelFinanciallySettled'] ?? false)
            && $linePaid <= 0.005
            && $lineReceivable > 0.005
            && ! array_key_exists('outstandingAmount', $serviceLine)
        ) {
            $linePaid = $lineReceivable;
        }
        $lineOutstanding = array_key_exists('outstandingAmount', $serviceLine)
            ? round((float) ($serviceLine['outstandingAmount'] ?? 0), 2)
            : max(0, round($lineReceivable - $linePaid, 2));
        $linePaid = max(0, min($linePaid, $lineReceivable));
        $currency = (string) ($serviceLine['currency'] ?? 'PKR');

        $passengerSummaryRows[] = [
            'passengerName' => $passengerName,
            'relation' => count($passengerSummaryRows) === 0 ? 'Self' : 'Passenger',
            'pnr' => trim((string) ($serviceLine['pnr'] ?? '')) !== '' ? trim((string) ($serviceLine['pnr'] ?? '')) : 'N/A',
            'route' => $route,
            'invoiceAmountDisplay' => $currency . ' ' . $formatMoney($lineReceivable),
            'paidDisplay' => $currency . ' ' . $formatMoney($linePaid),
            'outstandingDisplay' => $currency . ' ' . $formatMoney($lineOutstanding),
            'remarks' => count($passengerSummaryRows) === 0 ? 'Lead Traveler' : '',
        ];
    }
}
$receiptRecreateDraft = is_array($receiptRecreateDraft ?? null) ? $receiptRecreateDraft : null;
$supplierPaymentRecreateDraft = is_array($supplierPaymentRecreateDraft ?? null) ? $supplierPaymentRecreateDraft : null;
$compactBranchName = static function (string $name): string {
    $normalized = mb_strtolower(trim($name));
    if (str_contains($normalized, 'imdad')) {
        return 'Imdad Int.';
    }
    if (str_contains($normalized, 'noble')) {
        return 'Noble Route';
    }

    return $name;
};
$formatStatusLabel = static function (?string $status): string {
    $normalized = str_replace(' ', '_', mb_strtolower(trim((string) $status)));
    if ($normalized === 'void') {
        return 'VOID';
    }

    return ucwords(str_replace('_', ' ', $normalized));
};
$invoiceDueDate = trim((string) ($workspaceBooking['dueDate'] ?? ''));
if ($invoiceDueDate === '') {
    foreach (($customerPaymentFoundation['openReceivables'] ?? []) as $receivableRow) {
        if (! empty($receivableRow['nextDueDate'])) {
            $invoiceDueDate = (string) $receivableRow['nextDueDate'];
            break;
        }
    }
}
if ($invoiceDueDate === '') {
    $invoiceDueDate = (string) ($activeService['dueDate'] ?? '');
}

$currentBookingReceiptIds = [];
foreach (($customerPaymentFoundation['allocations'] ?? []) as $allocationRow) {
    if ((string) ($allocationRow['bookingReference'] ?? '') !== (string) ($workspaceBooking['number'] ?? '')) {
        continue;
    }

    $receiptStatusRaw = str_replace(' ', '_', mb_strtolower(trim((string) ($allocationRow['receiptStatusRaw'] ?? ''))));
    if ($receiptStatusRaw === 'void') {
        continue;
    }

    $receiptId = (int) ($allocationRow['receiptId'] ?? 0);
    $allocatedAmount = (float) ($allocationRow['receivableAmountAllocated'] ?? $allocationRow['allocatedAmount'] ?? 0);
    if ($receiptId > 0 && abs($allocatedAmount) > 0.005) {
        $currentBookingReceiptIds[$receiptId] = true;
    }
}
$latestReceipt = null;
foreach (($customerPaymentFoundation['receipts'] ?? []) as $receiptCandidate) {
    $receiptId = (int) ($receiptCandidate['id'] ?? 0);
    if ($receiptId > 0 && isset($currentBookingReceiptIds[$receiptId])) {
        $latestReceipt = $receiptCandidate;
        break;
    }
}
$latestReceiptId = is_array($latestReceipt) ? (int) ($latestReceipt['id'] ?? 0) : 0;
$receiptNo = is_array($latestReceipt) ? (string) ($latestReceipt['receiptNo'] ?? '0') : '0';
$latestReceiptUrl = $latestReceiptId > 0 && (int) ($workspaceBooking['id'] ?? 0) > 0
    ? url('/workspace/output?booking_id=' . (int) $workspaceBooking['id'] . '&doc=customer_receipt&receipt_id=' . $latestReceiptId)
    : '';
$latestSettlementAllocationId = 0;
foreach (($customerPaymentFoundation['invoicePaymentHistory'] ?? []) as $allocationRow) {
    $targetBookingReference = trim((string) ($allocationRow['bookingReference'] ?? ''));
    $sourceBookingReference = trim((string) ($allocationRow['receiptBookingReference'] ?? ''));
    $receiptPurpose = str_replace(' ', '_', mb_strtolower(trim((string) ($allocationRow['receiptPurpose'] ?? 'booking_payment'))));
    $allocationId = (int) ($allocationRow['allocationId'] ?? 0);
    $allocatedAmount = (float) ($allocationRow['receivableAmountAllocated'] ?? $allocationRow['allocatedAmount'] ?? 0);
    if ($targetBookingReference !== (string) ($workspaceBooking['number'] ?? '')
        || (($sourceBookingReference === '' || $sourceBookingReference === $targetBookingReference) && $receiptPurpose !== 'customer_advance')
        || $allocationId <= 0
        || $allocatedAmount <= 0.005
    ) {
        continue;
    }

    $latestSettlementAllocationId = max($latestSettlementAllocationId, $allocationId);
}
$latestPrintTargetKey = $latestReceiptId > 0 ? 'customer-receipt-' . $latestReceiptId : '';
if ($latestSettlementAllocationId > 0 && (int) ($workspaceBooking['id'] ?? 0) > 0) {
    $latestReceiptUrl = url('/workspace/output?booking_id=' . (int) $workspaceBooking['id'] . '&doc=customer_settlement_receipt');
    $latestPrintTargetKey = 'customer-settlement-' . (int) $workspaceBooking['id'];
}
if ($latestReceiptUrl === '' && (int) ($workspaceBooking['id'] ?? 0) > 0) {
    $latestReceiptUrl = url('/workspace/output?booking_id=' . (int) $workspaceBooking['id'] . '&doc=booking_summary_receipt');
    $latestPrintTargetKey = 'booking-summary-' . (int) $workspaceBooking['id'];
}
$invoiceCurrency = (string) ($activeService['currency'] ?? '');
if ($invoiceCurrency === '') {
    $invoiceCurrency = (string) array_key_first($receivableTotals ?? []);
}
if ($invoiceCurrency === '') {
    $invoiceCurrency = (string) array_key_first($outstandingTotals ?? []);
}
if ($invoiceCurrency === '') {
    $invoiceCurrency = (string) array_key_first($receivedTotals ?? []);
}
if ($invoiceCurrency === '') {
    $invoiceCurrency = (string) ($workspaceBooking['defaultCurrency'] ?? '');
}
if ($invoiceCurrency === '') {
    $invoiceCurrency = 'PKR';
}
$globalPrepaidDefaultBranchId = (int) ($workspaceBooking['branchId'] ?? 0);
if ($globalPrepaidDefaultBranchId <= 0) {
    $globalPrepaidDefaultBranchId = (int) ($accessibleBranchIds[0] ?? ($branchOptions[0]['id'] ?? 0));
}
$globalCustomerPaymentUrl = url('/customers/settlements/global')
    . ($globalPrepaidDefaultBranchId > 0 ? '?' . http_build_query(['branch_id' => $globalPrepaidDefaultBranchId]) : '');
$supplierPaymentQuery = $globalPrepaidDefaultBranchId > 0 ? ['branch_id' => $globalPrepaidDefaultBranchId] : [];
$bookingOpenSupplierIds = array_values(array_unique(array_filter(array_map(
    static fn (array $row): int => (int) ($row['supplierId'] ?? 0),
    (array) ($supplierFoundation['openObligations'] ?? [])
))));
$bookingOpenSupplierCurrencies = array_values(array_unique(array_filter(array_map(
    static fn (array $row): string => strtoupper(trim((string) ($row['currency'] ?? ''))),
    (array) ($supplierFoundation['openObligations'] ?? [])
))));
if (count($bookingOpenSupplierIds) === 1) {
    $supplierPaymentQuery['supplier_id'] = $bookingOpenSupplierIds[0];
}
if (count($bookingOpenSupplierCurrencies) === 1) {
    $supplierPaymentQuery['currency'] = $bookingOpenSupplierCurrencies[0];
}
$globalSupplierPaymentUrl = url('/suppliers/settlements/global')
    . ($supplierPaymentQuery !== [] ? '?' . http_build_query($supplierPaymentQuery) : '');
$supplierPaymentFinderPrintUrl = url('/reports/print?' . http_build_query(array_filter([
    'report' => 'supplier_outstanding',
    'branch_id' => $globalPrepaidDefaultBranchId > 0 ? $globalPrepaidDefaultBranchId : null,
], static fn ($value): bool => $value !== null && $value !== '')));
$clientCode = (int) ($leadTraveler['travelerId'] ?? 0) > 0 ? (string) $leadTraveler['travelerId'] : '-';
$familyId = trim((string) ($leadTraveler['familyId'] ?? ''));
$familyId = $familyId !== '' ? $familyId : '-';
$customerColorTag = trim((string) ($leadTraveler['colorTag'] ?? ''));
$customerColorTag = $customerColorTag !== '' ? ucwords(str_replace('_', ' ', $customerColorTag)) : '-';
$previousBalanceTotals = is_array($customerPaymentFoundation['summary']['previousBalance'] ?? null)
    ? $customerPaymentFoundation['summary']['previousBalance']
    : [];
$visiblePreviousBalanceTotals = array_filter(
    $previousBalanceTotals,
    static fn (float $amount): bool => abs($amount) > 0.005
);
$sameCurrencyPreviousBalanceAmount = (float) ($previousBalanceTotals[$invoiceCurrency] ?? 0.0);
$activeServiceSalePrice = (float) ($activeService['salePrice'] ?? 0);
$activeServiceCostCurrency = (string) ($activeService['costCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency);
$activeServicePricingExchangeRate = (float) ($activeService['pricingExchangeRate'] ?? 1);
$activeServiceConvertedPurchaseCost = round(
    (float) ($activeService['purchaseCost'] ?? 0)
    * (((string) ($activeService['currency'] ?? $invoiceCurrency) === $activeServiceCostCurrency) ? 1 : max($activeServicePricingExchangeRate, 0)),
    (string) ($activeService['currency'] ?? $invoiceCurrency) === $activeServiceCostCurrency ? 2 : 0
);
$activeServiceFinancialCurrency = strtoupper(trim((string) ($activeService['serviceChargeCurrency'] ?? $invoiceCurrency))) ?: $invoiceCurrency;
$activeServiceFinancialPayable = $activeServiceFinancialCurrency === $activeServiceCostCurrency
    ? (float) ($activeService['purchaseCost'] ?? 0)
    : ($activeServiceFinancialCurrency === (string) ($activeService['currency'] ?? $invoiceCurrency)
        ? $activeServiceConvertedPurchaseCost
        : 0.0);
$activeServiceSupplierPayableDisplay = $activeServiceCostCurrency
    . ' '
    . $formatMoney((float) ($activeService['purchaseCost'] ?? 0));
$activeServiceFinalSalePrice = (float) ($activeService['finalSalePrice'] ?? 0);
$activeServiceAutoFinalSalePrice = (($activeService['type'] ?? 'air ticket') === 'air ticket'
    ? $activeServiceConvertedPurchaseCost
    : $activeServiceSalePrice)
    + (float) ($activeService['serviceCharge'] ?? 0)
    + (float) ($activeService['vat'] ?? 0)
    - (float) ($activeService['discountAmount'] ?? 0);
if (abs($activeServiceFinalSalePrice) <= 0.005 && (abs($activeServiceAutoFinalSalePrice) > 0.005)) {
    $activeServiceFinalSalePrice = round(
        $activeServiceAutoFinalSalePrice,
        0
    );
}
$activeServiceHasManualFinalSaleOverride = abs((float) ($activeService['finalSalePrice'] ?? 0) - round($activeServiceAutoFinalSalePrice, 0)) > 0.005;
$activeServiceManualSaleAdjustment = $activeServiceHasManualFinalSaleOverride
    ? round($activeServiceFinalSalePrice - $activeServiceAutoFinalSalePrice, 0)
    : 0.0;
$isPaymentEligibleServiceLine = static function (array $row): bool {
    $status = str_replace(' ', '_', mb_strtolower(trim((string) (
        $row['status']
        ?? $row['displayStatus']
        ?? $row['serviceStatus']
        ?? $row['service_status']
        ?? ''
    ))));
    if ($status === 'cancelled') {
        return false;
    }

    return ! (bool) ($row['latestCancelFinanciallySettled'] ?? false);
};
$paymentEligiblePersistedServiceLines = array_values(array_filter(
    $activePersistedServiceLines,
    $isPaymentEligibleServiceLine
));
$activeServicePaymentEligible = $isPaymentEligibleServiceLine($activeService);
$currentInvoiceAmountValue = (float) ($receivableTotals[$invoiceCurrency] ?? 0.0);
if ($currentInvoiceAmountValue <= 0.005) {
    $currentInvoiceAmountValue = array_reduce(
        $paymentEligiblePersistedServiceLines,
        static function (float $carry, array $row) use ($invoiceCurrency): float {
            if ((string) ($row['currency'] ?? 'PKR') !== $invoiceCurrency) {
                return $carry;
            }

            $savedFinalSale = (float) ($row['finalSalePrice'] ?? 0);
            if (abs($savedFinalSale) > 0.005) {
                return $carry + $savedFinalSale;
            }

            $rowCostCurrency = (string) ($row['costCurrency'] ?? $row['currency'] ?? $invoiceCurrency);
            $rowPricingExchangeRate = (float) ($row['pricingExchangeRate'] ?? 1);
            $rowConvertedPurchaseCost = round(
                (float) ($row['purchaseCost'] ?? 0)
                * (((string) ($row['currency'] ?? $invoiceCurrency) === $rowCostCurrency) ? 1 : max($rowPricingExchangeRate, 0)),
                (string) ($row['currency'] ?? $invoiceCurrency) === $rowCostCurrency ? 2 : 0
            );
            $autoFinalSale = ((string) ($row['type'] ?? 'air ticket') === 'air ticket'
                ? $rowConvertedPurchaseCost
                : (float) ($row['salePrice'] ?? 0))
                + (float) ($row['serviceCharge'] ?? 0)
                + (float) ($row['vat'] ?? 0)
                - (float) ($row['discountAmount'] ?? 0);

            return $carry + $autoFinalSale;
        },
        0.0
    );
}
if ($currentInvoiceAmountValue <= 0.005 && $activeServicePaymentEligible && $invoiceCurrency === (string) ($activeService['currency'] ?? $invoiceCurrency)) {
    $currentInvoiceAmountValue = max(0, $activeServiceFinalSalePrice);
}
$currentOutstandingAmountValue = (float) ($outstandingTotals[$invoiceCurrency] ?? 0.0);
$currentReceivedPersistedAmount = (float) ($receivedTotals[$invoiceCurrency] ?? 0.0);
$canUseDraftInvoiceDueFallback = ! $hasCustomerFinance && $activeServicePaymentEligible;
$lockCurrentInvoiceBalance = ! $activeServicePaymentEligible;
$activeServiceStatusKey = str_replace(' ', '_', mb_strtolower(trim((string) (
    $activeService['status']
    ?? $activeService['displayStatus']
    ?? $activeService['serviceStatus']
    ?? $activeService['service_status']
    ?? ''
))));
$activeServiceCancellationSettled = (bool) ($activeService['latestCancelFinanciallySettled'] ?? false);
$activeServiceIsCancelled = $activeServiceStatusKey === 'cancelled' || $activeServiceCancellationSettled;
$activeServiceCancellationNotice = '';
if ($activeServiceIsCancelled) {
    $activeServiceOutstanding = round(max((float) ($activeService['outstandingAmount'] ?? 0), 0), 2);
    if (! $activeServiceCancellationSettled) {
        $activeServiceCancellationNotice = 'This service is cancelled. Use Edit Booking for settlement or refund follow-up.';
    } elseif ($activeServiceOutstanding > 0.005) {
        $activeServiceCancellationNotice = 'Cancellation settled. Customer balance still due: '
            . $invoiceCurrency . ' ' . number_format($activeServiceOutstanding, 0)
            . '. Review payment history before recording a receipt.';
    } else {
        $activeServiceCancellationNotice = 'Cancellation settled. No customer charge remains due for this service.';
    }
}
$effectiveCurrentInvoiceDueValue = $currentOutstandingAmountValue > 0.005
    ? $currentOutstandingAmountValue
    : (($currentInvoiceAmountValue > 0.005 && $canUseDraftInvoiceDueFallback) ? $currentInvoiceAmountValue : 0.0);
$currentInvoiceAmount = $invoiceCurrency . ' ' . number_format(round($currentInvoiceAmountValue, 2), 2);
$currentInvoiceBalance = $invoiceCurrency . ' ' . number_format(round($effectiveCurrentInvoiceDueValue, 2), 2);
$customerOpenBalanceTotals = is_array($customerPaymentFoundation['summary']['fullCustomerOutstanding'] ?? null)
    ? $customerPaymentFoundation['summary']['fullCustomerOutstanding']
    : [];
if ($effectiveCurrentInvoiceDueValue > 0.005) {
    $customerOpenBalanceTotals[$invoiceCurrency] = round(
        max((float) ($customerOpenBalanceTotals[$invoiceCurrency] ?? 0), $effectiveCurrentInvoiceDueValue),
        2
    );
}
$visibleCustomerOpenBalanceTotals = array_filter(
    $customerOpenBalanceTotals,
    static fn (float $amount): bool => abs($amount) > 0.005
);
$bookingReceivedTotals = [];
foreach (($customerPaymentFoundation['receipts'] ?? []) as $receiptRow) {
    $receiptStatusRaw = str_replace(' ', '_', mb_strtolower(trim((string) ($receiptRow['statusRaw'] ?? $receiptRow['status'] ?? ''))));
    if ($receiptStatusRaw === 'void') {
        continue;
    }

    $receiptCurrency = (string) ($receiptRow['currency'] ?? '');
    if ($receiptCurrency === '') {
        continue;
    }

    $bookingReceivedTotals[$receiptCurrency] = ($bookingReceivedTotals[$receiptCurrency] ?? 0.0)
        + (float) ($receiptRow['receivedAmount'] ?? 0);
}
$customerCreditTotals = is_array($customerPaymentFoundation['summary']['customerCredit'] ?? null)
    ? $customerPaymentFoundation['summary']['customerCredit']
    : [];
$customerCreditTotalsJson = json_encode(
    $customerCreditTotals,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '{}';
$sameCurrencyCustomerCreditAmount = (float) ($customerCreditTotals[$invoiceCurrency] ?? 0.0);
$sameCurrencyCustomerCreditDisplayAmount = round($sameCurrencyCustomerCreditAmount, 0);
$sameCurrencyCustomerCreditDisplay = $invoiceCurrency . ' ' . number_format($sameCurrencyCustomerCreditDisplayAmount, 0, '.', ',');
$sameCurrencyServiceCustomerRefundAmount = (float) ($activeService['customerRefundableCreditAmount'] ?? 0.0);
$sameCurrencyServiceCustomerRefundDisplay = $invoiceCurrency . ' ' . number_format(round($sameCurrencyServiceCustomerRefundAmount, 2), 2);
$sameCurrencySupplierRefundableAmount = (float) ($activeService['supplierRefundableCreditAmount'] ?? 0.0);
$sameCurrencySupplierRefundableDisplay = $invoiceCurrency . ' ' . number_format(round($sameCurrencySupplierRefundableAmount, 2), 2);
$settlementPaidHintAmount = (float) ($bookingReceivedTotals[$invoiceCurrency] ?? 0.0);
$settlementInvoiceHintAmount = $currentInvoiceAmountValue;
if ((bool) ($activeService['hasCancellationEvent'] ?? false)) {
    $savedCancellationInvoiceAmount = $activeServiceCancellationSettled
        ? (float) ($activeService['latestCancelPriorCustomerDueAmount'] ?? 0)
        : (float) ($activeService['currentCustomerInvoiceAmount'] ?? 0);
    $savedCancellationReceivedAmount = $activeServiceCancellationSettled
        ? (float) ($activeService['latestCancelCustomerRefundBasisAmount'] ?? 0)
        : (float) ($activeService['currentCustomerReceivedAmount'] ?? 0);
    if ($savedCancellationInvoiceAmount > 0.005) {
        $settlementInvoiceHintAmount = $savedCancellationInvoiceAmount;
    }
    $settlementPaidHintAmount = max($savedCancellationReceivedAmount, 0);
}
$paidOnCurrentInvoiceDisplay = $invoiceCurrency . ' ' . number_format(round($currentReceivedPersistedAmount, 2), 2);
$hasCurrentInvoiceAmount = $currentInvoiceAmountValue > 0.005 || $currentReceivedPersistedAmount > 0.005 || $effectiveCurrentInvoiceDueValue > 0.005;
$paymentCurrency = $invoiceCurrency;
$paymentTreasuryAccountsJson = json_encode(
    $customerPaymentFoundation['paymentTreasuryAccounts'] ?? [],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]';
$receiptDraftTreasuryAccountId = (int) ($receiptRecreateDraft['treasuryAccountId'] ?? 0);
$paymentBalanceAmount = $effectiveCurrentInvoiceDueValue;
$paymentBalance = $invoiceCurrency . ' ' . number_format(round($paymentBalanceAmount, 2), 2);
$currentInvoiceBalancePkrRate = is_numeric($customerPaymentFoundation['summary']['invoiceOutstandingPkrRate'] ?? null)
    ? (float) $customerPaymentFoundation['summary']['invoiceOutstandingPkrRate']
    : null;
$currentInvoiceBalancePkrEquivalentValue = is_numeric($customerPaymentFoundation['summary']['invoiceOutstandingPkrEquivalent'] ?? null)
    ? (float) $customerPaymentFoundation['summary']['invoiceOutstandingPkrEquivalent']
    : null;
$showCurrentInvoiceBalancePkrEquivalent = $invoiceCurrency !== 'PKR'
    && $currentInvoiceBalancePkrRate !== null
    && $currentInvoiceBalancePkrRate > 0;
$currentInvoiceBalancePkrEquivalent = $showCurrentInvoiceBalancePkrEquivalent && $currentInvoiceBalancePkrEquivalentValue !== null
    ? 'PKR ' . number_format(round($currentInvoiceBalancePkrEquivalentValue, 2), 2)
    : '-';
$amountReceivedNow = '0';
$receiptDraftMethod = (string) ($receiptRecreateDraft['paymentMethod'] ?? 'cash');
$receiptDraftDate = (string) ($receiptRecreateDraft['receiptDate'] ?? date('Y-m-d'));
$receiptDraftReferenceNumber = (string) ($receiptRecreateDraft['referenceNumber'] ?? '');
$receiptDraftBankCardDetail = (string) ($receiptRecreateDraft['bankCardDetail'] ?? '');
$receiptDraftRemarks = (string) ($receiptRecreateDraft['remarks'] ?? 'Payment received for current invoice');
if ($receiptRecreateDraft !== null) {
    $paymentCurrency = (string) ($receiptRecreateDraft['currency'] ?? $paymentCurrency);
    $amountReceivedNow = number_format(round((float) ($receiptRecreateDraft['receivedAmount'] ?? 0), 2), 2, '.', '');
}
$receiptRecreateClearUrl = url('/workspace?booking_id=' . (int) ($workspaceBooking['id'] ?? 0) . '#dock-panel-payments');
$supplierDraftName = (string) ($supplierPaymentRecreateDraft['supplier'] ?? '');
$supplierDraftId = 0;
foreach ($serviceSupplierOptions as $supplierOption) {
    if (trim((string) ($supplierOption['name'] ?? '')) === trim($supplierDraftName)) {
        $supplierDraftId = (int) ($supplierOption['id'] ?? 0);
        break;
    }
}
$supplierDraftDate = (string) ($supplierPaymentRecreateDraft['paymentDate'] ?? date('Y-m-d'));
$supplierDraftCurrency = (string) ($supplierPaymentRecreateDraft['currency'] ?? 'PKR');
$supplierDraftAmount = number_format(round((float) ($supplierPaymentRecreateDraft['paidAmount'] ?? 0), 2), 2, '.', '');
$supplierDraftMethod = (string) ($supplierPaymentRecreateDraft['paymentMethod'] ?? 'cash');
$supplierDraftReferenceNumber = (string) ($supplierPaymentRecreateDraft['referenceNumber'] ?? '');
$supplierDraftBankCardDetail = (string) ($supplierPaymentRecreateDraft['bankCardDetail'] ?? '');
$supplierDraftRemarks = (string) ($supplierPaymentRecreateDraft['remarks'] ?? '');
$supplierRecreateClearUrl = url('/workspace?booking_id=' . (int) ($workspaceBooking['id'] ?? 0) . '#dock-panel-suppliers');
$remindersReady = (int) ($workspaceBooking['id'] ?? 0) > 0;
$reminderEditResetUrl = url('/workspace?booking_id=' . (int) ($workspaceBooking['id'] ?? 0) . '#dock-panel-reminders');
$receivableAlertScopeLabels = [
    'customer' => 'This Passenger',
    'booking' => 'This Booking',
];
$receivableAlertSections = [
    'overdue' => 'Overdue',
    'dueToday' => 'Due Today',
    'pending' => 'Upcoming',
    'missingDueDate' => 'Missing Due Date',
];
$receivableAlertScopes = is_array($receivableAlerts['scopes'] ?? null) ? $receivableAlerts['scopes'] : [
    'customer' => [
        'overdue' => $receivableAlerts['overdue'] ?? [],
        'dueToday' => $receivableAlerts['dueToday'] ?? [],
        'pending' => $receivableAlerts['pending'] ?? [],
        'missingDueDate' => $receivableAlerts['missingDueDate'] ?? [],
        'counts' => $receivableAlerts['counts'] ?? [
            'overdue' => 0,
            'dueToday' => 0,
            'pending' => 0,
            'missingDueDate' => 0,
            'total' => 0,
        ],
    ],
    'booking' => [
        'overdue' => [],
        'dueToday' => [],
        'pending' => [],
        'missingDueDate' => [],
        'counts' => [
            'overdue' => 0,
            'dueToday' => 0,
            'pending' => 0,
            'missingDueDate' => 0,
            'total' => 0,
        ],
    ],
];
$requestedReceivableAlertScope = (string) ($receivableAlerts['defaultScope'] ?? 'customer');
$defaultReceivableAlertScope = in_array($requestedReceivableAlertScope, ['customer', 'booking'], true)
    ? $requestedReceivableAlertScope
    : 'customer';
$receivableAlertCountsByScope = [];
$receivableAlertRowsByScope = [];
foreach ($receivableAlertScopes as $scopeKey => $scopeAlerts) {
    $receivableAlertCountsByScope[$scopeKey] = is_array($scopeAlerts['counts'] ?? null) ? $scopeAlerts['counts'] : [
        'overdue' => 0,
        'dueToday' => 0,
        'pending' => 0,
        'missingDueDate' => 0,
        'total' => 0,
    ];
    $receivableAlertRowsByScope[$scopeKey] = [];
    foreach ($receivableAlertSections as $alertKey => $alertLabel) {
        foreach (($scopeAlerts[$alertKey] ?? []) as $alertRow) {
            $receivableAlertRowsByScope[$scopeKey][] = [
            'category' => $alertLabel,
            'bookingReference' => (string) ($alertRow['bookingReference'] ?? ''),
            'customerName' => (string) ($alertRow['customerName'] ?? ''),
            'branchName' => trim((string) (($alertRow['branchName'] ?? '') . (! empty($alertRow['branchCity']) ? ', ' . $alertRow['branchCity'] : ''))),
            'currency' => (string) ($alertRow['currency'] ?? 'PKR'),
            'outstandingAmount' => (float) ($alertRow['outstandingAmount'] ?? 0),
            'dueDate' => (string) ($alertRow['dueDate'] ?? ''),
            'daysLabel' => (string) ($alertRow['daysLabel'] ?? ''),
            'serviceSummary' => (string) ($alertRow['serviceSummary'] ?? ''),
            'openUrl' => url('/workspace?booking_id=' . (int) ($alertRow['bookingId'] ?? 0)),
            'isCurrentBooking' => ! empty($alertRow['isCurrentBooking']),
            ];
        }
    }
}
$receivableAlertRows = $receivableAlertRowsByScope[$defaultReceivableAlertScope] ?? [];
$activeReceivableAlertCounts = $receivableAlertCountsByScope[$defaultReceivableAlertScope] ?? [
    'overdue' => 0,
    'dueToday' => 0,
    'pending' => 0,
    'missingDueDate' => 0,
    'total' => 0,
];
$serviceTypeOptions = is_array($serviceTypeOptions ?? null) ? $serviceTypeOptions : [];
$paymentMethodOptions = is_array($paymentMethodOptions ?? null) ? $paymentMethodOptions : [];
if ($serviceTypeOptions === []) {
    $serviceTypeOptions = [
        'air ticket' => 'Air Ticket',
        'visa' => 'Visa',
        'umrah' => 'Umrah',
        'tourism' => 'Tourism',
        'hotel' => 'Hotel',
        'transport' => 'Transport',
        'other' => 'Other Package',
    ];
}
if ($paymentMethodOptions === []) {
    $paymentMethodOptions = [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank Transfer',
        'debit_card' => 'Debit Card',
        'credit_card' => 'Credit Card',
        'account_holder_balance' => 'Use Account Balance',
    ];
}
if (! array_key_exists('account_holder_balance', $paymentMethodOptions)) {
    $paymentMethodOptions['account_holder_balance'] = 'Use Account Balance';
}
if (! array_key_exists((string) ($activeService['type'] ?? ''), $serviceTypeOptions) && (string) ($activeService['type'] ?? '') !== '') {
    $serviceTypeOptions[(string) $activeService['type']] = ucwords((string) $activeService['type']);
}
foreach ([$receiptDraftMethod, $supplierDraftMethod] as $knownPaymentMethod) {
    if ($knownPaymentMethod !== '' && ! array_key_exists($knownPaymentMethod, $paymentMethodOptions)) {
        $paymentMethodOptions[$knownPaymentMethod] = ucwords(str_replace('_', ' ', $knownPaymentMethod));
    }
}
$refundPaymentMethodOptions = array_intersect_key(
    $paymentMethodOptions,
    array_flip(['cash', 'bank_transfer', 'debit_card', 'credit_card'])
);
if ($refundPaymentMethodOptions === []) {
    $refundPaymentMethodOptions = [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank Transfer',
        'debit_card' => 'Debit Card',
        'credit_card' => 'Credit Card',
    ];
}
$supplierRefundMethodOptions = $refundPaymentMethodOptions + [
    'supplier_credit' => 'Refund to Supplier Account',
];
$newSupplierRefundMethodOptions = ['supplier_credit' => 'Supplier Credit'];
$customerOpenReceivablesJson = json_encode(
    $customerPaymentFoundation['customerOpenReceivables'] ?? [],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]';
$dailySettlementRatesJson = json_encode(
    $customerPaymentFoundation['dailySettlementRates'] ?? [],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '{}';
$paymentReceiptsJson = json_encode(
    $customerPaymentFoundation['receipts'] ?? [],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]';
$paymentHistoryAllocations = is_array($customerPaymentFoundation['invoicePaymentHistory'] ?? null)
    ? $customerPaymentFoundation['invoicePaymentHistory']
    : ($customerPaymentFoundation['allocations'] ?? []);
$paymentAllocationsJson = json_encode(
    $paymentHistoryAllocations,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]';
$serviceSupplierOptionsJson = json_encode(
    $serviceSupplierOptions ?? [],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]';
$businessSourceOptionsJson = json_encode(
    $businessSourceOptions ?? [],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]';
$serviceTaxTotal = static function (array $row): float {
    return (float) ($row['spyiAmount'] ?? 0)
        + (float) ($row['aqYrPkAmount'] ?? 0)
        + (float) ($row['yqAmount'] ?? 0)
        + (float) ($row['othAmount'] ?? 0)
        + (float) ($row['vatInput'] ?? 0)
        + (float) ($row['taxes'] ?? 0);
};
$activeServiceFrTxRawValue = ((string) ($activeService['type'] ?? 'air ticket') === 'air ticket')
    ? ((float) ($activeService['salePrice'] ?? 0) + $serviceTaxTotal($activeService))
    : (float) ($activeService['purchaseCost'] ?? 0);

$activeServiceFrTxValue = $formatMoney($activeServiceFrTxRawValue);
$basicFareTotal = $formatCurrencyTotals($sumByCurrency($activePersistedServiceLines, 'currency', static fn (array $row): float => (float) ($row['fare'] ?? 0)));
$taxTotal = $formatCurrencyTotals($sumByCurrency($activePersistedServiceLines, 'currency', static fn (array $row): float => (float) ($row['spyiAmount'] ?? 0) + (float) ($row['aqYrPkAmount'] ?? 0) + (float) ($row['yqAmount'] ?? 0) + (float) ($row['othAmount'] ?? 0) + (float) ($row['vatInput'] ?? 0) + (float) ($row['taxes'] ?? 0)));
$otherTotal = $formatCurrencyTotals($sumByCurrency($activePersistedServiceLines, 'currency', static fn (array $row): float => (float) ($row['serviceCharge'] ?? 0)));
$serviceSaleTotal = $workspaceBooking['totalSale'];
$supplierPayableTotals = [];
foreach ($paymentEligiblePersistedServiceLines as $serviceLine) {
    $payableCurrency = strtoupper(trim((string) ($serviceLine['costCurrency'] ?? $serviceLine['currency'] ?? 'PKR'))) ?: 'PKR';
    $supplierPayableTotals[$payableCurrency] = ($supplierPayableTotals[$payableCurrency] ?? 0.0)
        + (float) ($serviceLine['purchaseCost'] ?? 0);
}
$airlinePayable = $formatCurrencyTotals($supplierPayableTotals);
$clientReceivable = $workspaceBooking['totalReceivable'];
$otherPayable = 'PKR 0';
$profitLoss = $workspaceBooking['profitLoss'];
$activeServiceFrTxRawValue = ((string) ($activeService['type'] ?? 'air ticket') === 'air ticket')
    ? ((float) ($activeService['salePrice'] ?? 0) + $serviceTaxTotal($activeService))
    : (float) ($activeService['purchaseCost'] ?? 0);

$activeServiceLossDelta = max(0, round($activeServiceConvertedPurchaseCost - $activeServiceFinalSalePrice, 0));
$activeServiceHasLoss = $activeServiceLossDelta > 0.005;
$passengerName = (string) (($activeService['passengerName'] ?? '') !== '' ? $activeService['passengerName'] : ($leadTraveler['fullName'] !== '' ? $leadTraveler['fullName'] : $workspaceBooking['lead']));
$sectorDescription = trim((string) (($activeService['sectorFrom'] ?? '') . (($activeService['sectorTo'] ?? '') !== '' ? '-' . $activeService['sectorTo'] : '')));
$sectorDescription = $sectorDescription !== '' ? $sectorDescription : (string) ($activeService['remarks'] ?? '');
$routeRawValue = strtoupper((string) preg_replace(
    '/[^A-Za-z0-9]/',
    '',
    (string) (($activeService['sectorFrom'] ?? '') . ($activeService['sectorTo'] ?? ''))
));
$routeRawValue = substr($routeRawValue, 0, 9);
$routeLabel = '---/---/---';
for ($routeIndex = 0, $routeLength = strlen($routeRawValue), $routeOffset = 0; $routeIndex < $routeLength; $routeIndex++) {
    if ($routeIndex === 3 || $routeIndex === 6) {
        $routeOffset++;
    }
    $routeLabel[$routeIndex + $routeOffset] = $routeRawValue[$routeIndex];
}
$serviceReference = (string) ($activeService['ticketNumber'] ?? '');
$serviceReference = $serviceReference !== '' ? $serviceReference : (string) ($activeService['lineNumber'] ?? 'SV-DRAFT');
$ledgerUrl = $workspaceBooking['id'] > 0
    ? url('/workspace/output?booking_id=' . (int) $workspaceBooking['id'] . '&doc=account_statement')
    : '#';
$branchLabelForWhatsapp = '';
foreach ($branchOptions as $branchOption) {
    if ((int) ($branchOption['id'] ?? 0) === (int) ($workspaceBooking['branchId'] ?? 0)) {
        $branchLabelForWhatsapp = (string) ($branchOption['name'] ?? '');
        break;
    }
}
$duesFinderUrl = url('/workspace/customers/dues-finder');
$supplierHistoryFinderUrl = url('/workspace/suppliers/history-finder');
$globalSupplierPaymentHistoryUrl = url('/suppliers/settlements/global/history');
$globalSupplierPaymentCorrectionUrl = url('/suppliers/settlements/global/void');
$globalSupplierPaymentSupplierCorrectionUrl = url('/suppliers/settlements/global/supplier-correct');
$supplierPaymentUnifiedCorrectionUrl = url('/suppliers/payments/correct');
$canCorrectGlobalSupplierPayments = \App\Helpers\Auth::isFinancialAdmin();
$invoiceNoLabel = $workspaceBooking['id'] > 0 ? $workspaceBooking['number'] : 'Draft';
$selectedOperatingBranchId = (int) ($workspaceBooking['branchId'] ?? 0);
$selectedOperatingBranch = null;
foreach ($branchOptions as $branchOption) {
    if ((int) ($branchOption['id'] ?? 0) === $selectedOperatingBranchId) {
        $selectedOperatingBranch = $branchOption;
        break;
    }
}
$selectedOperatingBranchName = trim((string) ($selectedOperatingBranch['name'] ?? 'Select Branch'));
$selectedOperatingBranchCurrency = strtoupper(trim((string) ($selectedOperatingBranch['base_currency'] ?? $workspaceBooking['defaultCurrency'] ?? 'PKR')));
$selectedOperatingBranchCurrency = $selectedOperatingBranchCurrency !== '' ? $selectedOperatingBranchCurrency : 'PKR';
$showWorkspaceDebug = app_debug_tools_enabled() && (string) ($_GET['debug_ui'] ?? '') === '1';
$canPostServiceEvents = in_array((string) ($user['roleCode'] ?? $user['role_code'] ?? ''), ['super_admin', 'branch_admin'], true);
$invoiceOutstandingAmount = $effectiveCurrentInvoiceDueValue;
$invoiceReceivedAmount = $currentReceivedPersistedAmount;
$hasRealInvoiceState = $currentInvoiceAmountValue > 0.005 || $effectiveCurrentInvoiceDueValue > 0.005 || $hasActiveServices;
$documentsReady = (int) ($workspaceBooking['id'] ?? 0) > 0;
$paymentStatus = 'Draft';
$paymentStatusClass = 'draft';
if ($workspaceBooking['id'] > 0 || $hasRealInvoiceState) {
    if ($invoiceOutstandingAmount <= 0.005 && $hasRealInvoiceState) {
        $paymentStatus = 'Paid';
        $paymentStatusClass = 'paid';
    } elseif ($invoiceOutstandingAmount > 0.005 && $invoiceDueDate !== '' && strtotime($invoiceDueDate) !== false && strtotime($invoiceDueDate) < strtotime(date('Y-m-d'))) {
        $paymentStatus = 'Overdue';
        $paymentStatusClass = 'overdue';
    } elseif ($invoiceOutstandingAmount > 0.005 && $invoiceReceivedAmount > 0.005) {
        $paymentStatus = 'Partially Paid';
        $paymentStatusClass = 'partial';
    } else {
        $paymentStatus = 'Unpaid';
        $paymentStatusClass = 'unpaid';
    }
}

$dueHelper = '';
if ($workspaceBooking['id'] <= 0) {
    $dueHelper = '';
} elseif ($invoiceDueDate !== '' && strtotime($invoiceDueDate) !== false) {
    $today = new DateTimeImmutable(date('Y-m-d'));
    $dueDate = new DateTimeImmutable($invoiceDueDate);
    $days = (int) $today->diff($dueDate)->format('%r%a');
    if ($days === 0) {
        $dueHelper = 'Due Today';
    } elseif ($days > 0) {
        $dueHelper = 'Due in ' . $days . ' day' . ($days === 1 ? '' : 's');
    } else {
        $dueHelper = 'Overdue by ' . abs($days) . ' day' . ($days === -1 ? '' : 's');
    }
}

$supplierGrossTotals = $sumByCurrency($supplierFoundation['obligations'] ?? [], 'currency', static fn (array $row): float => (float) ($row['grossAmount'] ?? 0));
$supplierAdvanceAppliedTotals = $sumByCurrency($supplierFoundation['obligations'] ?? [], 'currency', static fn (array $row): float => (float) ($row['advanceAppliedAmount'] ?? 0));
$supplierPaidTotals = $sumByCurrency($supplierFoundation['obligations'] ?? [], 'currency', static fn (array $row): float => (float) ($row['paymentAllocatedAmount'] ?? 0));
$supplierOutstandingTotals = $sumByCurrency($supplierFoundation['obligations'] ?? [], 'currency', static fn (array $row): float => (float) ($row['balanceDueAmount'] ?? $row['netPayableAmount'] ?? 0));
$supplierAdvanceBalanceTotals = $sumByCurrency($supplierFoundation['advances'] ?? [], 'currency', static fn (array $row): float => (float) ($row['availableAmount'] ?? 0));
$supplierHasOutstandingBalance = count((array) ($supplierFoundation['openObligations'] ?? [])) > 0;
$supplierPositionReadOnly = (int) ($_GET['supplier_position'] ?? 0) === 1;
$showSupplierPaymentCorrectionActions = $canCorrectGlobalSupplierPayments && ! $supplierPositionReadOnly;
// Supplier money is entered only through the unified supplier-account screen.
// The booking modal remains a read-only position/history view.
$showSupplierPaymentOperationalActions = false;
$latestRefundPrintUrl = (int) ($workspaceBooking['id'] ?? 0) > 0 && (int) ($activeService['latestRefundEventId'] ?? 0) > 0
    ? url('/workspace/output?booking_id=' . (int) $workspaceBooking['id'] . '&doc=service_refund_receipt&refund_event_id=' . (int) ($activeService['latestRefundEventId'] ?? 0))
    : '';
?>

<section class="legacy-workspace" data-workspace-station data-service-engine data-has-services="<?= $hasActiveServices ? '1' : '0' ?>" data-has-selected-customer="<?= ((int) ($selectedTravelerProfile['id'] ?? 0) > 0 || trim((string) ($workspaceBooking['lead'] ?? '')) !== '') ? '1' : '0' ?>" data-workspace-opened-existing-booking="<?= !empty($workspaceIsNew) ? '0' : ((int) ($workspaceBooking['id'] ?? 0) > 0 ? '1' : '0') ?>" data-new-booking-url="<?= e(url('/workspace?new=1&focus=customer')) ?>" data-autosave-invoice-url="<?= e(url('/workspace/autosave/invoice')) ?>" data-autosave-service-url="<?= e(url('/workspace/autosave/service')) ?>" data-supplier-register-url="<?= e(url('/workspace/suppliers/register')) ?>" data-business-source-register-url="<?= e(url('/workspace/business-sources/register')) ?>" data-supplier-advance-lookup-url="<?= e(url('/suppliers/advances/available')) ?>" data-customer-paid-supplier-options-url="<?= e(url('/workspace/payments/customer-paid-supplier/options')) ?>" data-account-holder-balances-url="<?= e(url('/workspace/payments/account-holder-balances')) ?>" data-treasury-accounts-url="<?= e(url('/treasury/accounts')) ?>" data-payment-treasury-accounts-url="<?= e((string) ($paymentTreasuryAccountsUrl ?? '')) ?>" data-client-error-log-url="<?= e(url('/workspace/client-log')) ?>" data-offline-ping-url="<?= e(url('/offline/ping')) ?>" data-offline-snapshot-url="<?= e(url('/offline/snapshot')) ?>" data-offline-sync-url="<?= e(url('/offline/drafts/sync')) ?>" data-csrf-token="<?= e(\App\Helpers\Csrf::token()) ?>" data-can-void-financials="<?= $canPostServiceEvents ? '1' : '0' ?>" data-debug-tools-enabled="<?= $showWorkspaceDebug ? '1' : '0' ?>">
    <div class="workspace-feedback" data-workspace-feedback aria-live="polite"></div>
    <?php if ($showWorkspaceDebug && $serviceSaveDebugJson !== null): ?>
        <pre class="commercial-debug-block" style="margin:8px 0 12px; white-space:pre-wrap;">Service save debug
<?= e($serviceSaveDebugJson) ?></pre>
    <?php endif; ?>

    <div class="legacy-command-bar">
        <div class="legacy-command-row legacy-command-row--primary">
            <div class="legacy-command-group">
                <button class="btn btn-primary btn-sm" type="button" accesskey="n" data-workspace-action="new-booking">New Invoice</button>
                <button class="btn btn-sm" type="button" data-workspace-action="add-traveler" onclick="return window.workspaceOpenStandaloneCustomerModal && window.workspaceOpenStandaloneCustomerModal(event)">Find Customer</button>
                <button class="btn btn-sm" type="button" data-workspace-action="new-customer" onclick="return window.workspaceOpenStandaloneNewCustomerModal && window.workspaceOpenStandaloneNewCustomerModal(event)">New Customer</button>
                <button class="btn btn-sm" type="button" data-workspace-action="customer-dues-finder">Receive Customer Payment</button>
                <button class="btn btn-sm" type="button" data-workspace-action="supplier-history-finder">Supplier Payment</button>
                <button class="btn btn-sm" type="button" data-workspace-action="add-service" data-workflow-control="add-service" <?= $hasActiveServices ? '' : 'disabled' ?>>Add Service</button>
                <button class="btn btn-sm" type="button" data-workspace-action="add-reminder">Reminders</button>
                <button class="btn btn-sm" type="button" data-workspace-action="recent-bookings" aria-controls="workspace-recent-bookings" aria-expanded="false">Recent Invoices</button>
            </div>
        </div>
        <div class="legacy-command-row legacy-command-row--secondary">
            <div class="legacy-command-group legacy-command-group--secondary">
                <button class="btn btn-sm" type="button" data-workspace-action="service-edit-booking" disabled>Edit Booking</button>
                <button class="btn btn-sm" type="button" data-workspace-action="service-penalty-refund" disabled>Edit Refund</button>
                <?php if ($canPostServiceEvents): ?><button class="btn btn-sm" type="button" data-refund-recovery-open disabled>Refund History / Restore</button><?php endif; ?>
                <button class="btn btn-sm" type="button" data-offline-action="snapshot">Offline Snapshot</button>
                <button class="btn btn-sm" type="button" data-offline-action="sync">Sync Offline</button>
            </div>
            <form id="workspace-search-form" class="legacy-quick-search" method="get" action="<?= e(url('/workspace')) ?>">
                <label for="workspace-search">Quick Search</label>
                <input id="workspace-search" type="text" name="q" value="<?= e($currentSearchTerm) ?>" placeholder="Invoice / receipt / customer / mobile / passport / PNR / supplier">
                <button class="btn btn-primary btn-sm" type="submit" accesskey="s" data-workspace-search-submit>Search</button>
            </form>
        </div>
    </div>
    <section
        class="workspace-operating-branch"
        data-operating-branch-control
        data-persisted-branch-id="<?= e((string) $selectedOperatingBranchId) ?>"
        aria-labelledby="workspace-operating-branch-title"
    >
        <div class="workspace-operating-branch__identity">
            <span class="workspace-operating-branch__eyebrow">Operating Branch</span>
            <strong id="workspace-operating-branch-title" data-operating-branch-status><?= e($selectedOperatingBranchName) ?></strong>
        </div>
        <div class="workspace-operating-branch__options" role="radiogroup" aria-label="Operating branch">
            <?php foreach ($branchOptions as $branchRow): ?>
                <?php
                $branchId = (int) ($branchRow['id'] ?? 0);
                $branchName = trim((string) ($branchRow['name'] ?? ('Branch ' . $branchId)));
                $branchCode = strtoupper(trim((string) ($branchRow['code'] ?? '')));
                $branchCity = trim((string) ($branchRow['city'] ?? ''));
                $branchCountry = strtoupper(trim((string) ($branchRow['country_code'] ?? '')));
                $branchCurrency = strtoupper(trim((string) ($branchRow['base_currency'] ?? 'PKR'))) ?: 'PKR';
                $branchTheme = str_contains(mb_strtolower($branchName . ' ' . $branchCode), 'noble') ? 'noble' : 'imdad';
                $branchLocation = implode(' · ', array_values(array_filter([$branchCity, $branchCountry, $branchCurrency])));
                ?>
                <label class="workspace-operating-branch__option workspace-operating-branch__option--<?= e($branchTheme) ?><?= $branchId === $selectedOperatingBranchId ? ' is-active' : '' ?>" data-operating-branch-option>
                    <input
                        type="radio"
                        name="operating_branch_selector"
                        value="<?= e((string) $branchId) ?>"
                        <?= $branchId === $selectedOperatingBranchId ? 'checked' : '' ?>
                        <?= count($branchOptions) <= 1 ? 'disabled' : '' ?>
                        data-operating-branch-radio
                        data-branch-name="<?= e($branchName) ?>"
                        data-branch-currency="<?= e($branchCurrency) ?>"
                    >
                    <span class="workspace-operating-branch__option-copy">
                        <strong><?= e($branchName) ?></strong>
                        <small><?= e($branchLocation !== '' ? $branchLocation : $branchCurrency) ?></small>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="workspace-operating-branch__badge" data-operating-branch-badge>
            <span>Active</span>
            <strong><?= e($selectedOperatingBranchCurrency) ?></strong>
        </div>
    </section>
    <section id="workspace-recent-bookings" class="legacy-band legacy-search-results recent-invoices" aria-labelledby="workspace-recent-invoices-title" hidden>
        <div class="legacy-search-results__header">
            <h2 id="workspace-recent-invoices-title" tabindex="-1">Recent Invoices</h2>
            <div class="legacy-search-results__header-actions">
                <span><?= count($recentBookings) ?> invoice<?= count($recentBookings) === 1 ? '' : 's' ?></span>
                <button
                    class="btn btn-sm legacy-search-results__close"
                    type="button"
                    data-workspace-close-section="workspace-recent-bookings"
                >Close</button>
            </div>
        </div>
        <?php if ($recentBookings === []): ?>
            <p class="legacy-search-results__empty recent-invoices__empty">No recent invoices found.</p>
        <?php else: ?>
            <div class="legacy-search-results__table-wrap" tabindex="0" role="region" aria-label="Recent invoice results">
                <table class="legacy-search-results__table">
                    <thead>
                    <tr>
                        <th scope="col">Booking ID</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Passenger</th>
                        <th scope="col">PNR</th>
                        <th scope="col">Route</th>
                        <th scope="col" class="recent-invoices__amount">Invoice Amount</th>
                        <th scope="col" class="recent-invoices__amount">Paid</th>
                        <th scope="col" class="recent-invoices__amount">Balance</th>
                        <th scope="col">Open</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentBookings as $recentBooking): ?>
                        <?php
                        $recentCurrency = trim((string) ($recentBooking['invoice_currency'] ?? $recentBooking['base_currency'] ?? 'PKR'));
                        if ($recentCurrency === '') {
                            $recentCurrency = 'PKR';
                        }
                        $recentReference = (string) ($recentBooking['booking_reference'] ?? '');
                        $recentBalance = (float) ($recentBooking['outstanding_amount'] ?? 0);
                        ?>
                        <tr>
                            <td class="recent-invoices__reference"><?= e($recentReference) ?></td>
                            <td class="recent-invoices__detail"><?= e((string) ($recentBooking['customer_name'] ?? '')) ?></td>
                            <td class="recent-invoices__detail"><?= e((string) ($recentBooking['passenger_names'] ?? 'N/A')) ?></td>
                            <td class="recent-invoices__detail"><?= e((string) ($recentBooking['pnrs'] ?? 'N/A')) ?></td>
                            <td class="recent-invoices__detail"><?= e((string) ($recentBooking['routes'] ?? 'N/A')) ?></td>
                            <td class="recent-invoices__amount"><?= e($recentCurrency . ' ' . number_format((float) ($recentBooking['invoice_amount'] ?? 0), 0)) ?></td>
                            <td class="recent-invoices__amount"><?= e($recentCurrency . ' ' . number_format((float) ($recentBooking['paid_amount'] ?? 0), 0)) ?></td>
                            <td class="recent-invoices__amount recent-invoices__balance<?= round($recentBalance) > 0 ? ' recent-invoices__balance--due' : '' ?>"><?= e($recentCurrency . ' ' . number_format($recentBalance, 0)) ?></td>
                            <td><a class="btn btn-sm legacy-search-results__open" href="<?= e(url('/workspace?booking_id=' . (int) ($recentBooking['id'] ?? 0))) ?>" aria-label="<?= e(trim('Open booking ' . $recentReference)) ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <div class="workspace-feedback workspace-feedback--inline legacy-offline-edit-lock" data-offline-edit-lock hidden>
        Offline mode: customer search and new customer capture are available. Booking, service, and payment changes are locked until connection returns.
    </div>

    <section id="offline-queue-preview" class="legacy-band legacy-offline-queue-preview" data-offline-queue-preview hidden>
        <div class="legacy-service-context legacy-offline-queue-preview__header">
            <strong>Offline Queue</strong>
            <span data-offline-queue-count>0 draft(s)</span>
        </div>
        <div class="legacy-offline-queue-preview__list" data-offline-queue-list></div>
    </section>

    <section class="legacy-band legacy-search-results" data-offline-search-results hidden>
        <div class="legacy-service-context legacy-search-results__header">
            <strong data-offline-search-title>Offline Snapshot Results</strong>
            <span data-offline-search-count>0 matches</span>
        </div>
        <div class="workspace-feedback workspace-feedback--inline legacy-search-results__empty" data-offline-search-empty hidden style="display:block;">No cached offline result matched this search.</div>
        <div class="legacy-search-results__table-wrap" data-offline-search-table-wrap hidden>
            <table class="legacy-search-results__table">
                <thead>
                <tr>
                    <th>Invoice No.</th>
                    <th>Customer</th>
                    <th>Branch</th>
                    <th>Date</th>
                    <th>Currency</th>
                    <th>Outstanding</th>
                    <th>Service Ref.</th>
                    <th>Ticket / PNR</th>
                    <th>Open</th>
                </tr>
                </thead>
                <tbody data-offline-search-results-body></tbody>
            </table>
        </div>
    </section>

    <?php if ($currentSearchTerm !== '' && count($bookingSearchResults) !== 1): ?>
        <section class="legacy-band legacy-search-results booking-search-results" aria-labelledby="workspace-search-results-title">
            <header class="legacy-search-results__header">
                <h2 id="workspace-search-results-title" tabindex="-1">Search Results for “<?= e($currentSearchTerm) ?>”</h2>
                <div class="legacy-search-results__header-actions">
                    <span><?= count($bookingSearchResults) ?> matches</span>
                </div>
            </header>
            <?php if ($bookingSearchResults === []): ?>
                <p class="legacy-search-results__empty booking-search-results__empty">No accessible booking found. Try an invoice number, receipt number, customer name, or PNR.</p>
            <?php else: ?>
                <div class="legacy-search-results__table-wrap" tabindex="0" role="region" aria-label="Matching bookings">
                    <table class="legacy-search-results__table">
                        <thead>
                        <tr>
                            <th scope="col">Invoice No.</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Branch</th>
                            <th scope="col">Date</th>
                            <th scope="col">Currency</th>
                            <th scope="col" class="booking-search-results__amount">Outstanding</th>
                            <th scope="col">Service Ref.</th>
                            <th scope="col">Ticket / PNR</th>
                            <th scope="col">Open</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($bookingSearchResults as $searchRow): ?>
                            <?php
                            $searchCurrency = trim((string) ($searchRow['booking_currency'] ?? $searchRow['base_currency'] ?? 'PKR'));
                            if ($searchCurrency === '') {
                                $searchCurrency = 'PKR';
                            }
                            $ticketOrPnr = trim((string) ($searchRow['ticket_number'] ?? ''));
                            if ($ticketOrPnr === '') {
                                $ticketOrPnr = trim((string) ($searchRow['pnr'] ?? ''));
                            } elseif (trim((string) ($searchRow['pnr'] ?? '')) !== '') {
                                $ticketOrPnr .= ' / ' . trim((string) $searchRow['pnr']);
                            }
                            $searchReference = (string) ($searchRow['booking_reference'] ?? '');
                            $searchBalance = (float) ($searchRow['total_outstanding'] ?? 0);
                            ?>
                            <tr>
                                <td class="booking-search-results__reference"><?= e($searchReference) ?></td>
                                <td class="booking-search-results__detail"><?= e((string) ($searchRow['lead_traveler_name'] ?? '')) ?></td>
                                <td class="booking-search-results__detail"><?= e((string) ($searchRow['branch_name'] ?? '')) ?></td>
                                <td><?= e((string) ($searchRow['booking_date'] ?? '')) ?></td>
                                <td><?= e($searchCurrency) ?></td>
                                <td class="booking-search-results__amount booking-search-results__balance<?= round($searchBalance) > 0 ? ' booking-search-results__balance--due' : '' ?>"><?= e($searchCurrency . ' ' . $formatMoney($searchBalance)) ?></td>
                                <td><?= e((string) (($searchRow['service_line_reference'] ?? '') !== '' ? $searchRow['service_line_reference'] : '-')) ?></td>
                                <td class="booking-search-results__detail"><?= e($ticketOrPnr !== '' ? $ticketOrPnr : '-') ?></td>
                                <td><a class="btn btn-sm legacy-search-results__open" href="<?= e(url('/workspace?booking_id=' . (int) ($searchRow['id'] ?? 0))) ?>" aria-label="<?= e(trim('Open booking ' . $searchReference)) ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <form id="legacy-invoice-header-form" class="legacy-band legacy-invoice-header legacy-invoice-header--repaired" method="post" action="<?= e(url('/workspace/save')) ?>">
        <?= \App\Helpers\Csrf::input() ?>
        <?php
        $selectedBusinessSourceId = (int) ($workspaceBooking['businessSourceId'] ?? 0);
        if ($selectedBusinessSourceId <= 0 && $businessSourceOptions !== []) {
            $selectedBusinessSourceId = (int) ($businessSourceOptions[0]['id'] ?? 0);
        }
        $businessSourceOptionIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $businessSourceOptions);
        ?>
        <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
        <input type="hidden" name="selected_customer_id" value="<?= e((string) ($selectedTravelerProfile['id'] ?? 0)) ?>" data-booking-selected-customer-id>
        <div class="legacy-invoice-header__row legacy-invoice-header__row--scope">
            <label class="legacy-field legacy-invoice-header__account"><span>Account</span><select name="business_source_id" data-business-source-input>
                <?php foreach ($businessSourceOptions as $businessSourceRow): ?>
                    <?php $businessSourceRowId = (int) ($businessSourceRow['id'] ?? 0); ?>
                    <option value="<?= e((string) $businessSourceRowId) ?>" <?= $businessSourceRowId === $selectedBusinessSourceId ? 'selected' : '' ?>><?= e((string) ($businessSourceRow['name'] ?? '')) ?></option>
                <?php endforeach; ?>
                <?php if ($selectedBusinessSourceId > 0 && ! in_array($selectedBusinessSourceId, $businessSourceOptionIds, true) && trim((string) ($workspaceBooking['businessSourceName'] ?? '')) !== ''): ?>
                    <option value="<?= e((string) $selectedBusinessSourceId) ?>" selected><?= e((string) ($workspaceBooking['businessSourceName'] ?? '')) ?></option>
                <?php endif; ?>
                <option value="__add_business_source__">+ Add new account...</option>
            </select></label>
            <label class="legacy-field legacy-invoice-header__branch"><span>Branch</span><select name="branch_id"><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) $branchRow['id']) ?>" <?= (int) $branchRow['id'] === (int) $workspaceBooking['branchId'] ? 'selected' : '' ?>><?= e((string) $branchRow['name']) ?></option><?php endforeach; ?></select></label>
        </div>
        <input type="hidden" name="due_date" value="<?= e($invoiceDueDate) ?>" data-booking-due-date-field>
        <input type="hidden" name="contact_mobile" value="<?= e($workspaceBooking['mobile']) ?>" data-booking-mobile-field>
        <input type="hidden" name="passport_number" value="<?= e($workspaceBooking['passport']) ?>" data-booking-passport-field>
        <input type="hidden" name="departure_date" value="<?= e($workspaceBooking['departureDate']) ?>">
        <input type="hidden" name="return_date" value="<?= e($workspaceBooking['returnDate']) ?>">
        <input type="hidden" value="<?= e($branchLabelForWhatsapp) ?>" data-booking-branch-label>
        <input type="hidden" name="party_notes" value="<?= e($workspaceBooking['partyNotes']) ?>">

        <div class="legacy-invoice-header__row legacy-invoice-header__row--primary">
            <label class="legacy-field legacy-field--customer station-field--autocomplete legacy-invoice-header__customer" data-customer-inline-search>
                <span>Customer Name</span>
                <input id="lead-traveler-focus" type="text" name="lead_traveler_name" value="<?= e($workspaceBooking['lead']) ?>" autocomplete="off" placeholder="Type customer name / family ID / passport / mobile" data-customer-autocomplete-input onfocus="window.workspaceOpenInlineCustomerLookup && window.workspaceOpenInlineCustomerLookup(this)" onclick="window.workspaceOpenInlineCustomerLookup && window.workspaceOpenInlineCustomerLookup(this)" oninput="window.workspaceHandleInlineCustomerLookupInput && window.workspaceHandleInlineCustomerLookupInput(this)" onkeydown="window.workspaceHandleInlineCustomerLookupKeydown && window.workspaceHandleInlineCustomerLookupKeydown(event, this)">
                <div class="customer-inline-picker" data-customer-autocomplete-panel hidden>
                    <div class="customer-inline-picker__results" data-customer-autocomplete-results></div>
                </div>
            </label>
<label class="legacy-field legacy-field--red legacy-invoice-header__invoice-no"><span>Invoice No.</span><input type="text" value="<?= e($invoiceNoLabel) ?>" readonly data-invoice-number-display><small data-autosave-status hidden><?= $workspaceBooking['id'] > 0 ? 'Saved' : 'Draft' ?></small></label>
            <label class="legacy-field legacy-invoice-header__receipt-no"><span>Receipt No.</span><input type="text" value="<?= e($receiptNo) ?>" readonly></label>
            <label class="legacy-field legacy-invoice-header__date"><span>Invoice Date</span><input type="date" name="booking_date" value="<?= e($workspaceBooking['bookingDate']) ?>"></label>
            <label class="legacy-field legacy-invoice-header__client-code"><span>Client Code</span><input type="text" value="<?= e($clientCode) ?>" data-customer-summary-client readonly></label>
            <label class="legacy-field legacy-invoice-header__type"><span>Invoice Status</span><select name="booking_status"><?php foreach ($bookingStatusOptions as $statusKey => $statusLabel): ?><option value="<?= e($statusKey) ?>" <?= $statusKey === $workspaceBooking['status'] ? 'selected' : '' ?>><?= e(strtoupper($statusLabel)) ?></option><?php endforeach; ?></select></label>
            <label class="legacy-field legacy-invoice-header__mobile"><span>Mobile</span><input type="text" value="<?= e($workspaceBooking['mobile']) ?>" data-customer-summary-mobile readonly></label>
            <label class="legacy-field legacy-invoice-header__due"><span>Due Date</span><input type="date" value="<?= e($invoiceDueDate) ?>" readonly data-booking-due-date-display></label>
            <label class="legacy-field legacy-invoice-header__family"><span>Family ID</span><input type="text" value="<?= e($familyId) ?>" data-customer-summary-family readonly></label>
            <label class="legacy-field legacy-invoice-header__color"><span>Color Tag</span><input type="text" value="<?= e($customerColorTag) ?>" data-customer-summary-color readonly></label>
        </div>

        <div class="legacy-invoice-header__row legacy-invoice-header__row--support">
            <label class="legacy-field legacy-invoice-header__title"><span>Invoice Title - C/o</span><input type="text" name="party_label" value="<?= e($workspaceBooking['partyLabel']) ?>"></label>
            <label class="legacy-field legacy-field--remarks legacy-invoice-header__remarks"><span>Invoice Remarks</span><textarea name="remarks" rows="1" maxlength="4000" data-invoice-remarks><?= e($workspaceBooking['remarks']) ?></textarea></label>
        </div>
        <button class="legacy-invoice-header__submit-helper" type="submit" tabindex="-1" aria-hidden="true" hidden><?= $workspaceBooking['id'] > 0 ? 'Update' : 'Save' ?></button>
    </form>

    <form id="legacy-service-form" class="legacy-band legacy-service-band" method="post" action="<?= e(url('/workspace/services/save')) ?>" data-workflow-gate="service-entry">
        <?= \App\Helpers\Csrf::input() ?>
        <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
        <input type="hidden" name="auto_branch_id" value="<?= e((string) $workspaceBooking['branchId']) ?>" data-auto-booking-field="branch_id">
        <input type="hidden" name="auto_business_source_id" value="<?= e((string) $selectedBusinessSourceId) ?>" data-auto-booking-field="business_source_id">
        <input type="hidden" name="auto_selected_customer_id" value="<?= e((string) ($selectedTravelerProfile['id'] ?? 0)) ?>" data-auto-booking-field="selected_customer_id">
        <input type="hidden" name="auto_booking_date" value="<?= e($workspaceBooking['bookingDate']) ?>" data-auto-booking-field="booking_date">
        <input type="hidden" name="auto_due_date" value="<?= e($invoiceDueDate) ?>" data-auto-booking-field="due_date">
        <input type="hidden" name="auto_booking_status" value="<?= e($workspaceBooking['status']) ?>" data-auto-booking-field="booking_status">
        <input type="hidden" name="auto_party_label" value="<?= e($workspaceBooking['partyLabel']) ?>" data-auto-booking-field="party_label">
        <input type="hidden" name="auto_lead_traveler_name" value="<?= e($workspaceBooking['lead']) ?>" data-auto-booking-field="lead_traveler_name">
        <input type="hidden" name="auto_contact_mobile" value="<?= e($workspaceBooking['mobile']) ?>" data-auto-booking-field="contact_mobile">
        <input type="hidden" name="auto_passport_number" value="<?= e($workspaceBooking['passport']) ?>" data-auto-booking-field="passport_number">
        <input type="hidden" name="auto_departure_date" value="<?= e($workspaceBooking['departureDate']) ?>" data-auto-booking-field="departure_date">
        <input type="hidden" name="auto_return_date" value="<?= e($workspaceBooking['returnDate']) ?>" data-auto-booking-field="return_date">
        <input type="hidden" name="auto_party_notes" value="<?= e($workspaceBooking['partyNotes']) ?>" data-auto-booking-field="party_notes">
        <input type="hidden" name="auto_booking_remarks" value="<?= e($workspaceBooking['remarks']) ?>" data-auto-booking-field="remarks">
        <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>" data-service-field="serviceId">
        <input type="hidden" name="service_updated_at" value="<?= e((string) ($activeService['updatedAt'] ?? '')) ?>" data-service-field="updatedAt">
        <div class="legacy-service-context">
            <span data-active-service-type><?= e(ucwords((string) ($activeService['type'] ?? 'Air Ticket'))) ?></span>
        </div>

        <label class="legacy-field legacy-field--passenger"><span>Passenger Name</span><input id="active-service-passenger-name" type="text" name="service_passenger_name" list="service-passenger-options" value="<?= e($passengerName) ?>" data-service-passenger-name autocomplete="off"><input type="hidden" name="service_traveler_id" value="<?= e((string) ($activeService['travelerId'] ?? 0)) ?>" data-service-field="travelerId"></label>
        <label class="legacy-field legacy-field--xs"><span>Mode</span><input type="text" value="P" readonly></label>
        <label class="legacy-field legacy-field--service-type"><span>Service Type</span><select name="service_type" data-service-field="type"><?php foreach ($serviceTypeOptions as $serviceTypeValue => $serviceTypeLabel): ?><option value="<?= e((string) $serviceTypeValue) ?>" <?= (string) $serviceTypeValue === (string) ($activeService['type'] ?? 'air ticket') ? 'selected' : '' ?>><?= e((string) $serviceTypeLabel) ?></option><?php endforeach; ?></select></label>
        <label class="legacy-field legacy-field--ticket-ref"><span data-service-ref-label>Ticket No. / Ref No.</span><input type="text" name="ticket_number" data-ticket-field="ticket_number" value="<?= e($serviceReference) ?>"></label>
        <label class="legacy-field legacy-field--pnr"><span data-service-second-ref-label>PNR.#</span><input type="text" name="ticket_pnr" data-ticket-field="pnr" value="<?= e((string) ($activeService['pnr'] ?? '')) ?>"></label>
        <label class="legacy-field legacy-field--supplier"><span data-service-supplier-label>Tkt.Purchase From</span><span class="legacy-supplier-edit-control"><select name="supplier_name" data-service-field="supplier" data-service-supplier-input>
            <?php $activeSupplierName = trim((string) ($activeService['supplier'] ?? '')); ?>
            <?php $supplierOptionNames = array_map(static fn (array $row): string => trim((string) ($row['name'] ?? '')), $serviceSupplierOptions); ?>
            <option value="" <?= $activeSupplierName === '' ? 'selected' : '' ?>>Select supplier</option>
            <?php foreach ($serviceSupplierOptions as $supplierOption): ?>
                <?php $supplierOptionName = trim((string) ($supplierOption['name'] ?? '')); ?>
                <?php if ($supplierOptionName !== ''): ?>
                    <option value="<?= e($supplierOptionName) ?>" <?= $supplierOptionName === $activeSupplierName ? 'selected' : '' ?>><?= e($supplierOptionName) ?></option>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($activeSupplierName !== '' && ! in_array($activeSupplierName, $supplierOptionNames, true)): ?>
                <option value="<?= e($activeSupplierName) ?>" selected><?= e($activeSupplierName) ?></option>
            <?php endif; ?>
            <option value="__add_supplier__">+ Add new supplier...</option>
        </select></span></label>
        <label class="legacy-field legacy-field--ticket-type" data-air-only>
            <span>Ticket Type</span>
            <select name="ticket_type" data-ticket-field="ticket_type">
                <?php $ticketTypeValue = strtolower(trim((string) ($activeService['ticketType'] ?? 'international'))); ?>
                <?php if ($ticketTypeValue === '') { $ticketTypeValue = 'international'; } ?>
                <option value=""></option>
                <option value="local" <?= $ticketTypeValue === 'local' ? 'selected' : '' ?>>Local</option>
                <option value="international" <?= $ticketTypeValue === 'international' ? 'selected' : '' ?>>International</option>
            </select>
        </label>
        <label class="legacy-field legacy-field--class" data-air-only>
            <span>Class</span>
            <select name="ticket_class" data-ticket-field="class">
                <?php $ticketClassValue = strtolower(trim((string) ($activeService['class'] ?? 'economy'))); ?>
                <?php if ($ticketClassValue === '') { $ticketClassValue = 'economy'; } ?>
                <option value=""></option>
                <option value="economy" <?= $ticketClassValue === 'economy' ? 'selected' : '' ?>>Economy</option>
                <option value="business" <?= $ticketClassValue === 'business' ? 'selected' : '' ?>>Business</option>
                <option value="first" <?= $ticketClassValue === 'first' ? 'selected' : '' ?>>First</option>
            </select>
        </label>
        <label class="legacy-field legacy-field--xs" data-air-only><span>Conj.</span><input type="text" value="" readonly></label>
        <label class="legacy-field legacy-field--attach" data-air-only><span>Attach Last Ticket #</span><input type="text" value="" readonly></label>
        <label class="legacy-field legacy-field--place" data-air-only><span>Place of services (VAT)</span><input type="text" value="OTHER" readonly></label>
        <label class="legacy-field legacy-field--airline" data-air-only><span>Airline/Agent (CR)</span><input type="text" name="ticket_airline" data-ticket-field="airline" value="<?= e((string) ($activeService['airline'] ?? '')) ?>"></label>
       <label class="legacy-field legacy-field--sales" hidden aria-hidden="true"><span>Sales Person</span><input type="text" value="<?= e((string) ($user['username'] ?? $user['email'] ?? '')) ?>" readonly></label>

        <label class="legacy-field legacy-field--xs" data-air-only><span>XO</span><input type="text" value="" readonly></label>
        <label class="legacy-field legacy-field--date"><span>Validation Date</span><input type="date" name="due_date" data-service-field="due_date" value="<?= e((string) ($activeService['dueDate'] ?? '')) ?>"></label>
        <label class="legacy-field legacy-field--booking-ref"><span>Booking Ref.</span><input type="text" data-service-field="lineNumber" value="<?= e((string) ($activeService['lineNumber'] ?? 'SV-DRAFT')) ?>" readonly></label>
        <label class="legacy-field legacy-field--status"><span>Status</span><select name="service_status" data-service-field="status"><?php foreach ($serviceStatusOptions as $statusOption): ?><option value="<?= e($statusOption) ?>" <?= $statusOption === ($activeService['status'] ?? 'Open') ? 'selected' : '' ?>><?= e(substr($statusOption, 0, 3)) ?></option><?php endforeach; ?></select></label>
        <label class="legacy-field legacy-field--xs" hidden aria-hidden="true"><span>Curr.</span><select data-service-field="currency-mirror" tabindex="-1"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
        <label class="legacy-field legacy-field--date"><span>Dep. Date</span><input type="date" name="ticket_departure_date" data-ticket-field="departure_date" value="<?= e((string) ($activeService['departureDate'] ?? '')) ?>"></label>
        <label class="legacy-field legacy-field--route"><span>Route</span><input type="text" value="<?= e($routeLabel) ?>" maxlength="11" spellcheck="false" autocomplete="off" data-ticket-route-display></label>
        <label class="legacy-field legacy-field--nationality"><span>Nationality</span><input type="text" value="<?= e((string) ($leadTraveler['nationality'] ?? '')) ?>" readonly></label>
                 <label class="legacy-field legacy-field--xs" data-air-only><span>BSP</span><input type="text" value="N" readonly></label>
        <label class="legacy-field legacy-field--sector"><span>Sector and Description</span><input type="text" name="remarks" data-service-field="remarks" value="<?= e($sectorDescription) ?>"></label>
        <div class="legacy-service-subtype-panel" data-service-subtype-panel="visa" hidden>
            <label class="legacy-field"><span>Country</span><input type="text" name="visa_country" data-subtype-field="visaCountry" value="<?= e((string) ($activeService['visaCountry'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Visa Type</span><input type="text" name="visa_type" data-subtype-field="visaType" value="<?= e((string) ($activeService['visaType'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Application Ref</span><input type="text" name="visa_application_reference" data-subtype-field="visaApplicationReference" value="<?= e((string) ($activeService['visaApplicationReference'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Passport No.</span><input type="text" name="visa_passport_number" data-subtype-field="visaPassportNumber" value="<?= e((string) ($activeService['visaPassportNumber'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Submitted</span><input type="date" name="visa_submission_date" data-subtype-field="visaSubmissionDate" value="<?= e((string) ($activeService['visaSubmissionDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Issued</span><input type="date" name="visa_issue_date" data-subtype-field="visaIssueDate" value="<?= e((string) ($activeService['visaIssueDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Expiry</span><input type="date" name="visa_expiry_date" data-subtype-field="visaExpiryDate" value="<?= e((string) ($activeService['visaExpiryDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Status</span><input type="text" name="visa_status" data-subtype-field="visaStatus" value="<?= e((string) ($activeService['visaStatus'] ?? '')) ?>"></label>
            <label class="legacy-field legacy-field--wide"><span>Visa Notes</span><input type="text" name="visa_remarks" data-subtype-field="visaRemarks" value="<?= e((string) ($activeService['visaRemarks'] ?? '')) ?>"></label>
        </div>
        <div class="legacy-service-subtype-panel" data-service-subtype-panel="umrah" hidden>
            <label class="legacy-field"><span>Package</span><input type="text" name="umrah_package_name" data-subtype-field="umrahPackageName" value="<?= e((string) ($activeService['umrahPackageName'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>MOFA Ref</span><input type="text" name="umrah_mofa_reference" data-subtype-field="umrahMofaReference" value="<?= e((string) ($activeService['umrahMofaReference'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Departure</span><input type="date" name="umrah_departure_date" data-subtype-field="umrahDepartureDate" value="<?= e((string) ($activeService['umrahDepartureDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Return</span><input type="date" name="umrah_return_date" data-subtype-field="umrahReturnDate" value="<?= e((string) ($activeService['umrahReturnDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Hotel</span><input type="text" name="umrah_hotel_name" data-subtype-field="umrahHotelName" value="<?= e((string) ($activeService['umrahHotelName'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Transport</span><input type="text" name="umrah_transport_notes" data-subtype-field="umrahTransportNotes" value="<?= e((string) ($activeService['umrahTransportNotes'] ?? '')) ?>"></label>
            <label class="legacy-field legacy-field--wide"><span>Umrah Notes</span><input type="text" name="umrah_remarks" data-subtype-field="umrahRemarks" value="<?= e((string) ($activeService['umrahRemarks'] ?? '')) ?>"></label>
        </div>
        <div class="legacy-service-subtype-panel" data-service-subtype-panel="hotel" hidden>
            <label class="legacy-field"><span>Hotel</span><input type="text" name="hotel_name" data-subtype-field="hotelName" value="<?= e((string) ($activeService['hotelName'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>City</span><input type="text" name="hotel_city" data-subtype-field="hotelCity" value="<?= e((string) ($activeService['hotelCity'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Confirm No.</span><input type="text" name="hotel_confirmation_number" data-subtype-field="hotelConfirmationNumber" value="<?= e((string) ($activeService['hotelConfirmationNumber'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Check In</span><input type="date" name="hotel_check_in_date" data-subtype-field="hotelCheckInDate" value="<?= e((string) ($activeService['hotelCheckInDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Check Out</span><input type="date" name="hotel_check_out_date" data-subtype-field="hotelCheckOutDate" value="<?= e((string) ($activeService['hotelCheckOutDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Room Type</span><input type="text" name="hotel_room_type" data-subtype-field="hotelRoomType" value="<?= e((string) ($activeService['hotelRoomType'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Guests</span><input type="number" min="0" step="1" name="hotel_guest_count" data-subtype-field="hotelGuestCount" value="<?= e((string) ($activeService['hotelGuestCount'] ?? 0)) ?>"></label>
            <label class="legacy-field legacy-field--wide"><span>Hotel Notes</span><input type="text" name="hotel_remarks" data-subtype-field="hotelRemarks" value="<?= e((string) ($activeService['hotelRemarks'] ?? '')) ?>"></label>
        </div>
        <div class="legacy-service-subtype-panel" data-service-subtype-panel="transport" hidden>
            <label class="legacy-field"><span>Mode</span><input type="text" name="transport_mode" data-subtype-field="transportMode" value="<?= e((string) ($activeService['transportMode'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Vehicle</span><input type="text" name="transport_vehicle_type" data-subtype-field="transportVehicleType" value="<?= e((string) ($activeService['transportVehicleType'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Pickup Date</span><input type="date" name="transport_pickup_date" data-subtype-field="transportPickupDate" value="<?= e((string) ($activeService['transportPickupDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Pickup</span><input type="text" name="transport_pickup_location" data-subtype-field="transportPickupLocation" value="<?= e((string) ($activeService['transportPickupLocation'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Dropoff</span><input type="text" name="transport_dropoff_location" data-subtype-field="transportDropoffLocation" value="<?= e((string) ($activeService['transportDropoffLocation'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Driver</span><input type="text" name="transport_driver_detail" data-subtype-field="transportDriverDetail" value="<?= e((string) ($activeService['transportDriverDetail'] ?? '')) ?>"></label>
            <label class="legacy-field legacy-field--wide"><span>Route Notes</span><input type="text" name="transport_route_notes" data-subtype-field="transportRouteNotes" value="<?= e((string) ($activeService['transportRouteNotes'] ?? '')) ?>"></label>
            <label class="legacy-field legacy-field--wide"><span>Transport Notes</span><input type="text" name="transport_remarks" data-subtype-field="transportRemarks" value="<?= e((string) ($activeService['transportRemarks'] ?? '')) ?>"></label>
        </div>
        <div class="legacy-service-subtype-panel" data-service-subtype-panel="tourism" hidden>
            <label class="legacy-field"><span>Tour Name</span><input type="text" name="tour_name" data-subtype-field="tourName" value="<?= e((string) ($activeService['tourName'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Destination</span><input type="text" name="tour_destination" data-subtype-field="tourDestination" value="<?= e((string) ($activeService['tourDestination'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Confirm No.</span><input type="text" name="tour_confirmation_number" data-subtype-field="tourConfirmationNumber" value="<?= e((string) ($activeService['tourConfirmationNumber'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Start</span><input type="date" name="tour_start_date" data-subtype-field="tourStartDate" value="<?= e((string) ($activeService['tourStartDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>End</span><input type="date" name="tour_end_date" data-subtype-field="tourEndDate" value="<?= e((string) ($activeService['tourEndDate'] ?? '')) ?>"></label>
            <label class="legacy-field legacy-field--wide"><span>Inclusions</span><input type="text" name="tour_inclusions" data-subtype-field="tourInclusions" value="<?= e((string) ($activeService['tourInclusions'] ?? '')) ?>"></label>
            <label class="legacy-field legacy-field--wide"><span>Tour Notes</span><input type="text" name="tour_remarks" data-subtype-field="tourRemarks" value="<?= e((string) ($activeService['tourRemarks'] ?? '')) ?>"></label>
        </div>
        <div class="legacy-service-subtype-panel" data-service-subtype-panel="other" hidden>
            <label class="legacy-field"><span>Service Label</span><input type="text" name="other_label" data-subtype-field="otherLabel" value="<?= e((string) ($activeService['otherLabel'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Reference</span><input type="text" name="other_reference_number" data-subtype-field="otherReferenceNumber" value="<?= e((string) ($activeService['otherReferenceNumber'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Service Date</span><input type="date" name="other_service_date" data-subtype-field="otherServiceDate" value="<?= e((string) ($activeService['otherServiceDate'] ?? '')) ?>"></label>
            <label class="legacy-field"><span>Provider</span><input type="text" name="other_provider_name" data-subtype-field="otherProviderName" value="<?= e((string) ($activeService['otherProviderName'] ?? '')) ?>"></label>
            <label class="legacy-field legacy-field--wide"><span>Other Notes</span><input type="text" name="other_remarks" data-subtype-field="otherRemarks" value="<?= e((string) ($activeService['otherRemarks'] ?? '')) ?>"></label>
        </div>
        <div class="legacy-inline-note legacy-inline-note--supplier-advance" data-supplier-advance-note hidden>
            <strong data-supplier-advance-summary></strong>
            <span data-supplier-advance-message></span>
        </div>
        <input type="hidden" name="supplier_advance_fx_use" value="" data-supplier-advance-fx-use>
        <input type="hidden" name="supplier_advance_fx_advance_id" value="" data-supplier-advance-fx-advance-id>
        <input type="hidden" name="supplier_advance_fx_rate" value="" data-supplier-advance-fx-rate>
        <input type="hidden" name="supplier_advance_fx_rate_date" value="<?= e(date('Y-m-d')) ?>" data-supplier-advance-fx-rate-date>
        <input type="hidden" name="ticket_return_date" data-ticket-field="return_date" value="<?= e((string) ($activeService['returnDate'] ?? '')) ?>">
        <input type="hidden" name="ticket_sector_from" data-ticket-field="sector_from" value="<?= e((string) ($activeService['sectorFrom'] ?? '')) ?>">
        <input type="hidden" name="ticket_sector_to" data-ticket-field="sector_to" value="<?= e((string) ($activeService['sectorTo'] ?? '')) ?>">
        <input type="hidden" name="ticket_tax" data-ticket-metric="tax" value="<?= e((string) ($activeService['ticketTax'] ?? 0)) ?>">
        <input type="hidden" name="ticket_vat" data-ticket-metric="vat" value="<?= e((string) ($activeService['ticketVat'] ?? 0)) ?>">
        <input type="hidden" name="ticket_commission" data-ticket-metric="commission" value="<?= e((string) ($activeService['ticketCommission'] ?? 0)) ?>">
        <input type="hidden" name="ticket_remarks" data-ticket-field="ticket_remarks" value="<?= e((string) ($activeService['ticketRemarks'] ?? '')) ?>">

        <?php /*
Manual service save button disabled because service saving is now handled automatically.
Kept here in case manual service save is needed again later.

<button class="legacy-service-save btn btn-primary btn-sm" type="submit" data-service-submit data-manual-service-save <?= (int) ($activeService['serviceId'] ?? 0) > 0 ? '' : 'hidden aria-hidden="true" tabindex="-1"' ?>>Update Service</button>
*/ ?>    </form>

    <?php if ($canPostServiceEvents): ?>
    <?php
        $activeServiceId = (int) ($activeService['serviceId'] ?? 0);
        $activeServiceStatus = str_replace(' ', '_', strtolower(trim((string) ($activeService['status'] ?? ''))));
        $activeServiceHasCancellationEvent = (bool) ($activeService['hasCancellationEvent'] ?? false);
        $activeServiceType = strtolower(trim((string) ($activeService['type'] ?? '')));
        $serviceEventsAllowedInThisSession = ! $workspaceIsNew && (int) ($workspaceBooking['id'] ?? 0) > 0;
        $activeServiceIsCancelled = $activeServiceStatus === 'cancelled' || $activeServiceHasCancellationEvent;
        $showCancelAction = $serviceEventsAllowedInThisSession && $activeServiceId > 0 && ! $activeServiceIsCancelled;
        $showRefundAction = $serviceEventsAllowedInThisSession && $activeServiceId > 0;
        $showSettlementAction = $serviceEventsAllowedInThisSession && $activeServiceId > 0 && $activeServiceIsCancelled;
        $showReissueAction = $serviceEventsAllowedInThisSession && $activeServiceId > 0 && $activeServiceType === 'air ticket';
        $showFinancialCorrectionAction = $serviceEventsAllowedInThisSession && $activeServiceId > 0;
        $financialCorrectionCostLabel = $activeServiceType === 'air ticket' ? 'Mkt. Fare' : 'Cost';
        $financialCorrectionCostValue = $activeServiceType === 'air ticket'
            ? (float) ($activeService['salePrice'] ?? 0)
            : (float) ($activeService['purchaseCost'] ?? 0);
        $financialCorrectionCustomerValue = (float) ($activeService['finalSalePrice'] ?? 0);
        $financialCorrectionServiceChargeValue = (float) ($activeService['serviceCharge'] ?? 0);
        $financialCorrectionDiscountValue = (float) ($activeService['discountAmount'] ?? 0);
        $financialCorrectionVatValue = (float) ($activeService['vat'] ?? 0);
        $financialCorrectionTaxTotal = $serviceTaxTotal($activeService);
        $financialCorrectionPayableAmount = $activeServiceType === 'air ticket'
            ? round($financialCorrectionCostValue + $financialCorrectionTaxTotal, 0)
            : round($financialCorrectionCostValue, 0);
        $financialCorrectionInvoiceCurrency = strtoupper(trim((string) ($activeService['currency'] ?? $invoiceCurrency))) ?: $invoiceCurrency;
        $financialCorrectionCostCurrency = strtoupper(trim((string) ($activeService['costCurrency'] ?? $financialCorrectionInvoiceCurrency))) ?: $financialCorrectionInvoiceCurrency;
        $financialCorrectionPricingRate = max((float) ($activeService['pricingExchangeRate'] ?? 1), 0.00000001);
        $financialCorrectionPayableInInvoiceCurrency = round(
            $financialCorrectionPayableAmount
            * ($financialCorrectionInvoiceCurrency === $financialCorrectionCostCurrency ? 1 : $financialCorrectionPricingRate),
            0
        );
        $financialCorrectionLossAmount = max(0, round($financialCorrectionPayableInInvoiceCurrency - round($financialCorrectionCustomerValue, 0), 0));
        $financialCorrectionHasLoss = $financialCorrectionLossAmount > 0.005;
        $settlementCustomerPenaltyValue = (float) ($activeService['latestCancelCustomerPenaltyAmount'] ?? 0);
        $settlementCustomerPenaltyCurrencyValue = strtoupper(trim((string) ($activeService['latestCancelCustomerPenaltyCurrency'] ?? $invoiceCurrency))) ?: $invoiceCurrency;
        $settlementSupplierBaseCurrency = strtoupper(trim((string) (
            $activeService['supplierTruthCurrency']
            ?? $activeService['costCurrency']
            ?? $activeService['currency']
            ?? $invoiceCurrency
        ))) ?: $invoiceCurrency;
        $settlementCustomerPenaltySourceValue = (float) ($activeService['latestCancelCustomerPenaltySourceAmount'] ?? $settlementCustomerPenaltyValue);
        $settlementCustomerPenaltyRateValue = max((float) ($activeService['latestCancelCustomerPenaltyExchangeRate'] ?? 1), 0.00000001);
        $settlementAgencyFeeChargedValue = max((float) ($activeService['serviceCharge'] ?? 0), 0);
        $settlementAgencyFeeRefundValue = (float) ($activeService['latestCancelAgencyFeeRefundAmount'] ?? 0);
        $settlementFinanciallySettled = (bool) ($activeService['latestCancelFinanciallySettled'] ?? false);
        $settlementSupplierPenaltyValue = (float) ($activeService['latestCancelSupplierPenaltyAmount'] ?? 0);
        $settlementSupplierPenaltyCurrencyValue = strtoupper(trim((string) ($activeService['latestCancelSupplierPenaltyCurrency'] ?? $settlementSupplierBaseCurrency))) ?: $settlementSupplierBaseCurrency;
        $settlementSupplierPenaltySourceValue = (float) ($activeService['latestCancelSupplierPenaltySourceAmount'] ?? $settlementSupplierPenaltyValue);
        $settlementSupplierPenaltyRateValue = max((float) ($activeService['latestCancelSupplierPenaltyExchangeRate'] ?? 1), 0.00000001);
        $settlementExpectedSupplierRefundSavedValue = (float) ($activeService['latestCancelExpectedSupplierRefundAmount'] ?? 0);
        $settlementExpectedSupplierRefundCurrencyValue = strtoupper(trim((string) ($activeService['latestCancelExpectedSupplierRefundCurrency'] ?? $settlementSupplierBaseCurrency))) ?: $settlementSupplierBaseCurrency;
        $settlementExpectedSupplierRefundSourceValue = (float) ($activeService['latestCancelExpectedSupplierRefundSourceAmount'] ?? $settlementExpectedSupplierRefundSavedValue);
        $settlementExpectedSupplierRefundRateValue = $settlementExpectedSupplierRefundCurrencyValue === $invoiceCurrency ? 1
            : max((float) (($activeService['latestCancelExpectedSupplierRefundExchangeRate'] ?? 0)
                ?: ($activeService['pricingExchangeRate'] ?? 0)), 0);
        $settlementExpectedSupplierRefundValue = $settlementExpectedSupplierRefundSavedValue;
        if ($settlementExpectedSupplierRefundValue <= 0.005) {
            $settlementExpectedSupplierRefundValue = max((float) ($activeService['purchaseCost'] ?? 0) - $settlementSupplierPenaltyValue, 0);
        }
        $settlementCurrentCustomerReceivedValue = max((float) ($activeService['currentCustomerReceivedAmount'] ?? 0), 0);
        $settlementRetainedAgencyFeeValue = max((float) ($activeService['serviceCharge'] ?? 0) - $settlementAgencyFeeRefundValue, 0);
        $settlementPreviewCustomerFinalChargeValue = max(
            $settlementCustomerPenaltyValue + $settlementSupplierPenaltyValue + $settlementRetainedAgencyFeeValue,
            0
        );
        $customerRefundSummary = (array) ($activeService['customerRefundSummary'] ?? []);
        $settlementCustomerRefundCurrency = (string) ($customerRefundSummary['currency'] ?? $activeService['customerRefundTruthCurrency'] ?? $invoiceCurrency);
        $settlementCustomerRefundDueDisplayValue = $settlementFinanciallySettled
            ? (float) ($customerRefundSummary['remaining'] ?? $activeService['customerRefundableCreditAmount'] ?? 0)
            : \App\Services\CancellationRefundCalculator::customerSummary([
                'invoice' => (float) ($activeService['currentCustomerInvoiceAmount'] ?? $activeService['finalSalePrice'] ?? 0),
                'settled' => $settlementCurrentCustomerReceivedValue,
                'expected' => $settlementExpectedSupplierRefundSavedValue,
                'penalty' => $settlementCustomerPenaltyValue,
                'fee_refund' => $settlementAgencyFeeRefundValue,
            ])['remaining'];
        $settlementCustomerFinalChargeValue = (float) ($activeService['latestCancelCustomerFinalChargeAmount'] ?? 0);
        $settlementReleasedCustomerCreditValue = (float) ($activeService['latestCancelReleasedCustomerCreditAmount'] ?? 0);
        $settlementReleasedSupplierCreditValue = (float) ($activeService['latestCancelReleasedSupplierCreditAmount'] ?? 0);
        $settlementRemainingCustomerRefundCreditValue = (float) ($activeService['customerRefundableCreditAmount'] ?? 0);
        $settlementRemainingSupplierRefundCreditValue = (float) ($activeService['supplierRefundableCreditAmount'] ?? 0);
        $settlementSupplierCreditRecordedSourceValue = (float) ($activeService['supplierCreditRecordedSourceAmount'] ?? 0);
        $settlementSupplierPayableReducedSourceValue = (float) ($activeService['supplierPayableReducedSourceAmount'] ?? 0);
        $supplierCreditAutoRecording = (bool) ($activeService['supplierCreditAutoRecording'] ?? false);
        $supplierSettlementStatusParts = [];
        if ($settlementSupplierCreditRecordedSourceValue > 0.005) {
            $supplierSettlementStatusParts[] = $settlementExpectedSupplierRefundCurrencyValue . ' '
                . number_format($settlementSupplierCreditRecordedSourceValue, 0) . ' returned to reusable supplier credit';
        }
        if ($settlementSupplierPayableReducedSourceValue > 0.005) {
            $supplierSettlementStatusParts[] = $settlementExpectedSupplierRefundCurrencyValue . ' '
                . number_format($settlementSupplierPayableReducedSourceValue, 0) . ' reduced from supplier payable';
        }
        $supplierSettlementStatus = $supplierSettlementStatusParts !== []
            ? implode('; ', $supplierSettlementStatusParts) . '.'
            : 'No supplier credit or payable reduction was needed.';
        $latestCustomerRefundAmountOnlyValue = (float) ($activeService['latestCustomerRefundAmountOnly'] ?? 0);
        $latestSupplierRefundAmountOnlyValue = (float) ($activeService['supplierRefundTotalAmount'] ?? $activeService['latestSupplierRefundAmountOnly'] ?? 0);
        $settlementDisplayCustomerReleasedCreditValue = max(
            $settlementReleasedCustomerCreditValue,
            $latestCustomerRefundAmountOnlyValue + $settlementRemainingCustomerRefundCreditValue
        );
        $settlementDisplaySupplierReleasedCreditValue = max(
            $settlementReleasedSupplierCreditValue,
            $latestSupplierRefundAmountOnlyValue + $settlementRemainingSupplierRefundCreditValue
        );
        $formatSettlementAmount = static function (float $amount) use ($invoiceCurrency): string {
            return $invoiceCurrency . ' ' . number_format(round($amount, 2), 2);
        };
        $settlementReasonValue = (string) ($activeService['latestCancelReason'] ?? '');
        $settlementNotesValue = (string) ($activeService['latestCancelNotes'] ?? '');
        $settlementEventDateValue = (string) ($activeService['latestCancelEventDate'] ?? '');
        if ($settlementEventDateValue === '') {
            $settlementEventDateValue = date('Y-m-d');
        }
        $settlementSummaryVisible = $activeServiceHasCancellationEvent
            && (
                $settlementFinanciallySettled
                || $settlementCustomerPenaltyValue > 0.005
                || $settlementExpectedSupplierRefundSavedValue > 0.005
                || $settlementSupplierPenaltyValue > 0.005
                || $settlementReleasedCustomerCreditValue > 0.005
                || $settlementReleasedSupplierCreditValue > 0.005
            );
        $settlementSummaryText = sprintf(
            'Customer penalty: %s. Expected supplier refund: %s. Agency fee refunded: %s. Supplier penalty: %s. Customer refund released: %s.',
            $formatSettlementAmount($settlementCustomerPenaltyValue),
            $formatSettlementAmount($settlementExpectedSupplierRefundValue),
            $formatSettlementAmount($settlementAgencyFeeRefundValue),
            $formatSettlementAmount($settlementSupplierPenaltyValue),
            $formatSettlementAmount($settlementDisplayCustomerReleasedCreditValue)
        );
        $latestCustomerRefundDetail = (array) ($activeService['latestCustomerRefundDetail'] ?? []);
        $latestSupplierRefundDetail = (array) ($activeService['latestSupplierRefundDetail'] ?? []);
        $refundProgressCustomerCurrency = $settlementCustomerRefundCurrency;
        $refundProgressSupplierCurrency = $settlementExpectedSupplierRefundCurrencyValue !== $invoiceCurrency
            ? $settlementExpectedSupplierRefundCurrencyValue
            : (strtoupper(trim((string) ($latestSupplierRefundDetail['refund_currency'] ?? ($activeService['costCurrency'] ?? $invoiceCurrency)))) ?: $invoiceCurrency);
        $formatProgressAmount = static function (string $currencyCode, float $amount): string {
            $normalized = strtoupper(trim($currencyCode)) ?: 'PKR';
            return $normalized . ' ' . number_format(round($amount, 0), 0, '.', ',');
        };
        $customerPostedSourceAmount = (float) ($latestCustomerRefundDetail['refund_source_amount'] ?? $latestCustomerRefundAmountOnlyValue);
        $supplierPostedSourceAmount = (float) ($activeService['supplierRefundTotalSourceAmount'] ?? $latestSupplierRefundDetail['refund_source_amount'] ?? $latestSupplierRefundAmountOnlyValue);
        $customerProgressAvailableValue = $settlementRemainingCustomerRefundCreditValue;
        $supplierProgressExpectedValue = $settlementRemainingSupplierRefundCreditValue;
        if ($settlementExpectedSupplierRefundCurrencyValue === $refundProgressSupplierCurrency) {
            $supplierProgressExpectedValue = max(
                $settlementExpectedSupplierRefundSourceValue - max($supplierPostedSourceAmount, $settlementSupplierCreditRecordedSourceValue),
                0
            );
        }
        if ($supplierCreditAutoRecording) {
            $supplierProgressExpectedValue = 0.0;
        }
        $refundProgressSummaryParts = [];
        if ($customerProgressAvailableValue > 0.005) {
            $refundProgressSummaryParts[] = 'Customer refund available now: ' . $formatProgressAmount($refundProgressCustomerCurrency, $customerProgressAvailableValue);
        } elseif ($settlementDisplayCustomerReleasedCreditValue > 0.005 && $customerPostedSourceAmount <= 0.005) {
            $refundProgressSummaryParts[] = 'Customer refund released: ' . $formatProgressAmount($refundProgressCustomerCurrency, $settlementDisplayCustomerReleasedCreditValue);
        }
        if ($customerPostedSourceAmount > 0.005) {
            $refundProgressSummaryParts[] = 'Customer refund already posted: ' . $formatProgressAmount($refundProgressCustomerCurrency, (float) ($customerRefundSummary['paid'] ?? $customerPostedSourceAmount));
        }
        if ($supplierProgressExpectedValue > 0.005) {
            $refundProgressSummaryParts[] = 'Supplier refund still expected: ' . $formatProgressAmount($refundProgressSupplierCurrency, $supplierProgressExpectedValue);
        }
        if ($settlementSupplierCreditRecordedSourceValue > 0.005) {
            $refundProgressSummaryParts[] = 'Returned to supplier credit: ' . $formatProgressAmount($settlementExpectedSupplierRefundCurrencyValue, $settlementSupplierCreditRecordedSourceValue);
        }
        if ($settlementSupplierPayableReducedSourceValue > 0.005) {
            $refundProgressSummaryParts[] = 'Reduced from supplier payable: ' . $formatProgressAmount($settlementExpectedSupplierRefundCurrencyValue, $settlementSupplierPayableReducedSourceValue);
        }
        if ($supplierPostedSourceAmount > 0.005) {
            $refundProgressSummaryParts[] = 'Supplier refund already received: ' . $formatProgressAmount($refundProgressSupplierCurrency, $supplierPostedSourceAmount);
        }
        $refundProgressSummaryText = implode('. ', $refundProgressSummaryParts);
        if ($refundProgressSummaryText !== '') {
            $refundProgressSummaryText .= '.';
        }
        $latestCustomerRefundEventId = (int) ($activeService['latestCustomerRefundEventId'] ?? 0);
        $latestSupplierRefundEventId = (int) ($activeService['latestSupplierRefundEventId'] ?? 0);
        $customerRefundWasPosted = $latestCustomerRefundEventId > 0;
        $supplierRefundWasPosted = $latestSupplierRefundEventId > 0;
        $latestCustomerRefundMethod = (string) ($activeService['latestCustomerRefundPaymentMethod'] ?? 'cash');
        $latestSupplierRefundMethod = (string) ($activeService['latestSupplierRefundPaymentMethod'] ?? 'cash');
        $showRefundReverseForm = $latestCustomerRefundEventId > 0 || $latestSupplierRefundEventId > 0;
        $hasPostedRefundActivity = $latestCustomerRefundAmountOnlyValue > 0.005 || $latestSupplierRefundAmountOnlyValue > 0.005;
        $cancellationCustomerRefundPending = $settlementRemainingCustomerRefundCreditValue > 0.005;
        $cancellationSupplierRefundPending = $settlementRemainingSupplierRefundCreditValue > 0.005;
        $supplierRefundAlreadyReceived = ! $cancellationSupplierRefundPending
            && ($latestSupplierRefundAmountOnlyValue > 0.005 || $settlementSupplierCreditRecordedSourceValue > 0.005);
        $cancellationFinancialFollowUpComplete = $activeServiceIsCancelled
            && $settlementSummaryVisible
            && ! $cancellationCustomerRefundPending
            && ! $cancellationSupplierRefundPending;
        $showPostedRefundSummary = $cancellationFinancialFollowUpComplete && $hasPostedRefundActivity;
        $showSettlementEditForm = false;
        $showSettlementForm = $showSettlementAction && ! $settlementFinanciallySettled;
        $showSettlementReverseForm = false;
        $showSettlementCorrectionForm = $settlementFinanciallySettled && ! $showRefundReverseForm;
        $showSettlementCorrectionReverseForm = $settlementFinanciallySettled && ! $showRefundReverseForm;
        $showRefundForm = $showRefundAction
            && $activeServiceIsCancelled
            && $settlementFinanciallySettled
            && (
            $cancellationCustomerRefundPending
            || $cancellationSupplierRefundPending
            || (
                ! $hasPostedRefundActivity
                && $settlementSummaryVisible
            )
        );
        $showReopenCancelForm = $showSettlementAction && ! $settlementFinanciallySettled && ! $showRefundReverseForm;
        $initialServiceWorkflowTab = ($showSettlementForm || $showReopenCancelForm)
            ? 'settlement'
            : (($activeServiceIsCancelled && $showRefundForm)
                ? 'refund'
                : ($showCancelAction
                    ? 'cancel'
                    : ($showReissueAction ? 'reissue' : 'edit')));
        $serviceWorkflowHelpText = [
            'cancel' => 'Cancel the selected service operationally. Financial settlement is recorded separately afterward.',
            'settlement' => 'Record customer penalty, expected supplier refund, and supplier penalty for a cancelled service.',
            'refund' => 'Post actual money returned to the customer or received back from the supplier.',
            'reissue' => 'Exchange the selected air ticket without cancelling it. Record only the new ticket and financial differences.',
            'edit' => 'Correct saved invoice and supplier values while preserving the financial audit trail.',
        ];
        if ($cancellationFinancialFollowUpComplete) {
            $cancelledServiceNotice = $showRefundReverseForm
                ? 'This service is already cancelled and refunded.'
                : 'This service is already cancelled and settled. Refund follow-up is complete.';
        } else {
            $cancelledServiceNotice = $settlementSummaryVisible
                ? ''
                : 'This service is already cancelled. Use settlement or refund only if financial follow-up is still needed.';
        }
    ?>
    <section class="customer-picker-modal" data-service-edit-booking-modal data-service-workflow-active-tab="<?= e($initialServiceWorkflowTab) ?>" hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-service-edit-booking-close></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="service-edit-booking-title" style="max-width:1620px; width:min(96vw, 1620px);">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="service-edit-booking-title">Edit Booking</strong>
                </div>
                <button class="btn btn-sm" type="button" data-service-edit-booking-close>Close</button>
            </header>
            <div class="customer-picker-modal__body">
                <div class="legacy-service-event-note legacy-service-event-note--cancelled" data-service-cancelled-note <?= ($activeServiceIsCancelled && $cancelledServiceNotice !== '') ? '' : 'hidden' ?>>
                    <?= e($cancelledServiceNotice) ?>
                </div>
                <?php if ($showPostedRefundSummary): ?>
                    <div class="legacy-service-event-note">
                        Posted refund summary:
                        Customer already received refund of <strong><?= e($formatSettlementAmount($latestCustomerRefundAmountOnlyValue)) ?></strong>,
                        supplier refund received <strong><?= e($formatSettlementAmount($latestSupplierRefundAmountOnlyValue)) ?></strong>.
                        Use <strong>Edit Refund</strong> only if one of these posted values needs correction.
                    </div>
                <?php endif; ?>
                <nav class="service-workflow-tabs" role="tablist" aria-label="Booking service actions" data-service-workflow-tabs>
                    <button type="button" class="service-workflow-tab service-workflow-tab--cancel<?= $initialServiceWorkflowTab === 'cancel' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $initialServiceWorkflowTab === 'cancel' ? 'true' : 'false' ?>" data-service-workflow-tab="cancel" <?= $showCancelAction ? '' : 'disabled' ?>>
                        <span class="service-workflow-tab__step">01</span><span><strong>Cancel Service</strong><small>Stop the current service</small></span>
                    </button>
                    <button type="button" class="service-workflow-tab service-workflow-tab--settlement<?= $initialServiceWorkflowTab === 'settlement' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $initialServiceWorkflowTab === 'settlement' ? 'true' : 'false' ?>" data-service-workflow-tab="settlement" <?= ($showSettlementForm || $showReopenCancelForm) ? '' : 'disabled' ?>>
                        <span class="service-workflow-tab__step">02</span><span><strong>Save Refund</strong><small>Penalties and expected refund</small></span>
                    </button>
                    <button type="button" class="service-workflow-tab service-workflow-tab--refund<?= $initialServiceWorkflowTab === 'refund' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $initialServiceWorkflowTab === 'refund' ? 'true' : 'false' ?>" data-service-workflow-tab="refund" <?= $showRefundForm ? '' : 'disabled' ?>>
                        <span class="service-workflow-tab__step">03</span><span><strong>Pay Refund</strong><small>Available after settlement</small></span>
                    </button>
                    <button type="button" class="service-workflow-tab service-workflow-tab--reissue<?= $initialServiceWorkflowTab === 'reissue' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $initialServiceWorkflowTab === 'reissue' ? 'true' : 'false' ?>" data-service-workflow-tab="reissue" <?= $showReissueAction ? '' : 'disabled' ?>>
                        <span class="service-workflow-tab__step">04</span><span><strong>Reissue Ticket</strong><small>Independent ticket exchange</small></span>
                    </button>
                    <button type="button" class="service-workflow-tab service-workflow-tab--edit<?= $initialServiceWorkflowTab === 'edit' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $initialServiceWorkflowTab === 'edit' ? 'true' : 'false' ?>" data-service-workflow-tab="edit" <?= $showFinancialCorrectionAction ? '' : 'disabled' ?>>
                        <span class="service-workflow-tab__step">05</span><span><strong>Edit Invoice</strong><small>Correct saved financial values</small></span>
                    </button>
                </nav>
                <div class="service-workflow-tab-help" data-service-workflow-tab-help aria-live="polite"><?= e((string) ($serviceWorkflowHelpText[$initialServiceWorkflowTab] ?? 'Select an available service action.')) ?></div>
                <form class="legacy-service-event-bar legacy-service-event-bar--cancel<?= $initialServiceWorkflowTab !== 'cancel' ? ' service-workflow-panel--tab-hidden' : '' ?>" method="post" action="<?= e(url('/workspace/services/cancel')) ?>" data-service-event-bar="cancel" data-service-workflow-panel="cancel" <?= $showCancelAction ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>" data-service-cancel-id>
                    <label class="legacy-service-event-field legacy-service-event-field--date cancel-service-support-field cancel-service-support-field--date"><span>Date</span><input type="date" name="cancel_event_date" value="<?= e(date('Y-m-d')) ?>" aria-label="Cancellation date"></label>
                    <label class="legacy-service-event-field legacy-service-event-field--reason cancel-service-support-field cancel-service-support-field--reason"><span>Reason</span><input type="text" name="cancel_reason" value="" placeholder="Cancellation reason" minlength="5" maxlength="1000" required></label>
                    <label class="legacy-service-event-field legacy-service-event-field--note cancel-service-support-field cancel-service-support-field--note"><span>Note</span><input type="text" name="cancel_notes" value="" placeholder="Optional note" maxlength="4000"></label>
                    <button class="btn btn-sm legacy-service-event-action legacy-service-event-action--cancel-service" type="submit" data-service-cancel-button <?= $showCancelAction ? '' : 'disabled' ?>>Cancel Service</button>
                </form>
                <form class="legacy-service-event-bar legacy-service-event-bar--settlement<?= $initialServiceWorkflowTab !== 'settlement' ? ' service-workflow-panel--tab-hidden' : '' ?>" method="post" action="<?= e(url('/workspace/services/cancellation-financials')) ?>" data-service-event-bar="settlement" data-service-workflow-panel="settlement" <?= $showSettlementForm ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>" data-service-settlement-id>
                    <input type="hidden" name="settlement_edit_mode" value="<?= $showSettlementEditForm ? '1' : '0' ?>">
                    <input type="hidden" name="settlement_exchange_rate" value="1" data-settlement-exchange-rate>
                    <input type="hidden" name="supplier_refund_conversion_mode" value="manual_equivalent">
                    <div class="legacy-service-event-note legacy-service-event-note--settlement-overview">
                        <span>Invoice Amount: <strong><?= e(number_format(round($settlementInvoiceHintAmount, 2), 2) . ' ' . $invoiceCurrency) ?></strong></span>
                        <span>Received: <strong><?= e(number_format(round($settlementPaidHintAmount, 2), 2) . ' ' . $invoiceCurrency) ?></strong></span>
                    </div>
                    <label class="legacy-service-event-field legacy-service-event-field--date settlement-support-field settlement-support-field--date"><span>Date</span><input type="date" name="settlement_event_date" value="<?= e($settlementEventDateValue) ?>" aria-label="Settlement date"></label>
                    <select name="settlement_currency" data-settlement-currency aria-label="Settlement currency" hidden><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                    <div class="legacy-service-event-field legacy-service-event-field--customer-penalty legacy-service-event-field--settlement-money">
                        <span data-settlement-money-label="customer_penalty">Customer Penalty</span>
                        <span class="settlement-money-control">
                            <input type="number" name="customer_penalty_amount" value="<?= e(number_format(round($settlementCustomerPenaltySourceValue, 2), 2, '.', '')) ?>" min="0" step="0.01" aria-label="Customer penalty amount">
                            <select name="customer_penalty_currency" data-settlement-field-currency="customer_penalty" aria-label="Customer penalty currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $settlementCustomerPenaltyCurrencyValue ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                        </span>
                        <input type="hidden" name="customer_penalty_exchange_rate" value="<?= e(number_format($settlementCustomerPenaltyRateValue, 8, '.', '')) ?>">
                    </div>
                    <div class="legacy-service-event-field legacy-service-event-field--expected-supplier-refund legacy-service-event-field--settlement-money">
                        <span data-settlement-money-label="expected_supplier_refund">Expected Supplier Refund</span>
                        <span class="settlement-money-control">
                            <input type="number" name="expected_supplier_refund_amount" value="<?= e(number_format(round($settlementExpectedSupplierRefundSourceValue, 2), 2, '.', '')) ?>" min="0" step="0.01" aria-label="Expected supplier refund amount">
                            <select name="expected_supplier_refund_currency" data-settlement-field-currency="expected_supplier_refund" aria-label="Expected supplier refund currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $settlementExpectedSupplierRefundCurrencyValue ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                        </span>
                        <input type="hidden" name="expected_supplier_refund_exchange_rate" value="<?= e(number_format($settlementExpectedSupplierRefundRateValue, 8, '.', '')) ?>">
                    </div>
                    <label class="legacy-service-event-field legacy-service-event-field--agency-fee-refund settlement-support-field settlement-support-field--service">
                        <span data-settlement-money-label="agency_fee_refund">Service Amount (<?= e($formatSettlementAmount($settlementAgencyFeeChargedValue)) ?>)</span>
                        <span class="settlement-money-control settlement-money-control--single">
                            <input type="number" name="agency_fee_refund_amount" value="<?= e(number_format(round($settlementAgencyFeeRefundValue, 0), 0, '.', '')) ?>" min="0" max="<?= e(number_format(round($settlementAgencyFeeChargedValue, 0), 0, '.', '')) ?>" step="1" aria-label="Service amount returned to customer">
                        </span>
                        <input type="hidden" name="agency_fee_refund_currency" value="<?= e($invoiceCurrency) ?>">
                    </label>
                    <label class="legacy-service-event-field legacy-service-event-field--calculated settlement-support-field settlement-support-field--total">
                        <span data-settlement-money-label="customer_refund_due">Remaining Customer Refund Due (<?= e($settlementCustomerRefundCurrency) ?>)</span>
                        <span class="settlement-money-control settlement-money-control--single">
                            <input type="number" value="<?= e(number_format(round($settlementCustomerRefundDueDisplayValue, 0), 0, '.', '')) ?>" readonly data-settlement-customer-refund-due>
                        </span>
                    </label>
                    <div class="legacy-service-event-field legacy-service-event-field--supplier-penalty legacy-service-event-field--settlement-money">
                        <span data-settlement-money-label="supplier_penalty">Supplier Penalty</span>
                        <span class="settlement-money-control">
                            <input type="number" name="supplier_penalty_amount" value="<?= e(number_format(round($settlementSupplierPenaltySourceValue, 0), 0, '.', '')) ?>" min="0" step="1" aria-label="Calculated supplier penalty amount" readonly>
                            <select name="supplier_penalty_currency" data-settlement-field-currency="supplier_penalty" aria-label="Supplier penalty currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $settlementSupplierPenaltyCurrencyValue ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                        </span>
                        <input type="hidden" name="supplier_penalty_exchange_rate" value="<?= e(number_format($settlementSupplierPenaltyRateValue, 8, '.', '')) ?>">
                    </div>
                    <label class="legacy-service-event-field legacy-service-event-field--reason settlement-support-field settlement-support-field--reason"><span>Reason</span><input type="text" name="settlement_reason" value="<?= e($settlementReasonValue) ?>" placeholder="Settlement reason" minlength="5" maxlength="1000" data-service-settlement-reason></label>
                    <button class="btn btn-sm legacy-service-event-action legacy-service-event-action--save-refund" type="submit" data-service-settlement-button <?= $showSettlementForm ? '' : 'disabled' ?>>Save Refund</button>
                </form>
                <form class="legacy-service-event-bar legacy-service-event-bar--refund<?= $initialServiceWorkflowTab !== 'refund' ? ' service-workflow-panel--tab-hidden' : '' ?>" method="post" action="<?= e(url('/workspace/services/refund')) ?>" data-service-event-bar="refund" data-service-workflow-panel="refund" <?= $showRefundForm ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>" data-service-refund-id>
                    <input type="hidden" name="refund_branch_id" value="<?= e((string) $workspaceBooking['branchId']) ?>" data-service-refund-branch-id>
                    <input type="hidden" name="refund_currency" value="<?= e((string) ($activeService['customerRefundTruthCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency)) ?>" data-service-refund-currency>
                    <input type="hidden" name="refund_edit_scope" value="" data-service-refund-edit-scope>
                    <fieldset class="customer-refund-treatment" data-customer-refund-treatment>
                        <legend>Customer Refund</legend>
                        <label class="customer-refund-treatment__option is-selected"><input type="radio" name="customer_refund_treatment" value="retain_credit" checked> <span><strong>Keep as Available Credit</strong><small>Use it on another booking later.</small></span></label>
                        <label class="customer-refund-treatment__option customer-refund-treatment__option--pay"><input type="radio" name="customer_refund_treatment" value="pay_now"> <span><strong>Pay Customer Now</strong><small>Money will leave the selected cash/bank account.</small></span></label>
                    </fieldset>
                    <?php if ($settlementSummaryVisible && $refundProgressSummaryText !== '' && ! $showPostedRefundSummary): ?>
                        <div class="legacy-service-event-note" data-service-refund-progress-note><?= e($refundProgressSummaryText) ?></div>
                    <?php endif; ?>
                    <div class="legacy-service-event-bar__row legacy-service-event-bar__row--refund-customer">
                        <label class="legacy-service-event-field legacy-service-event-field--refund-date"><span>Date</span><input type="date" name="refund_event_date" value="<?= e(date('Y-m-d')) ?>" aria-label="Refund date"></label>
                        <label class="legacy-service-event-field legacy-service-event-field--refund-reason" data-service-refund-reason><span>Reason</span><input type="text" name="refund_reason" value="" placeholder="Refund reason / correction reason" minlength="5" maxlength="1000" required></label>
                        <div class="legacy-service-event-field legacy-service-event-field--customer-refund legacy-service-event-field--refund-money" data-customer-refund-pay-now-field hidden>
                            <span>Customer Refund</span>
                            <input type="hidden" name="customer_refund_amount" value="0" disabled>
                            <div class="legacy-service-event-money-select">
                                <input type="number" name="customer_refund_source_amount" value="" min="1" step="1" required disabled aria-label="Actual amount paid to customer">
                                <select name="customer_refund_currency" data-refund-fx-currency-trigger="customer" disabled aria-label="Currency actually paid to customer"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $settlementCustomerPenaltyCurrencyValue ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                            </div>
                            <input type="hidden" name="customer_refund_exchange_rate" value="1">
                            <input type="hidden" name="customer_refund_rate_date" value="">
                            <small data-refund-fx-summary="customer"></small>
                        </div>
                        <label class="legacy-service-event-field legacy-service-event-field--customer-method" data-customer-refund-pay-now-field hidden><span>Customer Method</span><select name="refund_payment_method" aria-label="Customer refund payment method" data-service-refund-method disabled>
                            <?php foreach ($refundPaymentMethodOptions as $refundMethodValue => $refundMethodLabel): ?>
                                <option value="<?= e($refundMethodValue) ?>" <?= (string) $refundMethodValue === 'cash' ? 'selected' : '' ?>><?= e($refundMethodLabel) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label class="legacy-service-event-field legacy-service-event-field--customer-account" data-service-refund-treasury-row data-customer-refund-pay-now-field hidden><span>Paid From</span><select name="refund_treasury_account_id" data-service-refund-treasury-select aria-label="Customer refund paid from account" disabled><option value="">Select refund account</option></select></label>
                    </div>
                    <div class="legacy-service-event-note" data-service-supplier-credit-recorded-note <?= $supplierCreditAutoRecording ? '' : 'hidden' ?>>
                        <?= e($supplierSettlementStatus) ?>
                    </div>
                    <div class="legacy-service-event-bar__row legacy-service-event-bar__row--refund-supplier" data-service-supplier-refund-entry-row <?= $supplierCreditAutoRecording ? 'hidden' : '' ?>>
                        <div class="legacy-service-event-field legacy-service-event-field--supplier-refund legacy-service-event-field--refund-money">
                            <?php $supplierRefundFixedCurrency = $settlementExpectedSupplierRefundCurrencyValue; ?>
                            <span data-service-supplier-refund-label>Supplier Refund / Credit</span>
                            <div class="legacy-service-event-money-select">
                                <input type="number" name="supplier_refund_amount" value="0" min="0" step="1" aria-label="Actual supplier refund or retained credit amount" <?= $supplierRefundAlreadyReceived ? 'readonly' : '' ?>>
                                <select name="supplier_refund_currency" aria-label="Actual supplier refund currency" <?= $supplierRefundAlreadyReceived ? 'disabled' : '' ?>><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $supplierRefundFixedCurrency ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                            </div>
                            <input type="hidden" name="supplier_refund_amount_basis" value="expected_source" <?= $supplierRefundAlreadyReceived ? 'disabled' : '' ?>>
                        </div>
                        <label class="legacy-service-event-field" data-supplier-refund-partial-equivalent hidden><span>Invoice Equivalent (<?= e($invoiceCurrency) ?>)</span><input type="number" name="supplier_refund_equivalent_amount" min="1" step="1" aria-label="Confirmed supplier refund equivalent in invoice currency" disabled></label>
                        <label class="legacy-service-event-field" data-supplier-credit-equivalent data-credit-currency="<?= e((string) ($activeService['costCurrency'] ?? $invoiceCurrency)) ?>" hidden><span>Supplier Payment Equivalent (<?= e((string) ($activeService['costCurrency'] ?? $invoiceCurrency)) ?>)</span><input type="number" name="supplier_credit_equivalent_amount" min="1" step="1" aria-label="Confirmed equivalent in original supplier payment currency" disabled></label>
                        <label class="legacy-service-event-field legacy-service-event-field--supplier-method"><span>Supplier Method</span><select name="supplier_refund_payment_method" aria-label="Supplier refund received method" data-service-supplier-refund-method <?= $supplierRefundAlreadyReceived ? 'disabled' : '' ?>>
                            <?php foreach ($newSupplierRefundMethodOptions as $refundMethodValue => $refundMethodLabel): ?>
                                <option value="<?= e($refundMethodValue) ?>" selected><?= e($refundMethodLabel) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label class="legacy-service-event-field legacy-service-event-field--supplier-account" data-service-supplier-refund-treasury-row><span>Received In</span><select name="supplier_refund_treasury_account_id" data-service-supplier-refund-treasury-select aria-label="Supplier refund received in account" <?= $supplierRefundAlreadyReceived ? 'disabled' : '' ?>><option value="">Select receiving account</option></select></label>
                    </div>
                    <label class="legacy-service-event-field" data-service-refund-destination-row hidden><span>Customer Bank</span><input type="text" name="customer_bank_name" value="" maxlength="190" placeholder="Customer bank name" aria-label="Customer bank name"></label>
                    <label class="legacy-service-event-field" data-service-refund-destination-row hidden><span>Account Title</span><input type="text" name="customer_bank_account_title" value="" maxlength="190" placeholder="Account title" aria-label="Customer bank account title"></label>
                    <label class="legacy-service-event-field" data-service-refund-destination-row hidden><span>Account No.</span><input type="text" name="customer_bank_account_no" value="" maxlength="120" placeholder="Account no." aria-label="Customer bank account number"></label>
                    <label class="legacy-service-event-field" data-service-refund-destination-row hidden><span>IBAN</span><input type="text" name="customer_bank_iban" value="" maxlength="120" placeholder="IBAN" aria-label="Customer bank IBAN"></label>
                    <label class="legacy-service-event-field" data-service-refund-destination-row hidden><span>Transaction ID / Ref.</span><input type="text" name="transfer_reference" value="" maxlength="190" placeholder="Bank transaction ID, cheque no., or transfer reference" aria-label="Refund transaction ID or transfer reference"></label>
                    <label class="legacy-service-event-field" data-service-refund-destination-row hidden><span>Charges</span><input type="number" name="refund_charges" value="0" min="0" step="1" aria-label="Refund transfer charges"></label>
                    <div class="legacy-service-event-bar__refund-actions">
                        <button class="btn btn-sm legacy-service-event-action" type="submit" data-service-refund-button data-service-refund-submit onclick="this.form.querySelector('[data-service-refund-edit-scope]').value='';" <?= (int) ($activeService['serviceId'] ?? 0) > 0 ? '' : 'disabled' ?>>Save Refund</button>
                    </div>
                </form>
                <form class="legacy-service-event-bar legacy-service-event-bar--refund-reverse legacy-service-event-bar--cancel-reopen<?= $initialServiceWorkflowTab !== 'settlement' ? ' service-workflow-panel--tab-hidden' : '' ?>" method="post" action="<?= e(url('/workspace/services/cancel/reopen')) ?>" data-service-event-bar="cancel-reopen" data-service-workflow-panel="settlement" <?= $showReopenCancelForm ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>">
                    <div class="legacy-service-event-note">Once no settlement or refund remains on this cancellation, you can reopen the service and post the correct cancel workflow again.</div>
                    <label class="legacy-service-event-field legacy-service-event-field--reopen-reason"><span>Reverse Cancel Reason</span><input type="text" name="cancel_reopen_reason" value="" placeholder="Why this cancellation needs to be reversed" minlength="5" maxlength="255" required></label>
                    <button class="btn btn-sm legacy-service-event-action legacy-service-event-action--secondary legacy-service-event-action--reopen" type="submit">Reopen Service</button>
                </form>
                <form class="legacy-service-event-bar legacy-service-event-bar--reissue<?= $initialServiceWorkflowTab !== 'reissue' ? ' service-workflow-panel--tab-hidden' : '' ?>" method="post" action="<?= e(url('/workspace/services/reissue')) ?>" data-service-event-bar="reissue" data-service-workflow-panel="reissue" data-reissue-invoice-currency="<?= e((string) ($activeService['currency'] ?? $invoiceCurrency)) ?>" data-reissue-cost-currency="<?= e((string) ($activeService['costCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency)) ?>" data-reissue-service-currency="<?= e((string) ($activeService['serviceChargeCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency)) ?>" <?= $showReissueAction ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>" data-service-reissue-id>
                    <input type="hidden" name="reissue_pricing_mode" value="supplier_plus_service">
                    <input type="hidden" name="reissue_rate_effective_date" value="<?= e(date('Y-m-d')) ?>" data-reissue-rate-date>
                    <div class="legacy-service-event-note legacy-service-event-note--reissue-position" data-reissue-position
                         data-current-invoice="<?= e((string) $currentInvoiceAmountValue) ?>"
                         data-current-paid="<?= e((string) $currentReceivedPersistedAmount) ?>"
                         data-current-outstanding="<?= e((string) $effectiveCurrentInvoiceDueValue) ?>"
                         data-current-supplier="<?= e((string) ((float) ($activeService['purchaseCost'] ?? 0))) ?>"
                         data-current-profit="<?= e((string) ((float) ($activeService['netProfitLoss'] ?? 0))) ?>">
                        <span class="reissue-position-label">Current position:</span>
                        <span class="reissue-position-pill">Invoice <strong><?= e($invoiceCurrency . ' ' . number_format($currentInvoiceAmountValue, 0)) ?></strong></span>
                        <span class="reissue-position-pill">Paid <strong><?= e($invoiceCurrency . ' ' . number_format($currentReceivedPersistedAmount, 0)) ?></strong></span>
                        <span class="reissue-position-pill">Outstanding <strong><?= e($invoiceCurrency . ' ' . number_format($effectiveCurrentInvoiceDueValue, 0)) ?></strong></span>
                    </div>
                    <div class="reissue-ticket-grid">
                        <label class="legacy-service-event-field"><span>Date</span><input type="date" name="reissue_event_date" value="<?= e(date('Y-m-d')) ?>" aria-label="Reissue date"></label>
                        <label class="legacy-service-event-field"><span>New Ticket</span><input type="text" name="new_ticket_number" value="" placeholder="New ticket no." maxlength="50" required></label>
                        <label class="legacy-service-event-field"><span>New PNR</span><input type="text" name="new_pnr" value="" placeholder="New PNR" maxlength="50"></label>
                    </div>
                    <section class="reissue-pricing-panel" aria-label="Reissue pricing">
                        <div class="reissue-pricing-panel__heading">
                            <div><strong>Reissue Pricing</strong><span>Enter each amount in its actual currency. Conversions are confirmed before saving.</span></div>
                            <span class="reissue-fx-status" data-reissue-fx-status>Single-currency</span>
                        </div>
                        <div class="reissue-money-grid">
                            <label class="legacy-service-event-field reissue-money-field">
                                <span>Supplier Charge</span>
                                <span class="reissue-money-control"><input type="number" name="supplier_cost_difference_amount" value="0" min="0" step="1" aria-label="Additional reissue amount payable to supplier" data-reissue-supplier-charge><select name="reissue_supplier_currency" aria-label="Supplier reissue charge currency" data-reissue-supplier-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['costCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></span>
                                <small>Additional amount payable to supplier</small>
                            </label>
                            <label class="legacy-service-event-field reissue-money-field">
                                <span>Agency Service Fee</span>
                                <span class="reissue-money-control"><input type="number" name="reissue_service_fee_amount" value="0" min="0" step="1" aria-label="Agency service fee earned on reissue" data-reissue-agency-fee><select name="reissue_agency_fee_currency" aria-label="Agency service fee currency" data-reissue-agency-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['serviceChargeCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></span>
                                <small>Agency earning on this reissue</small>
                            </label>
                            <label class="legacy-service-event-field legacy-service-event-field--calculated reissue-money-field reissue-money-field--total">
                                <span>Customer Pays</span>
                                <span class="reissue-money-control"><input type="number" name="reissue_customer_amount" value="0" min="0" step="1" readonly aria-label="Total additional amount payable by customer" data-reissue-customer-total><select name="reissue_customer_currency" aria-label="Customer reissue charge currency" data-reissue-customer-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></span>
                                <small>Supplier charge + agency fee after conversion</small>
                            </label>
                            <label class="legacy-service-event-field reissue-money-field reissue-money-field--received">
                                <span>Receive Now <em>Optional</em></span>
                                <span class="reissue-money-control"><input type="number" name="reissue_received_amount" value="0" min="0" step="1" data-reissue-received><select name="reissue_received_currency" aria-label="Reissue payment currency" data-reissue-received-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></span>
                                <small>Actual cash or bank amount received now</small>
                            </label>
                        </div>
                    </section>
                    <div class="reissue-settlement-grid">
                        <label class="legacy-service-event-field"><span>Available Customer Credit</span><select name="reissue_customer_credit_receipt_id" data-reissue-credit-select><option value="">No transferable credit available</option></select></label>
                        <label class="legacy-service-event-field" data-reissue-credit-amount-row hidden><span>Customer Credit Used</span><input type="number" name="reissue_customer_credit_apply_amount" value="0" min="0" step="1" data-reissue-credit-amount></label>
                        <label class="legacy-service-event-field"><span>Due Date</span><input type="date" name="reissue_due_date" value="<?= e($invoiceDueDate) ?>"></label>
                        <label class="legacy-service-event-field"><span>Payment Method</span><select name="reissue_payment_method" data-reissue-method><?php foreach ($paymentMethodOptions as $paymentMethodValue => $paymentMethodLabel): ?><?php if (in_array((string) $paymentMethodValue, ['cash', 'bank_transfer'], true)): ?><option value="<?= e((string) $paymentMethodValue) ?>"><?= e((string) $paymentMethodLabel) ?></option><?php endif; ?><?php endforeach; ?></select></label>
                        <label class="legacy-service-event-field" data-reissue-account-row><span>Cash / Bank Account</span><select name="reissue_treasury_account_id" data-reissue-account><option value="">Select receiving account</option></select></label>
                        <label class="legacy-service-event-field"><span>Payment Reference</span><input type="text" name="reissue_payment_reference" value="" maxlength="190" placeholder="Optional reference"></label>
                    </div>
                    <div class="legacy-service-event-note reissue-position-summary">
                        <span>Reissue Charge <strong data-reissue-revised-invoice><?= e($invoiceCurrency) ?> 0</strong></span>
                        <span>Supplier Charge <strong data-reissue-revised-supplier><?= e((string) ($activeService['costCurrency'] ?? $invoiceCurrency)) ?> 0</strong></span>
                        <span>Agency Fee <strong data-reissue-revised-profit><?= e((string) ($activeService['serviceChargeCurrency'] ?? $invoiceCurrency)) ?> 0</strong></span>
                        <span>Balance After <strong data-reissue-revised-balance><?= e($invoiceCurrency) ?> 0</strong></span>
                    </div>
                    <label class="legacy-service-event-field reissue-reason-field"><span>Reason</span><input type="text" name="reissue_reason" value="" placeholder="Reissue reason" minlength="5" maxlength="1000" required></label>
                    <button class="btn btn-sm legacy-service-event-action reissue-submit-action" type="submit" data-service-reissue-button <?= (int) ($activeService['serviceId'] ?? 0) > 0 && (string) ($activeService['type'] ?? '') === 'air ticket' ? '' : 'disabled' ?>>Reissue</button>
                    <?php if (! empty($activeService['reissueEvents']) && is_array($activeService['reissueEvents'])): ?>
                        <div class="legacy-service-event-note" style="flex-basis:100%">
                            <strong>Reissue History</strong>
                            <?php foreach (array_reverse($activeService['reissueEvents']) as $reissueHistoryEvent): ?>
                                <?php $historyPayload = json_decode((string) ($reissueHistoryEvent['payload_json'] ?? ''), true); $historyPayload = is_array($historyPayload) ? $historyPayload : []; ?>
                                <span style="margin-left:12px"><?= e((string) ($reissueHistoryEvent['event_date'] ?? '')) ?> · <?= e((string) ($reissueHistoryEvent['new_ticket_number'] ?? '')) ?> · Customer <?= e((string) ($reissueHistoryEvent['currency'] ?? $invoiceCurrency)) ?> <?= e(number_format((float) ($historyPayload['customer_delta'] ?? 0), 2)) ?> <a href="<?= e(url('/workspace/output?booking_id=' . (int) $workspaceBooking['id'] . '&doc=reissue_voucher&event_id=' . (int) ($reissueHistoryEvent['id'] ?? 0))) ?>" target="_blank">View / Print</a></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </form>
                <form class="legacy-service-event-bar legacy-service-event-bar--financial-correction<?= $initialServiceWorkflowTab !== 'edit' ? ' service-workflow-panel--tab-hidden' : '' ?>" method="post" action="<?= e(url('/workspace/services/financial-correction')) ?>" data-service-event-bar="financial-correction" data-service-workflow-panel="edit" data-financial-correction-service-type="<?= e((string) ($activeService['type'] ?? 'air ticket')) ?>" data-financial-correction-tax-total="<?= e(number_format(round($financialCorrectionTaxTotal, 2), 2, '.', '')) ?>" data-financial-correction-vat="<?= e(number_format(round($financialCorrectionVatValue, 2), 2, '.', '')) ?>" data-financial-correction-currency="<?= e((string) ($activeService['currency'] ?? $invoiceCurrency)) ?>" <?= $showFinancialCorrectionAction ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>">
                    <div class="legacy-service-event-bar__row legacy-service-event-bar__row--financial-correction">
                        <label class="legacy-service-event-field legacy-service-event-field--date financial-correction-support-field financial-correction-support-field--date"><span>Date</span><input type="date" name="financial_correction_date" value="<?= e(date('Y-m-d')) ?>" aria-label="Financial correction date"></label>
                        <label class="legacy-service-event-field financial-correction-money-field financial-correction-money-field--cost">
                            <span><?= e($financialCorrectionCostLabel) ?></span>
                            <span class="financial-correction-money-control">
                                <input type="number" name="corrected_cost_basis" value="<?= e(number_format(round($financialCorrectionCostValue, 0), 0, '.', '')) ?>" min="0" step="1" aria-label="<?= e($financialCorrectionCostLabel) ?>">
                                <select name="corrected_cost_currency" aria-label="Corrected supplier cost currency" data-financial-correction-currency="cost" <?= $financialCorrectionCostValue > 0 ? '' : 'disabled' ?>><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['costCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                            </span>
                        </label>
                        <label class="legacy-service-event-field financial-correction-money-field financial-correction-money-field--service">
                            <span>Service Amount</span>
                            <span class="financial-correction-money-control">
                                <input type="number" name="corrected_service_charge" value="<?= e(number_format(round($financialCorrectionServiceChargeValue, 0), 0, '.', '')) ?>" min="0" step="1" aria-label="Service amount">
                                <select name="corrected_service_charge_currency" aria-label="Corrected service amount currency" data-financial-correction-currency="service" <?= $financialCorrectionServiceChargeValue > 0 ? '' : 'disabled' ?>><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['serviceChargeCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                            </span>
                        </label>
                        <label class="legacy-service-event-field financial-correction-money-field financial-correction-money-field--customer-total">
                            <span>Customer Total</span>
                            <span class="financial-correction-money-control">
                                <input type="number" name="corrected_final_sale_price" value="<?= e(number_format(round($financialCorrectionCustomerValue, 0), 0, '.', '')) ?>" min="0" step="1" aria-label="Customer total">
                                <select name="corrected_invoice_currency" aria-label="Corrected invoice currency" data-financial-correction-currency="invoice" <?= $financialCorrectionCustomerValue > 0 ? '' : 'disabled' ?>><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                            </span>
                        </label>
                        <label class="legacy-service-event-field legacy-service-event-field--amount financial-correction-support-field financial-correction-support-field--discount"><span>Discount</span><input type="number" name="corrected_discount_amount" value="<?= e(number_format(round($financialCorrectionDiscountValue, 0), 0, '.', '')) ?>" min="0" step="1" aria-label="Discount amount"></label>
                        <label class="legacy-service-event-field legacy-service-event-field--loss financial-correction-support-field financial-correction-support-field--loss"><span>Loss</span><input type="text" value="<?= e(number_format(round($financialCorrectionLossAmount, 0), 0, '.', '')) ?>" data-financial-correction-loss readonly></label>
                        <?php
                        $financialCorrectionStoredPricingRate = max((float) ($activeService['pricingExchangeRate'] ?? 1), 0.00000001);
                        $financialCorrectionStoredCostCurrency = strtoupper((string) ($activeService['costCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency));
                        $financialCorrectionStoredInvoiceCurrency = strtoupper((string) ($activeService['currency'] ?? $invoiceCurrency));
                        $financialCorrectionAedToPkrRate = $financialCorrectionStoredPricingRate;
                        if ($financialCorrectionStoredCostCurrency === 'PKR' && $financialCorrectionStoredInvoiceCurrency === 'AED') {
                            $financialCorrectionAedToPkrRate = 1 / $financialCorrectionStoredPricingRate;
                        } elseif ($financialCorrectionStoredCostCurrency === $financialCorrectionStoredInvoiceCurrency) {
                            $financialCorrectionAedToPkrRate = 1;
                        }
                        $financialCorrectionAedToPkrDisplay = abs($financialCorrectionAedToPkrRate - round($financialCorrectionAedToPkrRate)) < 0.0001
                            ? number_format(round($financialCorrectionAedToPkrRate), 0, '.', '')
                            : rtrim(rtrim(number_format($financialCorrectionAedToPkrRate, 8, '.', ''), '0'), '.');
                        ?>
                        <label class="legacy-service-event-field legacy-service-event-field--rate financial-correction-support-field financial-correction-support-field--rate">
                            <span>Ex.Rate 1 AED->PKR</span>
                            <input type="number" name="corrected_aed_to_pkr_exchange_rate" value="<?= e($financialCorrectionAedToPkrDisplay) ?>" min="0.00000001" step="0.00000001" aria-label="Exchange rate: one AED to PKR">
                        </label>
                        <input type="hidden" name="corrected_pricing_exchange_rate" value="<?= e(number_format($financialCorrectionStoredPricingRate, 8, '.', '')) ?>">
                        <label class="legacy-service-event-field legacy-service-event-field--date financial-correction-support-field financial-correction-support-field--date"><span>Rate Date</span><input type="date" name="corrected_pricing_rate_effective_date" value="<?= e((string) ($activeService['pricingRateEffectiveDate'] ?? date('Y-m-d'))) ?>" aria-label="Corrected exchange rate date"></label>
                        <input type="hidden" name="corrected_service_charge_exchange_rate" value="<?= e(number_format((float) ($activeService['serviceChargeExchangeRate'] ?? 1), 8, '.', '')) ?>">
                        <input type="hidden" name="corrected_service_charge_rate_effective_date" value="<?= e((string) ($activeService['serviceChargeRateEffectiveDate'] ?? date('Y-m-d'))) ?>">
                    </div>
                    <div class="legacy-service-event-bar__row legacy-service-event-bar__row--financial-correction-actions">
                        <label class="legacy-service-event-field legacy-service-event-field--reason"><span>Reason</span><input type="text" name="financial_correction_reason" value="" placeholder="Supplier discount, wrong amount, sale correction..." minlength="5" maxlength="1000" required></label>
                        <button class="btn btn-sm legacy-service-event-action legacy-service-event-action--financial-correction" type="submit" <?= $showFinancialCorrectionAction ? '' : 'disabled' ?>>Save Invoice Edit</button>
                    </div>
                    <div class="legacy-service-event-note legacy-service-event-note--loss" data-financial-correction-loss-note <?= $financialCorrectionHasLoss ? '' : 'hidden' ?>>
                        Loss sale preview: <strong><?= e((string) ($activeService['currency'] ?? $invoiceCurrency) . ' ' . number_format(round($financialCorrectionLossAmount, 0), 0)) ?></strong>. Customer Total is below supplier payable, so this edit will record a loss instead of reducing <?= e($financialCorrectionCostLabel) ?> automatically.
                    </div>
                </form>
            </div>
        </div>
    </section>
    <section class="customer-picker-modal" data-service-penalty-refund-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-service-penalty-refund-close></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="service-penalty-refund-title" style="max-width:1520px;">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="service-penalty-refund-title">Edit Refund</strong>
                    <span data-refund-editor-subtitle>Correct saved cancellation values or an existing posted refund.</span>
                </div>
                <button class="btn btn-sm" type="button" data-service-penalty-refund-close>Close</button>
            </header>
            <div class="customer-picker-modal__body">
                <nav class="refund-editor-tabs" role="tablist" aria-label="Refund actions" data-refund-editor-tabs>
                    <button class="refund-editor-tab is-active" type="button" id="refund-editor-edit-tab" role="tab" aria-controls="refund-editor-edit-panel" aria-selected="true" tabindex="0" data-refund-editor-tab="edit">Edit Refund</button>
                    <button class="refund-editor-tab refund-editor-tab--reverse" type="button" id="refund-editor-reverse-tab" role="tab" aria-controls="refund-editor-reverse-panel" aria-selected="false" tabindex="-1" data-refund-editor-tab="reverse" <?= $canPostServiceEvents && $activeServiceIsCancelled && (int) ($activeService['latestCancelEventId'] ?? 0) > 0 ? '' : 'disabled' ?>>Reverse Refund</button>
                </nav>
                <div class="refund-editor-panel" id="refund-editor-edit-panel" role="tabpanel" aria-labelledby="refund-editor-edit-tab" data-refund-editor-panel="edit">
                <?php if (! $settlementSummaryVisible && ! $showRefundReverseForm): ?>
                    <div class="legacy-service-event-note">No posted settlement or refund exists yet for this service. Use <strong>Edit Booking</strong> for the main cancel / settle / refund workflow first.</div>
                <?php endif; ?>
                <form class="legacy-service-event-bar legacy-service-event-bar--settlement legacy-service-correction-bar" method="post" action="<?= e(url('/workspace/services/penalty-refund/correct')) ?>" data-service-correction-bar="settlement" data-service-correction-refund-form <?= ($showSettlementCorrectionForm || $showRefundReverseForm) ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>" data-service-correction-settlement-id>
                    <input type="hidden" name="refund_branch_id" value="<?= e((string) $workspaceBooking['branchId']) ?>" data-service-correction-refund-branch-id>
                    <input type="hidden" name="refund_currency" value="<?= e((string) ($activeService['customerRefundTruthCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency)) ?>" data-service-correction-refund-currency>
                    <input type="hidden" name="settlement_exchange_rate" value="1" data-settlement-exchange-rate>
                    <input type="hidden" name="supplier_refund_conversion_mode" value="manual_equivalent">
                    <label class="legacy-service-event-field legacy-service-event-field--refund-date"><span>Date</span><input type="date" name="correction_event_date" value="<?= e($settlementEventDateValue) ?>" aria-label="Correction date"></label>
                    <select name="settlement_currency" data-settlement-currency aria-label="Settlement currency" hidden><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                    <div class="legacy-service-event-field legacy-service-event-field--customer-penalty legacy-service-event-field--settlement-money">
                        <span data-settlement-money-label="customer_penalty">Customer Penalty</span>
                        <span class="settlement-money-control">
                            <input type="number" name="customer_penalty_amount" value="<?= e(number_format(round($settlementCustomerPenaltySourceValue, 2), 2, '.', '')) ?>" min="0" step="0.01" aria-label="Customer penalty amount">
                            <select name="customer_penalty_currency" data-settlement-field-currency="customer_penalty" aria-label="Customer penalty currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $settlementCustomerPenaltyCurrencyValue ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                        </span>
                        <input type="hidden" name="customer_penalty_exchange_rate" value="<?= e(number_format($settlementCustomerPenaltyRateValue, 8, '.', '')) ?>">
                    </div>
                    <div class="legacy-service-event-field legacy-service-event-field--expected-supplier-refund legacy-service-event-field--settlement-money">
                        <span data-settlement-money-label="expected_supplier_refund">Expected Supplier Refund</span>
                        <span class="settlement-money-control">
                            <input type="number" name="expected_supplier_refund_amount" value="<?= e(number_format(round($settlementExpectedSupplierRefundSourceValue, 2), 2, '.', '')) ?>" min="0" step="0.01" aria-label="Expected supplier refund amount">
                            <select name="expected_supplier_refund_currency" data-settlement-field-currency="expected_supplier_refund" aria-label="Expected supplier refund currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $settlementExpectedSupplierRefundCurrencyValue ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                        </span>
                        <input type="hidden" name="expected_supplier_refund_exchange_rate" value="<?= e(number_format($settlementExpectedSupplierRefundRateValue, 8, '.', '')) ?>">
                    </div>
                    <label class="legacy-service-event-field legacy-service-event-field--agency-fee-refund">
                        <span data-settlement-money-label="agency_fee_refund">Service Amount (<?= e($formatSettlementAmount($settlementAgencyFeeChargedValue)) ?>)</span>
                        <span class="settlement-money-control settlement-money-control--single">
                            <input type="number" name="agency_fee_refund_amount" value="<?= e(number_format(round($settlementAgencyFeeRefundValue, 0), 0, '.', '')) ?>" min="0" max="<?= e(number_format(round($settlementAgencyFeeChargedValue, 0), 0, '.', '')) ?>" step="1" aria-label="Service amount returned to customer">
                        </span>
                        <input type="hidden" name="agency_fee_refund_currency" value="<?= e($invoiceCurrency) ?>">
                    </label>
                    <label class="legacy-service-event-field legacy-service-event-field--calculated">
                        <span data-settlement-money-label="customer_refund_due">Remaining Customer Refund Due (<?= e($settlementCustomerRefundCurrency) ?>)</span>
                        <span class="settlement-money-control settlement-money-control--single">
                            <input type="number" value="<?= e(number_format(round($settlementCustomerRefundDueDisplayValue, 0), 0, '.', '')) ?>" readonly data-settlement-customer-refund-due>
                        </span>
                    </label>
                    <?php if ($outgoingBookingCredits !== []): ?>
                        <div class="legacy-service-event-note legacy-service-event-note--credit-transfer">
                            Original customer credit: <?= e($settlementCustomerRefundCurrency) ?> <?= e($formatMoney((float) ($customerRefundSummary['entitlement'] ?? 0))) ?>.
                            <?php foreach ($outgoingBookingCredits as $creditTransfer): ?>
                                <?= e((string) ($creditTransfer['paymentCurrency'] ?? $settlementCustomerRefundCurrency)) ?> <?= e($formatMoney((float) ($creditTransfer['paymentAmountConsumed'] ?? 0))) ?> applied to <?= e((string) ($creditTransfer['bookingReference'] ?? '')) ?> from <?= e((string) ($creditTransfer['receiptNo'] ?? '')) ?>.
                            <?php endforeach; ?>
                            Available for cash refund or later use: <?= e($settlementCustomerRefundCurrency) ?> <?= e($formatMoney($settlementCustomerRefundDueDisplayValue)) ?>. Applying credit is not a cash refund.
                        </div>
                    <?php endif; ?>
                    <div class="legacy-service-event-field legacy-service-event-field--supplier-penalty legacy-service-event-field--settlement-money">
                        <span data-settlement-money-label="supplier_penalty">Supplier Penalty</span>
                        <span class="settlement-money-control">
                            <input type="number" name="supplier_penalty_amount" value="<?= e(number_format(round($settlementSupplierPenaltySourceValue, 0), 0, '.', '')) ?>" min="0" step="1" aria-label="Calculated supplier penalty amount" readonly>
                            <select name="supplier_penalty_currency" data-settlement-field-currency="supplier_penalty" aria-label="Supplier penalty currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $settlementSupplierPenaltyCurrencyValue ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                        </span>
                        <input type="hidden" name="supplier_penalty_exchange_rate" value="<?= e(number_format($settlementSupplierPenaltyRateValue, 8, '.', '')) ?>">
                    </div>
                    <div class="legacy-service-event-note legacy-service-refund-status" data-correction-customer-refund-status <?= $customerRefundWasPosted ? 'hidden' : '' ?>>
                        <span><?= $settlementFinanciallySettled && (float) ($customerRefundSummary['entitlement'] ?? 0) <= 0
                            && (bool) ($customerRefundSummary['basis_verified'] ?? false)
                            && (float) ($activeService['latestCancelCustomerRefundBasisAmount'] ?? 0) <= 0
                            && $settlementCurrentCustomerReceivedValue <= 0
                            ? 'No customer payment is linked to this invoice. Confirm and link the payment before paying a refund.'
                            : 'No cash refund has been paid to the customer.' ?></span>
                        <button class="btn btn-sm" type="button" data-open-refund-workflow="customer">Pay Customer Refund</button>
                    </div>
                    <input type="hidden" name="customer_refund_amount" value="<?= e(number_format(round($latestCustomerRefundAmountOnlyValue, 2), 2, '.', '')) ?>">
                    <div class="legacy-service-event-field legacy-service-event-field--customer-refund legacy-service-event-field--refund-money legacy-service-correction-support-field legacy-service-correction-support-field--actual-amount legacy-service-event-field--settlement-money">
                        <span>Customer Refund</span>
                        <div class="settlement-money-control">
                            <input type="number" name="customer_refund_source_amount" value="<?= e(number_format(round((float) ($latestCustomerRefundDetail['refund_source_amount'] ?? $latestCustomerRefundAmountOnlyValue), 0), 0, '.', '')) ?>" min="0" step="1" aria-label="Actual customer refund amount in selected currency" <?= $customerRefundWasPosted ? '' : 'disabled' ?>>
                            <?php $latestCustomerRefundCurrency = (string) ($latestCustomerRefundDetail['refund_currency'] ?? $activeService['customerRefundTruthCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency); ?>
                            <select name="customer_refund_currency" aria-label="Actual customer refund currency" <?= $customerRefundWasPosted ? '' : 'disabled' ?>><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $latestCustomerRefundCurrency ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                        </div>
                    </div>
                    <label class="legacy-service-event-field legacy-service-event-field--customer-fx-rate" hidden><span>Customer FX Rate</span><input type="number" name="customer_refund_exchange_rate" value="1.00000000" min="0.00000001" step="0.00000001" aria-label="Exchange rate from booking currency to actual customer refund currency" readonly <?= $customerRefundWasPosted ? '' : 'disabled' ?>></label>
                    <input type="hidden" name="customer_refund_rate_date" value="<?= e((string) ($latestCustomerRefundDetail['refund_rate_date'] ?? '')) ?>">
                    <label class="legacy-service-event-field legacy-service-event-field--customer-method" data-correction-customer-refund-posted-field <?= $customerRefundWasPosted ? '' : 'hidden' ?>><span>Customer Method</span><select name="refund_payment_method" aria-label="Customer refund payment method" data-service-correction-refund-method <?= $customerRefundWasPosted ? '' : 'disabled' ?>>
                        <?php foreach ($refundPaymentMethodOptions as $refundMethodValue => $refundMethodLabel): ?>
                            <option value="<?= e($refundMethodValue) ?>" <?= (string) $refundMethodValue === $latestCustomerRefundMethod ? 'selected' : '' ?>><?= e($refundMethodLabel) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label class="legacy-service-event-field legacy-service-event-field--customer-account" data-service-correction-refund-treasury-row <?= $customerRefundWasPosted ? '' : 'hidden' ?>><span>Paid From</span><select name="refund_treasury_account_id" data-service-correction-refund-treasury-select data-preferred-account-id="<?= e((string) ($latestCustomerRefundDetail['treasury_account_id'] ?? '')) ?>" aria-label="Customer refund paid from account" <?= $customerRefundWasPosted ? '' : 'disabled' ?>><option value="">Select refund account</option></select></label>
                    <div class="legacy-service-event-note legacy-service-refund-status" data-correction-supplier-refund-status <?= $supplierRefundWasPosted ? 'hidden' : '' ?>>
                        <span><?= $supplierCreditAutoRecording ? e($supplierSettlementStatus) : 'Supplier credit has not been recorded yet.' ?></span>
                        <button class="btn btn-sm" type="button" data-open-refund-workflow="supplier" <?= $cancellationSupplierRefundPending && ! $supplierCreditAutoRecording ? '' : 'hidden' ?>>Record Supplier Credit</button>
                    </div>
                    <input type="hidden" name="supplier_refund_amount" value="<?= e(number_format(round($latestSupplierRefundAmountOnlyValue, 2), 2, '.', '')) ?>">
                    <div class="legacy-service-event-field legacy-service-event-field--supplier-refund legacy-service-event-field--refund-money legacy-service-correction-support-field legacy-service-correction-support-field--actual-amount legacy-service-event-field--settlement-money" data-correction-supplier-refund-source-row <?= $supplierRefundWasPosted && $latestSupplierRefundMethod !== 'supplier_credit' ? '' : 'hidden' ?>>
                        <span>Supplier Refund / Credit</span>
                        <div class="settlement-money-control">
                            <input type="number" name="supplier_refund_source_amount" value="<?= e(number_format(round($supplierPostedSourceAmount, 0), 0, '.', '')) ?>" min="0" step="1" aria-label="Actual supplier refund amount in selected currency" <?= $supplierRefundWasPosted ? '' : 'disabled' ?>>
                            <select name="supplier_refund_currency" aria-label="Actual supplier refund currency" <?= $supplierRefundWasPosted ? '' : 'disabled' ?>><?php $latestSupplierRefundCurrency = (string) ($latestSupplierRefundDetail['refund_currency'] ?? ($activeService['latestCancelExpectedSupplierRefundCurrency'] ?? ($activeService['supplierTruthCurrency'] ?? ($activeService['costCurrency'] ?? ($activeService['currency'] ?? $invoiceCurrency))))); foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $latestSupplierRefundCurrency ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                        </div>
                    </div>
                    <label class="legacy-service-event-field legacy-service-event-field--supplier-refund-equivalent legacy-service-correction-support-field" hidden><span>Actual Supplier Refund Equivalent (<?= e($invoiceCurrency) ?>)</span><input type="number" name="supplier_refund_equivalent_amount" value="" min="1" step="1" aria-label="Confirmed actual supplier refund equivalent in invoice currency" <?= $supplierRefundWasPosted ? '' : 'disabled' ?>></label>
                    <input type="hidden" name="supplier_refund_exchange_rate" value="<?= e(number_format((float) ($latestSupplierRefundDetail['refund_exchange_rate_to_booking'] ?? 1), 8, '.', '')) ?>" <?= $supplierRefundWasPosted ? '' : 'disabled' ?>>
                    <input type="hidden" name="supplier_refund_rate_date" value="<?= e((string) ($latestSupplierRefundDetail['refund_rate_date'] ?? '')) ?>">
                    <label class="legacy-service-event-field legacy-service-event-field--supplier-method" data-correction-supplier-refund-posted-field <?= $supplierRefundWasPosted && $latestSupplierRefundMethod !== 'supplier_credit' ? '' : 'hidden' ?>><span>Supplier Method</span><select name="supplier_refund_payment_method" aria-label="Supplier refund received method" data-service-correction-supplier-refund-method <?= $supplierRefundWasPosted ? '' : 'disabled' ?>>
                        <?php foreach ($supplierRefundMethodOptions as $refundMethodValue => $refundMethodLabel): ?>
                            <option value="<?= e($refundMethodValue) ?>" <?= (string) $refundMethodValue === $latestSupplierRefundMethod ? 'selected' : '' ?>><?= e($refundMethodLabel) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label class="legacy-service-event-field legacy-service-event-field--supplier-account" data-service-correction-supplier-refund-treasury-row <?= $supplierRefundWasPosted ? '' : 'hidden' ?>><span>Received In</span><select name="supplier_refund_treasury_account_id" data-service-correction-supplier-refund-treasury-select data-preferred-account-id="<?= e((string) ($latestSupplierRefundDetail['treasury_account_id'] ?? '')) ?>" aria-label="Supplier refund received in account" <?= $supplierRefundWasPosted ? '' : 'disabled' ?>><option value="">Select receiving account</option></select></label>
                    <label class="legacy-service-event-field" data-service-correction-refund-destination-row hidden><span>Customer Bank</span><input type="text" name="customer_bank_name" value="<?= e((string) ($latestCustomerRefundDetail['customer_bank_name'] ?? '')) ?>" maxlength="190" placeholder="Customer bank name" aria-label="Customer bank name"></label>
                    <label class="legacy-service-event-field" data-service-correction-refund-destination-row hidden><span>Account Title</span><input type="text" name="customer_bank_account_title" value="<?= e((string) ($latestCustomerRefundDetail['customer_bank_account_title'] ?? '')) ?>" maxlength="190" placeholder="Account title" aria-label="Customer bank account title"></label>
                    <label class="legacy-service-event-field" data-service-correction-refund-destination-row hidden><span>Account No.</span><input type="text" name="customer_bank_account_no" value="<?= e((string) ($latestCustomerRefundDetail['customer_bank_account_no'] ?? '')) ?>" maxlength="120" placeholder="Account no." aria-label="Customer bank account number"></label>
                    <label class="legacy-service-event-field" data-service-correction-refund-destination-row hidden><span>IBAN</span><input type="text" name="customer_bank_iban" value="<?= e((string) ($latestCustomerRefundDetail['customer_bank_iban'] ?? '')) ?>" maxlength="120" placeholder="IBAN" aria-label="Customer bank IBAN"></label>
                    <label class="legacy-service-event-field" data-service-correction-refund-destination-row hidden><span>Transaction ID / Ref.</span><input type="text" name="transfer_reference" value="<?= e((string) ($latestCustomerRefundDetail['transfer_reference'] ?? '')) ?>" maxlength="190" placeholder="Bank transaction ID, cheque no., or transfer reference" aria-label="Refund transaction ID or transfer reference"></label>
                    <label class="legacy-service-event-field" data-service-correction-refund-destination-row hidden><span>Charges</span><input type="number" name="refund_charges" value="<?= e(number_format((float) ($latestCustomerRefundDetail['charges'] ?? 0), 2, '.', '')) ?>" min="0" step="0.01" aria-label="Refund transfer charges"></label>
                    <label class="legacy-service-event-field legacy-service-event-field--refund-reason legacy-service-event-field--reason-wide" data-service-refund-reason><span>Reason</span><input type="text" name="correction_reason" value="<?= e($settlementReasonValue) ?>" placeholder="Why these penalty / refund values need correction" minlength="5" maxlength="1000" required data-service-correction-settlement-reason></label>
                    <button class="btn btn-sm legacy-service-event-action legacy-service-event-action--secondary" type="submit" data-service-refund-submit>Save Correction</button>
                    <?php if ($latestRefundPrintUrl !== ''): ?>
                        <a class="btn btn-sm legacy-service-event-action legacy-service-event-action--secondary legacy-service-event-action--print-refund" href="<?= e($latestRefundPrintUrl) ?>" target="_blank" rel="noopener">Print Refund</a>
                    <?php endif; ?>
                </form>
                </div>
                <div class="refund-editor-panel refund-editor-panel--reverse" id="refund-editor-reverse-panel" role="tabpanel" aria-labelledby="refund-editor-reverse-tab" data-refund-editor-panel="reverse" hidden>
                <form class="refund-complete-undo" method="post" action="<?= e(url('/workspace/services/refund/undo')) ?>" data-refund-complete-undo <?= $canPostServiceEvents && $activeServiceIsCancelled && (int) ($activeService['latestCancelEventId'] ?? 0) > 0 ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="<?= e((string) ($activeService['serviceId'] ?? 0)) ?>">
                    <input type="hidden" name="cancel_event_id" value="<?= e((string) ($activeService['latestCancelEventId'] ?? 0)) ?>">
                    <input type="hidden" name="undo_last_refund_event_id" value="<?= e((string) ($activeService['latestRefundEventId'] ?? 0)) ?>">
                    <input type="hidden" name="undo_mistake_confirmed" value="0">
                    <label class="station-field"><span>Undo Reason</span><input type="text" name="undo_reason" placeholder="Refund entered by mistake / wrong booking" minlength="5" maxlength="1000" required></label>
                    <button class="btn btn-sm" type="submit">Reverse Entire Refund</button>
                    <p class="muted-text">Restores the service, invoice, and linked balances by reversing the recorded refund and cancellation. The original entries remain in audit history.</p>
                </form>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($canPostServiceEvents && $workspaceBooking !== null): ?>
    <section class="customer-picker-modal" data-refund-recovery-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-refund-recovery-close></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="refund-recovery-title" style="max-width:1000px;">
            <header class="customer-picker-modal__header">
                <strong id="refund-recovery-title">Refund Reversal History</strong>
                <button class="btn btn-sm" type="button" data-refund-recovery-close>Close</button>
            </header>
            <div class="customer-picker-modal__body">
                <p class="muted-text">Each reversal and restoration keeps its own audit reference. Restoration stops if later transactions conflict.</p>
                <div data-refund-recovery-history></div>
                <form class="refund-complete-undo" method="post" action="<?= e(url('/workspace/services/refund/restore')) ?>" data-refund-recovery-restore hidden>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                    <input type="hidden" name="service_id" value="0">
                    <input type="hidden" name="reversal_audit_id" value="0">
                    <input type="hidden" name="restore_confirmed" value="0">
                    <label class="station-field"><span>Restore Reason</span><input type="text" name="restore_reason" placeholder="Reversal performed by mistake" minlength="5" maxlength="1000" required></label>
                    <button class="btn btn-sm" type="submit">Restore Reversed Refund</button>
                    <p class="muted-text">Restores the saved refund state using linked accounting entries. It does not record a new physical payment.</p>
                </form>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <datalist id="service-supplier-options">
        <?php foreach ($serviceSupplierOptions as $supplierOption): ?>
            <option value="<?= e((string) $supplierOption['name']) ?>">
        <?php endforeach; ?>
    </datalist>
    <section class="customer-picker-modal" data-business-source-add-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-business-source-add-close></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="business-source-add-title" style="max-width:900px;">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="business-source-add-title">Add Account</strong>
                    <p class="muted-text">Create the business-source account that brought this booking.</p>
                </div>
                <button class="btn btn-sm" type="button" data-business-source-add-close>Close</button>
            </header>
            <form class="customer-picker-modal__body" data-business-source-add-form>
                <?= \App\Helpers\Csrf::input() ?>
                <div class="station-grid station-grid--tight">
                    <label class="station-field span-3"><span>Account Name</span><input type="text" name="name" value="" maxlength="190" required data-business-source-add-name></label>
                    <label class="station-field span-2"><span>Phone</span><input type="text" name="phone" value="" maxlength="50" data-business-source-add-phone></label>
                    <label class="station-field span-3"><span>Address</span><input type="text" name="address" value="" maxlength="500" data-business-source-add-address></label>
                    <label class="station-field span-8"><span>Description</span><input type="text" name="description" value="" maxlength="4000" data-business-source-add-description></label>
                    <input type="hidden" name="is_active" value="1">
                </div>
                <div class="workspace-feedback workspace-feedback--inline" data-business-source-add-feedback hidden></div>
                <div class="modal-actions">
                    <button class="btn btn-primary btn-sm" type="submit" data-business-source-add-submit>Save Account</button>
                    <button class="btn btn-sm" type="button" data-business-source-add-close>Cancel</button>
                </div>
            </form>
        </div>
    </section>

    <section class="customer-picker-modal" data-service-supplier-add-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-service-supplier-add-close></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="service-supplier-add-title" style="max-width:1100px;">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="service-supplier-add-title">Add Supplier</strong>
                </div>
                <button class="btn btn-sm" type="button" data-service-supplier-add-close>Close</button>
            </header>
            <form class="customer-picker-modal__body" data-service-supplier-add-form>
                <?= \App\Helpers\Csrf::input() ?>
                <div class="station-form-grid station-form-grid--12">
                    <label class="station-field span-3"><span>Supplier Name</span><input type="text" name="supplier_name" value="" maxlength="190" required data-service-supplier-add-name></label>
                    <label class="station-field span-2"><span>Branch</span><select name="branch_id" data-service-supplier-add-branch><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) $branchRow['id']) ?>" <?= (int) $branchRow['id'] === (int) $workspaceBooking['branchId'] ? 'selected' : '' ?>><?= e((string) $branchRow['name']) ?></option><?php endforeach; ?></select></label>
                    <label class="station-field"><span>Currency</span><select name="default_currency" data-service-supplier-add-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $invoiceCurrency ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                    <label class="station-field span-2"><span>Supplier Type</span><select name="supplier_mode"><?php foreach ($supplierModeOptions as $modeCode => $modeLabel): ?><option value="<?= e((string) $modeCode) ?>"><?= e((string) $modeLabel) ?></option><?php endforeach; ?></select></label>
                    <label class="station-field span-4"><span>Notes</span><input type="text" name="notes" value="" maxlength="4000" placeholder="Optional"></label>
                </div>
                <div class="workspace-feedback workspace-feedback--inline" data-service-supplier-add-feedback hidden></div>
                <div class="modal-actions">
                    <button class="btn btn-primary btn-sm" type="submit" data-service-supplier-add-submit>Save Supplier</button>
                    <button class="btn btn-sm" type="button" data-service-supplier-add-close>Cancel</button>
                </div>
            </form>
        </div>
    </section>
    <datalist id="service-passenger-options">
        <?php foreach ($travelers as $travelerOption): ?>
            <?php $travelerId = (int) ($travelerOption['travelerId'] ?? 0); ?>
            <?php $travelerName = trim((string) ($travelerOption['fullName'] ?? '')); ?>
            <?php if ($travelerName !== ''): ?>
                <option value="<?= e($travelerName) ?>" data-traveler-id="<?= e((string) $travelerId) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
    </datalist>

    <div class="legacy-party-grid" data-workflow-gate="customer-stage">
        <section class="legacy-box legacy-passenger-box">
            <h2>Passengers / Family Members</h2>
            <table class="legacy-table legacy-service-table">
                <thead><tr><th>Sr.</th><th>Passenger Name</th><th>Relation</th><th>PNR</th><th>Route</th><th>Invoice Amount</th><th>Paid</th><th>Outstanding</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php foreach ($passengerSummaryRows as $index => $passengerSummaryRow): ?>
                    <tr data-service-row="true" data-service-index="<?= e((string) $index) ?>" class="<?= $index === 0 ? 'is-active' : '' ?>">
                        <td><?= e((string) ($index + 1)) ?></td>
                        <td><?= e((string) ($passengerSummaryRow['passengerName'] ?? 'Passenger')) ?></td>
                        <td><?= e((string) ($passengerSummaryRow['relation'] ?? 'Passenger')) ?></td>
                        <td><?= e((string) ($passengerSummaryRow['pnr'] ?? 'N/A')) ?></td>
                        <td><?= e((string) ($passengerSummaryRow['route'] ?? 'N/A')) ?></td>
                        <td data-passenger-summary-invoice><?= e((string) ($passengerSummaryRow['invoiceAmountDisplay'] ?? 'PKR 0')) ?></td>
                        <td data-passenger-summary-paid><?= e((string) ($passengerSummaryRow['paidDisplay'] ?? 'PKR 0')) ?></td>
                        <td data-passenger-summary-outstanding><?= e((string) ($passengerSummaryRow['outstandingDisplay'] ?? 'PKR 0')) ?></td>
                        <td><?= e((string) ($passengerSummaryRow['remarks'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </div>

    <div class="legacy-financial-grid" data-commercial-editor="active">
        <section class="legacy-fin-block legacy-fin-block--segregation">
            <h3>A) Main Segregation / Sub Segregation</h3>
            <div class="legacy-fin-fields">
                <label><span>Main Segregation</span><input type="text" value="001" readonly></label>
                <label><span>IATA Fare</span><input type="number" form="legacy-service-form" name="ticket_fare" step="1" value="<?= e((string) round((float) ($activeService['fare'] ?? 0), 0)) ?>" data-ticket-metric="fare" readonly></label>
                <label><span>Other Fare</span><input id="commercial-other-fare" type="number" form="legacy-service-form" name="other_fare" step="1" value="<?= e((string) round((float) ($activeService['otherFare'] ?? 0), 0)) ?>" data-service-metric="other_fare" readonly></label>
                <label><span>SPYI</span><input id="commercial-spyi-amount" type="number" form="legacy-service-form" name="spyi_amount" step="1" value="<?= e((string) round((float) ($activeService['spyiAmount'] ?? 0), 0)) ?>" data-service-metric="spyi_amount" readonly></label>
                <label><span>YQ</span><input id="commercial-yq-amount" type="number" form="legacy-service-form" name="yq_amount" step="1" value="<?= e((string) round((float) ($activeService['yqAmount'] ?? 0), 0)) ?>" data-service-metric="yq_amount" readonly></label>
                <label><span>VAT Input</span><input id="commercial-vat-input" type="number" form="legacy-service-form" name="vat_input" step="1" value="<?= e((string) round((float) ($activeService['vatInput'] ?? 0), 0)) ?>" data-service-metric="vat_input" readonly></label>
                <label><span>Sub Segregation</span><input type="text" value="001" readonly></label>
                <label><span>Mkt.Fare</span><input id="commercial-sale-price" type="number" form="legacy-service-form" name="sale_price" step="1" value="<?= e((string) round((float) ($activeService['salePrice'] ?? 0), 0)) ?>" data-service-metric="sale"></label>
                <label><span>Cost Curr.</span><select id="commercial-cost-currency" name="cost_currency" form="legacy-service-form" data-service-field="cost_currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['costCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                <label><span>Soto Fare</span><input id="commercial-soto-fare" type="number" form="legacy-service-form" name="soto_fare" step="1" value="<?= e((string) round((float) ($activeService['sotoFare'] ?? 0), 0)) ?>" data-service-metric="soto_fare" readonly></label>
                <label><span>AQ/YR/PK</span><input id="commercial-aqyrpk-amount" type="number" form="legacy-service-form" name="aq_yr_pk_amount" step="1" value="<?= e((string) round((float) ($activeService['aqYrPkAmount'] ?? 0), 0)) ?>" data-service-metric="aq_yr_pk_amount" readonly></label>
                <label><span>OTH.</span><input id="commercial-oth-amount" type="number" form="legacy-service-form" name="oth_amount" step="1" value="<?= e((string) round((float) ($activeService['othAmount'] ?? 0), 0)) ?>" data-service-metric="oth_amount" readonly></label>
                <label><span>Taxes</span><input id="commercial-taxes" type="number" form="legacy-service-form" name="taxes" step="1" value="<?= e((string) round((float) ($activeService['taxes'] ?? 0), 0)) ?>" data-service-metric="tax" readonly></label>
                <label><span>Fr+Tx.</span><input id="commercial-airline-payable" type="text" value="<?= e($activeServiceFrTxValue) ?>" readonly data-airline-payable-field></label>
                <input id="commercial-purchase-cost" type="hidden" form="legacy-service-form" name="purchase_cost" value="<?= e((string) ($activeService['purchaseCost'] ?? 0)) ?>" data-service-metric="cost">
                <input id="commercial-pricing-exchange-rate" type="hidden" form="legacy-service-form" name="pricing_exchange_rate" value="<?= e((string) ($activeService['pricingExchangeRate'] ?? 1)) ?>" data-service-field="pricing_exchange_rate">
                <input id="commercial-pricing-rate-effective-date" type="hidden" form="legacy-service-form" name="pricing_rate_effective_date" value="<?= e((string) ($activeService['pricingRateEffectiveDate'] ?? date('Y-m-d'))) ?>" data-service-field="pricing_rate_effective_date">
            </div>
        </section>
        <div class="legacy-fin-stack legacy-fin-stack--airline-client">
            <section class="legacy-fin-block legacy-fin-block--airline">
                <h3>B) ---AIRLINE---</h3>
                <div class="legacy-airline-fields">
                    <label><span>Comm.%</span><input type="number" value="0.00" readonly></label>
                    <label><span>Com.Amt</span><input type="number" form="legacy-service-form" name="commission" step="1" value="<?= e((string) round((float) ($activeService['commission'] ?? 0), 0)) ?>" data-service-metric="commission"></label>
                    <label><span>Extra %</span><input type="number" value="0.00" readonly></label>
                    <label><span>Ext.Com.</span><input type="number" step="0.01" value="0.00" data-airline-commission-extra></label>
                    <label><span>Com.Adj.</span><input type="number" step="0.01" value="0.00" data-airline-commission-adjustment></label>
                    <label class="legacy-airline-total"><span>Tot.Com.</span><input type="text" value="<?= e($formatMoney((float) ($activeService['commission'] ?? 0))) ?>" readonly data-airline-commission-total></label>
                </div>
            </section>
            <section class="legacy-fin-block legacy-fin-block--client legacy-fin-block--client-repaired">
                <h3>C) CLIENT SERVICE CHARGES & CLIENT DISCOUNT</h3>
                <div class="legacy-client-fields legacy-client-fields--stacked">
                    <div class="legacy-client-row">
                        <div class="legacy-client-row__label">Service Chgs %</div>
                        <div class="legacy-client-row__control"><input id="commercial-service-charge-percent" type="number" step="0.01" value="0.00" data-service-percent="service_charge"></div>
                    </div>
                    <div class="legacy-client-row legacy-client-row--amount-currency">
                        <div class="legacy-client-row__label">Serv.Amount</div>
                        <div class="legacy-client-row__control legacy-client-row__control--amount-currency">
                            <input id="commercial-service-charge" type="number" form="legacy-service-form" name="service_charge" step="1" value="<?= e((string) round((float) ($activeService['serviceCharge'] ?? 0), 0)) ?>" data-service-metric="service_charge">
                            <select id="commercial-service-charge-currency" form="legacy-service-form" name="service_charge_currency" data-service-field="service_charge_currency" aria-label="Service amount currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['serviceChargeCurrency'] ?? $activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select>
                            <input id="commercial-service-charge-exchange-rate" type="hidden" form="legacy-service-form" name="service_charge_exchange_rate" value="<?= e((string) ($activeService['serviceChargeExchangeRate'] ?? 1)) ?>" data-service-field="service_charge_exchange_rate">
                            <input id="commercial-service-charge-rate-effective-date" type="hidden" form="legacy-service-form" name="service_charge_rate_effective_date" value="<?= e((string) ($activeService['serviceChargeRateEffectiveDate'] ?? date('Y-m-d'))) ?>" data-service-field="service_charge_rate_effective_date">
                        </div>
                    </div>
                    <div class="legacy-client-row">
                        <div class="legacy-client-row__label">Disc.%</div>
                        <div class="legacy-client-row__control"><input id="commercial-discount-percent" type="number" step="0.01" value="0.00" data-service-percent="discount"></div>
                    </div>
                    <div class="legacy-client-row">
                        <div class="legacy-client-row__label">Disc.Amt.</div>
                        <div class="legacy-client-row__control"><input id="commercial-discount-amount" type="number" form="legacy-service-form" name="discount_amount" step="1" value="<?= e((string) ($activeService['discountAmount'] ?? 0)) ?>" data-service-discount></div>
                    </div>
                    <div class="legacy-client-row">
                        <div class="legacy-client-row__label legacy-vat-label">Vat %</div>
                        <div class="legacy-client-row__control"><input id="commercial-vat-percent" type="number" step="0.01" value="0.00" data-service-percent="vat"></div>
                    </div>
                    <div class="legacy-client-row">
                        <div class="legacy-client-row__label">Vat Output</div>
                        <div class="legacy-client-row__control"><input id="commercial-vat-output" type="number" form="legacy-service-form" name="vat" step="1" value="<?= e((string) ($activeService['vat'] ?? 0)) ?>" data-service-metric="vat"></div>
                    </div>
                    <div class="legacy-client-row legacy-client-row--sale-adjustment">
                        <div class="legacy-client-row__label">Sale Adj.</div>
                        <div class="legacy-client-row__control"><input id="commercial-sale-adjustment" type="number" step="0.01" value="<?= e(number_format($activeServiceManualSaleAdjustment, 2, '.', '')) ?>" data-service-sale-adjustment readonly></div>
                    </div>
                    <div class="legacy-client-row">
                        <div class="legacy-client-row__label">Final Sale Amount</div>
                        <div class="legacy-client-row__control"><input id="commercial-final-sale-price" type="number" form="legacy-service-form" name="final_sale_price" step="1" value="<?= e(number_format(round($activeServiceFinalSalePrice, 0), 0, '.', '')) ?>" data-service-final-sale data-manual-override="<?= $activeServiceHasManualFinalSaleOverride ? '1' : '0' ?>"></div>
                    </div>
                    <div class="legacy-client-row" data-loss-amount-panel <?= $activeServiceHasLoss ? '' : 'hidden' ?>>
                        <div class="legacy-client-row__label">Loss</div>
                        <div class="legacy-client-row__control">
                            <input id="commercial-loss-amount" type="number" step="1" value="<?= e(number_format($activeServiceLossDelta, 0, '.', '')) ?>" data-service-loss-amount readonly>
                        </div>
                    </div>

                    <div class="legacy-client-row legacy-client-row--reason" data-loss-reason-panel <?= $activeServiceHasLoss ? '' : 'hidden' ?>>
                        <div class="legacy-client-row__label">Loss Reason</div>
                        <div class="legacy-client-row__control">
                            <textarea form="legacy-service-form" name="loss_reason" maxlength="4000" data-service-field="lossReason" placeholder="Required when final sale is below Fr+Tx. Explain why this service is being sold below Fr+Tx." <?= $activeServiceHasLoss ? 'required' : 'disabled' ?>><?= e((string) ($activeService['lossReason'] ?? '')) ?></textarea>
                        </div>
                    </div>
                </div>
                <?php if ($showWorkspaceDebug): ?>
                <div class="legacy-client-debug" data-commercial-debug style="padding:6px 10px;font-size:11px;color:#5a5a5a;white-space:pre-wrap;">
                    Commercial live: waiting for editor binding...
                </div>
                <?php endif; ?>
            </section>
        </div>
        <section class="legacy-fin-block">
            <h3>D) Financial Summary</h3>
            <div class="legacy-fin-summary-fields">
                <label><span>Tot.Sp</span><input id="commercial-total-sp" type="text" value="<?= e($serviceSaleTotal) ?>" readonly data-total-sp-field></label>
                <label><span>Disc.Adj.%</span><input type="text" value="0.00" readonly></label>
                <label><span>K.B+Comm</span><input type="text" value="0.00" readonly></label>
                <label class="legacy-fin-summary-inline"><span>Comm. After K.B.</span><select disabled><option selected>N</option><option>Y</option></select></label>
                <label><span>K.B. Airline</span><input type="text" value="0.00" readonly></label>
                <label><span>K.B. Cust.</span><input type="text" value="0.00" readonly></label>
                <label class="legacy-fin-summary-ticket"><span>Tkt.Value</span><input id="commercial-ticket-value" class="legacy-yellow" type="text" value="<?= e($activeServiceSupplierPayableDisplay) ?>" readonly data-ticket-value-field></label>
                <label class="legacy-fin-summary-fc"><span>fC</span><select id="commercial-financial-summary-currency" disabled data-financial-summary-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $activeServiceFinancialCurrency ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                <label><span>F/c Receivable</span><input id="commercial-client-receivable" type="text" value="<?= e($clientReceivable) ?>" readonly data-client-receivable-field></label>
                <label><span>F/c Payable</span><input id="commercial-airline-payable-financial" type="text" value="<?= e($activeServiceSupplierPayableDisplay) ?>" readonly data-airline-payable-financial-field></label>
            </div>
        </section>

        <form class="legacy-payment-strip legacy-payment-strip--rail" method="post" action="<?= e(url('/workspace/payments/receipts/save')) ?>">
            <?= \App\Helpers\Csrf::input() ?>
            <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
            <input type="hidden" name="branch_id" value="<?= e((string) $workspaceBooking['branchId']) ?>">
            <input type="hidden" value="<?= e($invoiceCurrency . ' ' . number_format(round($sameCurrencyPreviousBalanceAmount, 2), 2)) ?>" data-payment-previous-balance="<?= e((string) $sameCurrencyPreviousBalanceAmount) ?>" data-payment-previous-balance-map="<?= e(json_encode($previousBalanceTotals, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}') ?>" data-payment-open-balance-map="<?= e(json_encode($customerOpenBalanceTotals, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}') ?>">
            <?php if ($receiptRecreateDraft !== null): ?>
                <div class="workspace-feedback workspace-feedback--inline" style="display:block;margin-bottom:12px;">
                    Draft loaded from voided receipt <strong><?= e((string) ($receiptRecreateDraft['receiptNo'] ?? '')) ?></strong>.
                    Review the details below and save to create a brand new receipt.
                    <a href="<?= e($receiptRecreateClearUrl) ?>" style="margin-left:8px;">Clear Draft</a>
                </div>
            <?php endif; ?>
            <div class="legacy-payment-caption">
                <strong>E) Payment Summary / Receive</strong>
            </div>
            <?php if ($activeServiceIsCancelled): ?>
                <div class="legacy-cancelled-service-banner" role="status">
                    <strong>Cancelled service</strong>
                    <span><?= e($activeServiceCancellationNotice) ?></span>
                </div>
            <?php endif; ?>
            <div class="legacy-payment-panels">
                <section class="legacy-payment-panel legacy-payment-panel--invoice">
                    <div class="legacy-payment-panel__title">CURRENT INVOICE</div>
                    <div class="legacy-payment-panel__body legacy-payment-panel__body--form">
                        <label><span>Invoice Currency</span><select id="commercial-invoice-currency" name="currency" form="legacy-service-form" data-service-field="currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === (string) ($activeService['currency'] ?? $invoiceCurrency) ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                        <label data-payment-current-invoice-row<?= $hasCurrentInvoiceAmount ? '' : ' hidden' ?>><span>Invoice Amount</span><input id="commercial-payment-current-invoice" type="number" step="1" value="<?= e(number_format(round($currentInvoiceAmountValue, 0), 0, '.', '')) ?>" data-payment-current-invoice="<?= e((string) $currentInvoiceAmountValue) ?>" data-payment-currency="<?= e($invoiceCurrency) ?>"></label>
                        <label data-payment-paid-current-invoice-row<?= $currentReceivedPersistedAmount > 0.005 ? '' : ' hidden' ?>><span>Paid on This Invoice</span><input id="commercial-payment-already-received" type="text" value="<?= e($paidOnCurrentInvoiceDisplay) ?>" data-payment-already-received data-payment-persisted-received="<?= e((string) $currentReceivedPersistedAmount) ?>" readonly></label>
                        <label data-payment-current-balance-row<?= $hasCurrentInvoiceAmount ? '' : ' hidden' ?>><span>Invoice Balance</span><input id="commercial-payment-current-balance" class="legacy-red-text" type="text" value="<?= e($currentInvoiceBalance) ?>" data-payment-current-balance data-payment-persisted-invoice-balance="<?= e((string) $effectiveCurrentInvoiceDueValue) ?>" data-payment-saved-invoice-balance="<?= e((string) $effectiveCurrentInvoiceDueValue) ?>" data-payment-balance-locked="<?= $lockCurrentInvoiceBalance ? '1' : '0' ?>" readonly></label>
                        <label class="legacy-payment-credit-row" data-payment-customer-credit-row<?= $sameCurrencyCustomerCreditAmount > 0.005 ? '' : ' hidden' ?>><span>Available Customer Credit</span><input id="commercial-payment-customer-credit" class="legacy-payment-credit-value" type="text" value="<?= e($sameCurrencyCustomerCreditDisplay) ?>" data-payment-customer-credit="<?= e((string) $sameCurrencyCustomerCreditAmount) ?>" data-payment-customer-credit-map="<?= e($customerCreditTotalsJson) ?>" readonly></label>
                    </div>
                </section>
                <section class="legacy-payment-panel legacy-payment-panel--open-balance">
                    <div class="legacy-payment-panel__title">CUSTOMER OUTSTANDING BALANCE</div>
                    <div class="legacy-payment-panel__body legacy-payment-panel__body--balances">
                        <div data-payment-previous-balances-block<?= $visibleCustomerOpenBalanceTotals !== [] ? '' : ' hidden' ?>>
                            <div data-payment-previous-balance-list>
                                <?php foreach ($visibleCustomerOpenBalanceTotals as $currencyCode => $amount): ?>
                                    <label><span><?= e((string) $currencyCode) ?></span><input class="legacy-red-text" type="text" value="<?= e((string) $currencyCode . ' ' . number_format(round((float) $amount, 2), 2)) ?>" readonly></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="legacy-payment-passenger-list" data-payment-passenger-balance-list>
                            <?php foreach ($passengerSummaryRows as $passengerSummaryIndex => $passengerSummaryRow): ?>
                                <div class="legacy-payment-passenger-item<?= $passengerSummaryIndex === 0 ? ' is-lead' : '' ?>">
                                    <div class="legacy-payment-passenger-item__top">
                                        <strong><?= e((string) ($passengerSummaryRow['passengerName'] ?? 'Passenger')) ?></strong>
                                        <span><?= e((string) ($passengerSummaryRow['relation'] ?? 'Passenger')) ?></span>
                                    </div>
                                    <div class="legacy-payment-passenger-item__meta">
                                        <span>Paid: <?= e((string) ($passengerSummaryRow['paidDisplay'] ?? 'PKR 0')) ?></span>
                                        <span>Outstanding: <?= e((string) ($passengerSummaryRow['outstandingDisplay'] ?? 'PKR 0')) ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="workspace-feedback workspace-feedback--inline" data-payment-no-previous-balance hidden style="display:none !important;" aria-hidden="true"></div>
                    </div>
                </section>
                <section class="legacy-payment-panel legacy-payment-panel--receive">
                    <div class="legacy-payment-panel__title">RECEIVE PAYMENT</div>
                    <div class="legacy-payment-panel__body legacy-payment-panel__body--form">
                        <label class="legacy-payment-panel__full-row" data-payment-receipt-scope-row><span>Collection Mode</span><select name="receipt_scope" data-payment-receipt-scope><option value="whole_invoice" selected>Whole Invoice / Auto Split</option><option value="passenger_specific">Selected Passenger Due Only</option></select></label>
                        <label class="legacy-payment-panel__full-row" data-payment-target-row hidden><span>Choose Passenger Due</span><select name="target_receivable_item_id" data-payment-target-receivable><option value="">Select passenger due</option></select></label>
                        <label><span>Payment Currency</span><select name="receipt_currency" data-payment-currency-select><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $currencyOption === $paymentCurrency ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                        <input id="commercial-payment-total-outstanding" type="hidden" value="<?= e($paymentBalance) ?>" data-payment-total-outstanding="<?= e((string) $paymentBalanceAmount) ?>" data-payment-total-due-now="<?= e((string) $effectiveCurrentInvoiceDueValue) ?>" readonly>
                        <label<?= $showCurrentInvoiceBalancePkrEquivalent ? '' : ' hidden' ?> data-payment-current-balance-pkr-row><span>PKR Equivalent of Current Balance</span><input id="commercial-payment-current-balance-pkr" type="text" value="<?= e($currentInvoiceBalancePkrEquivalent) ?>" data-payment-current-balance-pkr data-payment-pkr-rate="<?= e((string) ($currentInvoiceBalancePkrRate ?? 0)) ?>" readonly></label>
                        <label>
                            <span>Amount Receiving</span>
                            <input
                                type="number"
                                name="received_amount"
                                step="1"
                                value="<?= e($amountReceivedNow) ?>"
                                data-payment-focus="received_amount"
                                data-payment-partial-date-trigger
                            >
                        </label>
                        <label data-payment-customer-credit-apply-row>
                            <span>Available Credit from Other Bookings</span>
                            <input type="text" value="No credit available" data-payment-customer-credit-pool readonly>
                        </label>
                        <label data-payment-customer-credit-amount-row hidden>
                            <span>Use Available Credit</span>
                            <div class="legacy-payment-credit-choice">
                                <input type="checkbox" name="customer_credit_use_pool" value="1" data-payment-customer-credit-use checked>
                                <small data-payment-customer-credit-use-preview></small>
                            </div>
                            <input type="hidden" name="customer_credit_apply_amount" value="0" data-payment-customer-credit-amount>
                        </label>
                        <label data-payment-advance-row>
                            <span>Customer Advance</span>
                            <select name="advance_receipt_id" data-payment-advance-select>
                                <option value="">No advance available</option>
                            </select>
                        </label>
                        <label data-payment-advance-amount-row hidden>
                            <span>Advance Used</span>
                            <input type="number" name="advance_apply_amount" step="1" value="0" data-payment-advance-amount>
                        </label>
                        <label data-payment-due-row>
                            <span>Due Date</span>
                            <input
                                type="date"
                                name="due_date"
                                value="<?= e($invoiceDueDate) ?>"
                                autocomplete="off"
                                data-payment-due-date
                                data-payment-due-picker
                            >
                        </label>
                        <label data-payment-return-row hidden><span>Return Amount</span><input id="commercial-payment-return-amount" class="legacy-red-text" type="text" value="PKR 0" readonly data-payment-return-amount></label>
                        <label><span>Payment Method</span><select name="payment_method"><?php foreach ($paymentMethodOptions as $paymentMethodValue => $paymentMethodLabel): ?><option value="<?= e((string) $paymentMethodValue) ?>" <?= $receiptDraftMethod === (string) $paymentMethodValue ? 'selected' : '' ?>><?= e((string) $paymentMethodLabel) ?></option><?php endforeach; ?></select></label>
                        <input type="hidden" name="account_balance_mode" value="" data-payment-account-balance-mode>
                        <input type="hidden" name="account_balance_business_source_id" value="<?= e((string) ($workspaceBooking['businessSourceId'] ?? 0)) ?>" data-payment-account-balance-business-source>
                        <label data-payment-account-balance-row hidden>
                            <span>Account Balance</span>
                            <select name="account_balance_source_currency" data-payment-account-balance-select>
                                <option value="">No account balance</option>
                            </select>
                        </label>
                        <label data-payment-account-balance-rate-row hidden>
                            <span>FX Rate</span>
                            <input type="number" name="account_balance_exchange_rate" step="0.00000001" min="0.00000001" value="" placeholder="1 source = ? invoice currency" data-payment-account-balance-rate>
                        </label>
                        <label data-direct-supplier-payment-row hidden>
                            <span>Supplier Payable</span>
                            <input type="hidden" name="direct_supplier_service_line_reference" value="" data-direct-supplier-service-line-reference>
                            <input type="hidden" name="direct_supplier_id" value="" data-direct-supplier-id>
                            <select name="direct_supplier_obligation_id" data-direct-supplier-obligation-select hidden>
                                <option value="">Select supplier payable</option>
                                <?php foreach (($supplierFoundation['openObligations'] ?? []) as $directSupplierObligation): ?>
                                    <?php
                                        $directSupplierBalance = round((float) ($directSupplierObligation['balanceDueAmount'] ?? $directSupplierObligation['netPayableAmount'] ?? 0), 2);
                                        $directSupplierCurrency = (string) ($directSupplierObligation['currency'] ?? '');
                                        $directSupplierLabel = trim((string) ($directSupplierObligation['supplier'] ?? $directSupplierObligation['supplier_name'] ?? 'Supplier'));
                                        $directSupplierService = trim((string) ($directSupplierObligation['serviceLineReference'] ?? $directSupplierObligation['service_line_reference'] ?? ''));
                                        $directSupplierOptionText = trim($directSupplierLabel . ($directSupplierService !== '' ? ' / ' . $directSupplierService : '') . ' / ' . $directSupplierCurrency . ' ' . number_format($directSupplierBalance, 0));
                                    ?>
                                    <option value="<?= e((string) ($directSupplierObligation['id'] ?? 0)) ?>" data-currency="<?= e($directSupplierCurrency) ?>" data-balance="<?= e((string) $directSupplierBalance) ?>"><?= e($directSupplierOptionText) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="station-command-buttons station-command-buttons--start" style="justify-content:flex-start;">
                                <button class="btn btn-sm" type="button" data-customer-paid-supplier-open>Select Supplier Payable</button>
                                <span class="muted-text" data-customer-paid-supplier-summary>No supplier payable selected.</span>
                            </div>
                        </label>
                        <label data-payment-treasury-row hidden>
                            <span data-payment-treasury-label>Cash / Bank Account</span>
                            <select name="treasury_account_id" data-payment-treasury-select data-initial-value="<?= e((string) $receiptDraftTreasuryAccountId) ?>">
                                <option value="">Select account</option>
                            </select>
                        </label>
                    </div>
                </section>
                <section class="legacy-payment-panel legacy-payment-panel--actions">
                    <div class="legacy-payment-panel__title">ACTIONS</div>
                    <div class="legacy-payment-panel__body legacy-payment-panel__body--actions">
                        <div class="legacy-payment-actions">
                            <div class="legacy-payment-actions__row legacy-payment-actions__row--primary">
                                <button class="btn btn-primary btn-sm legacy-payment-primary" type="button" name="receipt_action" value="save" data-payment-submit-action="save" data-payment-action="save-payment">Save Payment</button>
                                <button class="btn btn-success btn-sm legacy-payment-receipt" type="button" data-payment-action="print-receipt" data-payment-print-url="<?= e($latestReceiptUrl) ?>" data-payment-print-target-key="<?= e($latestPrintTargetKey) ?>" data-payment-latest-receipt-id="<?= e((string) $latestReceiptId) ?>">Print Receipt</button>
                            </div>
                            <div class="legacy-payment-actions__row">
                                <button class="btn btn-sm" type="button" data-workspace-action="payment-history" data-workflow-control="payment-history" data-payment-action="payment-history">Payment History</button>
                                <a class="btn btn-sm" href="<?= e($ledgerUrl) ?>" <?= $workspaceBooking['id'] > 0 ? 'target="_blank" rel="noopener"' : '' ?> data-payment-action="customer-ledger" data-customer-ledger-link>View Customer Ledger</a>
                            </div>
                            <div class="legacy-payment-actions__row">
                                <button class="btn btn-sm" type="button" data-workspace-action="add-service" data-workflow-control="add-service" <?= $hasActiveServices ? '' : 'disabled' ?>>Add Service</button>
                                <button class="btn btn-sm" type="button" data-payment-exchange-settlement data-payment-action="exchange-settlement">Exchange Settlement</button>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
            <input type="hidden" value="0" data-quick-receive-input>
            <input type="hidden" name="receipt_date" value="<?= e($receiptDraftDate) ?>">
            <input type="hidden" name="reference_number" value="<?= e($receiptDraftReferenceNumber) ?>">
            <input type="hidden" name="bank_card_detail" value="<?= e($receiptDraftBankCardDetail) ?>">
            <input type="hidden" name="charges_amount" value="0">
            <input type="hidden" name="receipt_status" value="received">
            <input type="hidden" name="exchange_rate_to_booking" value="">
            <input type="hidden" name="receipt_remarks" value="<?= e($receiptDraftRemarks) ?>">
            <input type="hidden" name="settlement_mode" value="normal" data-payment-settlement-mode>
            <input type="hidden" name="settlement_target_receivable_id" value="" data-payment-settlement-target-id>
            <input type="hidden" name="settlement_target_currency" value="" data-payment-settlement-target-currency>
            <input type="hidden" name="settlement_target_receivable_amount" value="" data-payment-settlement-target-receivable-amount>
            <input type="hidden" name="settlement_target_payment_amount" value="" data-payment-settlement-target-payment-amount>
            <input type="hidden" name="settlement_rate_from_currency" value="" data-payment-settlement-rate-from>
            <input type="hidden" name="settlement_rate_to_currency" value="" data-payment-settlement-rate-to>
            <input type="hidden" name="settlement_exchange_rate" value="" data-payment-settlement-rate>
            <input type="hidden" name="settlement_exchange_rate_effective_date" value="<?= e(date('Y-m-d')) ?>" data-payment-settlement-rate-date>
    <section class="customer-picker-modal customer-picker-modal--child" data-payment-detail-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-payment-detail-close></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="payment-detail-title" style="max-width:620px;">
            <header class="customer-picker-modal__header">
                <h3 id="payment-detail-title">Payment Details</h3>
                <button type="button" class="customer-picker-modal__close" data-payment-detail-close>&times;</button>
            </header>
            <div class="customer-picker-modal__body">
                <p class="muted-text" data-payment-detail-method-label>Record reference details for this non-cash payment.</p>
                <div class="legacy-modal-grid">
                    <label class="span-2">
                        <span>Reference / Transaction No.</span>
                        <input type="text" maxlength="100" data-payment-detail-reference placeholder="Transaction ID, slip no., approval code">
                    </label>
                    <label class="span-2">
                        <span>Bank / Channel / Card Detail</span>
                        <input type="text" maxlength="190" data-payment-detail-bank-card placeholder="Bank name, channel, POS, last 4 digits">
                    </label>
                    <label>
                        <span>Charges</span>
                        <input type="number" step="1" min="0" value="0" data-payment-detail-charges>
                    </label>
                    <label class="span-2">
                        <span>Remarks</span>
                        <input type="text" maxlength="4000" data-payment-detail-remarks placeholder="Optional note">
                    </label>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-primary btn-sm" data-payment-detail-apply>Save</button>
                    <button type="button" class="btn btn-sm" data-payment-detail-close>Cancel</button>
                </div>
            </div>
        </div>
    </section>
    <section class="customer-picker-modal customer-picker-modal--child financial-finder-modal financial-finder-modal--supplier" data-customer-paid-supplier-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-customer-paid-supplier-close></div>
        <div class="customer-picker-modal__dialog financial-finder-dialog financial-finder-dialog--wide" role="dialog" aria-modal="true" aria-labelledby="customer-paid-supplier-title">
            <header class="customer-picker-modal__header financial-finder-header">
                <div>
                    <strong id="customer-paid-supplier-title">Paid Supplier</strong>
                </div>
                <div class="customer-picker-modal__actions">
                    <button class="btn btn-sm" type="button" data-customer-paid-supplier-close>Close</button>
                </div>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <div class="station-form-grid station-form-grid--6 station-form-grid--inline financial-finder-toolbar financial-finder-toolbar--supplier">
                    <label class="station-field span-3"><span>Search Supplier / Booking</span><input type="text" value="" placeholder="Supplier / booking / passenger / line" data-customer-paid-supplier-search></label>
                    <label class="station-field"><span>Payment Amount</span><input type="text" value="PKR 0" readonly data-customer-paid-supplier-amount></label>
                    <label class="station-field span-2"><span>Selected Customer Due</span><input type="text" value="Current invoice / auto split" readonly data-customer-paid-supplier-customer-due></label>
                </div>
                <div class="workspace-feedback workspace-feedback--inline" data-customer-paid-supplier-feedback hidden></div>
                <article class="financial-finder-card">
                    <h3>Suppliers In This Branch</h3>
                    <table class="legacy-table">
                        <thead><tr><th>Supplier</th><th>Booking / Invoice</th><th>Passenger</th><th>Service</th><th>Due Date</th><th>Currency</th><th>Outstanding</th><th>Action</th></tr></thead>
                        <tbody data-customer-paid-supplier-results-body>
                            <tr><td colspan="8" class="empty-cell">Select Paid Supplier to load suppliers in this branch and currency.</td></tr>
                        </tbody>
                    </table>
                </article>
                <div class="station-form-grid station-form-grid--4 top-gap">
                    <label class="station-field"><span>Reference / Transaction No.</span><input type="text" maxlength="100" data-customer-paid-supplier-reference></label>
                    <label class="station-field span-2"><span>Bank / Transfer Detail</span><input type="text" maxlength="190" data-customer-paid-supplier-bank-detail placeholder="Bank name, transfer slip, transaction detail"></label>
                    <label class="station-field"><span>Charges</span><input type="number" step="1" min="0" value="0" data-customer-paid-supplier-charges></label>
                    <label class="station-field span-4"><span>Remarks</span><input type="text" maxlength="4000" data-customer-paid-supplier-remarks placeholder="Optional note for supplier direct settlement"></label>
                </div>
                <div class="station-command-buttons station-command-buttons--end top-gap">
                    <button class="btn btn-primary btn-sm" type="button" data-customer-paid-supplier-apply>Save</button>
                </div>
            </div>
        </div>
    </section>
        </form>
    </div>

    <div class="legacy-highlight-strip">
        <div class="legacy-highlight legacy-highlight--red"><span>Airline Payable</span><strong id="commercial-airline-payable-summary" data-airline-payable-summary><?= e($airlinePayable) ?></strong></div>
        <div class="legacy-highlight legacy-highlight--red"><span>Receivable (Client)</span><strong id="commercial-client-receivable-summary" data-client-receivable-summary><?= e($clientReceivable) ?></strong></div>
        <div class="legacy-highlight legacy-highlight--orange"><span>Other Payable</span><strong id="commercial-other-payable-summary" data-other-payable-summary><?= e($otherPayable) ?></strong></div>
        <div class="legacy-highlight legacy-highlight--pink"><span>Profit/Loss</span><strong id="commercial-service-profit" data-service-profit><?= e($profitLoss) ?></strong></div>
    </div>

    <div class="legacy-totals-strip">
        <label><span>K.B</span><input type="text" value="0.00" readonly></label>
        <label><span>Comm.</span><input type="text" value="<?= e($formatCurrencyTotals($sumByCurrency($activePersistedServiceLines, 'currency', static fn (array $row): float => (float) ($row['commission'] ?? 0)))) ?>" readonly></label>
        <label><span>Profit/Loss</span><input id="commercial-bottom-profit" type="text" value="<?= e($profitLoss) ?>" readonly></label>
        <label><span>Total Fare</span><input id="commercial-bottom-fare" type="text" value="<?= e($basicFareTotal) ?>" readonly></label>
        <label><span>Total Taxes</span><input id="commercial-bottom-taxes" type="text" value="<?= e($taxTotal) ?>" readonly></label>
        <label><span>Total Other</span><input id="commercial-bottom-other" type="text" value="<?= e($otherTotal) ?>" readonly></label>
        <label><span>Total S.P</span><input id="commercial-bottom-sp" type="text" value="<?= e($serviceSaleTotal) ?>" readonly></label>
        <label><span>Total Rcvable</span><input id="commercial-bottom-receivable" class="legacy-red-value" type="text" value="<?= e($clientReceivable) ?>" readonly></label>
        <label><span>Total Payable</span><input id="commercial-bottom-payable" type="text" value="<?= e($airlinePayable) ?>" readonly></label>
    </div>

    <div id="dock-panel-reminders" class="legacy-reminders-shell" role="region" aria-labelledby="workspace-reminders-title">
        <section class="legacy-payment-panel legacy-reminders-panel">
            <h2 class="legacy-payment-panel__title" id="workspace-reminders-title">Reminders</h2>
            <div class="legacy-payment-panel__body legacy-reminders-panel__body">
                <div class="legacy-reminder-counts" data-reminder-summary>
                    <div class="legacy-reminder-chip">
                        <span>Total</span>
                        <strong><?= e((string) ($reminderCounts['open'] + $reminderCounts['due'] + $reminderCounts['completed'] + $reminderCounts['dismissed'])) ?></strong>
                    </div>
                    <div class="legacy-reminder-chip legacy-reminder-chip--due">
                        <span>Due</span>
                        <strong><?= e((string) ($reminderCounts['due'] ?? 0)) ?></strong>
                    </div>
                    <div class="legacy-reminder-chip legacy-reminder-chip--overdue">
                        <span>Overdue</span>
                        <strong><?= e((string) ($reminderCounts['overdue'] ?? 0)) ?></strong>
                    </div>
                    <div class="legacy-reminder-chip">
                        <span>Upcoming</span>
                        <strong><?= e((string) ($reminderCounts['upcoming'] ?? 0)) ?></strong>
                    </div>
                    <div class="legacy-reminder-chip">
                        <span>Receivable Alerts</span>
                        <strong data-receivable-alert-count-total><?= e((string) ($activeReceivableAlertCounts['total'] ?? 0)) ?></strong>
                    </div>
                </div>

                <?php if (! $remindersReady): ?>
                    <p class="legacy-reminders-panel__notice">Save the booking to add a reminder.</p>
                <?php endif; ?>
                <form
                    method="post"
                    action="<?= e(url('/workspace/reminders/save')) ?>"
                    class="legacy-reminder-form<?= $remindersReady ? '' : ' legacy-reminder-form--disabled' ?>"
                    data-reminder-form
                    aria-disabled="<?= $remindersReady ? 'false' : 'true' ?>"
                >
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                    <input type="hidden" name="reminder_id" value="<?= e((string) ($editingReminderForm['id'] ?? 0)) ?>">

                    <label>
                        <span>Reminder Type</span>
                        <select name="reminder_type" <?= $remindersReady ? '' : 'disabled' ?>>
                            <?php foreach ($reminderTypeOptions as $typeCode => $typeLabel): ?>
                                <option value="<?= e((string) $typeCode) ?>" <?= (string) ($editingReminderForm['type'] ?? 'custom_manual') === (string) $typeCode ? 'selected' : '' ?>><?= e((string) $typeLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        <span>Linked To</span>
                        <select name="linked_target" <?= $remindersReady ? '' : 'disabled' ?>>
                            <?php if ($reminderLinkTargets === []): ?>
                                <option value="<?= e('booking:' . (int) ($workspaceBooking['id'] ?? 0)) ?>">Booking File</option>
                            <?php else: ?>
                                <?php foreach ($reminderLinkTargets as $target): ?>
                                    <option value="<?= e((string) ($target['value'] ?? '')) ?>" <?= (string) ($editingReminderForm['linkedTarget'] ?? '') === (string) ($target['value'] ?? '') ? 'selected' : '' ?>><?= e((string) ($target['label'] ?? 'Booking File')) ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </label>

                    <label>
                        <span>Due</span>
                        <input type="datetime-local" name="due_at" value="<?= e((string) ($editingReminderForm['dueAt'] ?? '')) ?>" <?= $remindersReady ? '' : 'disabled' ?>>
                    </label>

                    <label>
                        <span>Channel</span>
                        <select name="channel" <?= $remindersReady ? '' : 'disabled' ?>>
                            <?php foreach ($reminderChannels as $channel): ?>
                                <option value="<?= e((string) $channel) ?>" <?= (string) ($editingReminderForm['channel'] ?? 'Call') === (string) $channel ? 'selected' : '' ?>><?= e((string) $channel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="legacy-reminder-form__wide">
                        <span>Task</span>
                        <input type="text" name="title" maxlength="190" value="<?= e((string) ($editingReminderForm['title'] ?? '')) ?>" placeholder="Passport follow-up / supplier call / payment reminder" data-reminder-focus="task" <?= $remindersReady ? '' : 'disabled' ?>>
                    </label>

                    <label>
                        <span>Owner</span>
                        <input type="text" name="owner_label" maxlength="120" value="<?= e((string) ($editingReminderForm['owner'] ?? '')) ?>" placeholder="Operations Desk" <?= $remindersReady ? '' : 'disabled' ?>>
                    </label>

                    <label>
                        <span>Priority</span>
                        <select name="priority" <?= $remindersReady ? '' : 'disabled' ?>>
                            <option value="normal" <?= (string) ($editingReminderForm['priority'] ?? 'normal') === 'normal' ? 'selected' : '' ?>>Normal</option>
                            <option value="high" <?= (string) ($editingReminderForm['priority'] ?? 'normal') === 'high' ? 'selected' : '' ?>>High</option>
                        </select>
                    </label>

                    <label class="legacy-reminder-form__wide legacy-reminder-form__notes">
                        <span>Notes</span>
                        <input type="text" name="reminder_note" maxlength="4000" value="<?= e((string) ($editingReminderForm['note'] ?? '')) ?>" placeholder="Optional follow-up note" <?= $remindersReady ? '' : 'disabled' ?>>
                    </label>

                    <div class="legacy-reminder-form__actions">
                        <button class="btn btn-primary btn-sm" type="submit" <?= $remindersReady ? '' : 'disabled' ?>><?= (int) ($editingReminderForm['id'] ?? 0) > 0 ? 'Update Reminder' : 'Save Reminder' ?></button>
                        <?php if ((int) ($editingReminderForm['id'] ?? 0) > 0): ?>
                            <a class="btn btn-sm" href="<?= e($reminderEditResetUrl) ?>">Cancel Edit</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </section>

        <section class="legacy-payment-panel legacy-reminders-panel legacy-reminders-panel--register">
            <h3 class="legacy-payment-panel__title" id="workspace-open-reminders-title">OPEN REMINDERS</h3>
            <div class="legacy-payment-panel__body legacy-reminders-panel__body" tabindex="0" role="region" aria-labelledby="workspace-open-reminders-title">
                <table class="legacy-table legacy-reminders-table" data-reminder-table>
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Task</th>
                            <th>Linked To</th>
                            <th>Due</th>
                            <th>Channel</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($openReminderRows === []): ?>
                            <tr><td colspan="7" class="empty-cell">No open reminders linked to this booking right now.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($openReminderRows as $reminderRow): ?>
                            <?php
                            $reminderStatusKey = (string) ($reminderRow['statusKey'] ?? 'open');
                            $canTransitionReminder = in_array($reminderStatusKey, ['open', 'due'], true);
                            $reminderDueAt = strtotime((string) ($reminderRow['dueAtRaw'] ?? ''));
                            $reminderIsOverdue = $reminderDueAt !== false && $reminderDueAt <= time();
                            $reminderEditUrl = url('/workspace?booking_id=' . (int) ($workspaceBooking['id'] ?? 0) . '&reminder_edit=' . (int) ($reminderRow['id'] ?? 0) . '#dock-panel-reminders');
                            ?>
                            <tr>
                                <td>
                                    <?= e((string) ($reminderRow['type'] ?? 'Reminder')) ?>
                                    <?php if (!empty($reminderRow['isSystemGenerated'])): ?>
                                        <br><small>System</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= e((string) ($reminderRow['title'] ?? '')) ?></strong>
                                    <?php if (($reminderRow['priority'] ?? '') === 'High'): ?>
                                        <span class="legacy-reminder-status legacy-reminder-status--due">High priority</span>
                                    <?php endif; ?>
                                    <?php if (trim((string) ($reminderRow['note'] ?? '')) !== ''): ?>
                                        <br><small><?= e((string) ($reminderRow['note'] ?? '')) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) ($reminderRow['linkedTo'] ?? 'Booking File')) ?></td>
                                <td>
                                    <?= e((string) ($reminderRow['dueAt'] ?? '')) ?>
                                    <?php if ($reminderIsOverdue): ?>
                                        <br><span class="legacy-reminder-status legacy-reminder-status--overdue">Overdue</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) ($reminderRow['channel'] ?? '')) ?></td>
                                <td><span class="legacy-reminder-status<?= $reminderStatusKey === 'due' ? ' legacy-reminder-status--due' : '' ?>"><?= e((string) ($reminderRow['status'] ?? 'Open')) ?></span></td>
                                <td>
                                    <div class="legacy-reminder-actions">
                                        <?php if (empty($reminderRow['isSystemGenerated'])): ?>
                                            <a class="btn btn-sm" href="<?= e($reminderEditUrl) ?>">Edit</a>
                                        <?php endif; ?>
                                        <?php if ($canTransitionReminder): ?>
                                            <form method="post" action="<?= e(url('/workspace/reminders/complete')) ?>">
                                                <?= \App\Helpers\Csrf::input() ?>
                                                <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                                                <input type="hidden" name="reminder_id" value="<?= e((string) ($reminderRow['id'] ?? 0)) ?>">
                                                <button class="btn btn-sm legacy-reminder-actions__complete" type="submit">Complete</button>
                                            </form>
                                            <form method="post" action="<?= e(url('/workspace/reminders/dismiss')) ?>">
                                                <?= \App\Helpers\Csrf::input() ?>
                                                <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                                                <input type="hidden" name="reminder_id" value="<?= e((string) ($reminderRow['id'] ?? 0)) ?>">
                                                <button class="btn btn-danger btn-sm" type="submit">Dismiss</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="muted-text">Closed</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="legacy-payment-panel legacy-reminders-panel legacy-reminders-panel--alerts">
            <h3 class="legacy-payment-panel__title" id="workspace-receivable-alerts-title">RECEIVABLE ALERTS</h3>
            <div class="legacy-payment-panel__body legacy-reminders-panel__body">
                <div
                    class="legacy-receivable-alerts"
                    data-receivable-alerts
                    data-default-scope="<?= e($defaultReceivableAlertScope) ?>"
                    data-counts-customer="<?= e(json_encode($receivableAlertCountsByScope['customer'] ?? ['total' => 0, 'overdue' => 0, 'dueToday' => 0, 'pending' => 0, 'missingDueDate' => 0], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}') ?>"
                    data-counts-booking="<?= e(json_encode($receivableAlertCountsByScope['booking'] ?? ['total' => 0, 'overdue' => 0, 'dueToday' => 0, 'pending' => 0, 'missingDueDate' => 0], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}') ?>"
                >
                    <div class="legacy-receivable-alerts__toolbar">
                        <div class="legacy-receivable-alerts__scope" role="group" aria-label="Receivable alert scope">
                            <?php foreach ($receivableAlertScopeLabels as $scopeKey => $scopeLabel): ?>
                                <button
                                    class="legacy-scope-toggle<?= $defaultReceivableAlertScope === $scopeKey ? ' is-active' : '' ?>"
                                    type="button"
                                    data-receivable-alert-scope-toggle
                                    data-scope="<?= e($scopeKey) ?>"
                                    aria-pressed="<?= $defaultReceivableAlertScope === $scopeKey ? 'true' : 'false' ?>"
                                ><?= e($scopeLabel) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <div class="legacy-reminders-table-wrap" tabindex="0" role="region" aria-labelledby="workspace-receivable-alerts-title">
                <table class="legacy-table legacy-reminders-table" data-receivable-alert-table>
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>Booking</th>
                            <th>Passenger</th>
                            <th>Branch</th>
                            <th>Outstanding</th>
                            <th>Due Date</th>
                            <th>Service</th>
                            <th>Open</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($receivableAlertRows === []): ?>
                            <tr data-receivable-alert-empty-row><td colspan="8" class="empty-cell">No receivable alerts right now.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($receivableAlertRowsByScope as $scopeKey => $scopeRows): ?>
                            <?php foreach ($scopeRows as $alertRow): ?>
                            <tr
                                data-receivable-alert-row
                                data-receivable-alert-scope="<?= e($scopeKey) ?>"
                                class="<?= ! empty($alertRow['isCurrentBooking']) ? 'legacy-reminders-table__row--current-booking' : '' ?>"
                                <?= $defaultReceivableAlertScope === $scopeKey ? '' : 'hidden' ?>
                            >
                                <td><?= e((string) ($alertRow['category'] ?? 'Pending')) ?><br><small><?= e((string) ($alertRow['daysLabel'] ?? '')) ?></small></td>
                                <td>
                                    <?= e((string) ($alertRow['bookingReference'] ?? '')) ?>
                                    <?php if (! empty($alertRow['isCurrentBooking'])): ?>
                                        <br><small class="legacy-reminders-table__row-flag">Current Booking</small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) ($alertRow['customerName'] ?? '')) ?></td>
                                <td><?= e((string) ($alertRow['branchName'] ?? '')) ?></td>
                                <td><?= e((string) ($alertRow['currency'] ?? 'PKR') . ' ' . $formatMoney((float) ($alertRow['outstandingAmount'] ?? 0))) ?></td>
                                <td><?= e((string) (($alertRow['dueDate'] ?? '') !== '' ? $alertRow['dueDate'] : '-')) ?></td>
                                <td><?= e((string) (($alertRow['serviceSummary'] ?? '') !== '' ? $alertRow['serviceSummary'] : '-')) ?></td>
                                <td><a class="btn btn-sm" href="<?= e((string) ($alertRow['openUrl'] ?? '#')) ?>">Open</a></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                </div>
            </div>
        </section>

        <section class="legacy-payment-panel legacy-reminders-panel legacy-reminders-panel--closed">
            <h3 class="legacy-payment-panel__title" id="workspace-closed-reminders-title">CLOSED REMINDERS</h3>
            <div class="legacy-payment-panel__body legacy-reminders-panel__body" tabindex="0" role="region" aria-labelledby="workspace-closed-reminders-title">
                <table class="legacy-table legacy-reminders-table" data-reminder-closed-table>
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Task</th>
                            <th>Linked To</th>
                            <th>Due</th>
                            <th>Channel</th>
                            <th>Status</th>
                            <th>Closed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($closedReminderRows === []): ?>
                            <tr><td colspan="7" class="empty-cell">No completed or dismissed reminders yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($closedReminderRows as $reminderRow): ?>
                            <tr>
                                <td>
                                    <?= e((string) ($reminderRow['type'] ?? 'Reminder')) ?>
                                    <?php if (!empty($reminderRow['isSystemGenerated'])): ?>
                                        <br><small>System</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= e((string) ($reminderRow['title'] ?? '')) ?>
                                    <?php if (trim((string) ($reminderRow['note'] ?? '')) !== ''): ?>
                                        <br><small><?= e((string) ($reminderRow['note'] ?? '')) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) ($reminderRow['linkedTo'] ?? 'Booking File')) ?></td>
                                <td><?= e((string) ($reminderRow['dueAt'] ?? '')) ?></td>
                                <td><?= e((string) ($reminderRow['channel'] ?? '')) ?></td>
                                <td><span class="legacy-reminder-status<?= ($reminderRow['statusKey'] ?? '') === 'completed' ? ' legacy-reminder-status--complete' : '' ?>"><?= e((string) ($reminderRow['status'] ?? 'Closed')) ?></span></td>
                                <td><span class="muted-text">Closed</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div id="dock-panel-documents" class="legacy-documents-shell" role="region" aria-labelledby="workspace-documents-title">
        <section class="legacy-payment-panel legacy-documents-panel">
            <h2 class="legacy-payment-panel__title" id="workspace-documents-title">Documents</h2>
            <div class="legacy-payment-panel__body legacy-documents-panel__body">
                <?php if (! $documentsReady): ?>
                    <p class="legacy-documents-panel__notice">Save the booking to upload documents.</p>
                <?php endif; ?>
                <form
                    method="post"
                    action="<?= e(url('/workspace/documents/upload')) ?>"
                    enctype="multipart/form-data"
                    class="legacy-documents-form<?= $documentsReady ? '' : ' legacy-documents-form--disabled' ?>"
                    data-documents-upload-form
                    aria-disabled="<?= $documentsReady ? 'false' : 'true' ?>"
                >
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">

                    <label>
                        <span>Document Type</span>
                        <select name="document_type" required data-document-type-select <?= $documentsReady ? '' : 'disabled' ?>>
                            <?php foreach ($documentTypeOptions as $typeCode => $typeLabel): ?>
                                <option value="<?= e((string) $typeCode) ?>"><?= e((string) $typeLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="legacy-documents-form__linked">
                        <span>Linked To</span>
                        <select name="linked_target" data-document-target-select <?= $documentsReady ? '' : 'disabled' ?>>
                            <?php if ($documentLinkTargets === []): ?>
                                <option value="<?= e('booking:' . (int) ($workspaceBooking['id'] ?? 0)) ?>">Booking File</option>
                            <?php else: ?>
                                <?php foreach ($documentLinkTargets as $target): ?>
                                    <option value="<?= e((string) ($target['value'] ?? '')) ?>"><?= e((string) ($target['label'] ?? 'Booking File')) ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </label>

                    <label class="legacy-documents-form__wide">
                        <span>Document Title</span>
                        <input type="text" name="document_title" maxlength="190" required placeholder="Passport front scan / visa page / ticket copy" <?= $documentsReady ? '' : 'disabled' ?>>
                    </label>

                    <label>
                        <span>Replace Existing</span>
                        <select name="replace_document_id" <?= $documentsReady ? '' : 'disabled' ?>>
                            <option value="0">Add as new document</option>
                            <?php foreach ($replaceableDocuments as $replaceableDocument): ?>
                                <option value="<?= e((string) ($replaceableDocument['id'] ?? 0)) ?>">
                                    <?= e((string) (($replaceableDocument['title'] ?? 'Document') . ' / ' . ($documentTypeOptions[(string) ($replaceableDocument['document_type'] ?? '')] ?? ucwords(str_replace('_', ' ', (string) ($replaceableDocument['document_type'] ?? 'Document')))))) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="legacy-documents-form__file">
                        <span><span id="workspace-document-file-label">Choose File</span> <small id="workspace-document-file-types">PDF, JPG, PNG, WebP</small></span>
                        <input type="file" name="document_file" accept=".pdf,.jpg,.jpeg,.png,.webp" aria-labelledby="workspace-document-file-label" aria-describedby="workspace-document-file-types" required data-document-file-input <?= $documentsReady ? '' : 'disabled' ?>>
                    </label>

                    <label class="legacy-documents-form__wide legacy-documents-form__notes">
                        <span>Notes</span>
                        <input type="text" name="document_note" maxlength="4000" placeholder="Optional note about this file" <?= $documentsReady ? '' : 'disabled' ?>>
                    </label>

                    <div class="workspace-feedback workspace-feedback--inline legacy-documents-form__feedback" data-document-upload-feedback hidden></div>

                    <div class="legacy-documents-form__actions legacy-documents-form__upload-action">
                        <button class="btn btn-primary btn-sm" type="submit" <?= $documentsReady ? '' : 'disabled' ?>>Upload Document</button>
                    </div>
                </form>
                <script id="workspace-document-target-map" type="application/json"><?= json_encode($documentTargetOptionsByType, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
            </div>
        </section>

        <section class="legacy-payment-panel legacy-documents-panel legacy-documents-panel--register">
            <h3 class="legacy-payment-panel__title" id="workspace-document-register-title">CURRENT DOCUMENTS</h3>
            <div class="legacy-payment-panel__body legacy-documents-panel__body" tabindex="0" role="region" aria-labelledby="workspace-document-register-title">
                <table class="legacy-table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Title</th>
                            <th>Linked To</th>
                            <th>File</th>
                            <th>Size</th>
                            <th>Status</th>
                            <th>Updated</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($documentRows === []): ?>
                            <tr><td colspan="8" class="empty-cell">No documents uploaded yet for this booking.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($documentRows as $documentRow): ?>
                            <?php $documentIsActive = (string) ($documentRow['statusRaw'] ?? 'active') === 'active'; ?>
                            <tr>
                                <td><?= e((string) ($documentRow['type'] ?? 'Document')) ?></td>
                                <td>
                                    <strong><?= e((string) ($documentRow['title'] ?? '')) ?></strong>
                                    <?php if (trim((string) ($documentRow['notes'] ?? '')) !== ''): ?>
                                        <br><small><?= e((string) $documentRow['notes']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) ($documentRow['linkedTo'] ?? 'Booking File')) ?></td>
                                <td><?= e((string) ($documentRow['fileName'] ?? '')) ?></td>
                                <td><?= e((string) ($documentRow['fileSize'] ?? '')) ?></td>
                                <td><span class="legacy-document-status" data-document-status="<?= e((string) ($documentRow['statusRaw'] ?? 'active')) ?>"><?= e((string) ($documentRow['status'] ?? 'Active')) ?></span></td>
                                <td><?= e((string) ($documentRow['updatedAt'] ?? '')) ?></td>
                                <td>
                                    <div class="legacy-documents-actions">
                                        <?php if ($documentIsActive): ?>
                                            <a class="btn btn-sm" href="<?= e((string) ($documentRow['downloadUrl'] ?? '#')) ?>">Download</a>
                                            <form method="post" action="<?= e(url('/workspace/documents/revoke')) ?>" onsubmit="return confirm('Revoke this document from active use?');">
                                                <?= \App\Helpers\Csrf::input() ?>
                                                <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                                                <input type="hidden" name="document_id" value="<?= e((string) ($documentRow['id'] ?? 0)) ?>">
                                                <button class="btn btn-danger btn-sm" type="submit">Revoke</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="muted-text">No action</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

    </div>

    <div class="legacy-bottom-bar">
        <button class="legacy-bottom-button" type="button" data-workspace-action="new-booking">New</button>
        <button class="legacy-bottom-button" type="button" data-workspace-action="edit-booking" data-booking-gated-control <?= $workspaceBooking['id'] > 0 ? '' : 'disabled' ?>>Edit</button>
        <button class="legacy-bottom-button" type="button" data-workspace-action="delete-booking" data-booking-gated-control <?= $workspaceBooking['id'] > 0 ? '' : 'disabled' ?>>Delete</button>
        <button class="legacy-bottom-button" type="button" data-workspace-action="search-booking">Search</button>
        <button class="legacy-bottom-button" type="button" data-workspace-action="add-reminder">Reminder</button>
        <button class="legacy-bottom-button" type="button" data-workspace-action="print" aria-controls="dock-panel-print" aria-expanded="false">Print</button>
        <button class="legacy-bottom-button" type="button" data-workspace-action="invoice-status"><?= e($bookingStatusOptions[$workspaceBooking['status']] ?? 'Inv. Status') ?></button>
        <button class="legacy-bottom-button" type="button" data-workspace-action="detail-remarks" aria-haspopup="dialog" aria-controls="workspace-remarks-dialog">Detail Remarks</button>
        <button class="legacy-bottom-button" type="button" data-workspace-action="supplier-settlement" data-booking-gated-control <?= $workspaceBooking['id'] > 0 ? '' : 'disabled' ?>>Suppliers</button>
        <a class="legacy-bottom-button <?= $workspaceBooking['id'] > 0 ? '' : 'is-disabled' ?>" href="<?= e($ledgerUrl) ?>" <?= $workspaceBooking['id'] > 0 ? 'target="_blank" rel="noopener"' : 'aria-disabled="true" tabindex="-1"' ?> data-booking-gated-control data-customer-ledger-link>Ledger</a>
        <button class="legacy-bottom-button legacy-bottom-button--receipt" type="button" data-workspace-action="payment-history" data-workflow-control="payment-history">Receipt</button>
    </div>

    <dialog id="workspace-remarks-dialog" class="workspace-remarks-dialog" aria-labelledby="workspace-remarks-title" data-workspace-remarks-dialog>
        <header class="workspace-remarks-dialog__header">
            <h2 id="workspace-remarks-title">Detail Remarks</h2>
            <button class="btn btn-sm" type="button" data-workspace-remarks-close>Close</button>
        </header>
        <form method="dialog" class="workspace-remarks-dialog__form">
            <label for="workspace-remarks-editor">Invoice Remarks</label>
            <textarea id="workspace-remarks-editor" rows="6" maxlength="4000" aria-describedby="workspace-remarks-help" autofocus></textarea>
            <p id="workspace-remarks-help">Remarks are saved with the booking.</p>
            <div class="workspace-remarks-dialog__actions">
                <button class="btn btn-sm" type="button" data-workspace-remarks-close>Cancel</button>
                <button class="btn btn-primary btn-sm" type="submit">Apply Remarks</button>
            </div>
        </form>
    </dialog>

    <section id="dock-panel-print" class="legacy-band legacy-search-results workspace-print-panel" aria-labelledby="workspace-print-title" hidden>
        <header class="legacy-search-results__header">
            <h2 id="workspace-print-title" tabindex="-1">Print Documents</h2>
            <button class="btn btn-sm legacy-search-results__close" type="button" data-workspace-close-section="dock-panel-print">Close</button>
        </header>
        <p class="workspace-print-panel__notice" data-workspace-print-draft <?= $workspaceBooking['id'] > 0 ? 'hidden' : '' ?>>Save the booking to preview or print its documents.</p>
        <ul class="workspace-print-panel__list" data-workspace-print-options <?= $workspaceBooking['id'] > 0 ? '' : 'hidden' ?>>
            <?php foreach ($printPresets as $printDocument => $printLabel): ?>
                <li class="workspace-print-panel__document">
                    <strong><?= e($printLabel) ?></strong>
                    <div class="workspace-print-panel__actions">
                        <a class="btn btn-sm" target="_blank" rel="noopener" data-workspace-print-doc="<?= e($printDocument) ?>" aria-label="<?= e('Preview ' . $printLabel) ?>">Preview</a>
                        <a class="btn btn-primary btn-sm" target="_blank" rel="noopener" data-workspace-print-doc="<?= e($printDocument) ?>" data-workspace-auto-print aria-label="<?= e('Print ' . $printLabel) ?>">Print</a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="customer-picker-modal payment-history-modal" data-payment-history-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-payment-history-close></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="payment-history-title">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="payment-history-title" tabindex="-1">Payment History</strong>
                </div>
                <button class="btn btn-sm" type="button" data-payment-history-close>Close</button>
            </header>
            <div class="customer-picker-modal__body">
                <dl class="payment-history-summary">
                    <div><dt>Current Invoice Total</dt><dd data-payment-history-total><?= e($invoiceCurrency . ' ' . $formatMoney($currentInvoiceAmountValue)) ?></dd></div>
                    <div class="payment-history-summary__outstanding"><dt>Outstanding</dt><dd data-payment-history-outstanding><?= e($invoiceCurrency . ' ' . $formatMoney($effectiveCurrentInvoiceDueValue)) ?></dd></div>
                </dl>
                <div class="legacy-modal-grid">
                    <article>
                        <h3 id="payment-history-receipts-title">Receipt History</h3>
                        <div class="payment-history-scroll" tabindex="0" role="region" aria-labelledby="payment-history-receipts-title">
                        <table class="legacy-table payment-history-table">
                            <thead><tr><th>Receipt</th><th>Date</th><th>Curr.</th><th>Amount Received</th><th>Returned / Refunded</th><th>Applied</th><th>Method</th><th>Status</th><th>Print</th><th>Actions</th></tr></thead>
                            <tbody data-payment-history-receipts-body>
                            <?php foreach ($customerPaymentFoundation['receipts'] ?? [] as $receiptRow): ?>
                                <?php $receiptPrintUrl = $workspaceBooking['id'] > 0 ? url('/workspace/output?booking_id=' . $workspaceBooking['id'] . '&doc=customer_receipt&receipt_id=' . (int) ($receiptRow['id'] ?? 0)) : ''; ?>
                                <?php $receiptStatusRaw = str_replace(' ', '_', mb_strtolower(trim((string) ($receiptRow['statusRaw'] ?? $receiptRow['status'] ?? '')))); ?>
                                <?php $receiptRecreateUrl = url('/workspace?booking_id=' . (int) ($workspaceBooking['id'] ?? 0) . '&recreate_receipt_id=' . (int) ($receiptRow['id'] ?? 0) . '#dock-panel-payments'); ?>
                                <?php $receiptReturnedAmount = (float) ($receiptRow['returnedAmount'] ?? 0); ?>
                                <?php
                                $receiptDisplayAmount = (float) ($receiptRow['displayTenderedAmount'] ?? $receiptRow['tenderedAmount'] ?? $receiptRow['receivedAmount'] ?? 0);
                                $receiptDisplayMethod = (string) ($receiptRow['displayPaymentMethod'] ?? $receiptRow['paymentMethod'] ?? '');
                                $receiptDisplayStatus = (string) ($receiptRow['displayStatus'] ?? $receiptRow['statusRaw'] ?? $receiptRow['status'] ?? '');
                                $receiptIsInternalAdjustment = (bool) ($receiptRow['isInternalSettlementAdjustment'] ?? false);
                                $receiptCanEditNotes = $receiptStatusRaw !== 'void' && ! $receiptIsInternalAdjustment;
                                $receiptCanCorrect = $canPostServiceEvents && $receiptStatusRaw !== 'void' && ! $receiptIsInternalAdjustment && in_array((string) preg_replace('/[\s-]+/', '_', mb_strtolower($receiptDisplayMethod)), ['cash', 'bank_transfer'], true);
                                $receiptCanVoid = $canPostServiceEvents && $receiptStatusRaw !== 'void' && ! $receiptIsInternalAdjustment;
                                $receiptStatusClass = $receiptStatusRaw === 'void'
                                    ? 'payment-history-status--void'
                                    : ($receiptStatusRaw === 'fully_allocated' ? 'payment-history-status--complete' : 'payment-history-status--open');
                                ?>
                                <tr>
                                    <td><?= e((string) $receiptRow['receiptNo']) ?></td>
                                    <td><?= e((string) $receiptRow['receiptDate']) ?></td>
                                    <td><?= e((string) $receiptRow['currency']) ?></td>
                                    <td><?= e($formatMoney($receiptDisplayAmount)) ?></td>
                                    <td><?= e($formatMoney($receiptReturnedAmount)) ?></td>
                                    <td><?= e($formatMoney((float) $receiptRow['allocatedAmount'])) ?></td>
                                    <td><?= e(ucwords(str_replace('_', ' ', $receiptDisplayMethod))) ?></td>
                                    <td><span class="payment-history-status <?= e($receiptStatusClass) ?>"><?= e($receiptIsInternalAdjustment ? $receiptDisplayStatus : $formatStatusLabel($receiptDisplayStatus)) ?></span></td>
                                    <td><?php if ($receiptPrintUrl !== ''): ?><a class="btn btn-sm payment-history-print" href="<?= e($receiptPrintUrl) ?>" target="_blank" rel="noopener">Print</a><?php else: ?>-<?php endif; ?></td>
                                    <td>
                                        <div class="payment-history-actions">
                                            <?php if (! $receiptIsInternalAdjustment): ?>
                                                <button class="btn btn-sm payment-history-action-button" type="button" data-payment-receipt-manage
                                                    data-receipt-id="<?= e((string) ($receiptRow['id'] ?? 0)) ?>"
                                                    data-receipt-no="<?= e((string) ($receiptRow['receiptNo'] ?? '')) ?>"
                                                    data-receipt-date="<?= e((string) ($receiptRow['receiptDate'] ?? '')) ?>"
                                                    data-receipt-currency="<?= e((string) ($receiptRow['currency'] ?? '')) ?>"
                                                    data-receipt-received="<?= e((string) ($receiptRow['receivedAmount'] ?? 0)) ?>"
                                                    data-receipt-allocated="<?= e((string) ($receiptRow['allocatedAmount'] ?? 0)) ?>"
                                                    data-receipt-returned="<?= e((string) $receiptReturnedAmount) ?>"
                                                    data-receipt-method="<?= e($receiptDisplayMethod) ?>"
                                                    data-receipt-treasury-account-id="<?= e((string) ($receiptRow['treasuryAccountId'] ?? 0)) ?>"
                                                    data-receipt-treasury-account-name="<?= e((string) ($receiptRow['treasuryAccountName'] ?? '')) ?>"
                                                    data-receipt-status="<?= e($receiptIsInternalAdjustment ? $receiptDisplayStatus : $formatStatusLabel($receiptDisplayStatus)) ?>"
                                                    data-receipt-status-raw="<?= e($receiptStatusRaw) ?>"
                                                    data-receipt-reference="<?= e((string) ($receiptRow['referenceNumber'] ?? '')) ?>"
                                                    data-receipt-bank-detail="<?= e((string) ($receiptRow['bankCardDetail'] ?? '')) ?>"
                                                    data-receipt-remarks="<?= e((string) ($receiptRow['remarks'] ?? '')) ?>"
                                                    data-can-edit-notes="<?= $receiptCanEditNotes ? '1' : '0' ?>"
                                                    data-can-correct="<?= $receiptCanCorrect ? '1' : '0' ?>"
                                                    data-can-void="<?= $receiptCanVoid ? '1' : '0' ?>"
                                                    data-recreate-url="<?= e($receiptRecreateUrl) ?>">
                                                    <?= $receiptStatusRaw === 'void' ? 'View' : 'Manage' ?>
                                                </button>
                                            <?php else: ?>
                                                <span class="payment-history-action-note">System adjustment</span>
                                            <?php endif; ?>
                                            <?php if ($receiptStatusRaw === 'void'): ?><a class="btn btn-sm payment-history-recreate-button" href="<?= e($receiptRecreateUrl) ?>">Recreate</a><?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (($customerPaymentFoundation['receipts'] ?? []) === []): ?><tr><td colspan="10" class="empty-cell">No receipts recorded yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                        </div>
                    </article>
                    <article>
                        <h3 id="payment-history-allocations-title">Allocation History</h3>
                        <div class="payment-history-scroll" tabindex="0" role="region" aria-labelledby="payment-history-allocations-title">
                        <table class="legacy-table payment-history-allocation-table">
                            <thead><tr><th>Allocated At</th><th>Receipt</th><th>Type</th><th>Booking</th><th>Svc Line</th><th>Service</th><th>Passenger</th><th>Allocated</th><th>Remaining After This Allocation</th><th>Trail</th></tr></thead>
                            <tbody data-payment-history-allocations-body>
                            <?php foreach ($paymentHistoryAllocations as $allocationRow): ?>
                                <?php
                                $allocationCurrency = (string) ($allocationRow['receivableCurrency'] ?? $allocationRow['currency'] ?? 'PKR');
                                $allocationPassenger = trim((string) ($allocationRow['passengerName'] ?? ''));
                                $allocationReceiptStatusRaw = str_replace(' ', '_', mb_strtolower(trim((string) ($allocationRow['receiptStatusRaw'] ?? ''))));
                                $allocationAllocatedAt = (string) ($allocationRow['allocatedAt'] ?? $allocationRow['allocated_at'] ?? $allocationRow['receiptDate'] ?? $allocationRow['receipt_date'] ?? '');
                                $allocationReceiptNo = (string) ($allocationRow['receiptNo'] ?? $allocationRow['receipt_no'] ?? 'N/A');
                                $allocationTypeRaw = (string) ($allocationRow['allocationType'] ?? $allocationRow['allocation_type'] ?? 'Allocated');
                                $allocationTypeLabel = $allocationTypeRaw === 'Previous Outstanding'
                                    ? 'Previous Balance'
                                    : ($allocationTypeRaw === 'Customer Credit / Unallocated' ? 'Customer Credit' : $allocationTypeRaw);
                                $allocationBookingReference = (string) ($allocationRow['bookingReference'] ?? $allocationRow['booking_reference'] ?? 'N/A');
                                $allocationServiceLineReference = (string) ($allocationRow['serviceLineReference'] ?? $allocationRow['service_line_reference'] ?? '');
                                $allocationServiceType = (string) ($allocationRow['serviceType'] ?? $allocationRow['service_type'] ?? 'Service');
                                $allocationAmount = (float) ($allocationRow['receivableAmountAllocated'] ?? $allocationRow['allocatedAmount'] ?? $allocationRow['allocated_amount'] ?? 0);
                                $allocationRemaining = (float) ($allocationRow['remainingAfterAllocation'] ?? $allocationRow['remaining_after_allocation'] ?? 0);
                                $allocationTrail = (string) ($allocationRow['allocationTrail'] ?? $allocationRow['allocation_trail'] ?? $allocationRow['trail'] ?? '');
                                if ($allocationTrail === '' && (string) ($allocationRow['receiptPurpose'] ?? $allocationRow['receipt_purpose'] ?? '') === 'customer_advance') {
                                    $allocationTrail = 'Customer advance applied to invoice.';
                                }
                                ?>
                                  <tr><td><?= e($allocationAllocatedAt) ?></td><td><?= e($allocationReceiptNo) ?></td><td><?= e($allocationTypeLabel) ?></td><td><?= e($allocationBookingReference) ?></td><td><?= e($allocationServiceLineReference !== '' ? $allocationServiceLineReference : 'N/A') ?></td><td><?= e($allocationServiceType) ?></td><td><?= e($allocationPassenger !== '' ? $allocationPassenger : (string) ($workspaceBooking['leadTravelerName'] ?? '')) ?></td><td><?= e($allocationCurrency) ?> <?= e($formatMoney($allocationAmount)) ?></td><td><?php if ($allocationReceiptStatusRaw === 'void'): ?>VOIDED<?php else: ?><?= e($allocationCurrency) ?> <?= e($formatMoney($allocationRemaining)) ?><?php endif; ?></td><td><?= e($allocationTrail) ?></td></tr>
                            <?php endforeach; ?>
                            <?php if ($paymentHistoryAllocations === []): ?><tr><td colspan="10" class="empty-cell">No allocations posted yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                        </div>
                    </article>
                    <?php if ($outgoingBookingCredits !== []): ?>
                        <article>
                            <h3 id="payment-history-credit-title">Credit Applied To Other Bookings</h3>
                            <div class="payment-history-scroll" tabindex="0" role="region" aria-labelledby="payment-history-credit-title">
                            <table class="legacy-table payment-history-credit-table">
                                <thead><tr><th>Date</th><th>Source Receipt</th><th>Used On Booking</th><th>Amount</th><th>Trail</th></tr></thead>
                                <tbody>
                                <?php foreach ($outgoingBookingCredits as $creditTransfer): ?>
                                    <tr><td><?= e((string) ($creditTransfer['allocatedAt'] ?? '')) ?></td><td><?= e((string) ($creditTransfer['receiptNo'] ?? '')) ?></td><td><?= e((string) ($creditTransfer['bookingReference'] ?? '')) ?></td><td><?= e((string) ($creditTransfer['paymentCurrency'] ?? $invoiceCurrency)) ?> <?= e($formatMoney((float) ($creditTransfer['paymentAmountConsumed'] ?? 0))) ?></td><td><?= e((string) ($creditTransfer['allocationTrail'] ?? '')) ?></td></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            </div>
                        </article>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal payment-receipt-manager-modal" data-payment-receipt-manager-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-payment-receipt-manager-close></div>
        <div class="customer-picker-modal__dialog payment-receipt-manager-dialog" role="dialog" aria-modal="true" aria-labelledby="payment-receipt-manager-title">
            <header class="customer-picker-modal__header payment-receipt-manager-header">
                <div>
                    <strong id="payment-receipt-manager-title" tabindex="-1">Manage Receipt</strong>
                    <span data-payment-receipt-manager-subtitle>Select a receipt to view its details.</span>
                </div>
                <button class="btn btn-sm" type="button" data-payment-receipt-manager-close>Close</button>
            </header>
            <div class="customer-picker-modal__body payment-receipt-manager-body">
                <div class="workspace-feedback workspace-feedback--inline" data-payment-receipt-manager-feedback hidden></div>
                <div class="payment-receipt-manager-summary" data-payment-receipt-manager-summary></div>
                <div class="payment-receipt-manager-sections">
                    <section class="payment-receipt-manager-section" data-payment-receipt-notes-section>
                        <div class="payment-receipt-manager-section__heading"><h3>Receipt Notes</h3></div>
                        <form method="post" action="<?= e(url('/workspace/payments/receipts/metadata-save')) ?>" data-payment-receipt-notes-form>
                            <?= \App\Helpers\Csrf::input() ?>
                            <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                            <input type="hidden" name="customer_receipt_id" value="">
                            <div class="payment-receipt-manager-grid">
                                <label><span>Payment reference</span><input type="text" name="receipt_reference_number" maxlength="100"></label>
                                <label><span>Bank / payment details</span><input type="text" name="receipt_bank_card_detail" maxlength="190"></label>
                                <label class="payment-receipt-manager-grid__full"><span>Payment notes</span><input type="text" name="receipt_remarks" maxlength="4000"></label>
                            </div>
                            <div class="payment-receipt-manager-section__footer"><button class="btn btn-primary btn-sm" type="submit">Save Notes</button></div>
                        </form>
                    </section>

                    <section class="payment-receipt-manager-section payment-receipt-manager-section--correction" data-payment-receipt-correction-section>
                        <div class="payment-receipt-manager-section__heading"><h3>Correct Received Amount</h3></div>
                        <form method="post" action="<?= e(url('/workspace/payments/receipts/amount-correct')) ?>" data-payment-receipt-correction-form>
                            <?= \App\Helpers\Csrf::input() ?>
                            <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                            <input type="hidden" name="customer_receipt_id" value="">
                            <input type="hidden" name="expected_received_amount" value="">
                            <div class="payment-receipt-manager-grid">
                                <label><span>Recorded amount</span><input type="text" data-payment-receipt-recorded-amount readonly></label>
                                <label><span>Actual amount received</span><input type="number" name="corrected_received_amount" min="1" step="1" required></label>
                                <label class="payment-receipt-manager-grid__full"><span>Reason for correction</span><input type="text" name="correction_reason" minlength="5" maxlength="1000" required></label>
                            </div>
                            <div class="payment-receipt-manager-section__footer"><span>Creates a balancing journal and audit entry.</span><button class="btn btn-primary btn-sm" type="submit">Save Correction</button></div>
                        </form>
                    </section>

                    <section class="payment-receipt-manager-section payment-receipt-manager-section--correction" data-payment-receipt-account-section>
                        <div class="payment-receipt-manager-section__heading"><h3>Correct Receipt Account</h3></div>
                        <form method="post" action="<?= e(url('/workspace/payments/receipts/account-correct')) ?>" data-payment-receipt-account-form>
                            <?= \App\Helpers\Csrf::input() ?>
                            <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                            <input type="hidden" name="customer_receipt_id" value="">
                            <input type="hidden" name="expected_treasury_account_id" value="">
                            <div class="payment-receipt-manager-grid">
                                <label><span>Recorded account</span><input type="text" data-payment-receipt-recorded-account readonly></label>
                                <label><span>Actual receiving account</span><select name="corrected_treasury_account_id" required data-payment-receipt-account-select><option value="">Select account</option></select></label>
                                <label class="payment-receipt-manager-grid__full"><span>Reason for correction</span><input type="text" name="correction_reason" minlength="5" maxlength="1000" required></label>
                            </div>
                            <div class="payment-receipt-manager-section__footer"><span>Reclassifies the balance between accounts.</span><button class="btn btn-primary btn-sm" type="submit">Correct Account</button></div>
                        </form>
                    </section>

                    <section class="payment-receipt-manager-section payment-receipt-manager-section--danger" data-payment-receipt-void-section>
                        <div class="payment-receipt-manager-section__heading"><h3>Void Receipt</h3></div>
                        <form method="post" action="<?= e(url('/workspace/payments/receipts/void')) ?>" data-payment-receipt-void-form>
                            <?= \App\Helpers\Csrf::input() ?>
                            <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                            <input type="hidden" name="customer_receipt_id" value="">
                            <div class="payment-receipt-manager-grid">
                                <label class="payment-receipt-manager-grid__full"><span>Void reason</span><input type="text" name="void_reason" minlength="5" maxlength="1000" required></label>
                                <label class="payment-receipt-manager-confirm"><input type="checkbox" name="no_money_received_confirmed" value="1" required><span>I confirm that no money was actually received for this receipt.</span></label>
                            </div>
                            <div class="payment-receipt-manager-section__footer"><span>Voiding reverses this receipt's allocation and journal effects.</span><button class="btn btn-danger btn-sm" type="submit">Void Receipt</button></div>
                        </form>
                    </section>
                </div>
                <div class="payment-receipt-manager-voided" data-payment-receipt-manager-voided hidden>
                    <strong>This receipt is voided.</strong>
                    <span>No editing actions are available. Recreate it only if the original receipt was voided by mistake.</span>
                    <a class="btn btn-sm payment-history-recreate-button" data-payment-receipt-manager-recreate href="#">Recreate Receipt</a>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal financial-finder-modal financial-finder-modal--customer customer-dues-flow" data-customer-dues-modal hidden aria-hidden="true" data-customer-dues-url="<?= e($duesFinderUrl) ?>">
        <div class="customer-picker-modal__backdrop" data-customer-dues-close></div>
        <div class="customer-picker-modal__dialog financial-finder-dialog" role="dialog" aria-modal="true" aria-labelledby="customer-dues-title">
            <header class="customer-picker-modal__header financial-finder-header">
                <div>
                    <strong id="customer-dues-title">Customer Dues Finder</strong>
                </div>
                <div class="customer-picker-modal__actions">
                    <a class="btn btn-sm" href="<?= e($globalCustomerPaymentUrl) ?>">Lump-Sum Customer Payment</a>
                    <button class="btn btn-sm" type="button" data-customer-advance-open>Customer Advance</button>
                    <button class="btn btn-sm" type="button" data-customer-dues-close>Close</button>
                </div>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <div class="station-form-grid station-form-grid--6 station-form-grid--inline financial-finder-toolbar financial-finder-toolbar--customer">
                    <label class="station-field span-4"><span>Search Customer</span><input type="text" value="" placeholder="Name / mobile / passport / family ID" data-customer-dues-search></label>
                    <label class="station-field span-2"><span>Currency Filter</span><select data-customer-dues-currency-filter><option value="">All</option><option value="PKR">PKR</option><option value="AED">AED</option><option value="USD">USD</option></select></label>
                </div>
                <div class="workspace-feedback workspace-feedback--inline" data-customer-dues-feedback role="status" hidden></div>
                <div class="legacy-modal-grid top-gap financial-finder-results">
                    <article class="financial-finder-card">
                        <h3 id="customer-dues-results-title">Matching Customers</h3>
                        <div class="customer-dues-results-wrap" tabindex="0" role="region" aria-labelledby="customer-dues-results-title">
                        <table class="legacy-table customer-dues-results-table">
                            <thead><tr><th>Customer</th><th>Passport</th><th>Mobile</th><th>Branch</th><th>Outstanding Balance</th><th>Action</th></tr></thead>
                            <tbody data-customer-dues-customers-body>
                                <tr><td colspan="6" class="empty-cell">Search a customer to load outstanding balances.</td></tr>
                            </tbody>
                        </table>
                        </div>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal customer-picker-modal--child financial-finder-modal financial-finder-modal--customer-invoices customer-dues-flow" data-customer-dues-invoices-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-customer-dues-invoices-close></div>
        <div class="customer-picker-modal__dialog financial-finder-dialog financial-finder-dialog--wide" role="dialog" aria-modal="true" aria-labelledby="customer-dues-invoices-title">
            <header class="customer-picker-modal__header financial-finder-header">
                <div>
                    <strong id="customer-dues-invoices-title" tabindex="-1">Outstanding Invoices</strong>
                </div>
                <button class="btn btn-sm" type="button" data-customer-dues-invoices-close>Back to Customers</button>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <div class="customer-dues-invoices-summary" data-customer-dues-selected-summary role="status">No customer selected.</div>
                <article class="financial-finder-card customer-dues-invoices-card">
                    <div class="customer-dues-invoices-table-wrap" tabindex="0" role="region" aria-label="Matching outstanding invoices">
                        <table class="legacy-table">
                            <thead><tr><th>Booking / Invoice</th><th>Booking Date</th><th>Service Type</th><th>Passenger</th><th>Currency</th><th>Invoice Amount</th><th>Paid</th><th>Outstanding</th><th>Due Date</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody data-customer-dues-invoices-body>
                                <tr><td colspan="11" class="empty-cell">No unpaid invoices loaded yet.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </article>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal" data-customer-advance-modal data-customer-advance-available-url="<?= e(url('/customers/advances/available')) ?>" data-customer-advance-customers-url="<?= e(url('/customers/advances/customers')) ?>" data-customer-advance-detail-url="<?= e(url('/customers/advances/detail')) ?>" hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-customer-advance-close></div>
        <div class="customer-picker-modal__dialog customer-advance-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="customer-advance-title">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="customer-advance-title">Customer Advance</strong>
                </div>
                <button class="btn btn-sm" type="button" data-customer-advance-close>Close</button>
            </header>
            <div class="customer-picker-modal__body customer-advance-modal__body">
                <div class="customer-advance-toolbar">
                    <label class="station-field customer-advance-search-field"><span>Find Customer</span><input type="text" value="" placeholder="Name / mobile / passport / family ID" data-customer-advance-search></label>
                    <input type="hidden" value="" data-customer-advance-customer-name>
                    <div class="station-command-buttons station-command-buttons--end customer-advance-new-customer">
                        <button class="btn btn-sm" type="button" data-customer-advance-edit-open>Edit Existing</button>
                        <button class="btn btn-sm" type="button" data-customer-advance-new-customer>New Customer</button>
                    </div>
                </div>
                <div class="customer-advance-results" data-customer-advance-results hidden></div>
                <form method="post" action="<?= e(url('/customers/advances/correct')) ?>" class="customer-advance-card customer-advance-card--edit" data-customer-advance-edit-form hidden>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="traveler_id" value="" data-customer-advance-edit-traveler-id>
                    <input type="hidden" name="branch_id" value="" data-customer-advance-edit-branch-id>
                    <input type="hidden" name="customer_receipt_id" value="" data-customer-advance-edit-receipt-id>
                    <input type="hidden" name="return_to" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '/workspace')) ?>">
                    <h3>Edit Existing Advance</h3>
                    <div class="customer-advance-form-grid customer-advance-form-grid--receive">
                        <label class="station-field"><span>Branch</span><select data-customer-advance-edit-branch-filter><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) $branchRow['id']) ?>" <?= (int) $branchRow['id'] === (int) $workspaceBooking['branchId'] ? 'selected' : '' ?>><?= e($compactBranchName((string) $branchRow['name'])) ?></option><?php endforeach; ?></select></label>
                        <label class="station-field customer-advance-account-field"><span>Advance</span><select data-customer-advance-edit-picker><option value="">Select customer advance</option></select></label>
                        <label class="station-field"><span>Date</span><input type="date" name="advance_date" data-customer-advance-edit-date required></label>
                        <label class="station-field"><span>Currency</span><select name="receipt_currency" data-customer-advance-edit-currency required><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                        <label class="station-field"><span>Amount</span><input type="number" step="0.01" min="0.01" name="advance_amount" data-customer-advance-edit-amount required></label>
                        <label class="station-field"><span>Method</span><select name="advance_method" data-customer-advance-edit-method required><?php foreach ($paymentMethodOptions as $paymentMethodValue => $paymentMethodLabel): ?><option value="<?= e((string) $paymentMethodValue) ?>"><?= e((string) $paymentMethodLabel) ?></option><?php endforeach; ?></select></label>
                        <label class="station-field customer-advance-account-field"><span>Deposit Account</span><select name="advance_treasury_account_id" data-customer-advance-edit-account required><option value="">Select account</option></select></label>
                        <label class="station-field customer-advance-reference-field"><span>Reference</span><input type="text" name="advance_reference_number" maxlength="100" data-customer-advance-edit-reference></label>
                        <label class="station-field customer-advance-remarks-field"><span>Remarks</span><input type="text" name="advance_remarks" maxlength="4000" data-customer-advance-edit-remarks></label>
                        <label class="station-field customer-advance-reason-field"><span>Reason for Edit</span><input type="text" name="correction_reason" maxlength="1000" placeholder="Example: wrong currency entered" data-customer-advance-edit-reason required></label>
                    </div>
                    <div class="workspace-feedback workspace-feedback--inline" data-customer-advance-edit-feedback hidden></div>
                    <div class="station-command-buttons station-command-buttons--end">
                        <button class="btn btn-sm" type="button" data-customer-advance-edit-close>Cancel</button>
                        <button class="btn btn-primary btn-sm" type="submit" data-customer-advance-edit-submit>Save Changes</button>
                    </div>
                </form>
                <section class="customer-picker-modal customer-picker-modal--child financial-finder-modal financial-finder-modal--customer-advance-picker" data-customer-advance-picker-modal hidden aria-hidden="true">
                    <div class="customer-picker-modal__backdrop" data-customer-advance-picker-close></div>
                    <div class="customer-picker-modal__dialog financial-finder-dialog financial-finder-dialog--wide customer-advance-picker-dialog" role="dialog" aria-modal="true" aria-labelledby="customer-advance-picker-title">
                        <header class="customer-picker-modal__header financial-finder-header customer-advance-picker-header">
                            <div>
                                <strong id="customer-advance-picker-title">Find Customer Advance</strong>
                                <span>Search only customers who currently have advance balance available for quick correction.</span>
                            </div>
                            <div class="customer-picker-modal__actions">
                                <button class="btn btn-sm" type="button" data-customer-advance-picker-close>Close</button>
                            </div>
                        </header>
                        <div class="customer-picker-modal__body financial-finder-body customer-advance-picker-body">
                            <div class="customer-advance-picker-toolbar">
                                <label class="station-field span-4"><span>Search Customer</span><input type="search" placeholder="Name / mobile / passport / family ID" data-customer-advance-picker-search></label>
                                <label class="station-field"><span>Branch</span><select data-customer-advance-picker-branch><option value="">All Accessible Branches</option><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) ($branchRow['id'] ?? 0)) ?>"><?= e($compactBranchName((string) ($branchRow['name'] ?? 'Branch'))) ?></option><?php endforeach; ?></select></label>
                            </div>
                            <div class="workspace-feedback workspace-feedback--inline" data-customer-advance-picker-feedback hidden></div>
                            <div class="dense-table-wrap customer-advance-picker-table-wrap">
                                <table class="dense-table customer-advance-picker-table">
                                    <thead><tr><th>Customer</th><th>Contact</th><th>Branch</th><th>Open Advances</th><th>Latest</th><th>Action</th></tr></thead>
                                    <tbody data-customer-advance-picker-results>
                                        <tr><td colspan="6" class="empty-cell">Open this finder to load customers with available advances.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </section>
                <div class="customer-advance-panel-grid">
                    <form method="post" action="<?= e(url('/customers/advances')) ?>" class="customer-advance-card" data-customer-advance-form>
                        <?= \App\Helpers\Csrf::input() ?>
                        <input type="hidden" name="traveler_id" value="" data-customer-advance-traveler-id>
                        <input type="hidden" name="return_to" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '/workspace')) ?>" data-customer-advance-return-to>
                        <input type="hidden" name="print_after_save" value="0" data-customer-advance-print-after-save>
                        <input type="hidden" name="receipt_status" value="received">
                        <h3>Receive Advance</h3>
                        <div class="customer-advance-form-grid customer-advance-form-grid--receive">
                            <label class="station-field"><span>Branch</span><select name="branch_id" data-customer-advance-branch><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) $branchRow['id']) ?>" <?= (int) $branchRow['id'] === (int) $workspaceBooking['branchId'] ? 'selected' : '' ?>><?= e($compactBranchName((string) $branchRow['name'])) ?></option><?php endforeach; ?></select></label>
                            <label class="station-field"><span>Account Holder</span><select name="business_source_id" data-customer-advance-business-source required><option value="">Select Account Holder</option><?php foreach ($businessSourceOptions as $businessSourceRow): ?><option value="<?= e((string) ($businessSourceRow['id'] ?? 0)) ?>" <?= (int) ($businessSourceRow['id'] ?? 0) === (int) ($workspaceBooking['businessSourceId'] ?? 0) ? 'selected' : '' ?>><?= e((string) ($businessSourceRow['name'] ?? 'Account Holder')) ?></option><?php endforeach; ?></select></label>
                            <label class="station-field"><span>Currency</span><select name="receipt_currency" data-customer-advance-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                            <label class="station-field"><span>Amount</span><input type="number" step="1" min="0" name="received_amount" value="0" data-customer-advance-amount></label>
                            <label class="station-field"><span>Method</span><select name="payment_method" data-customer-advance-method><?php foreach ($paymentMethodOptions as $paymentMethodValue => $paymentMethodLabel): ?><option value="<?= e((string) $paymentMethodValue) ?>" <?= (string) $paymentMethodValue === 'cash' ? 'selected' : '' ?>><?= e((string) $paymentMethodLabel) ?></option><?php endforeach; ?></select></label>
                            <label class="station-field customer-advance-account-field"><span>Deposit Account</span><select name="treasury_account_id" data-customer-advance-treasury-account><option value="">Select account</option></select></label>
                            <label class="station-field"><span>Date</span><input type="date" name="receipt_date" value="<?= e(date('Y-m-d')) ?>"></label>
                            <label class="station-field customer-advance-bank-detail" data-customer-advance-bank-detail-field hidden><span>Bank Details</span><input type="text" name="bank_card_detail" maxlength="190" placeholder="Bank / transaction detail"></label>
                            <label class="station-field customer-advance-reference-field"><span>Reference</span><input type="text" name="reference_number" maxlength="100"></label>
                            <label class="station-field customer-advance-remarks-field"><span>Remarks</span><input type="text" name="receipt_remarks" maxlength="4000"></label>
                        </div>
                        <div class="workspace-feedback workspace-feedback--inline" data-customer-advance-feedback hidden></div>
                        <div class="station-command-buttons station-command-buttons--end">
                            <button class="btn btn-primary btn-sm" type="submit" data-customer-advance-save-print>Save & Print</button>
                            <button class="btn btn-sm" type="submit" data-customer-advance-submit>Save Only</button>
                        </div>
                    </form>

                    <form method="post" action="<?= e(url('/customers/advances/refund')) ?>" class="customer-advance-card customer-advance-card--return" data-customer-advance-refund-form>
                        <?= \App\Helpers\Csrf::input() ?>
                        <input type="hidden" name="traveler_id" value="" data-customer-advance-refund-traveler-id>
                        <input type="hidden" name="return_to" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '/workspace')) ?>" data-customer-advance-refund-return-to>
                        <h3>Return Advance</h3>
                        <div class="customer-advance-form-grid customer-advance-form-grid--refund">
                            <label class="station-field"><span>Branch</span><select name="branch_id" data-customer-advance-refund-branch><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) $branchRow['id']) ?>" <?= (int) $branchRow['id'] === (int) $workspaceBooking['branchId'] ? 'selected' : '' ?>><?= e($compactBranchName((string) $branchRow['name'])) ?></option><?php endforeach; ?></select></label>
                            <label class="station-field"><span>Currency</span><select name="receipt_currency" data-customer-advance-refund-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                            <label class="station-field customer-advance-receipt-field"><span>Available Advance</span><select name="advance_refund_receipt_id" data-customer-advance-refund-receipt><option value="">Select customer advance</option></select></label>
                            <label class="station-field"><span>Amount</span><input type="number" step="1" min="0" name="advance_refund_amount" value="0" data-customer-advance-refund-amount></label>
                            <label class="station-field"><span>Method</span><select name="advance_refund_method" data-customer-advance-refund-method><?php foreach ($paymentMethodOptions as $paymentMethodValue => $paymentMethodLabel): ?><option value="<?= e((string) $paymentMethodValue) ?>" <?= (string) $paymentMethodValue === 'cash' ? 'selected' : '' ?>><?= e((string) $paymentMethodLabel) ?></option><?php endforeach; ?></select></label>
                            <label class="station-field customer-advance-account-field"><span>Paid From</span><select name="advance_refund_treasury_account_id" data-customer-advance-refund-treasury-account><option value="">Select account</option></select></label>
                            <label class="station-field"><span>Date</span><input type="date" name="advance_refund_date" value="<?= e(date('Y-m-d')) ?>"></label>
                            <label class="station-field"><span>Reference</span><input type="text" name="advance_refund_reference_number" maxlength="100"></label>
                            <label class="station-field"><span>Reason</span><input type="text" name="advance_refund_reason" maxlength="1000" placeholder="Reason"></label>
                            <label class="station-field customer-advance-remarks-field"><span>Remarks</span><input type="text" name="advance_refund_remarks" maxlength="4000"></label>
                        </div>
                        <div class="workspace-feedback workspace-feedback--inline" data-customer-advance-refund-feedback hidden></div>
                        <div class="station-command-buttons station-command-buttons--end">
                            <button class="btn btn-danger btn-sm" type="submit" data-customer-advance-refund-submit>Return Advance</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal financial-finder-modal financial-finder-modal--supplier" data-supplier-history-modal hidden aria-hidden="true" data-supplier-history-url="<?= e($supplierHistoryFinderUrl) ?>">
        <div class="customer-picker-modal__backdrop" data-supplier-history-close></div>
        <div class="customer-picker-modal__dialog financial-finder-dialog financial-finder-dialog--wide" role="dialog" aria-modal="true" aria-labelledby="supplier-history-title">
            <header class="customer-picker-modal__header financial-finder-header">
                <div>
                    <strong id="supplier-history-title">Supplier Payment</strong>
                </div>
                <div class="customer-picker-modal__actions">
                    <a class="btn btn-sm" href="<?= e($globalSupplierPaymentUrl) ?>">Supplier Payment</a>
                    <button class="btn btn-sm" type="button" data-supplier-history-add>Add Supplier</button>
                    <?php if ($canCorrectGlobalSupplierPayments): ?>
                        <button class="btn btn-sm" type="button" data-global-payment-manager-open>Edit Supplier Payment</button>
                        <button class="btn btn-sm" type="button" data-prepaid-payment-manager-open>View Advances</button>
                    <?php endif; ?>
                    <a class="btn btn-sm" href="<?= e($supplierPaymentFinderPrintUrl) ?>" target="_blank" rel="noopener">Print / PDF</a>
                    <button class="btn btn-sm" type="button" data-supplier-history-close>Close</button>
                </div>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <div class="station-form-grid station-form-grid--6 station-form-grid--inline financial-finder-toolbar financial-finder-toolbar--supplier">
                    <label class="station-field span-6"><span>Search Supplier / Booking</span><input type="text" value="" placeholder="Supplier name / supplier code / booking reference" data-supplier-history-search></label>
                </div>
                <div class="workspace-feedback workspace-feedback--inline" data-supplier-history-feedback hidden></div>
                <div class="legacy-modal-grid top-gap financial-finder-results">
                    <article class="financial-finder-card">
                        <h3>Supplier Positions</h3>
                        <table class="legacy-table">
                            <thead><tr><th>Supplier</th><th>Booking / Invoice</th><th>Passenger</th><th>Route</th><th>Booking Date</th><th>Branch</th><th>Curr.</th><th>Original Supplier Cost</th><th>Paid</th><th>Balance</th><th>Due Date</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody data-supplier-history-results-body>
                                <tr><td colspan="13" class="empty-cell">Search a supplier or booking to load supplier payment history.</td></tr>
                            </tbody>
                        </table>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <?php if ($canCorrectGlobalSupplierPayments): ?>
    <section class="customer-picker-modal financial-finder-modal financial-finder-modal--global-payment" data-global-payment-manager-modal hidden aria-hidden="true"
             data-global-payment-history-url="<?= e($globalSupplierPaymentHistoryUrl) ?>"
             data-global-payment-correction-url="<?= e($globalSupplierPaymentCorrectionUrl) ?>"
             data-global-payment-supplier-correction-url="<?= e($globalSupplierPaymentSupplierCorrectionUrl) ?>"
             data-supplier-payment-edit-url="<?= e($supplierPaymentUnifiedCorrectionUrl) ?>">
        <div class="customer-picker-modal__backdrop" data-global-payment-manager-close></div>
        <div class="customer-picker-modal__dialog global-payment-manager-dialog financial-finder-dialog financial-finder-dialog--wide" role="dialog" aria-modal="true" aria-labelledby="global-payment-manager-title">
            <header class="customer-picker-modal__header financial-finder-header">
                <div>
                    <strong id="global-payment-manager-title">Find &amp; Edit Supplier Payment</strong>
                    <span>Find any supplier payment by date, supplier, branch, currency, status, or payment number.</span>
                </div>
                <button class="btn btn-sm" type="button" data-global-payment-manager-close>Close</button>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <div class="global-payment-manager-filters">
                    <label class="station-field"><span>Payment Search</span><input type="search" placeholder="Payment number / supplier code" data-global-payment-manager-search></label>
                    <label class="station-field"><span>Supplier</span><select data-global-payment-manager-supplier><option value="">All Suppliers</option></select></label>
                    <label class="station-field"><span>Date From</span><input type="date" data-global-payment-manager-date-from></label>
                    <label class="station-field"><span>Date To</span><input type="date" data-global-payment-manager-date-to></label>
                    <label class="station-field"><span>Branch</span><select data-global-payment-manager-branch><option value="">All Accessible Branches</option><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) ($branchRow['id'] ?? 0)) ?>"><?= e((string) ($branchRow['name'] ?? 'Branch')) ?></option><?php endforeach; ?></select></label>
                    <label class="station-field"><span>Currency</span><select data-global-payment-manager-currency><option value="">All</option><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                    <label class="station-field"><span>Status</span><select data-global-payment-manager-status><option value="">All</option><option value="posted">Posted</option><option value="void">Void</option></select></label>
                    <div class="station-command-buttons global-payment-manager-filter-actions">
                        <button class="btn btn-sm" type="button" data-global-payment-manager-clear>Clear</button>
                        <button class="btn btn-primary btn-sm" type="button" data-global-payment-manager-search-button>Search</button>
                    </div>
                </div>
                <div class="workspace-feedback workspace-feedback--inline" data-global-payment-manager-feedback hidden></div>
                <div class="dense-table-wrap top-gap financial-finder-table-wrap">
                    <table class="dense-table global-payment-manager-table">
                        <thead><tr><th>Date</th><th>Payment</th><th>Supplier</th><th>Branch</th><th>Curr.</th><th>Paid</th><th>Advance</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody data-global-payment-manager-results>
                            <tr><td colspan="9" class="empty-cell">Open this finder to load recent supplier payments.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal customer-picker-modal--child financial-finder-modal financial-finder-modal--supplier-payment-edit" data-supplier-payment-edit-modal data-supplier-payment-void-impact-url="<?= e(url('/suppliers/payments/void-impact')) ?>" hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-supplier-payment-edit-close></div>
        <div class="customer-picker-modal__dialog supplier-payment-edit-dialog financial-finder-dialog" role="dialog" aria-modal="true" aria-labelledby="supplier-payment-edit-title">
            <header class="customer-picker-modal__header financial-finder-header">
                <div>
                    <strong id="supplier-payment-edit-title">Edit Supplier Payment</strong>
                </div>
                <button class="btn btn-sm" type="button" data-supplier-payment-edit-close>Close</button>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <form method="post" action="<?= e($supplierPaymentUnifiedCorrectionUrl) ?>" data-supplier-payment-edit-form>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="supplier_payment_id" data-supplier-payment-edit-id>
                    <input type="hidden" data-supplier-payment-edit-original-branch-id>
                    <input type="hidden" data-supplier-payment-edit-original-supplier-id>
                    <input type="hidden" data-supplier-payment-edit-original-currency>
                    <div class="supplier-payment-edit-summary">
                        <div><span>Payment</span><strong data-supplier-payment-edit-number>-</strong></div>
                        <div><span>Allocation</span><strong data-supplier-payment-edit-allocation>-</strong></div>
                        <div><span>Status</span><strong data-supplier-payment-edit-status>-</strong></div>
                    </div>
                    <div class="station-form-grid station-form-grid--6 supplier-payment-edit-grid top-gap">
                        <label class="station-field span-2"><span>Supplier</span><select name="supplier_id" required data-supplier-payment-edit-supplier><option value="">Select supplier</option></select></label>
                        <label class="station-field"><span>Payment Date</span><input type="date" name="payment_date" required data-supplier-payment-edit-date></label>
                        <label class="station-field"><span>Currency</span><select name="currency" required data-supplier-payment-edit-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                        <label class="station-field"><span>Amount Paid</span><input type="number" name="paid_amount" min="0.01" step="0.01" required data-supplier-payment-edit-amount></label>
                        <label class="station-field"><span>Payment Method</span><select name="payment_method" required data-supplier-payment-edit-method><?php foreach ($paymentMethodOptions as $methodCode => $methodLabel): ?><option value="<?= e((string) $methodCode) ?>"><?= e((string) $methodLabel) ?></option><?php endforeach; ?></select></label>
                        <label class="station-field span-2"><span>Source Account</span><select name="treasury_account_id" data-supplier-payment-edit-account><option value="">Select source account</option></select></label>
                        <label class="station-field span-2"><span>Reference</span><input type="text" name="reference_number" maxlength="100" data-supplier-payment-edit-reference></label>
                        <label class="station-field span-2"><span>Bank / Card Detail</span><input type="text" name="bank_card_detail" maxlength="190" data-supplier-payment-edit-bank-detail></label>
                        <label class="station-field span-3"><span>Remarks</span><input type="text" name="remarks" maxlength="4000" data-supplier-payment-edit-remarks></label>
                        <label class="station-field span-3"><span>Optional Note</span><input type="text" name="correction_reason" maxlength="1000" placeholder="Only add a note when useful" data-supplier-payment-edit-reason></label>
                    </div>
                    <div class="supplier-payment-edit-preview supplier-payment-edit-preview--financial" data-supplier-payment-edit-preview hidden></div>
                    <div class="workspace-feedback workspace-feedback--inline" data-supplier-payment-edit-feedback hidden></div>
                    <p class="muted">To void this payment, review its impact and enter the required void reason on the next page. Remarks and Optional Note above are for edits only.</p>
                    <div class="station-command-buttons top-gap supplier-payment-edit-actions">
                        <button class="btn btn-sm" type="button" data-supplier-payment-edit-close>Cancel</button>
                        <a class="btn btn-danger btn-sm" href="#" data-supplier-payment-edit-void>Review &amp; Void</a>
                        <button class="btn btn-primary btn-sm" type="submit" data-supplier-payment-edit-submit>Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($canCorrectGlobalSupplierPayments): ?>
    <section class="customer-picker-modal financial-finder-modal financial-finder-modal--prepaid-manager" data-prepaid-payment-manager-modal hidden aria-hidden="true"
             data-prepaid-payment-history-url="<?= e(url('/suppliers/advances/history')) ?>"
             data-prepaid-payment-correction-url="<?= e(url('/suppliers/advances/correct')) ?>">
        <div class="customer-picker-modal__backdrop" data-prepaid-payment-manager-close></div>
        <div class="customer-picker-modal__dialog global-payment-manager-dialog financial-finder-dialog financial-finder-dialog--wide" role="dialog" aria-modal="true" aria-labelledby="prepaid-payment-manager-title">
            <header class="customer-picker-modal__header financial-finder-header">
                <div>
                    <strong id="prepaid-payment-manager-title">View Advances</strong>
                </div>
                <button class="btn btn-sm" type="button" data-prepaid-payment-manager-close>Close</button>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <div class="global-payment-manager-filters prepaid-payment-manager-filters">
                    <label class="station-field"><span>Payment Search</span><input type="search" placeholder="Reference / supplier / advance ID" data-prepaid-payment-manager-search></label>
                    <label class="station-field"><span>Supplier</span><select data-prepaid-payment-manager-supplier><option value="">All Suppliers</option></select></label>
                    <label class="station-field"><span>Date From</span><input type="date" data-prepaid-payment-manager-date-from></label>
                    <label class="station-field"><span>Date To</span><input type="date" data-prepaid-payment-manager-date-to></label>
                    <label class="station-field"><span>Branch</span><select data-prepaid-payment-manager-branch><option value="">All Accessible Branches</option><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) ($branchRow['id'] ?? 0)) ?>"><?= e((string) ($branchRow['name'] ?? 'Branch')) ?></option><?php endforeach; ?></select></label>
                    <label class="station-field"><span>Currency</span><select data-prepaid-payment-manager-currency><option value="">All</option><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                    <label class="station-field"><span>Status</span><select data-prepaid-payment-manager-status><option value="">All</option><option value="available">Available</option><option value="partially_used">Partially Used</option><option value="fully_used">Fully Used</option></select></label>
                    <div class="station-command-buttons global-payment-manager-filter-actions">
                        <button class="btn btn-sm" type="button" data-prepaid-payment-manager-clear>Clear</button>
                        <button class="btn btn-primary btn-sm" type="button" data-prepaid-payment-manager-search-button>Search</button>
                    </div>
                </div>
                <div class="workspace-feedback workspace-feedback--inline" data-prepaid-payment-manager-feedback hidden></div>
                <p class="prepaid-payment-manager-note" id="prepaid-payment-manager-note">
                    <strong>Paid</strong> is the original payment. <strong>Used</strong> includes payables covered at payment time or later.
                    <strong>Available</strong> includes unused credit and any unallocated payment.
                </p>
                <div class="dense-table-wrap financial-finder-table-wrap prepaid-payment-manager-table-wrap" tabindex="0" role="region" aria-label="Supplier advance results">
                    <table class="dense-table prepaid-payment-manager-table" aria-describedby="prepaid-payment-manager-note">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Payment</th>
                                <th scope="col">Supplier</th>
                                <th scope="col">Branch</th>
                                <th scope="col">Curr.</th>
                                <th scope="col" class="prepaid-payment-manager-amount">Paid</th>
                                <th scope="col" class="prepaid-payment-manager-amount">Used</th>
                                <th scope="col" class="prepaid-payment-manager-amount prepaid-payment-manager-available">Available</th>
                                <th scope="col">Source Account</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody data-prepaid-payment-manager-results>
                            <tr><td colspan="11" class="empty-cell">Open this window to load prepaid supplier payments.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal customer-picker-modal--child financial-finder-modal financial-finder-modal--prepaid-edit" data-prepaid-payment-edit-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-prepaid-payment-edit-close></div>
        <div class="customer-picker-modal__dialog global-prepaid-supplier-modal financial-finder-dialog" role="dialog" aria-modal="true" aria-labelledby="prepaid-payment-edit-title">
            <header class="customer-picker-modal__header global-prepaid-supplier-modal__header financial-finder-header">
                <div>
                    <strong id="prepaid-payment-edit-title">Edit Supplier Advance</strong>
                    <span data-prepaid-payment-edit-subtitle>Update the saved payment and record why it changed.</span>
                </div>
                <button class="btn btn-sm" type="button" data-prepaid-payment-edit-close>Close</button>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <form method="post" action="<?= e(url('/suppliers/advances/correct')) ?>" class="global-prepaid-supplier-form" data-prepaid-payment-edit-form>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="supplier_advance_id" data-prepaid-payment-edit-id>
                    <div class="station-form-grid station-form-grid--6 global-prepaid-supplier-form-grid prepaid-payment-edit-grid">
                        <label class="station-field span-2"><span>Supplier</span><select name="supplier_id" data-prepaid-payment-edit-supplier required>
                            <?php foreach ($serviceSupplierOptions as $supplierOption): ?>
                                <?php $supplierOptionId = (int) ($supplierOption['id'] ?? 0); ?>
                                <?php if ($supplierOptionId > 0): ?>
                                    <option value="<?= e((string) $supplierOptionId) ?>"><?= e((string) ($supplierOption['name'] ?? 'Supplier')) ?><?= trim((string) ($supplierOption['code'] ?? '')) !== '' ? ' / ' . e((string) $supplierOption['code']) : '' ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select></label>
                        <label class="station-field span-2"><span>Branch</span><input type="text" readonly data-prepaid-payment-edit-branch></label>
                        <label class="station-field"><span>Currency</span><select name="advance_currency" data-prepaid-payment-edit-currency required><option value="PKR">PKR</option><option value="AED">AED</option><option value="USD">USD</option></select></label>
                        <label class="station-field"><span>Payment Date</span><input type="date" name="advance_date" required data-prepaid-payment-edit-date></label>
                        <label class="station-field"><span>Amount Paid</span><input type="number" name="advance_amount" min="1" step="1" required data-prepaid-payment-edit-amount></label>
                        <label class="station-field"><span>Payment Method</span><select name="advance_payment_method" required data-prepaid-payment-edit-method><option value="cash">Cash</option><option value="bank_transfer">Bank Transfer</option></select></label>
                        <label class="station-field span-2"><span>Source Account</span><select name="advance_treasury_account_id" required data-prepaid-payment-edit-account><option value="">Select source account</option></select></label>
                        <label class="station-field span-2"><span>Reference</span><input type="text" name="advance_reference_number" maxlength="100" data-prepaid-payment-edit-reference></label>
                        <label class="station-field span-3"><span>Remarks</span><input type="text" name="advance_remarks" maxlength="4000" data-prepaid-payment-edit-remarks></label>
                        <label class="station-field span-3 prepaid-payment-edit-reason"><span>Reason for Edit <small>Required</small></span><input type="text" name="correction_reason" minlength="5" maxlength="1000" placeholder="Example: Wrong supplier selected" required data-prepaid-payment-edit-reason></label>
                    </div>
                    <div class="workspace-feedback workspace-feedback--inline" data-prepaid-payment-edit-feedback hidden></div>
                    <div class="station-command-buttons top-gap global-prepaid-supplier-actions">
                        <button class="btn btn-sm" type="button" data-prepaid-payment-edit-close>Cancel</button>
                        <button class="btn btn-primary btn-sm" type="submit" data-prepaid-payment-edit-submit>Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="customer-picker-modal pricing-exchange-modal" data-pricing-exchange-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-pricing-exchange-cancel></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="pricing-exchange-title">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="pricing-exchange-title" data-pricing-exchange-title>Confirm Invoice Exchange Rates</strong>
                    <span data-pricing-exchange-subtitle>Original amounts stay in their selected currencies. Confirm only the conversions required for this invoice.</span>
                </div>
                <button class="btn btn-sm" type="button" data-pricing-exchange-cancel>Close</button>
            </header>
            <div class="customer-picker-modal__body">
                <div class="pricing-exchange-summary">
                    <span data-pricing-exchange-currency-label>Invoice Currency</span>
                    <strong data-pricing-exchange-invoice-currency><?= e($invoiceCurrency) ?></strong>
                    <span>Rate Date</span>
                    <strong data-pricing-exchange-date><?= e(date('Y-m-d')) ?></strong>
                </div>
                <div class="pricing-exchange-rows" data-pricing-exchange-rows></div>
                <div class="workspace-feedback workspace-feedback--inline" data-pricing-exchange-feedback hidden></div>
                <div class="station-command-buttons top-gap">
                    <button class="btn btn-primary btn-sm" type="button" data-pricing-exchange-confirm>Confirm Rates &amp; Continue</button>
                    <button class="btn btn-sm" type="button" data-pricing-exchange-cancel>Cancel</button>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal refund-fx-modal" data-refund-fx-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-refund-fx-cancel></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="refund-fx-title">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="refund-fx-title" data-refund-fx-title>Actual Refund Currency</strong>
                    <span data-refund-fx-subtitle>Store the real payout or recovery currency for this refund.</span>
                </div>
                <button class="btn btn-sm" type="button" data-refund-fx-cancel>Close</button>
            </header>
            <div class="customer-picker-modal__body">
                <div class="refund-fx-summary">
                    <span>Booking Currency</span>
                    <strong data-refund-fx-booking-currency><?= e($invoiceCurrency) ?></strong>
                    <span>Refund Amount</span>
                    <strong data-refund-fx-booking-amount><?= e($invoiceCurrency) ?> 0.00</strong>
                </div>
                <div class="refund-fx-grid">
                    <label class="station-field">
                        <span>Actual Refund Currency</span>
                        <select data-refund-fx-currency>
                            <?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?>
                                <option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="station-field">
                        <span>Actual Amount</span>
                        <input type="number" min="0" step="1" inputmode="numeric" data-refund-fx-source-amount>
                    </label>
                    <label class="station-field" data-refund-fx-rate-row>
                        <span data-refund-fx-rate-label>FX Rate</span>
                        <input type="number" min="0.01" step="0.01" inputmode="decimal" data-refund-fx-rate>
                    </label>
                    <label class="station-field" data-refund-fx-date-row>
                        <span>Rate Date</span>
                        <input type="date" value="<?= e(date('Y-m-d')) ?>" data-refund-fx-date>
                    </label>
                </div>
                <div class="refund-fx-preview" data-refund-fx-preview>Same currency. No conversion needed.</div>
                <div class="workspace-feedback workspace-feedback--inline" data-refund-fx-feedback hidden></div>
                <div class="station-command-buttons top-gap">
                    <button class="btn btn-primary btn-sm" type="button" data-refund-fx-save>Save Refund Currency</button>
                    <button class="btn btn-sm" type="button" data-refund-fx-cancel>Cancel</button>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal" data-payment-exchange-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-payment-exchange-close></div>
        <div class="customer-picker-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="payment-exchange-title">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="payment-exchange-title">Exchange Settlement</strong>
                    <span>Confirm current-invoice cross-currency settlement using today&apos;s exact rate.</span>
                </div>
                <button class="btn btn-sm" type="button" data-payment-exchange-close>Close</button>
            </header>
            <div class="customer-picker-modal__body">
                <div class="station-form-grid station-form-grid--6 station-form-grid--inline">
                    <label class="station-field span-3"><span>Current Invoice No.</span><input type="text" value="<?= e($invoiceNoLabel) ?>" readonly data-payment-exchange-invoice-no></label>
                    <label class="station-field span-3"><span>Invoice Currency</span><input type="text" value="<?= e($invoiceCurrency) ?>" readonly data-payment-exchange-invoice-currency></label>
                    <label class="station-field span-6" hidden><span>Settlement Target</span><select data-payment-exchange-target></select></label>
                    <label class="station-field span-2"><span>Target Currency</span><input type="text" value="" readonly data-payment-exchange-target-currency></label>
                    <label class="station-field span-2"><span>Target Balance</span><input type="text" value="" readonly data-payment-exchange-target-balance></label>
                    <label class="station-field span-2"><span>Payment Currency</span><select data-payment-exchange-payment-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                    <label class="station-field span-2"><span>Rate Date</span><input type="text" value="<?= e(date('Y-m-d')) ?>" readonly data-payment-exchange-rate-date-display></label>
                    <label class="station-field span-2" data-payment-exchange-rate-row hidden><span data-payment-exchange-rate-label>Exchange Rate</span><input type="number" step="0.00000001" value="" data-payment-exchange-rate-input></label>
                    <label class="station-field span-2" data-payment-exchange-payment-amount-row hidden><span data-payment-exchange-payment-amount-label>Amount to Pay</span><input type="text" value="" readonly data-payment-exchange-payment-amount></label>
                </div>
                <div class="workspace-feedback workspace-feedback--inline" data-payment-exchange-rate-help hidden></div>
                <div class="workspace-feedback workspace-feedback--inline" data-payment-exchange-feedback hidden></div>
                <div class="legacy-modal-grid top-gap">
                    <article>
                        <div class="station-command-buttons">
                            <button class="btn btn-primary btn-sm" type="button" data-payment-exchange-confirm>Confirm Settlement</button>
                            <button class="btn btn-sm" type="button" data-payment-exchange-close>Cancel</button>
                        </div>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section id="dock-panel-suppliers" class="customer-picker-modal supplier-details-modal" data-supplier-settlement-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-supplier-settlement-close></div>
        <div class="customer-picker-modal__dialog postpaid-supplier-settlement-modal" role="dialog" aria-modal="true" aria-labelledby="supplier-settlement-title">
            <header class="customer-picker-modal__header">
                <div>
                    <strong id="supplier-settlement-title" tabindex="-1">Supplier Details</strong>
                </div>
                <button class="btn btn-sm" type="button" data-supplier-settlement-close>Close</button>
            </header>
            <div class="customer-picker-modal__body">
                <div class="legacy-modal-grid">
                    <article>
                        <h3 id="supplier-details-summary-title">Supplier Summary</h3>
                        <dl class="supplier-details-totals">
                            <?php foreach ([
                                ['Original Supplier Cost', $supplierGrossTotals, ''],
                                ['Advance Used', $supplierAdvanceAppliedTotals, ''],
                                ['Prepaid Available', $supplierAdvanceBalanceTotals, 'supplier-details-available'],
                                ['Paid to Supplier', $supplierPaidTotals, ''],
                                ['Balance Due', $supplierOutstandingTotals, 'supplier-details-due'],
                            ] as [$supplierMetricLabel, $supplierMetricTotals, $supplierMetricClass]): ?>
                                <div class="<?= e($supplierMetricClass) ?>">
                                    <dt><?= e($supplierMetricLabel) ?></dt>
                                    <dd>
                                        <?php foreach ($metricRows($supplierMetricTotals) as $supplierMetric): ?>
                                            <span><?= e($supplierMetric['currency'] . ' ' . $supplierMetric['amount']) ?></span>
                                        <?php endforeach; ?>
                                    </dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                        <div class="supplier-details-scroll" tabindex="0" role="region" aria-labelledby="supplier-details-summary-title">
                        <table class="legacy-table supplier-details-summary-table">
                            <thead><tr><th>Code</th><th>Supplier</th><th>Mode</th><th>Curr.</th><th>Gross</th><th>Prepaid Available</th><th>Paid</th><th>Balance</th></tr></thead>
                            <tbody>
                            <?php foreach (($supplierFoundation['suppliers'] ?? []) as $supplierRow): ?>
                                <tr>
                                    <td><?= e((string) ($supplierRow['code'] ?? '')) ?></td>
                                    <td><?= e((string) ($supplierRow['name'] ?? '')) ?></td>
                                    <td><?= e((string) ($supplierModeOptions[(string) ($supplierRow['mode'] ?? '')] ?? ucwords(str_replace('_', ' ', (string) ($supplierRow['mode'] ?? ''))))) ?></td>
                                    <td><?= e((string) ($supplierRow['currency'] ?? '')) ?></td>
                                    <td><?= e($formatMoney((float) ($supplierRow['grossObligation'] ?? 0))) ?></td>
                                    <td class="supplier-details-available"><?= e($formatMoney((float) ($supplierRow['advanceBalance'] ?? 0))) ?></td>
                                    <td><?= e($formatMoney((float) ($supplierRow['totalPaid'] ?? 0))) ?></td>
                                    <td class="supplier-details-due"><?= e($formatMoney((float) ($supplierRow['balanceDue'] ?? 0))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (($supplierFoundation['suppliers'] ?? []) === []): ?><tr><td colspan="8" class="empty-cell">No suppliers linked to this invoice yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                        </div>
                    </article>
                    <article>
                        <h3 id="supplier-details-position-title">Service Supplier Position</h3>
                        <div class="supplier-details-scroll" tabindex="0" role="region" aria-labelledby="supplier-details-position-title">
                        <table class="legacy-table supplier-details-position-table">
                            <thead><tr><th>Supplier</th><th>Svc Line</th><th>Curr.</th><th>Gross</th><th>Adv. Used</th><th>Paid</th><th>Balance</th><th>Due</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach (($supplierFoundation['obligations'] ?? []) as $obligationRow): ?>
                                <tr>
                                    <td><?= e((string) ($obligationRow['supplier'] ?? '')) ?></td>
                                    <td><?= e((string) ($obligationRow['serviceLineReference'] ?? '')) ?></td>
                                    <td><?= e((string) ($obligationRow['currency'] ?? '')) ?></td>
                                    <td><?= e($formatMoney((float) ($obligationRow['grossAmount'] ?? 0))) ?></td>
                                    <td><?= e($formatMoney((float) ($obligationRow['advanceAppliedAmount'] ?? 0))) ?></td>
                                    <td><?= e($formatMoney((float) ($obligationRow['paymentAllocatedAmount'] ?? 0))) ?></td>
                                    <td class="supplier-details-due"><?= e($formatMoney((float) ($obligationRow['balanceDueAmount'] ?? 0))) ?></td>
                                    <td><?= e((string) ($obligationRow['dueDate'] ?? '')) ?></td>
                                    <td><?= e((string) ($obligationRow['status'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (($supplierFoundation['obligations'] ?? []) === []): ?><tr><td colspan="9" class="empty-cell">No supplier obligations recorded yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                        </div>
                    </article>
                    <div class="supplier-position-read-only-notice">
                        <span>Record payments on the supplier account. Excess payments become supplier advance.</span>
                        <a class="btn btn-primary btn-sm" href="<?= e($globalSupplierPaymentUrl) ?>">Pay Supplier</a>
                    </div>
                    <?php if ($showSupplierPaymentOperationalActions): ?>
                    <article>
                        <h3>Pay Outstanding Supplier Balance</h3>
                        <?php if ($supplierPaymentRecreateDraft !== null): ?>
                            <div class="workspace-feedback workspace-feedback--inline" style="display:block;margin-bottom:12px;">
                                Draft loaded from voided supplier payment <strong><?= e((string) ($supplierPaymentRecreateDraft['paymentNo'] ?? '')) ?></strong>.
                                Review values below, select the payable rows again, and save to create a brand new payment.
                                <a href="<?= e($supplierRecreateClearUrl) ?>" style="margin-left:8px;">Clear Draft</a>
                            </div>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('/workspace/suppliers/payments/simple-save')) ?>" data-simple-postpaid-form data-supplier-duplicate-check-url="<?= e(url('/suppliers/payments/similar')) ?>">
                            <?= \App\Helpers\Csrf::input() ?>
                            <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                            <input type="hidden" name="branch_id" value="<?= e((string) $workspaceBooking['branchId']) ?>">
                            <input type="hidden" name="supplier_payment_currency" value="" data-simple-postpaid-currency-input>
                            <table class="legacy-table top-gap">
                                <thead><tr><th><label class="global-settlement-select-all">Select <input type="checkbox" data-simple-postpaid-select-all aria-label="Select all supplier payable rows"></label></th><th>Supplier</th><th>Svc Line</th><th>Curr.</th><th>Due</th><th>Outstanding</th></tr></thead>
                                <tbody>
                                <?php foreach (($supplierFoundation['openObligations'] ?? []) as $openObligation): ?>
                                    <tr>
                                        <td><input type="checkbox" name="simple_supplier_obligation_id[]" value="<?= e((string) ($openObligation['id'] ?? 0)) ?>" data-simple-postpaid-select data-supplier-id="<?= e((string) ($openObligation['supplierId'] ?? 0)) ?>" data-supplier-name="<?= e((string) ($openObligation['supplier'] ?? '')) ?>" data-currency="<?= e((string) ($openObligation['currency'] ?? '')) ?>" data-balance="<?= e((string) number_format((float) ($openObligation['netPayableAmount'] ?? 0), 2, '.', '')) ?>"></td>
                                        <td><?= e((string) ($openObligation['supplier'] ?? '')) ?></td>
                                        <td><?= e((string) ($openObligation['serviceLineReference'] ?? '')) ?></td>
                                        <td><?= e((string) ($openObligation['currency'] ?? '')) ?></td>
                                        <td><?= e((string) ($openObligation['dueDate'] ?? '')) ?></td>
                                        <td><?= e($formatMoney((float) ($openObligation['netPayableAmount'] ?? 0))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (($supplierFoundation['openObligations'] ?? []) === []): ?><tr><td colspan="6" class="empty-cell">No open supplier obligations to settle.</td></tr><?php endif; ?>
                                </tbody>
                            </table>
                            <div class="supplier-simple-payment-feedback top-gap" data-simple-postpaid-feedback><?= ($supplierFoundation['openObligations'] ?? []) === [] ? 'No open supplier payable is available to settle.' : 'Please select at least one supplier payable.' ?></div>
                            <div class="station-form-grid station-form-grid--6 station-form-grid--inline">
                                <label class="station-field span-2"><span>Selected Supplier(s)</span><input type="text" value="" data-simple-postpaid-supplier-display readonly placeholder="Select payable rows"></label>
                                <label class="station-field span-1"><span>Date</span><input type="date" name="supplier_payment_date" value="<?= e($supplierDraftDate) ?>"></label>
                                <label class="station-field span-1"><span>Currency</span><input type="text" value="" data-simple-postpaid-currency-display readonly placeholder="--"></label>
                                <label class="station-field span-2"><span>Amount</span><input type="number" step="0.01" name="supplier_paid_amount" value="<?= e($supplierDraftAmount) ?>" data-simple-postpaid-amount></label>
                                <label class="station-field span-2"><span>Method</span><select name="supplier_payment_method"><?php foreach ($paymentMethodOptions as $paymentMethodValue => $paymentMethodLabel): ?><option value="<?= e((string) $paymentMethodValue) ?>" <?= $supplierDraftMethod === (string) $paymentMethodValue ? 'selected' : '' ?>><?= e((string) $paymentMethodLabel) ?></option><?php endforeach; ?></select></label>
                                <label class="station-field span-2" data-supplier-treasury-row hidden><span>Source Account</span><select name="supplier_treasury_account_id" data-supplier-treasury-select><option value="">Select account</option></select></label>
                                <div class="station-field span-2" data-supplier-exchange-row hidden>
                                    <span>Funding Currency</span>
                                    <input type="hidden" name="supplier_exchange_rate_to_booking" value="" data-supplier-exchange-input>
                                    <div class="supplier-currency-review-control">
                                        <button class="btn btn-sm" type="button" data-supplier-exchange-review>Review Currency Conversion</button>
                                        <small class="muted-text" data-supplier-exchange-note>Confirm how the payment amount should be handled.</small>
                                    </div>
                                </div>
                                <label class="station-field span-2"><span>Reference</span><input type="text" name="supplier_reference_number" value="<?= e($supplierDraftReferenceNumber) ?>"></label>
                                <label class="station-field span-3"><span>Bank / Card Detail</span><input type="text" name="supplier_bank_card_detail" value="<?= e($supplierDraftBankCardDetail) ?>"></label>
                                <label class="station-field span-3"><span>Remarks</span><input type="text" name="supplier_payment_remarks" value="<?= e($supplierDraftRemarks) ?>"></label>
                            </div>
                            <div class="supplier-simple-payment-summary top-gap">
                                <span>Selected outstanding total:</span>
                                <strong data-simple-postpaid-total>0</strong>
                            </div>
                            <div class="station-command-buttons top-gap"><button class="btn btn-primary btn-sm" type="submit" data-simple-postpaid-submit data-booking-gated-control <?= $workspaceBooking['id'] > 0 ? '' : 'disabled' ?>>Save Payment</button></div>
                        </form>
                    </article>
                    <?php
                    $sameCurrencyAdvancePayables = [];
                    foreach (($supplierFoundation['openObligations'] ?? []) as $openObligation) {
                        $matchingAdvances = array_values(array_filter(
                            $supplierFoundation['advances'] ?? [],
                            static fn (array $advance): bool => (int) ($advance['supplierId'] ?? 0) === (int) ($openObligation['supplierId'] ?? 0)
                                && (string) ($advance['currency'] ?? '') === (string) ($openObligation['currency'] ?? '')
                                && (float) ($advance['availableAmount'] ?? 0) > 0.005
                        ));
                        if ((float) ($openObligation['netPayableAmount'] ?? 0) > 0.005 && $matchingAdvances !== []) {
                            $sameCurrencyAdvancePayables[] = ['payable' => $openObligation, 'advances' => $matchingAdvances];
                        }
                    }
                    ?>
                    <?php if ($sameCurrencyAdvancePayables !== []): ?>
                    <article>
                        <h3>Apply Existing Supplier Advance</h3>
                        <p>Use an available credit for this supplier instead of making another payment. Choose the exact amount; nothing is applied until you confirm.</p>
                        <table class="legacy-table">
                            <thead><tr><th>Supplier</th><th>Service</th><th>Open Payable</th><th>Advance and Amount</th></tr></thead>
                            <tbody>
                            <?php foreach ($sameCurrencyAdvancePayables as $pair): ?>
                                <?php $openObligation = $pair['payable']; ?>
                                <tr>
                                    <td><?= e((string) ($openObligation['supplier'] ?? '')) ?></td>
                                    <td><?= e((string) ($openObligation['serviceLineReference'] ?? '')) ?></td>
                                    <td><?= e((string) ($openObligation['currency'] ?? '')) ?> <?= e($formatMoney((float) ($openObligation['netPayableAmount'] ?? 0))) ?></td>
                                    <td>
                                        <form method="post" action="<?= e(url('/workspace/suppliers/advances/apply')) ?>" class="station-form-grid station-form-grid--6 station-form-grid--inline" onsubmit="return confirm('Apply this existing supplier advance to the selected payable? No new cash payment will be made.');">
                                            <?= \App\Helpers\Csrf::input() ?>
                                            <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                                            <input type="hidden" name="supplier_obligation_id" value="<?= e((string) ($openObligation['id'] ?? 0)) ?>">
                                            <label class="station-field span-3"><span>Available advance</span><select name="supplier_advance_id" required>
                                                <?php foreach ($pair['advances'] as $advance): ?>
                                                    <option value="<?= e((string) ($advance['id'] ?? 0)) ?>"><?= e((string) ($advance['referenceNo'] ?? 'Advance')) ?> / <?= e((string) ($advance['currency'] ?? '')) ?> <?= e($formatMoney((float) ($advance['availableAmount'] ?? 0))) ?> available</option>
                                                <?php endforeach; ?>
                                            </select></label>
                                            <label class="station-field span-2"><span>Amount to use</span><input type="number" name="advance_apply_amount" min="0.01" max="<?= e(number_format((float) ($openObligation['netPayableAmount'] ?? 0), 2, '.', '')) ?>" step="0.01" required></label>
                                            <div class="station-command-buttons span-1"><button class="btn btn-primary btn-sm" type="submit">Apply</button></div>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </article>
                    <?php endif; ?>
                    <article>
                        <details class="supplier-dashboard-advanced">
                            <summary>Advanced: Manual Allocation</summary>
                            <div class="supplier-dashboard-advanced__body">
                                <article>
                                    <h3>Record Supplier Payment</h3>
                                    <?php if ($supplierPaymentRecreateDraft !== null): ?>
                                        <div class="workspace-feedback workspace-feedback--inline" style="display:block;margin-bottom:12px;">
                                            Recreate helper is active for supplier payment <strong><?= e((string) ($supplierPaymentRecreateDraft['paymentNo'] ?? '')) ?></strong>.
                                            This is a fresh draft only; the old payment stays voided and unchanged.
                                        </div>
                                    <?php endif; ?>
                                    <form method="post" action="<?= e(url('/workspace/suppliers/payments/save')) ?>" data-supplier-duplicate-check-url="<?= e(url('/suppliers/payments/similar')) ?>">
                                        <?= \App\Helpers\Csrf::input() ?>
                                        <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                                        <input type="hidden" name="branch_id" value="<?= e((string) $workspaceBooking['branchId']) ?>">
                                        <div class="station-form-grid station-form-grid--6 station-form-grid--inline">
                                            <label class="station-field span-2"><span>Supplier</span><select name="supplier_id" required>
                                                <option value="">Select supplier</option>
                                                <?php foreach ($serviceSupplierOptions as $supplierOption): ?>
                                                    <?php
                                                    $supplierOptionId = (int) ($supplierOption['id'] ?? 0);
                                                    $supplierOptionName = trim((string) ($supplierOption['name'] ?? 'Supplier'));
                                                    $supplierOptionCode = trim((string) ($supplierOption['code'] ?? ''));
                                                    $supplierOptionBranchName = trim((string) ($supplierOption['branch_name'] ?? ''));
                                                    $supplierOptionCurrency = trim((string) ($supplierOption['default_currency'] ?? ''));
                                                    $supplierOptionLabel = $supplierOptionName;
                                                    if ($supplierOptionBranchName !== '') {
                                                        $supplierOptionLabel .= ' / ' . $supplierOptionBranchName;
                                                    }
                                                    if ($supplierOptionCurrency !== '') {
                                                        $supplierOptionLabel .= ' / ' . $supplierOptionCurrency;
                                                    }
                                                    if ($supplierOptionCode !== '') {
                                                        $supplierOptionLabel .= ' / ' . $supplierOptionCode;
                                                    }
                                                    ?>
                                                    <option value="<?= e((string) $supplierOptionId) ?>" <?= $supplierDraftId === $supplierOptionId ? 'selected' : '' ?>><?= e($supplierOptionLabel) ?></option>
                                                <?php endforeach; ?>
                                            </select></label>
                                            <label class="station-field span-2"><span>Date</span><input type="date" name="supplier_payment_date" value="<?= e($supplierDraftDate) ?>"></label>
                                            <label class="station-field span-2"><span>Currency</span><select name="supplier_payment_currency"><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>" <?= $supplierDraftCurrency === $currencyOption ? 'selected' : '' ?>><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                                            <label class="station-field span-2"><span>Amount</span><input type="number" step="0.01" name="supplier_paid_amount" value="<?= e($supplierDraftAmount) ?>"></label>
                                            <label class="station-field span-2"><span>Method</span><select name="supplier_payment_method"><?php foreach ($paymentMethodOptions as $paymentMethodValue => $paymentMethodLabel): ?><option value="<?= e((string) $paymentMethodValue) ?>" <?= $supplierDraftMethod === (string) $paymentMethodValue ? 'selected' : '' ?>><?= e((string) $paymentMethodLabel) ?></option><?php endforeach; ?></select></label>
                                            <label class="station-field span-2" data-supplier-treasury-row hidden><span>Source Account</span><select name="supplier_treasury_account_id" data-supplier-treasury-select><option value="">Select account</option></select></label>
                                            <div class="station-field span-2" data-supplier-exchange-row hidden>
                                                <span>Funding Currency</span>
                                                <input type="hidden" name="supplier_exchange_rate_to_booking" value="" data-supplier-exchange-input>
                                                <div class="supplier-currency-review-control">
                                                    <button class="btn btn-sm" type="button" data-supplier-exchange-review>Review Currency Conversion</button>
                                                    <small class="muted-text" data-supplier-exchange-note>Confirm how the payment amount should be handled.</small>
                                                </div>
                                            </div>
                                            <label class="station-field span-2"><span>Status</span><select name="supplier_payment_status"><option value="paid">Paid</option><?php if ($canPostServiceEvents): ?><option value="void">Void</option><?php endif; ?></select></label>
                                            <label class="station-field span-3"><span>Reference</span><input type="text" name="supplier_reference_number" value="<?= e($supplierDraftReferenceNumber) ?>"></label>
                                            <label class="station-field span-3"><span>Bank / Card Detail</span><input type="text" name="supplier_bank_card_detail" value="<?= e($supplierDraftBankCardDetail) ?>"></label>
                                            <label class="station-field span-2"><span>Charges</span><input type="number" step="0.01" name="supplier_charges_amount" value="0.00"></label>
                                            <label class="station-field span-4"><span>Remarks</span><input type="text" name="supplier_payment_remarks" value="<?= e($supplierDraftRemarks) ?>"></label>
                                        </div>
                                    <div class="station-command-buttons top-gap"><button class="btn btn-sm" type="submit" data-booking-gated-control <?= $workspaceBooking['id'] > 0 ? '' : 'disabled' ?>>Save Manual Supplier Payment</button></div>
                                    </form>
                                </article>
                                <article>
                                    <h3>Allocate Supplier Payment</h3>
                                    <form method="post" action="<?= e(url('/workspace/suppliers/payments/allocate')) ?>">
                                        <?= \App\Helpers\Csrf::input() ?>
                                        <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                                        <div class="station-form-grid station-form-grid--6 station-form-grid--inline">
                                            <label class="station-field span-4"><span>Unallocated Payment</span><select name="supplier_payment_id"><?php foreach (($supplierFoundation['allocatablePayments'] ?? []) as $allocatablePayment): ?><option value="<?= e((string) ($allocatablePayment['id'] ?? 0)) ?>"><?= e((string) (($allocatablePayment['paymentNo'] ?? '') . ' / ' . ($allocatablePayment['supplier'] ?? '') . ' / ' . ($allocatablePayment['currency'] ?? '') . ' ' . $formatMoney((float) ($allocatablePayment['unallocatedAmount'] ?? 0)))) ?></option><?php endforeach; ?></select></label>
                                        </div>
                                        <table class="legacy-table top-gap">
                                            <thead><tr><th>Supplier</th><th>Svc Line</th><th>Curr.</th><th>Balance</th><th>Allocate</th><th>Note</th></tr></thead>
                                            <tbody>
                                            <?php foreach (($supplierFoundation['openObligations'] ?? []) as $openObligation): ?>
                                                <tr>
                                                    <td><?= e((string) ($openObligation['supplier'] ?? '')) ?></td>
                                                    <td><?= e((string) ($openObligation['serviceLineReference'] ?? '')) ?></td>
                                                    <td><?= e((string) ($openObligation['currency'] ?? '')) ?></td>
                                                    <td><?= e($formatMoney((float) ($openObligation['netPayableAmount'] ?? 0))) ?></td>
                                                    <td><input type="hidden" name="supplier_allocation_obligation_id[]" value="<?= e((string) ($openObligation['id'] ?? 0)) ?>"><input type="number" step="0.01" name="supplier_allocation_amount[]" value="0.00"></td>
                                                    <td><input type="text" name="supplier_allocation_note[]" value=""></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if (($supplierFoundation['openObligations'] ?? []) === []): ?><tr><td colspan="6" class="empty-cell">No open supplier obligations to allocate.</td></tr><?php endif; ?>
                                            </tbody>
                                        </table>
                                    <div class="station-command-buttons top-gap"><button class="btn btn-sm" type="submit" data-booking-gated-control <?= $workspaceBooking['id'] > 0 ? '' : 'disabled' ?>>Allocate Supplier Payment</button></div>
                                    </form>
                                </article>
                                <article>
                                    <h3>Use Different-Currency Supplier Advance</h3>
                                    <form method="post" action="<?= e(url('/workspace/suppliers/advances/apply-fx')) ?>" onsubmit="return confirm('Use a supplier advance in a different currency? Confirm the exact rate before posting.');">
                                        <?= \App\Helpers\Csrf::input() ?>
                                        <input type="hidden" name="booking_id" value="<?= e((string) $workspaceBooking['id']) ?>">
                                        <div class="station-form-grid station-form-grid--6 station-form-grid--inline">
                                            <label class="station-field span-3"><span>Payable to Cover</span><select name="supplier_obligation_id">
                                                <?php foreach (($supplierFoundation['openObligations'] ?? []) as $openObligation): ?>
                                                    <?php if ((float) ($openObligation['netPayableAmount'] ?? 0) > 0): ?>
                                                        <option value="<?= e((string) ($openObligation['id'] ?? 0)) ?>"><?= e((string) (($openObligation['supplier'] ?? '') . ' / ' . ($openObligation['serviceLineReference'] ?? '') . ' / ' . ($openObligation['currency'] ?? '') . ' ' . $formatMoney((float) ($openObligation['netPayableAmount'] ?? 0)))) ?></option>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </select></label>
                                            <label class="station-field span-3"><span>Advance to Use</span><select name="supplier_advance_id">
                                                <?php foreach (($supplierFoundation['advances'] ?? []) as $advanceRow): ?>
                                                    <?php if ((float) ($advanceRow['availableAmount'] ?? 0) > 0): ?>
                                                        <option value="<?= e((string) ($advanceRow['id'] ?? 0)) ?>"><?= e((string) (($advanceRow['supplier'] ?? '') . ' / ' . ($advanceRow['currency'] ?? '') . ' available ' . $formatMoney((float) ($advanceRow['availableAmount'] ?? 0)))) ?></option>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </select></label>
                                            <label class="station-field span-2"><span>Amount to Cover</span><input type="number" step="0.01" name="advance_apply_amount" value="0.00"></label>
                                            <label class="station-field span-2"><span>Rate Date</span><input type="date" name="exchange_rate_effective_date" value="<?= e(date('Y-m-d')) ?>"></label>
                                            <label class="station-field span-2"><span>Rate</span><input type="number" step="0.00000001" name="exchange_rate" value="0.00000000" placeholder="1 advance = payable"></label>
                                            <label class="station-field span-6"><span>Note</span><input type="text" name="application_note" value="" placeholder="Example: Approved AED advance use for PKR payable"></label>
                                        </div>
                                        <div class="station-command-buttons top-gap"><button class="btn btn-sm" type="submit" data-booking-gated-control <?= $workspaceBooking['id'] > 0 ? '' : 'disabled' ?>>Apply Different-Currency Advance</button></div>
                                    </form>
                                </article>
                            </div>
                        </details>
                    </article>
                    <?php endif; ?>
                    <article>
                        <h3 id="supplier-details-payments-title">Supplier Payments</h3>
                        <div class="supplier-details-scroll" tabindex="0" role="region" aria-labelledby="supplier-details-payments-title">
                        <table class="legacy-table supplier-details-payments-table">
                            <thead><tr><th>Payment No.</th><th>Supplier</th><th>Date</th><th>Curr.</th><th>Paid</th><th>Allocated</th><th>Open</th><th>Source</th><th>Status</th><th>Print</th><?php if ($showSupplierPaymentCorrectionActions): ?><th>Correct Supplier</th><?php endif; ?><?php if ($showSupplierPaymentOperationalActions): ?><th>Meta Edit</th><th>Void</th><th>Recreate</th><?php endif; ?></tr></thead>
                            <tbody>
                            <?php foreach (($supplierFoundation['payments'] ?? []) as $paymentRow): ?>
                                <?php
                                $supplierPaymentStatusRaw = str_replace(' ', '_', mb_strtolower(trim((string) ($paymentRow['statusRaw'] ?? $paymentRow['status'] ?? ''))));
                                $supplierPaymentPrintUrl = $workspaceBooking['id'] > 0
                                    ? url('/workspace/output?booking_id=' . $workspaceBooking['id'] . '&doc=supplier_voucher&supplier_payment_id=' . (int) ($paymentRow['id'] ?? 0))
                                    : '';
                                $supplierPaymentRecreateUrl = url('/workspace?booking_id=' . (int) ($workspaceBooking['id'] ?? 0) . '&recreate_supplier_payment_id=' . (int) ($paymentRow['id'] ?? 0) . '#dock-panel-suppliers');
                                ?>
                                <tr>
                                    <td><?= e((string) ($paymentRow['paymentNo'] ?? '')) ?></td>
                                    <td><?= e((string) ($paymentRow['supplier'] ?? '')) ?></td>
                                    <td><?= e((string) ($paymentRow['paymentDate'] ?? '')) ?></td>
                                    <td><?= e((string) ($paymentRow['currency'] ?? '')) ?></td>
                                    <td><?= e($formatMoney((float) ($paymentRow['paidAmount'] ?? 0))) ?></td>
                                    <td><?= e($formatMoney((float) ($paymentRow['allocatedAmount'] ?? 0))) ?></td>
                                    <td><?= e($formatMoney((float) ($paymentRow['unallocatedAmount'] ?? 0))) ?></td>
                                    <td><?= e((string) (($paymentRow['treasuryAccountName'] ?? '') !== '' ? $paymentRow['treasuryAccountName'] : ucwords(str_replace('_', ' ', (string) ($paymentRow['paymentMethod'] ?? ''))))) ?></td>
                                    <td><span class="payment-history-status <?= $supplierPaymentStatusRaw === 'void' ? 'payment-history-status--void' : ($supplierPaymentStatusRaw === 'fully_allocated' ? 'payment-history-status--complete' : 'payment-history-status--open') ?>"><?= e($formatStatusLabel($supplierPaymentStatusRaw)) ?></span></td>
                                    <td><?php if ($supplierPaymentPrintUrl !== ''): ?><a class="btn btn-sm" href="<?= e($supplierPaymentPrintUrl) ?>" target="_blank" rel="noopener">Print</a><?php else: ?>-<?php endif; ?></td>
                                    <?php if ($showSupplierPaymentCorrectionActions): ?>
                                    <td>
                                        <?php if ($supplierPaymentStatusRaw !== 'void'): ?>
                                        <form method="post" action="<?= e(url('/workspace/suppliers/payments/supplier-correct')) ?>" class="supplier-payment-counterparty-form">
                                            <?= \App\Helpers\Csrf::input() ?>
                                            <input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>">
                                            <input type="hidden" name="supplier_payment_id" value="<?= e((string) ($paymentRow['id'] ?? 0)) ?>">
                                            <select name="replacement_supplier_id" required aria-label="Correct supplier for <?= e((string) ($paymentRow['paymentNo'] ?? 'payment')) ?>">
                                                <option value="">Select correct supplier</option>
                                                <?php foreach ($serviceSupplierOptions as $supplierOption): ?>
                                                    <?php $replacementSupplierId = (int) ($supplierOption['id'] ?? 0); ?>
                                                    <option value="<?= e((string) $replacementSupplierId) ?>" <?= $replacementSupplierId === (int) ($paymentRow['supplierId'] ?? 0) ? 'disabled' : '' ?>><?= e((string) ($supplierOption['name'] ?? 'Supplier')) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="text" name="correction_reason" value="" placeholder="Optional note" maxlength="500">
                                            <button class="btn btn-primary btn-sm" type="submit">Change Supplier</button>
                                        </form>
                                        <?php else: ?>-<?php endif; ?>
                                    </td>
                                    <?php endif; ?>
                                    <?php if ($showSupplierPaymentOperationalActions): ?>
                                    <td><form method="post" action="<?= e(url('/workspace/suppliers/payments/metadata-save')) ?>" style="display:grid;gap:6px;min-width:190px;"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="booking_id" value="<?= e((string) ($workspaceBooking['id'] ?? 0)) ?>"><input type="hidden" name="supplier_payment_id" value="<?= e((string) ($paymentRow['id'] ?? 0)) ?>"><input type="text" name="supplier_reference_number" value="<?= e((string) ($paymentRow['referenceNumber'] ?? '')) ?>" placeholder="Reference" maxlength="100"><input type="text" name="supplier_bank_card_detail" value="<?= e((string) ($paymentRow['bankCardDetail'] ?? '')) ?>" placeholder="Bank / Card detail" maxlength="190"><input type="text" name="supplier_payment_remarks" value="<?= e((string) ($paymentRow['remarks'] ?? '')) ?>" placeholder="Remarks" maxlength="4000"><button class="btn btn-sm" type="submit">Save Notes</button></form></td>
                                    <td><?php if ($canPostServiceEvents && $supplierPaymentStatusRaw !== 'void'): ?><a class="btn btn-sm" href="<?= e(url('/suppliers/payments/void-impact?supplier_payment_id=' . (int) ($paymentRow['id'] ?? 0))) ?>">Review &amp; Void</a><?php else: ?>-<?php endif; ?></td>
                                    <td><?php if ($supplierPaymentStatusRaw === 'void'): ?><a class="btn btn-sm" href="<?= e($supplierPaymentRecreateUrl) ?>">Recreate</a><?php else: ?>-<?php endif; ?></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (($supplierFoundation['payments'] ?? []) === []): ?><tr><td colspan="<?= 10 + ($showSupplierPaymentCorrectionActions ? 1 : 0) + ($showSupplierPaymentOperationalActions ? 3 : 0) ?>" class="empty-cell">No supplier payments recorded for this invoice yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                        </div>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal customer-picker-modal--child financial-finder-modal financial-finder-modal--prepaid" data-global-prepaid-supplier-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-global-prepaid-supplier-close></div>
        <div class="customer-picker-modal__dialog global-prepaid-supplier-modal financial-finder-dialog" role="dialog" aria-modal="true" aria-labelledby="global-prepaid-supplier-title">
            <header class="customer-picker-modal__header global-prepaid-supplier-modal__header financial-finder-header">
                <div>
                    <strong id="global-prepaid-supplier-title">Prepaid Supplier Payment</strong>
                    <span>Deposit funds with a supplier for future bookings.</span>
                </div>
                <button class="btn btn-sm" type="button" data-global-prepaid-supplier-close>Close</button>
            </header>
            <div class="customer-picker-modal__body financial-finder-body">
                <div class="legacy-modal-grid financial-finder-results">
                    <article class="financial-finder-card financial-finder-card--form">
                        <h3>Supplier Advance Details</h3>
                        <form method="post" action="<?= e(url('/suppliers/advances/save')) ?>" class="global-prepaid-supplier-form" data-global-prepaid-supplier-form>
                            <?= \App\Helpers\Csrf::input() ?>
                            <div class="station-form-grid station-form-grid--6 global-prepaid-supplier-form-grid">
                                <label class="station-field span-2"><span>Branch</span><select name="branch_id" data-global-prepaid-branch><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) $branchRow['id']) ?>" <?= (int) $branchRow['id'] === $globalPrepaidDefaultBranchId ? 'selected' : '' ?>><?= e((string) $branchRow['name']) ?></option><?php endforeach; ?></select></label>
                                <label class="station-field span-2"><span>Supplier</span><select name="supplier_name" data-global-prepaid-supplier>
                                    <option value="">Select supplier</option>
                                    <?php foreach ($serviceSupplierOptions as $supplierOption): ?>
                                        <?php $supplierOptionName = trim((string) ($supplierOption['name'] ?? '')); ?>
                                        <?php if ($supplierOptionName !== ''): ?>
                                            <option value="<?= e($supplierOptionName) ?>"><?= e($supplierOptionName) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <option value="__add_supplier__">+ Add new supplier...</option>
                                </select></label>
                                <label class="station-field span-2"><span>Currency</span><select name="advance_currency" data-global-prepaid-currency><?php foreach (['PKR', 'AED', 'USD'] as $currencyOption): ?><option value="<?= e($currencyOption) ?>"><?= e($currencyOption) ?></option><?php endforeach; ?></select></label>
                                <label class="station-field span-2"><span>Payment Date</span><input type="date" name="advance_date" value="<?= e(date('Y-m-d')) ?>"></label>
                                <label class="station-field span-2"><span>Advance Amount</span><input type="number" min="0" step="1" name="advance_amount" value="0" data-global-prepaid-amount></label>
                                <label class="station-field span-2"><span>Payment Method</span><select name="advance_payment_method" data-global-prepaid-method><option value="cash">Cash</option><option value="bank_transfer">Bank Transfer</option></select></label>
                                <label class="station-field span-2"><span>Source Account</span><select name="advance_treasury_account_id" data-global-prepaid-treasury required><option value="">Select source account</option></select></label>
                                <label class="station-field span-2"><span>Reference</span><input type="text" name="advance_reference_number" value=""></label>
                                <label class="station-field span-2"><span>Remarks</span><input type="text" name="advance_remarks" value=""></label>
                            </div>
                            <div class="workspace-feedback workspace-feedback--inline" data-global-prepaid-supplier-feedback hidden></div>
                            <div class="station-command-buttons top-gap global-prepaid-supplier-actions">
                                <button class="btn btn-primary btn-sm" type="submit" data-global-prepaid-supplier-submit>Save Prepaid Supplier Payment</button>
                            </div>
                        </form>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal customer-picker-modal--child" data-new-customer-modal hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-new-customer-close onclick="return window.workspaceCloseStandaloneEditCustomerModal && window.workspaceCloseStandaloneEditCustomerModal(event)"></div>
        <div class="customer-picker-modal__dialog new-customer-modal" role="dialog" aria-modal="true" aria-labelledby="new-customer-title">
            <header class="customer-picker-modal__header new-customer-modal__header">
                <div>
                    <strong id="new-customer-title" data-new-customer-title>New Customer</strong>
                </div>
                <button class="btn btn-sm" type="button" data-new-customer-close onclick="return window.workspaceCloseStandaloneEditCustomerModal && window.workspaceCloseStandaloneEditCustomerModal(event)">Close</button>
            </header>
            <div class="customer-picker-modal__body new-customer-modal__body">
                <form method="post" action="<?= e(url('/workspace/travelers/save')) ?>" class="new-customer-form" data-new-customer-form>
                    <?= \App\Helpers\Csrf::input() ?>
                    <input type="hidden" name="booking_id" value="0">
                    <input type="hidden" name="traveler_id" value="0" data-new-customer-traveler-id>
                    <input type="hidden" name="traveler_role" value="lead">
                    <input type="hidden" name="address" value="">
                    <fieldset class="new-customer-section">
                        <legend>Identity and Passport</legend>
                        <div class="new-customer-grid">
                            <label class="station-field"><span>Branch</span><select name="traveler_branch_id"><?php foreach ($branchOptions as $branchRow): ?><option value="<?= e((string) $branchRow['id']) ?>" <?= (int) $branchRow['id'] === (int) $workspaceBooking['branchId'] ? 'selected' : '' ?>><?= e((string) $branchRow['name']) ?></option><?php endforeach; ?></select></label>
                            <label class="station-field new-customer-required"><span>First Name <small>Required</small></span><input type="text" name="first_name" value="" required data-new-customer-focus></label>
                            <label class="station-field"><span>Family Name</span><input type="text" name="last_name" value=""></label>
                            <label class="station-field"><span>Family ID</span><input type="text" name="family_id" value=""></label>
                            <label class="station-field"><span>Gender</span><select name="gender"><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option><option value="unspecified" selected>Unspecified</option></select></label>
                            <label class="station-field"><span>Date of Birth</span><input type="date" name="date_of_birth" value=""></label>
                            <label class="station-field"><span>Passport No.</span><input type="text" name="passport_number" value=""></label>
                            <label class="station-field"><span>Passport Expiry</span><input type="date" name="passport_expiry" value=""></label>
                        </div>
                    </fieldset>
                    <fieldset class="new-customer-section">
                        <legend>Contact and Other Details</legend>
                        <div class="new-customer-grid">
                            <label class="station-field"><span>Phone</span><input type="text" inputmode="tel" name="mobile" value=""></label>
                            <label class="station-field"><span>Occupation</span><input type="text" name="occupation" value=""></label>
                            <label class="station-field"><span>Current Residence</span><input type="text" name="current_residence" value=""></label>
                            <label class="station-field"><span>Permanent Residence</span><input type="text" name="permanent_residence" value=""></label>
                            <label class="station-field"><span>Village</span><input type="text" name="village" value=""></label>
                            <label class="station-field"><span>District</span><input type="text" name="district" value=""></label>
                            <label class="station-field"><span>Color Tag</span><select name="color_tag"><option value="none" selected>None</option><option value="green">Green</option><option value="blue">Blue</option><option value="orange">Orange</option><option value="red">Red</option><option value="gold">Gold</option><option value="purple">Purple</option></select></label>
                            <label class="station-field"><span>Nationality</span><input type="text" name="nationality" value=""></label>
                            <label class="station-field new-customer-description"><span>Description</span><textarea rows="2" name="notes"></textarea></label>
                        </div>
                    </fieldset>
                    <div class="station-command-buttons top-gap new-customer-actions">
                        <button class="btn btn-primary btn-sm" type="submit" data-new-customer-submit>Save Customer</button>
                        <button class="btn btn-sm" type="button" data-offline-action="save-customer" hidden>Save Customer Offline</button>
                        <button class="btn btn-sm" type="button" data-new-customer-close onclick="return window.workspaceCloseStandaloneEditCustomerModal && window.workspaceCloseStandaloneEditCustomerModal(event)">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </section>

    <section class="customer-picker-modal customer-finder-modal" data-customer-picker hidden aria-hidden="true">
        <div class="customer-picker-modal__backdrop" data-customer-picker-close onclick="return window.workspaceCloseStandaloneCustomerModal && window.workspaceCloseStandaloneCustomerModal(event)"></div>
        <div class="customer-picker-modal__dialog customer-finder-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="customer-picker-title">
            <header class="customer-picker-modal__header customer-finder-modal__header">
                <div>
                    <strong id="customer-picker-title">Find Customer</strong>
                </div>
                <button class="btn btn-sm" type="button" data-customer-picker-close onclick="return window.workspaceCloseStandaloneCustomerModal && window.workspaceCloseStandaloneCustomerModal(event)">Close</button>
            </header>
            <div class="customer-picker-modal__body customer-finder-modal__body">
                <label class="station-field station-field--full customer-finder-modal__search">
                    <span>Search</span>
                    <input type="text" value="" placeholder="Name, family ID, passport, phone, village or district" autocomplete="off" data-customer-picker-input>
                </label>
                <div class="dense-table-wrap customer-finder-modal__table" tabindex="0" role="region" aria-label="Customer matches">
                    <table class="dense-table customer-picker-table">
                        <thead><tr><th>Name</th><th>Family ID</th><th>Passport</th><th>Phone</th><th>Location</th><th>Color</th><th>Action</th></tr></thead>
                        <tbody data-customer-picker-results></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <script id="workspace-service-lines-data" type="application/json"><?= $serviceLinesJson ?></script>
    <script id="workspace-travelers-data" type="application/json"><?= $travelersJson ?></script>
    <script id="workspace-customer-directory-data" type="application/json"><?= $customerDirectoryJson ?></script>
    <script id="workspace-customer-open-receivables-data" type="application/json"><?= $customerOpenReceivablesJson ?></script>
    <script id="workspace-daily-settlement-rates-data" type="application/json"><?= $dailySettlementRatesJson ?></script>
    <script id="workspace-payment-receipts-data" type="application/json"><?= $paymentReceiptsJson ?></script>
    <script id="workspace-payment-allocations-data" type="application/json"><?= $paymentAllocationsJson ?></script>
    <script id="workspace-payment-treasury-accounts-data" type="application/json"><?= $paymentTreasuryAccountsJson ?></script>
    <script id="workspace-service-suppliers-data" type="application/json"><?= $serviceSupplierOptionsJson ?></script>
    <script id="workspace-business-sources-data" type="application/json"><?= $businessSourceOptionsJson ?></script>
    <script id="workspace-branch-options-data" type="application/json"><?= json_encode(array_map(static fn (array $branch): array => [
        'id' => (int) ($branch['id'] ?? 0),
        'name' => (string) ($branch['name'] ?? ''),
        'baseCurrency' => strtoupper(trim((string) ($branch['base_currency'] ?? 'PKR'))) ?: 'PKR',
    ], $branchOptions), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]' ?></script>
    <script>
        (function () {
            var init = function () {
            var station = document.querySelector('[data-workspace-station]');
            var field = document.getElementById('lead-traveler-focus');
            var anchor = station ? station.querySelector('[data-customer-inline-search]') : null;
            var panel = station ? station.querySelector('[data-customer-autocomplete-panel]') : null;
            var results = station ? station.querySelector('[data-customer-autocomplete-results]') : null;
            var dataNode = document.getElementById('workspace-customer-directory-data');
            var selectedCustomerId = station ? station.querySelector('[data-booking-selected-customer-id]') : null;
            var bookingMobileField = station ? station.querySelector('[data-booking-mobile-field]') : null;
            var bookingPassportField = station ? station.querySelector('[data-booking-passport-field]') : null;
            var summaryMobile = station ? station.querySelector('[data-customer-summary-mobile]') : null;
            var summaryFamily = station ? station.querySelector('[data-customer-summary-family]') : null;
            var summaryColor = station ? station.querySelector('[data-customer-summary-color]') : null;
            var servicePassengerField = station ? station.querySelector('[data-service-passenger-name]') : null;
            var serviceTravelerIdField = station ? station.querySelector('[data-service-field="travelerId"]') : null;
            var serviceIdField = station ? station.querySelector('[data-service-field="serviceId"]') : null;
            var travelerIdField = station ? station.querySelector('[data-traveler-field="travelerId"]') : null;
            var travelerNoField = station ? station.querySelector('[data-traveler-field="travelerNo"]') : null;
            var travelerTypeField = station ? station.querySelector('[data-traveler-field="type"]') : null;
            var travelerStatusField = station ? station.querySelector('[data-traveler-field="status"]') : null;
            var travelerRoleField = station ? station.querySelector('[data-traveler-field="travelerRole"]') : null;
            var travelerBranchIdField = station ? station.querySelector('[data-traveler-field="branchId"]') : null;
            var travelerFullNameField = station ? station.querySelector('[data-traveler-field="fullName"]') : null;
            var travelerGenderField = station ? station.querySelector('[data-traveler-field="gender"]') : null;
            var travelerDateOfBirthField = station ? station.querySelector('[data-traveler-field="dateOfBirth"]') : null;
            var travelerPassportNoField = station ? station.querySelector('[data-traveler-field="passportNo"]') : null;
            var travelerPassportExpiryField = station ? station.querySelector('[data-traveler-field="passportExpiry"]') : null;
            var travelerMobileField = station ? station.querySelector('[data-traveler-field="mobile"]') : null;
            var travelerAddressField = station ? station.querySelector('[data-traveler-field="address"]') : null;
            var travelerNationalityField = station ? station.querySelector('[data-traveler-field="nationality"]') : null;
            var travelerNotesField = station ? station.querySelector('[data-traveler-field="notes"]') : null;
            var activeTravelerReference = station ? station.querySelector('[data-active-traveler-reference]') : null;
            var pickerData = [];
            var filtered = [];
            var activeIndex = 0;

            if (!station || !field || !anchor || !panel || !results || !dataNode) {
                return;
            }

            try {
                pickerData = JSON.parse(dataNode.textContent || '[]');
            } catch (error) {
                pickerData = [];
            }

            if (!panel.classList.contains('customer-inline-picker--overlay')) {
                panel.classList.add('customer-inline-picker--overlay');
                document.body.appendChild(panel);
            }

            var normalize = function (value) {
                return String(value || '').trim().toLowerCase();
            };

            var colorLabel = function (value) {
                return String(value || '').replace(/_/g, ' ').replace(/\b\w/g, function (m) { return m.toUpperCase(); });
            };

            var fillValue = function (fieldNode, value) {
                if (!fieldNode) {
                    return;
                }

                fieldNode.value = value == null ? '' : String(value);
            };

            var customerLabel = function (customer) {
                return [
                    customer.first_name,
                    customer.last_name,
                    customer.full_name,
                    customer.family_id,
                    customer.passport_number,
                    customer.mobile,
                    customer.village,
                    customer.district,
                    customer.current_residence,
                    customer.permanent_residence,
                    customer.address,
                    customer.occupation,
                    customer.notes,
                    customer.nationality
                ].map(normalize).join(' ');
            };

            var positionPanel = function () {
                if (panel.hidden) {
                    return;
                }

                var rect = anchor.getBoundingClientRect();
                var viewportWidth = window.innerWidth;
                var viewportHeight = window.innerHeight;
                var horizontalPadding = 12;
                var verticalGap = 6;
                var panelWidth = Math.min(Math.max(rect.width, 720), viewportWidth - (horizontalPadding * 2));
                var left = Math.max(horizontalPadding, Math.min(rect.left, viewportWidth - panelWidth - horizontalPadding));

                panel.style.width = panelWidth + 'px';
                panel.style.maxWidth = (viewportWidth - (horizontalPadding * 2)) + 'px';
                panel.style.left = left + 'px';

                var panelHeight = panel.offsetHeight || 320;
                var spaceBelow = viewportHeight - rect.bottom - verticalGap - horizontalPadding;
                var spaceAbove = rect.top - verticalGap - horizontalPadding;
                var openAbove = spaceBelow < Math.min(panelHeight, 260) && spaceAbove > spaceBelow;
                var top = openAbove
                    ? Math.max(horizontalPadding, rect.top - panelHeight - verticalGap)
                    : Math.min(rect.bottom + verticalGap, viewportHeight - panelHeight - horizontalPadding);

                panel.style.top = Math.max(horizontalPadding, top) + 'px';
            };

            var hidePanel = function () {
                panel.hidden = true;
            };

            var applyCustomer = function (customer) {
                if (!customer) {
                    return;
                }

                station.dataset.hasSelectedCustomer = '1';
                if (selectedCustomerId) {
                    selectedCustomerId.value = String(customer.id || '');
                }
                field.value = customer.full_name || '';
                if (bookingMobileField) {
                    bookingMobileField.value = customer.mobile || '';
                }
                if (bookingPassportField) {
                    bookingPassportField.value = customer.passport_number || '';
                }
                if (summaryMobile) {
                    summaryMobile.value = customer.mobile || '';
                }
                if (summaryFamily) {
                    summaryFamily.value = customer.family_id || '-';
                }
                if (summaryColor) {
                    summaryColor.value = customer.color_tag ? colorLabel(customer.color_tag) : '-';
                }
                if (travelerIdField) {
                    fillValue(travelerIdField, customer.id || '');
                }
                if (travelerNoField) {
                    fillValue(travelerNoField, customer.id ? 'TRV-' + String(customer.id).padStart(3, '0') : 'TRV-DRAFT');
                }
                if (travelerTypeField) {
                    fillValue(travelerTypeField, 'Lead');
                }
                if (travelerStatusField) {
                    fillValue(travelerStatusField, 'Selected Customer Profile');
                }
                if (travelerRoleField) {
                    fillValue(travelerRoleField, 'lead');
                }
                if (travelerBranchIdField) {
                    fillValue(travelerBranchIdField, customer.branch_id || '');
                }
                if (travelerFullNameField) {
                    fillValue(travelerFullNameField, customer.full_name || '');
                }
                if (travelerGenderField) {
                    fillValue(travelerGenderField, customer.gender || 'unspecified');
                }
                if (travelerDateOfBirthField) {
                    fillValue(travelerDateOfBirthField, customer.date_of_birth || '');
                }
                if (travelerPassportNoField) {
                    fillValue(travelerPassportNoField, customer.passport_number || '');
                }
                if (travelerPassportExpiryField) {
                    fillValue(travelerPassportExpiryField, customer.passport_expiry || '');
                }
                if (travelerMobileField) {
                    fillValue(travelerMobileField, customer.mobile || '');
                }
                if (travelerAddressField) {
                    fillValue(travelerAddressField, customer.current_residence || customer.address || '');
                }
                if (travelerNationalityField) {
                    fillValue(travelerNationalityField, customer.nationality || '');
                }
                if (travelerNotesField) {
                    fillValue(travelerNotesField, customer.notes || '');
                }
                if (activeTravelerReference) {
                    activeTravelerReference.textContent = customer.id ? 'TRV-' + String(customer.id).padStart(3, '0') : 'TRV-DRAFT';
                }
                if (servicePassengerField && serviceTravelerIdField) {
                    var currentServiceId = serviceIdField ? parseInt(String(serviceIdField.value || '0'), 10) : 0;
                    var currentTravelerId = parseInt(String(serviceTravelerIdField.value || '0'), 10);
                    var currentPassengerName = String(servicePassengerField.value || '').trim().toLowerCase();
                    var selectedCustomerName = String(customer.full_name || '').trim().toLowerCase();
                    var shouldDefaultPassenger = currentServiceId <= 0 && (
                        currentPassengerName === ''
                        || currentTravelerId <= 0
                        || currentPassengerName === selectedCustomerName
                    );
                    if (shouldDefaultPassenger) {
                        fillValue(serviceTravelerIdField, customer.id || '');
                        fillValue(servicePassengerField, customer.full_name || '');
                    }
                }

                field.dispatchEvent(new Event('change', { bubbles: true }));
                hidePanel();
                station.dispatchEvent(new CustomEvent('workspace:customer-selected', { bubbles: true }));
            };

            var renderPanel = function () {
                results.innerHTML = '';

                if (!filtered.length) {
                    var empty = document.createElement('div');
                    empty.className = 'customer-inline-picker__empty';
                    empty.textContent = 'No customer matches this search.';
                    results.appendChild(empty);
                    panel.hidden = false;
                    positionPanel();
                    return;
                }

                filtered.forEach(function (customer, index) {
                    var row = document.createElement('button');
                    row.type = 'button';
                    row.className = 'customer-inline-picker__row' + (index === activeIndex ? ' is-active' : '');
                    row.innerHTML =
                        '<span class=\"customer-inline-picker__cell customer-inline-picker__cell--name\">' + (customer.full_name || '') + '</span>' +
                        '<span class=\"customer-inline-picker__cell customer-inline-picker__cell--id\">' + (customer.family_id || (customer.id ? '#' + customer.id : '-')) + '</span>' +
                        '<span class=\"customer-inline-picker__cell customer-inline-picker__cell--passport\">' + (customer.passport_number || '-') + '</span>' +
                        '<span class=\"customer-inline-picker__cell customer-inline-picker__cell--phone\">' + (customer.mobile || '-') + '</span>' +
                        '<span class=\"customer-inline-picker__cell customer-inline-picker__cell--address\">' + (customer.village || customer.district || customer.current_residence || customer.address || customer.notes || '-') + '</span>' +
                        '<span class=\"customer-inline-picker__cell customer-inline-picker__cell--address\">' + (customer.color_tag ? colorLabel(customer.color_tag) : '-') + '</span>';
                    row.addEventListener('mousedown', function (event) {
                        event.preventDefault();
                        applyCustomer(customer);
                    });
                    results.appendChild(row);
                });

                panel.hidden = false;
                positionPanel();
            };

            var openPanel = function () {
                var query = normalize(field.value);
                filtered = query === ''
                    ? pickerData.slice(0, 12)
                    : pickerData.filter(function (customer) { return customerLabel(customer).indexOf(query) !== -1; }).slice(0, 12);
                activeIndex = 0;
                renderPanel();
            };

            window.workspaceOpenInlineCustomerLookup = function () {
                openPanel();
            };

            window.workspaceHandleInlineCustomerLookupInput = function () {
                station.dataset.hasSelectedCustomer = '0';
                if (selectedCustomerId) {
                    selectedCustomerId.value = '';
                }
                openPanel();
            };

            window.workspaceHandleInlineCustomerLookupKeydown = function (event) {
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    activeIndex = Math.min(activeIndex + 1, Math.max(filtered.length - 1, 0));
                    renderPanel();
                    return;
                }

                if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    activeIndex = Math.max(activeIndex - 1, 0);
                    renderPanel();
                    return;
                }

                if (event.key === 'Enter') {
                    if (!panel.hidden) {
                        event.preventDefault();
                        applyCustomer(filtered[activeIndex] || null);
                    }
                    return;
                }

                if (event.key === 'Escape') {
                    hidePanel();
                }
            };

            document.addEventListener('click', function (event) {
                if (!anchor.contains(event.target) && !panel.contains(event.target)) {
                    hidePanel();
                }
            });

            window.addEventListener('resize', positionPanel);
            document.addEventListener('scroll', positionPanel, true);

            var focusMode = new URLSearchParams(window.location.search).get('focus');
            if (focusMode === 'customer') {
                window.setTimeout(function () {
                    field.focus();
                    field.select();
                    openPanel();
                }, 120);
            }
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init, { once: true });
                return;
            }

            init();
        })();
    </script>
    <script>
        (function () {
            var initStandaloneCustomerModal = function () {
                var station = document.querySelector('[data-workspace-station]');
                var findButton = station ? station.querySelector('[data-workspace-action="add-traveler"]') : null;
                var newCustomerButton = station ? station.querySelector('[data-workspace-action="new-customer"]') : null;
                var modal = station ? station.querySelector('[data-customer-picker]') : null;
                var closeButtons = station ? station.querySelectorAll('[data-customer-picker-close]') : [];
                var searchInput = station ? station.querySelector('[data-customer-picker-input]') : null;
                var resultsBody = station ? station.querySelector('[data-customer-picker-results]') : null;
                var field = document.getElementById('lead-traveler-focus');
                var selectedCustomerId = station ? station.querySelector('[data-booking-selected-customer-id]') : null;
                var bookingMobileField = station ? station.querySelector('[data-booking-mobile-field]') : null;
                var bookingPassportField = station ? station.querySelector('[data-booking-passport-field]') : null;
                var summaryMobile = station ? station.querySelector('[data-customer-summary-mobile]') : null;
                var summaryFamily = station ? station.querySelector('[data-customer-summary-family]') : null;
                var summaryColor = station ? station.querySelector('[data-customer-summary-color]') : null;
                var newCustomerModal = station ? station.querySelector('[data-new-customer-modal]') : null;
                var newCustomerForm = station ? station.querySelector('[data-new-customer-form]') : null;
                var newCustomerTravelerId = station ? station.querySelector('[data-new-customer-traveler-id]') : null;
                var newCustomerTitle = station ? station.querySelector('[data-new-customer-title]') : null;
                var newCustomerSubmit = station ? station.querySelector('[data-new-customer-submit]') : null;
                var newCustomerFocusField = station ? station.querySelector('[data-new-customer-focus]') : null;
                var dataNode = document.getElementById('workspace-customer-directory-data');
                var customers = [];
                var filtered = [];
                var activeIndex = 0;

                if (!station || !findButton || !newCustomerButton || !modal || !searchInput || !resultsBody || !dataNode) {
                    return;
                }

                if (findButton.dataset.standaloneCustomerModalInit === '1') {
                    return;
                }
                findButton.dataset.standaloneCustomerModalInit = '1';
                newCustomerButton.dataset.standaloneCustomerModalInit = '1';

                try {
                    customers = JSON.parse(dataNode.textContent || '[]');
                } catch (error) {
                    customers = [];
                }

                var normalize = function (value) {
                    return String(value || '').trim().toLowerCase();
                };

                var colorLabel = function (value) {
                    return String(value || '').replace(/_/g, ' ').replace(/\b\w/g, function (m) { return m.toUpperCase(); });
                };

                var customerLabel = function (customer) {
                    return [
                        customer.first_name,
                        customer.last_name,
                        customer.full_name,
                        customer.family_id,
                        customer.passport_number,
                        customer.mobile,
                        customer.village,
                        customer.district,
                        customer.current_residence,
                        customer.permanent_residence,
                        customer.address,
                        customer.occupation,
                        customer.notes,
                        customer.nationality
                    ].map(normalize).join(' ');
                };

                var applyCustomer = function (customer) {
                    if (!customer) {
                        return;
                    }

                    if (typeof window.workspaceLoadCustomerIntoFreshInvoice === 'function') {
                        window.workspaceLoadCustomerIntoFreshInvoice(customer);
                        closeModal();
                        return;
                    }

                    station.dataset.hasSelectedCustomer = '1';
                    if (selectedCustomerId) {
                        selectedCustomerId.value = String(customer.id || '');
                    }
                    if (field) {
                        field.value = customer.full_name || '';
                        field.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    if (bookingMobileField) {
                        bookingMobileField.value = customer.mobile || '';
                    }
                    if (bookingPassportField) {
                        bookingPassportField.value = customer.passport_number || '';
                    }
                    if (summaryMobile) {
                        summaryMobile.value = customer.mobile || '';
                    }
                    if (summaryFamily) {
                        summaryFamily.value = customer.family_id || '-';
                    }
                    if (summaryColor) {
                        summaryColor.value = customer.color_tag ? colorLabel(customer.color_tag) : '-';
                    }

                    closeModal();
                    station.dispatchEvent(new CustomEvent('workspace:customer-selected', { bubbles: true }));
                };

                var openEditModal = function (customer) {
                    if (!customer || !newCustomerModal || !(newCustomerForm instanceof HTMLFormElement)) {
                        return;
                    }

                    newCustomerForm.reset();
                    if (newCustomerTravelerId) {
                        newCustomerTravelerId.value = String(customer.id || 0);
                    }
                    if (newCustomerTitle) {
                        newCustomerTitle.textContent = 'Edit Customer';
                    }
                    if (newCustomerSubmit) {
                        newCustomerSubmit.textContent = 'Update Customer';
                    }

                    var fill = function (name, value) {
                        var formField = newCustomerForm.elements.namedItem(name);
                        if (formField instanceof HTMLInputElement || formField instanceof HTMLTextAreaElement || formField instanceof HTMLSelectElement) {
                            formField.value = value == null ? '' : value;
                        }
                    };

                    fill('traveler_branch_id', customer.branch_id || '');
                    fill('first_name', customer.first_name || '');
                    fill('last_name', customer.last_name || '');
                    fill('gender', customer.gender || 'unspecified');
                    fill('date_of_birth', customer.date_of_birth || '');
                    fill('passport_number', customer.passport_number || '');
                    fill('passport_expiry', customer.passport_expiry || '');
                    fill('mobile', customer.mobile || '');
                    fill('occupation', customer.occupation || '');
                    fill('current_residence', customer.current_residence || customer.address || '');
                    fill('permanent_residence', customer.permanent_residence || customer.address || '');
                    fill('village', customer.village || '');
                    fill('district', customer.district || '');
                    fill('family_id', customer.family_id || '');
                    fill('color_tag', customer.color_tag || 'none');
                    fill('address', customer.current_residence || customer.address || '');
                    fill('nationality', customer.nationality || '');
                    fill('notes', customer.notes || '');

                    newCustomerModal.hidden = false;
                    newCustomerModal.setAttribute('aria-hidden', 'false');
                    window.setTimeout(function () {
                        if (newCustomerFocusField) {
                            newCustomerFocusField.focus();
                            if (typeof newCustomerFocusField.select === 'function') {
                                newCustomerFocusField.select();
                            }
                        }
                    }, 60);
                };

                var openNewCustomerModal = function () {
                    if (!newCustomerModal || !(newCustomerForm instanceof HTMLFormElement)) {
                        return;
                    }

                    newCustomerForm.reset();
                    if (newCustomerTravelerId) {
                        newCustomerTravelerId.value = '0';
                    }
                    if (newCustomerTitle) {
                        newCustomerTitle.textContent = 'New Customer';
                    }
                    if (newCustomerSubmit) {
                        newCustomerSubmit.textContent = 'Save Customer';
                    }

                    var branchField = newCustomerForm.elements.namedItem('traveler_branch_id');
                    if (branchField instanceof HTMLSelectElement) {
                        branchField.value = '<?= e((string) $workspaceBooking['branchId']) ?>';
                    }

                    newCustomerModal.hidden = false;
                    newCustomerModal.setAttribute('aria-hidden', 'false');
                    window.setTimeout(function () {
                        if (newCustomerFocusField) {
                            newCustomerFocusField.focus();
                            if (typeof newCustomerFocusField.select === 'function') {
                                newCustomerFocusField.select();
                            }
                        }
                    }, 60);
                };

                var closeEditModal = function () {
                    if (!newCustomerModal) {
                        return;
                    }

                    newCustomerModal.hidden = true;
                    newCustomerModal.setAttribute('aria-hidden', 'true');
                    window.setTimeout(function () {
                        if (searchInput && !modal.hidden) {
                            searchInput.focus();
                            searchInput.select();
                        }
                    }, 40);
                };

                var renderRows = function () {
                    resultsBody.innerHTML = '';

                    if (!filtered.length) {
                        var emptyRow = document.createElement('tr');
                        emptyRow.innerHTML = '<td colspan="7" class="empty-cell">No customer matches this search.</td>';
                        resultsBody.appendChild(emptyRow);
                        return;
                    }

                    filtered.forEach(function (customer, index) {
                        var row = document.createElement('tr');
                        row.tabIndex = 0;
                        row.className = index === activeIndex ? 'is-active' : '';
                        [
                            customer.full_name,
                            customer.family_id,
                            customer.passport_number,
                            customer.mobile,
                            customer.village || customer.district || customer.current_residence || customer.address,
                            colorLabel(customer.color_tag)
                        ].forEach(function (value) {
                            row.insertCell().textContent = value || '';
                        });
                        row.insertCell().innerHTML = '<div class="customer-finder-modal__actions"><button class="btn btn-sm customer-finder-modal__select" type="button">Select</button><button class="btn btn-sm" type="button" data-customer-picker-edit>Edit</button></div>';

                        row.addEventListener('click', function () {
                            applyCustomer(customer);
                        });
                        row.addEventListener('dblclick', function () {
                            applyCustomer(customer);
                        });
                        row.addEventListener('keydown', function (event) {
                            if (event.key === 'Enter' && event.target === row) {
                                event.preventDefault();
                                applyCustomer(customer);
                            }
                        });

                        var editButton = row.querySelector('[data-customer-picker-edit]');
                        if (editButton) {
                            editButton.addEventListener('click', function (event) {
                                event.preventDefault();
                                event.stopPropagation();
                                openEditModal(customer);
                            });
                        }

                        resultsBody.appendChild(row);
                    });
                };

                var filterRows = function () {
                    var query = normalize(searchInput.value);
                    filtered = query === '' ? customers.slice() : customers.filter(function (customer) {
                        return customerLabel(customer).indexOf(query) !== -1;
                    });
                    activeIndex = 0;
                    renderRows();
                };

                function closeModal() {
                    modal.hidden = true;
                    modal.setAttribute('aria-hidden', 'true');
                    if (searchInput) {
                        searchInput.value = '';
                    }
                }

                function openModal() {
                    if (typeof window.workspaceOpenCustomerFinder === 'function') {
                        window.workspaceOpenCustomerFinder();
                        return;
                    }

                    modal.hidden = false;
                    modal.setAttribute('aria-hidden', 'false');
                    filterRows();
                    window.setTimeout(function () {
                        searchInput.focus();
                        searchInput.select();
                    }, 60);
                }

                window.workspaceOpenStandaloneCustomerModal = function (event) {
                    if (event && typeof event.preventDefault === 'function') {
                        event.preventDefault();
                    }
                    if (event && typeof event.stopImmediatePropagation === 'function') {
                        event.stopImmediatePropagation();
                    } else if (event && typeof event.stopPropagation === 'function') {
                        event.stopPropagation();
                    }

                    if (typeof window.workspaceStartFreshInvoiceForCustomerAction === 'function'
                        && window.workspaceStartFreshInvoiceForCustomerAction('find-customer')) {
                        return false;
                    }

                    openModal();
                    return false;
                };

                window.workspaceOpenStandaloneNewCustomerModal = function (event) {
                    if (event && typeof event.preventDefault === 'function') {
                        event.preventDefault();
                    }
                    if (event && typeof event.stopImmediatePropagation === 'function') {
                        event.stopImmediatePropagation();
                    } else if (event && typeof event.stopPropagation === 'function') {
                        event.stopPropagation();
                    }

                    if (typeof window.workspaceStartFreshInvoiceForCustomerAction === 'function'
                        && window.workspaceStartFreshInvoiceForCustomerAction('new-customer')) {
                        return false;
                    }

                    openNewCustomerModal();
                    return false;
                };

                window.workspaceCloseStandaloneCustomerModal = function (event) {
                    if (event && typeof event.preventDefault === 'function') {
                        event.preventDefault();
                    }
                    if (event && typeof event.stopImmediatePropagation === 'function') {
                        event.stopImmediatePropagation();
                    } else if (event && typeof event.stopPropagation === 'function') {
                        event.stopPropagation();
                    }

                    closeModal();
                    return false;
                };

                window.workspaceCloseStandaloneEditCustomerModal = function (event) {
                    if (typeof window.workspaceCloseCustomerProfile === 'function') {
                        return true;
                    }
                    if (event && typeof event.preventDefault === 'function') {
                        event.preventDefault();
                    }
                    if (event && typeof event.stopImmediatePropagation === 'function') {
                        event.stopImmediatePropagation();
                    } else if (event && typeof event.stopPropagation === 'function') {
                        event.stopPropagation();
                    }

                    closeEditModal();
                    return false;
                };

                var handleSearchKeydown = function (event) {
                    if (!event) {
                        return false;
                    }

                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        activeIndex = Math.min(activeIndex + 1, Math.max(filtered.length - 1, 0));
                        renderRows();
                        return false;
                    }

                    if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        activeIndex = Math.max(activeIndex - 1, 0);
                        renderRows();
                        return false;
                    }

                    if (event.key === 'Enter') {
                        event.preventDefault();
                        applyCustomer(filtered[activeIndex] || null);
                        return false;
                    }

                    if (event.key === 'Escape') {
                        event.preventDefault();
                        if (newCustomerModal && !newCustomerModal.hidden) {
                            closeEditModal();
                            return false;
                        }
                        closeModal();
                        return false;
                    }

                    return true;
                };

                findButton.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    if (typeof window.workspaceStartFreshInvoiceForCustomerAction === 'function'
                        && window.workspaceStartFreshInvoiceForCustomerAction('find-customer')) {
                        return;
                    }
                    openModal();
                }, true);

                newCustomerButton.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    if (typeof window.workspaceStartFreshInvoiceForCustomerAction === 'function'
                        && window.workspaceStartFreshInvoiceForCustomerAction('new-customer')) {
                        return;
                    }
                    openNewCustomerModal();
                }, true);

                Array.prototype.forEach.call(closeButtons, function (button) {
                    button.addEventListener('click', function (event) {
                        event.preventDefault();
                        closeModal();
                    });
                });

                searchInput.addEventListener('input', function () {
                    if (typeof window.workspaceOpenCustomerFinder !== 'function') {
                        filterRows();
                    }
                });
                searchInput.addEventListener('keydown', function (event) {
                    if (typeof window.workspaceOpenCustomerFinder !== 'function') {
                        handleSearchKeydown(event);
                    }
                });
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initStandaloneCustomerModal, { once: true });
                return;
            }

            initStandaloneCustomerModal();
        })();
    </script>
    <script>
    (function () {
        var initEnterAsTab = function () {
            var station = document.querySelector('[data-workspace-station]');

            if (!station || station.dataset.enterAsTabInit === '1') {
                return;
            }

            station.dataset.enterAsTabInit = '1';

            var shouldSkipField = function (field, options) {
                options = options || {};
                if (!field) {
                    return true;
                }

                var tag = field.tagName ? field.tagName.toLowerCase() : '';
                var type = field.type ? field.type.toLowerCase() : '';

                if (field.disabled || field.readOnly || field.hidden) {
                    return true;
                }

                if (field.closest('[hidden], [aria-hidden="true"], dialog:not([open])')) {
                    return true;
                }

                if (tag === 'textarea' && !options.allowTextarea && !field.matches('[data-invoice-remarks]')) {
                    return true;
                }

                if ((tag === 'button' || tag === 'a') && !options.allowActions) {
                    return true;
                }

                if (type === 'hidden' || type === 'button' || type === 'submit' || type === 'reset') {
                    return true;
                }

                var style = window.getComputedStyle(field);

                return style.display === 'none' || style.visibility === 'hidden';
            };

            var isVisibleAction = function (field) {
                return !shouldSkipField(field, { allowActions: true });
            };

            var getFocusableFields = function () {
                return Array.prototype.filter.call(
                    station.querySelectorAll('input, select, textarea'),
                    function (field) {
                        return !shouldSkipField(field);
                    }
                );
            };

            var focusNextField = function (currentField) {
                var fields = getFocusableFields();
                var currentIndex = fields.indexOf(currentField);

                if (currentIndex === -1) {
                    return;
                }

                var nextField = fields[currentIndex + 1] || fields[0];

                if (nextField) {
                    nextField.focus();

                    if (typeof nextField.select === 'function' && nextField.tagName.toLowerCase() === 'input') {
                        nextField.select();
                    }

                    if (nextField.type === 'date' && typeof nextField.showPicker === 'function') {
                        try {
                            nextField.showPicker();
                        } catch (error) {
                            // Browser may block automatic date picker. Focus still moves to date field.
                        }
                    }
                }
            };

            var findField = function (selector, options) {
                var field = station.querySelector(selector);
                if (!field) {
                    return null;
                }

                return shouldSkipField(field, options) ? null : field;
            };

            var scrollAndFocus = function (field) {
                if (!field) {
                    return;
                }

                var holder = field.closest('.legacy-financial-grid, .legacy-payment-strip, .legacy-service-band, .legacy-invoice-header, .legacy-payment-panel, .legacy-fin-block') || field;

                holder.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center',
                    inline: 'nearest'
                });

                window.setTimeout(function () {
                    field.focus();

                    if (typeof field.select === 'function' && field.tagName.toLowerCase() === 'input') {
                        field.select();
                    }
                }, 90);
            };

            var workflowTargets = [
                ['[data-customer-autocomplete-input]', '[data-invoice-remarks]'],
                ['[data-invoice-remarks]', 'select[name="service_type"]'],
                ['select[name="service_type"]', 'input[name="ticket_number"]'],
                ['input[name="ticket_number"]', 'input[name="ticket_pnr"]'],
                ['input[name="ticket_pnr"]', '#legacy-service-form [name="supplier_name"]'],
                ['#legacy-service-form [name="supplier_name"]', 'select[name="ticket_type"]'],
                ['select[name="ticket_type"]', 'select[name="ticket_class"]'],
                ['select[name="ticket_class"]', 'input[name="ticket_departure_date"]'],
                ['input[name="ticket_departure_date"]', '[data-ticket-route-display]'],
                ['[data-ticket-route-display]', '#commercial-sale-price'],
                ['#commercial-sale-price', '#commercial-service-charge'],
                ['#commercial-service-charge', '[data-payment-focus="received_amount"]'],
                ['[data-payment-focus="received_amount"]', '[data-payment-submit-action="save"]', { allowActions: true }]
            ];

            var workflowNextFor = function (target) {
                if (!(target instanceof HTMLElement)) {
                    return null;
                }

                for (var index = 0; index < workflowTargets.length; index += 1) {
                    if (target.matches(workflowTargets[index][0])) {
                        return findField(workflowTargets[index][1], workflowTargets[index][2]);
                    }
                }

                return null;
            };

            var getSupplierField = function () {
                return station.querySelector('#legacy-service-form [name="supplier_name"]');
            };

            var supplierSelectionReady = function () {
                var supplierField = getSupplierField();
                if (!(supplierField instanceof HTMLSelectElement)) {
                    return true;
                }

                var value = String(supplierField.value || '').trim();
                return value !== '' && value !== '__add_supplier__';
            };

            var focusSupplierSelection = function () {
                var supplierField = getSupplierField();
                if (!(supplierField instanceof HTMLElement)) {
                    return;
                }

                if (typeof window.showFeedback === 'function') {
                    window.showFeedback('Select supplier first.');
                }

                if (
                    typeof window.workspaceFocusSupplierDropdown === 'function'
                    && window.workspaceFocusSupplierDropdown()
                ) {
                    return;
                }

                scrollAndFocus(supplierField);
            };

            station.addEventListener('workspace:customer-selected', function () {
                scrollAndFocus(findField('[data-invoice-remarks]'));
            });

            station.addEventListener('focusin', function (event) {
                var target = event.target;
                if (!(target instanceof HTMLElement)) {
                    return;
                }

                if (
                    (
                        target.matches('select[name="ticket_type"]')
                        || target.matches('select[name="ticket_class"]')
                        || target.matches('input[name="ticket_departure_date"]')
                        || target.matches('[data-ticket-route-display]')
                        || target.matches('#commercial-sale-price')
                        || target.matches('#commercial-service-charge')
                        || target.matches('[data-payment-focus="received_amount"]')
                    )
                    && !supplierSelectionReady()
                ) {
                    window.setTimeout(focusSupplierSelection, 0);
                }
            }, true);

            station.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') {
                    return;
                }

                var target = event.target;

                if (!target) {
                    return;
                }

                if (target.closest('[data-workspace-remarks-dialog]') || (event.shiftKey && target.matches('[data-invoice-remarks]'))) {
                    return;
                }

                // Do not let the global Enter-as-Tab workflow steal Enter from supplier modals.
                if (
                    typeof target.closest === 'function' &&
                    target.closest('[data-service-supplier-add-form], [data-global-prepaid-supplier-form]')
                ) {
                    return;
                }
                if (
                    typeof target.closest === 'function' &&
                    target.closest('[data-payment-exchange-modal], [data-payment-detail-modal]')
                ) {
                    return;
                }
                // Do not interfere with customer/supplier finder Enter behavior.
                if (
                    target.matches('[data-customer-autocomplete-input]') ||
                    target.matches('[data-customer-picker-input]') ||
                    target.matches('[data-customer-dues-search]') ||
                    target.matches('[data-supplier-history-search]') ||
                    target.matches('[data-prepaid-payment-manager-search]')
                ) {
                    if (target.matches('[data-customer-autocomplete-input]')) {
                        var panel = station.querySelector('[data-customer-autocomplete-panel]');
                        if (panel && panel.hidden) {
                            event.preventDefault();
                            event.stopPropagation();
                            scrollAndFocus(findField('[data-invoice-remarks]'));
                        }
                    }
                    return;
                }
                if (
                    target.matches('#workspace-search')
                    || target.matches('[data-workspace-search-submit]')
                ) {
                    return;
                }
                if (
                    target.matches('#commercial-sale-price')
                    && Number.parseInt(String(station.getAttribute('data-workspace-opened-existing-booking') || '0'), 10) !== 1
                    && String(target.value || '').trim() === ''
                ) {
                    event.preventDefault();
                    event.stopPropagation();
                    target.focus();
                    return;
                }
                if (
                    target.matches('select[name="payment_method"]')
                    || target.matches('[data-payment-treasury-select]')
                ) {
                    return;
                }

                if (
                    target.matches('#legacy-service-form [name="supplier_name"]')
                    && !supplierSelectionReady()
                ) {
                    event.preventDefault();
                    event.stopPropagation();
                    focusSupplierSelection();
                    return;
                }

                if (target.matches('[data-payment-submit-action="save"]')) {
                    event.preventDefault();
                    event.stopPropagation();
                    target.click();
                    return;
                }

                if (target.matches('[data-payment-action="print-receipt"]')) {
                    event.preventDefault();
                    event.stopPropagation();
                    target.click();
                    return;
                }

                if (shouldSkipField(target, { allowTextarea: true, allowActions: true })) {
                    return;
                }

                var workflowNext = workflowNextFor(target);
                if (workflowNext) {
                    if (
                        (
                            workflowNext.matches('select[name="ticket_type"]')
                            || workflowNext.matches('select[name="ticket_class"]')
                            || workflowNext.matches('input[name="ticket_departure_date"]')
                            || workflowNext.matches('[data-ticket-route-display]')
                            || workflowNext.matches('#commercial-sale-price')
                            || workflowNext.matches('#commercial-service-charge')
                            || workflowNext.matches('[data-payment-focus="received_amount"]')
                        )
                        && !supplierSelectionReady()
                    ) {
                        event.preventDefault();
                        event.stopPropagation();
                        focusSupplierSelection();
                        return;
                    }

                    if (
                        typeof window.workspaceSuppressAutosaveTemporarily === 'function' &&
                        (
                            target.matches('#commercial-sale-price') ||
                            target.matches('#commercial-service-charge')
                        )
                    ) {
                        window.workspaceSuppressAutosaveTemporarily('enter-commercial-navigation', 500);
                    }
                    if (typeof window.workspaceDebugEnterFlow === 'function') {
                        window.workspaceDebugEnterFlow('keydown-enter', {
                            target: target.tagName.toLowerCase() + (target.id ? `#${target.id}` : '') + (target.getAttribute('name') ? `[name="${target.getAttribute('name')}"]` : ''),
                            workflowNext: workflowNext.tagName.toLowerCase() + (workflowNext.id ? `#${workflowNext.id}` : '') + (workflowNext.getAttribute('name') ? `[name="${workflowNext.getAttribute('name')}"]` : ''),
                            currentPersistedServiceId: String(target.matches('#commercial-sale-price') || target.matches('#commercial-service-charge') ? 'commercial-field' : 'other'),
                        });
                    }
                    if (
                        workflowNext.matches('#legacy-service-form [name="supplier_name"]') &&
                        typeof window.workspaceFocusSupplierDropdown === 'function' &&
                        window.workspaceFocusSupplierDropdown()
                    ) {
                        event.preventDefault();
                        event.stopPropagation();
                        return;
                    }

                    if (
                        target.matches('#legacy-service-form [name="supplier_name"]') &&
                        typeof window.workspaceMaybeOpenSupplierAddModal === 'function' &&
                        window.workspaceMaybeOpenSupplierAddModal(target)
                    ) {
                        event.preventDefault();
                        event.stopPropagation();
                        return;
                    }

                    event.preventDefault();
                    event.stopPropagation();
                    scrollAndFocus(workflowNext);
                    return;
                }

                event.preventDefault();
                event.stopPropagation();

                focusNextField(target);
            }, true);
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initEnterAsTab, { once: true });
            return;
        }

        initEnterAsTab();
    })();
</script>
    <script>
    (function () {
        var initPartialPaymentDueDatePicker = function () {
            var station = document.querySelector('[data-workspace-station]');

            if (!station || station.dataset.partialPaymentDueDatePickerInit === '1') {
                return;
            }

            station.dataset.partialPaymentDueDatePickerInit = '1';

            var amountInput = station.querySelector('[data-payment-focus="received_amount"]');
            var dueDateInput = station.querySelector('[data-payment-due-date]');
            var totalOutstandingInput = station.querySelector('[data-payment-total-outstanding]');
            var currentBalanceInput = station.querySelector('[data-payment-current-balance]');
            var currentInvoiceInput = station.querySelector('[data-payment-current-invoice]');

            if (!amountInput || !dueDateInput) {
                return;
            }

            var parseAmount = function (value) {
                var parsed = parseFloat(String(value || '').replace(/,/g, '').replace(/[^\d.-]/g, ''));

                return isNaN(parsed) ? 0 : parsed;
            };

            var getInvoiceDueAmount = function () {
                if (totalOutstandingInput) {
                    var totalOutstanding = parseAmount(
                        totalOutstandingInput.getAttribute('data-payment-total-due-now')
                        || totalOutstandingInput.getAttribute('data-payment-total-outstanding')
                        || totalOutstandingInput.value
                    );

                    if (totalOutstanding > 0.005) {
                        return totalOutstanding;
                    }
                }

                if (currentBalanceInput) {
                    var liveCurrentBalance = parseAmount(currentBalanceInput.value);

                    if (liveCurrentBalance > 0.005) {
                        return liveCurrentBalance;
                    }
                }

                if (currentBalanceInput) {
                    var currentBalance = parseAmount(
                        currentBalanceInput.getAttribute('data-payment-persisted-invoice-balance')
                        || currentBalanceInput.value
                    );

                    if (currentBalance > 0.005) {
                        return currentBalance;
                    }
                }

                if (currentInvoiceInput) {
                    return parseAmount(
                        currentInvoiceInput.getAttribute('data-payment-current-invoice')
                        || currentInvoiceInput.value
                    );
                }

                return 0;
            };

            var openDueDatePicker = function () {
                if (station.dataset.suppressDueDateAutoOpen === '1') {
                    return;
                }

                var receivedAmount = parseAmount(amountInput.value);
                var invoiceDueAmount = getInvoiceDueAmount();

                if (
                    receivedAmount <= 0.005
                    || invoiceDueAmount <= 0.005
                    || dueDateInput.disabled
                    || dueDateInput.closest('[hidden]') !== null
                ) {
                    return;
                }

                if (receivedAmount >= invoiceDueAmount - 0.005) {
                    return;
                }

                dueDateInput.focus();

                if (typeof dueDateInput.showPicker === 'function') {
                    try {
                        dueDateInput.showPicker();
                    } catch (error) {
                        // Browser may block automatic picker opening. The field still receives focus.
                    }
                }
            };

            amountInput.addEventListener('change', openDueDatePicker);
            amountInput.addEventListener('blur', openDueDatePicker);

            amountInput.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();

                openDueDatePicker();
            });

            dueDateInput.addEventListener('click', function () {
                if (typeof dueDateInput.showPicker === 'function') {
                    try {
                        dueDateInput.showPicker();
                    } catch (error) {
                        // Native date input fallback.
                    }
                }
            });
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initPartialPaymentDueDatePicker, { once: true });
            return;
        }

        initPartialPaymentDueDatePicker();
    })();
</script>
<script>
    (function () {
        var initWorkspaceDocumentsPanel = function () {
            var station = document.querySelector('[data-workspace-station]');

            if (!station || station.dataset.documentsPanelInit === '1') {
                return;
            }

            station.dataset.documentsPanelInit = '1';

            var bookingIdFields = station.querySelectorAll('input[name="booking_id"]');
            var documentsForm = station.querySelector('[data-documents-upload-form]');
            var pendingMessage = station.querySelector('[data-documents-pending-message]');
            var disabledNote = station.querySelector('[data-documents-disabled-note]');
            var documentTypeField = station.querySelector('[data-document-type-select]');
            var linkedTargetField = station.querySelector('[data-document-target-select]');
            var uploadButton = documentsForm ? documentsForm.querySelector('button[type="submit"]') : null;
            var targetMapNode = station.querySelector('#workspace-document-target-map');
            var documentTargetMap = {};

            if (targetMapNode && targetMapNode.textContent) {
                try {
                    documentTargetMap = JSON.parse(targetMapNode.textContent) || {};
                } catch (error) {
                    documentTargetMap = {};
                }
            }

            if (!documentsForm) {
                return;
            }

            var syncDocumentTargets = function () {
                if (!(documentTypeField instanceof HTMLSelectElement) || !(linkedTargetField instanceof HTMLSelectElement)) {
                    return;
                }

                var documentType = String(documentTypeField.value || '').trim();
                var allowedTargets = Array.isArray(documentTargetMap[documentType]) ? documentTargetMap[documentType] : [];
                var previousValue = String(linkedTargetField.value || '').trim();
                linkedTargetField.innerHTML = '';

                if (allowedTargets.length === 0) {
                    var emptyOption = document.createElement('option');
                    emptyOption.value = '';
                    emptyOption.textContent = 'No valid linked record is available for this document type';
                    linkedTargetField.appendChild(emptyOption);
                    linkedTargetField.disabled = true;
                    if (uploadButton && documentsForm.getAttribute('aria-disabled') !== 'true') {
                        uploadButton.disabled = true;
                    }
                    return;
                }

                allowedTargets.forEach(function (target, index) {
                    var option = document.createElement('option');
                    option.value = String(target && target.value ? target.value : '');
                    option.textContent = String(target && target.label ? target.label : 'Booking File');
                    if (previousValue !== '' ? option.value === previousValue : index === 0) {
                        option.selected = true;
                    }
                    linkedTargetField.appendChild(option);
                });

                linkedTargetField.disabled = documentsForm.getAttribute('aria-disabled') === 'true';
                if (uploadButton && documentsForm.getAttribute('aria-disabled') !== 'true') {
                    uploadButton.disabled = false;
                }
            };

            var syncDocumentsState = function (bookingId) {
                var normalizedBookingId = parseInt(String(bookingId || '0'), 10) || 0;
                var isReady = normalizedBookingId > 0;

                bookingIdFields.forEach(function (field) {
                    if (field instanceof HTMLInputElement && field.form === documentsForm) {
                        field.value = String(normalizedBookingId || 0);
                    }
                });

                documentsForm.classList.toggle('legacy-documents-form--disabled', !isReady);
                documentsForm.setAttribute('aria-disabled', isReady ? 'false' : 'true');

                if (pendingMessage) {
                    pendingMessage.hidden = isReady;
                    pendingMessage.style.display = isReady ? 'none' : 'block';
                }

                if (disabledNote) {
                    disabledNote.hidden = isReady;
                }

                documentsForm.querySelectorAll('input, select, textarea, button').forEach(function (field) {
                    if (!(field instanceof HTMLElement)) {
                        return;
                    }

                    if (field instanceof HTMLInputElement && field.type === 'hidden') {
                        return;
                    }

                    if ('disabled' in field) {
                        field.disabled = !isReady;
                    }
                });

                syncDocumentTargets();
            };

            var currentBookingId = 0;
            bookingIdFields.forEach(function (field) {
                if (!(field instanceof HTMLInputElement)) {
                    return;
                }

                var value = parseInt(String(field.value || '0'), 10) || 0;
                if (value > currentBookingId) {
                    currentBookingId = value;
                }
            });

            syncDocumentsState(currentBookingId);
            if (documentTypeField instanceof HTMLSelectElement) {
                documentTypeField.addEventListener('change', syncDocumentTargets);
            }

            station.addEventListener('workspace:booking-synced', function (event) {
                syncDocumentsState(event && event.detail ? event.detail.booking_id : 0);
            });
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initWorkspaceDocumentsPanel, { once: true });
            return;
        }

            initWorkspaceDocumentsPanel();
    })();
</script>
<script>
    (function () {
        var initWorkspaceToolbarFallbacks = function () {
            var station = document.querySelector('[data-workspace-station]');
            if (!station) {
                return;
            }

            var ensureModalVisible = function (selector, focusSelector, onOpen) {
                var modal = station.querySelector(selector);
                if (!(modal instanceof HTMLElement)) {
                    return;
                }

                if (modal.hidden) {
                    modal.hidden = false;
                    modal.setAttribute('aria-hidden', 'false');
                }

                if (typeof onOpen === 'function') {
                    onOpen(modal);
                }

                if (focusSelector) {
                    window.setTimeout(function () {
                        var field = modal.querySelector(focusSelector);
                        if (field instanceof HTMLElement) {
                            field.focus();
                            if (typeof field.select === 'function') {
                                field.select();
                            }
                        }
                    }, 40);
                }
            };

            var ensureReminderPanelVisible = function () {
                var panel = station.querySelector('#dock-panel-reminders');
                if (!(panel instanceof HTMLElement)) {
                    return;
                }

                panel.hidden = false;
                panel.scrollIntoView({ behavior: 'smooth', block: 'start', inline: 'nearest' });

                window.setTimeout(function () {
                    var field = panel.querySelector('[data-reminder-focus="task"]');
                    if (field instanceof HTMLElement) {
                        field.focus();
                        if (typeof field.select === 'function') {
                            field.select();
                        }
                    }
                }, 80);
            };

            var attachFallback = function (selector, fallback) {
                station.querySelectorAll(selector).forEach(function (button) {
                    if (!(button instanceof HTMLButtonElement) || button.dataset.toolbarFallbackInit === '1') {
                        return;
                    }

                    button.dataset.toolbarFallbackInit = '1';
                    button.addEventListener('click', function () {
                        window.setTimeout(function () {
                            fallback(button);
                        }, 0);
                    });
                });
            };

            attachFallback('[data-workspace-action="customer-dues-finder"]', function () {
                if (typeof window.workspaceOpenCustomerDuesModal === 'function') {
                    return;
                }

                ensureModalVisible('[data-customer-dues-modal]', '[data-customer-dues-search]');
            });

            attachFallback('[data-workspace-action="supplier-history-finder"]', function () {
                if (typeof window.workspaceOpenSupplierHistoryModal === 'function') {
                    window.workspaceOpenSupplierHistoryModal();
                    return;
                }

                ensureModalVisible('[data-supplier-history-modal]', '[data-supplier-history-search]');
            });

            attachFallback('[data-global-prepaid-supplier-open]', function () {
                if (typeof window.workspaceOpenGlobalPrepaidSupplierModal === 'function') {
                    window.workspaceOpenGlobalPrepaidSupplierModal();
                    return;
                }

                ensureModalVisible('[data-global-prepaid-supplier-modal]', '[data-global-prepaid-amount]', function (modal) {
                    var amountField = modal.querySelector('[data-global-prepaid-amount]');
                    if (amountField instanceof HTMLInputElement && String(amountField.value || '').trim() === '') {
                        amountField.value = '0';
                    }
                });
            });

        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initWorkspaceToolbarFallbacks, { once: true });
            return;
        }

        initWorkspaceToolbarFallbacks();
    })();
</script>
<script>
    (function () {
        var initWorkspaceModalFallbacks = function () {
            var station = document.querySelector('[data-workspace-station]');
            if (!station) {
                return;
            }

            var customerDuesModal = station.querySelector('[data-customer-dues-modal]');
            var customerDuesInvoicesModal = station.querySelector('[data-customer-dues-invoices-modal]');
            var customerAdvanceModal = station.querySelector('[data-customer-advance-modal]');
            var customerAdvanceAmount = station.querySelector('[data-customer-advance-amount]');
            var supplierHistoryModal = station.querySelector('[data-supplier-history-modal]');
            var supplierHistorySearch = station.querySelector('[data-supplier-history-search]');
            var prepaidModal = station.querySelector('[data-global-prepaid-supplier-modal]');

            var debounce = function (fn, wait) {
                var timer = 0;
                return function () {
                    var args = arguments;
                    window.clearTimeout(timer);
                    timer = window.setTimeout(function () {
                        fn.apply(null, args);
                    }, wait);
                };
            };

            var attachOnce = function (element, key, eventName, handler, useCapture) {
                if (!(element instanceof HTMLElement) || element.dataset[key] === '1') {
                    return;
                }

                element.dataset[key] = '1';
                element.addEventListener(eventName, handler, !!useCapture);
            };

            station.querySelectorAll('[data-customer-dues-close]').forEach(function (button) {
                attachOnce(button, 'fallbackCustomerDuesClose', 'click', function () {
                    if (typeof window.workspaceCloseCustomerDuesModal === 'function') {
                        return;
                    }

                    if (customerDuesModal instanceof HTMLElement) {
                        customerDuesModal.hidden = true;
                        customerDuesModal.setAttribute('aria-hidden', 'true');
                    }
                    if (customerDuesInvoicesModal instanceof HTMLElement) {
                        customerDuesInvoicesModal.hidden = true;
                        customerDuesInvoicesModal.setAttribute('aria-hidden', 'true');
                    }
                });
            });

            station.querySelectorAll('[data-customer-dues-invoices-close]').forEach(function (button) {
                attachOnce(button, 'fallbackCustomerDuesInvoicesClose', 'click', function () {
                    if (typeof window.workspaceCloseCustomerDuesInvoicesModal === 'function') {
                        return;
                    }

                    if (customerDuesInvoicesModal instanceof HTMLElement) {
                        customerDuesInvoicesModal.hidden = true;
                        customerDuesInvoicesModal.setAttribute('aria-hidden', 'true');
                    }
                });
            });

            station.querySelectorAll('[data-customer-advance-open]').forEach(function (button) {
                attachOnce(button, 'fallbackCustomerAdvanceOpen', 'click', function () {
                    if (typeof window.workspaceOpenCustomerAdvanceModal === 'function') {
                        window.workspaceOpenCustomerAdvanceModal();
                        return;
                    }

                    if (customerAdvanceModal instanceof HTMLElement) {
                        customerAdvanceModal.hidden = false;
                        customerAdvanceModal.setAttribute('aria-hidden', 'false');
                        if (customerAdvanceAmount instanceof HTMLInputElement) {
                            customerAdvanceAmount.focus();
                            customerAdvanceAmount.select();
                        }
                    }
                });
            });

            station.querySelectorAll('[data-customer-advance-close]').forEach(function (button) {
                attachOnce(button, 'fallbackCustomerAdvanceClose', 'click', function () {
                    if (typeof window.workspaceCloseCustomerAdvanceModal === 'function') {
                        window.workspaceCloseCustomerAdvanceModal();
                        return;
                    }

                    if (customerAdvanceModal instanceof HTMLElement) {
                        customerAdvanceModal.hidden = true;
                        customerAdvanceModal.setAttribute('aria-hidden', 'true');
                    }
                });
            });

            station.querySelectorAll('[data-supplier-history-close]').forEach(function (button) {
                attachOnce(button, 'fallbackSupplierHistoryClose', 'click', function () {
                    if (typeof window.workspaceCloseSupplierHistoryModal === 'function') {
                        window.workspaceCloseSupplierHistoryModal();
                        return;
                    }

                    if (supplierHistoryModal instanceof HTMLElement) {
                        supplierHistoryModal.hidden = true;
                        supplierHistoryModal.setAttribute('aria-hidden', 'true');
                    }
                });
            });

            station.querySelectorAll('[data-global-prepaid-supplier-close]').forEach(function (button) {
                attachOnce(button, 'fallbackPrepaidClose', 'click', function () {
                    if (prepaidModal instanceof HTMLElement) {
                        prepaidModal.hidden = true;
                        prepaidModal.setAttribute('aria-hidden', 'true');
                        prepaidModal.dataset.returnToTicketType = '0';
                    }
                });
            });

            if (supplierHistorySearch instanceof HTMLInputElement) {
                var runSupplierSearch = debounce(function () {
                    if (typeof window.workspaceLoadSupplierHistoryFinder === 'function') {
                        window.workspaceLoadSupplierHistoryFinder({
                            query: supplierHistorySearch.value || '',
                        });
                    }
                }, 220);

                attachOnce(supplierHistorySearch, 'fallbackSupplierSearchInput', 'input', function () {
                    runSupplierSearch();
                });
                attachOnce(supplierHistorySearch, 'fallbackSupplierSearchEnter', 'keydown', function (event) {
                    if (event.key !== 'Enter' && event.code !== 'NumpadEnter') {
                        return;
                    }
                    event.preventDefault();
                    event.stopPropagation();
                    if (typeof window.workspaceLoadSupplierHistoryFinder === 'function') {
                        window.workspaceLoadSupplierHistoryFinder({
                            query: supplierHistorySearch.value || '',
                        });
                    }
                }, true);
            }

            var paymentMethodSelect = station.querySelector('select[name="payment_method"]');
            var paymentTreasuryRow = station.querySelector('[data-payment-treasury-row]');
            var paymentTreasurySelect = station.querySelector('[data-payment-treasury-select]');
            var paymentReceivedAmount = station.querySelector('[data-payment-focus="received_amount"]');
            var syncPaymentTreasuryFallback = function () {
                if (!(paymentMethodSelect instanceof HTMLSelectElement) || !(paymentTreasuryRow instanceof HTMLElement)) {
                    return;
                }

                var method = String(paymentMethodSelect.value || '').trim().toLowerCase();
                var requiresTreasury = method === 'cash' || method === 'bank_transfer';
                paymentTreasuryRow.hidden = !requiresTreasury;
                var hasNewCashPayment = paymentReceivedAmount instanceof HTMLInputElement
                    && Number(paymentReceivedAmount.value || 0) > 0.005;
                if (paymentTreasurySelect instanceof HTMLSelectElement) {
                    paymentTreasurySelect.disabled = !requiresTreasury || !hasNewCashPayment;
                }

                if (!requiresTreasury || !hasNewCashPayment || !(paymentTreasurySelect instanceof HTMLSelectElement) || paymentTreasurySelect.value !== '') {
                    return;
                }

                for (var optionIndex = 0; optionIndex < paymentTreasurySelect.options.length; optionIndex += 1) {
                    var option = paymentTreasurySelect.options[optionIndex];
                    if (option && option.value !== '' && option.value !== '__add_treasury_account__') {
                        paymentTreasurySelect.value = option.value;
                        break;
                    }
                }
            };

            if (paymentMethodSelect instanceof HTMLSelectElement) {
                attachOnce(paymentMethodSelect, 'fallbackPaymentMethodChange', 'change', syncPaymentTreasuryFallback);
                attachOnce(paymentMethodSelect, 'fallbackPaymentMethodKeyup', 'keyup', syncPaymentTreasuryFallback);
                station.addEventListener('workspace:customer-selected', function () {
                    window.setTimeout(syncPaymentTreasuryFallback, 0);
                });
                window.setTimeout(syncPaymentTreasuryFallback, 0);
            }
            if (paymentReceivedAmount instanceof HTMLInputElement) {
                attachOnce(paymentReceivedAmount, 'fallbackPaymentAmountInput', 'input', syncPaymentTreasuryFallback);
                attachOnce(paymentReceivedAmount, 'fallbackPaymentAmountChange', 'change', syncPaymentTreasuryFallback);
            }
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initWorkspaceModalFallbacks, { once: true });
            return;
        }

        initWorkspaceModalFallbacks();
    })();
</script>
</section>
<script src="<?= e(asset('assets/js/supplier-payment-warning.js')) ?>" defer></script>
