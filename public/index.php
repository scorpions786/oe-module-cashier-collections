<?php

/**
 * Daily Cashier Collections Reconciliation UI.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once dirname(__DIR__, 4) . '/globals.php';

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Core\Header;
use OpenEMR\Modules\CashierCollections\Services\CashierCollectionService;

if (!AclMain::aclCheckCore('acct', 'rep')) {
    AccessDeniedHelper::denyWithTemplate(
        'ACL check failed for acct/rep: Daily Cashier Collections',
        xl('Daily Cashier Collections')
    );
}

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$canEdit = AclMain::aclCheckCore('acct', 'bill');
$csrfToken = CsrfUtils::collectCsrfToken($session);

$service = new CashierCollectionService();
$denominations = $service->getDenominations();
$facilities = $service->getFacilities();
$cashiers = $service->getCashiers();

$today = date('Y-m-d');
$fromDate = $today;
$toDate = $today;
$filterCashierId = max(0, (int)($_REQUEST['filter_cashier_id'] ?? 0));
$filterFacilityId = max(0, (int)($_REQUEST['filter_facility_id'] ?? 0));
$filterError = '';

if (!empty($_REQUEST['from_date'])) {
    try {
        $fromDate = CashierCollectionService::validateDate((string)$_REQUEST['from_date']);
    } catch (\InvalidArgumentException) {
        $filterError = xl('Invalid start date supplied; defaulting to today.');
        $fromDate = $today;
    }
}

if (!empty($_REQUEST['to_date'])) {
    try {
        $toDate = CashierCollectionService::validateDate((string)$_REQUEST['to_date']);
    } catch (\InvalidArgumentException) {
        $filterError = xl('Invalid end date supplied; defaulting to today.');
        $toDate = $today;
    }
}

$rows = $service->listByDateRange($fromDate, $toDate, $filterCashierId, $filterFacilityId);

if (($_POST['export_csv'] ?? '') === '1') {
    if (!CsrfUtils::verifyCsrfToken((string)($_POST['csrf_token_form'] ?? ''), $session)) {
        CsrfUtils::csrfNotVerified();
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="cashier_collections_' . $fromDate . '_to_' . $toDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'ID',
        'Date',
        'Facility',
        'Cashier',
        'Actual Cash',
        'Actual Card',
        'Actual Other',
        'Actual Total',
        'Expected Total',
        'Variance',
        'Remarks',
    ]);
    foreach ($rows as $row) {
        $cashierName = trim((string)($row['cashier_fname'] ?? '') . ' ' . (string)($row['cashier_lname'] ?? ''));
        if ($cashierName === '') {
            $cashierName = (string)($row['cashier_username'] ?? '');
        }
        fputcsv($out, [
            (int)$row['id'],
            CashierCollectionService::sanitizeCsvCell($row['collected_date']),
            CashierCollectionService::sanitizeCsvCell($row['facility_name'] ?: xl('All')),
            CashierCollectionService::sanitizeCsvCell($cashierName),
            number_format((float)$row['total_cash'], 2, '.', ''),
            number_format((float)$row['total_card'], 2, '.', ''),
            number_format((float)$row['total_other'], 2, '.', ''),
            number_format((float)$row['actual_total'], 2, '.', ''),
            number_format((float)$row['expected_total'], 2, '.', ''),
            number_format((float)$row['variance_total'], 2, '.', ''),
            CashierCollectionService::sanitizeCsvCell($row['remarks']),
        ]);
    }
    fclose($out);
    exit;
}

$totals = [
    'cash' => 0.0,
    'card' => 0.0,
    'other' => 0.0,
    'actual' => 0.0,
    'expected' => 0.0,
    'variance' => 0.0,
];
foreach ($rows as $row) {
    $totals['cash'] += (float)$row['total_cash'];
    $totals['card'] += (float)$row['total_card'];
    $totals['other'] += (float)$row['total_other'];
    $totals['actual'] += (float)$row['actual_total'];
    $totals['expected'] += (float)$row['expected_total'];
    $totals['variance'] += (float)$row['variance_total'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo xlt('Daily Cashier Collections'); ?></title>
    <?php Header::setupHeader(['common']); ?>
</head>
<body class="body_top">
<div
    class="container-fluid py-3"
    id="cashier-collections-app"
    data-csrf-token="<?php echo attr($csrfToken); ?>"
    data-today="<?php echo attr($today); ?>"
    data-ajax-url="ajax.php"
    data-msg-save-failed="<?php echo xla('Save failed.'); ?>"
    data-msg-network-error="<?php echo xla('Network error while saving.'); ?>"
    data-msg-load-failed="<?php echo xla('Unable to load record.'); ?>"
    data-msg-delete-confirm="<?php echo xla('Delete this collection record?'); ?>"
    data-msg-delete-failed="<?php echo xla('Delete failed.'); ?>"
>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0"><?php echo xlt('Daily Cashier Collections & Reconciliation'); ?></h2>
        <button type="button" class="btn btn-outline-secondary btn-sm d-print-none" id="btn-print">
            <?php echo xlt('Print'); ?>
        </button>
    </div>

    <?php if ($filterError !== '') : ?>
        <div class="alert alert-warning"><?php echo text($filterError); ?></div>
    <?php endif; ?>

    <form method="post" action="index.php" class="card card-body mb-3 d-print-none">
        <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
        <div class="form-row align-items-end">
            <div class="col-md-2 mb-2">
                <label for="from_date"><?php echo xlt('From'); ?></label>
                <input type="date" class="form-control form-control-sm" id="from_date" name="from_date" value="<?php echo attr($fromDate); ?>">
            </div>
            <div class="col-md-2 mb-2">
                <label for="to_date"><?php echo xlt('To'); ?></label>
                <input type="date" class="form-control form-control-sm" id="to_date" name="to_date" value="<?php echo attr($toDate); ?>">
            </div>
            <div class="col-md-3 mb-2">
                <label for="filter_cashier_id"><?php echo xlt('Cashier'); ?></label>
                <select class="form-control form-control-sm" id="filter_cashier_id" name="filter_cashier_id">
                    <option value="0"><?php echo xlt('All Cashiers'); ?></option>
                    <?php foreach ($cashiers as $c) : ?>
                        <?php $label = trim((string)$c['fname'] . ' ' . (string)$c['lname']) ?: (string)$c['username']; ?>
                        <option value="<?php echo attr((string)$c['id']); ?>" <?php echo $filterCashierId === (int)$c['id'] ? 'selected' : ''; ?>>
                            <?php echo text($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 mb-2">
                <label for="filter_facility_id"><?php echo xlt('Facility'); ?></label>
                <select class="form-control form-control-sm" id="filter_facility_id" name="filter_facility_id">
                    <option value="0"><?php echo xlt('All Facilities'); ?></option>
                    <?php foreach ($facilities as $f) : ?>
                        <option value="<?php echo attr((string)$f['id']); ?>" <?php echo $filterFacilityId === (int)$f['id'] ? 'selected' : ''; ?>>
                            <?php echo text((string)$f['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 mb-2">
                <button type="submit" class="btn btn-primary btn-sm mr-1"><?php echo xlt('Filter'); ?></button>
                <button type="submit" name="export_csv" value="1" class="btn btn-outline-success btn-sm"><?php echo xlt('CSV'); ?></button>
            </div>
        </div>
    </form>

    <div class="row mb-3">
        <div class="col-md-3 mb-2">
            <div class="card card-body text-center">
                <small class="text-muted"><?php echo xlt('Actual Counted'); ?></small>
                <strong class="h5 mb-0"><?php echo text(number_format($totals['actual'], 2)); ?></strong>
            </div>
        </div>
        <div class="col-md-3 mb-2">
            <div class="card card-body text-center">
                <small class="text-muted"><?php echo xlt('Expected (AR Posted)'); ?></small>
                <strong class="h5 mb-0"><?php echo text(number_format($totals['expected'], 2)); ?></strong>
            </div>
        </div>
        <div class="col-md-3 mb-2">
            <div class="card card-body text-center">
                <small class="text-muted"><?php echo xlt('Net Variance'); ?></small>
                <strong class="h5 mb-0 <?php echo abs($totals['variance']) > 0.009 ? 'text-danger' : 'text-success'; ?>">
                    <?php echo text(number_format($totals['variance'], 2)); ?>
                </strong>
            </div>
        </div>
        <div class="col-md-3 mb-2">
            <div class="card card-body text-center">
                <small class="text-muted"><?php echo xlt('Records'); ?></small>
                <strong class="h5 mb-0"><?php echo text((string)count($rows)); ?></strong>
            </div>
        </div>
    </div>

    <div class="row">
        <?php if ($canEdit) : ?>
        <div class="col-lg-4 mb-3 d-print-none">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><?php echo xlt('Record / Edit Drawer Count'); ?></span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-new"><?php echo xlt('New'); ?></button>
                </div>
                <div class="card-body">
                    <div id="form-feedback" class="alert d-none"></div>
                    <form id="collection-form">
                        <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                        <input type="hidden" name="id" id="col-id" value="0">

                        <div class="form-group mb-2">
                            <label for="col-date"><?php echo xlt('Date'); ?></label>
                            <input type="date" class="form-control form-control-sm" name="collected_date" id="col-date" value="<?php echo attr($today); ?>" required>
                        </div>
                        <div class="form-group mb-2">
                            <label for="col-cashier"><?php echo xlt('Cashier'); ?></label>
                            <select class="form-control form-control-sm" name="cashier_id" id="col-cashier" required>
                                <option value=""><?php echo xlt('Select Cashier'); ?></option>
                                <?php foreach ($cashiers as $c) : ?>
                                    <?php $label = trim((string)$c['fname'] . ' ' . (string)$c['lname']) ?: (string)$c['username']; ?>
                                    <option value="<?php echo attr((string)$c['id']); ?>"><?php echo text($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-2">
                            <label for="col-facility"><?php echo xlt('Facility'); ?></label>
                            <select class="form-control form-control-sm" name="facility_id" id="col-facility">
                                <option value="0"><?php echo xlt('All / Unspecified'); ?></option>
                                <?php foreach ($facilities as $f) : ?>
                                    <option value="<?php echo attr((string)$f['id']); ?>"><?php echo text((string)$f['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <hr class="my-2">
                        <p class="font-weight-bold small mb-2"><?php echo xlt('Cash Denominations'); ?></p>
                        <?php foreach ($denominations as $denom) : ?>
                            <div class="form-row align-items-center mb-1">
                                <div class="col-7 small"><?php echo text($denom['label']); ?></div>
                                <div class="col-5">
                                    <input
                                        type="number"
                                        min="0"
                                        step="any"
                                        class="form-control form-control-sm denom-input"
                                        name="denominations[<?php echo attr($denom['key']); ?>]"
                                        data-key="<?php echo attr($denom['key']); ?>"
                                        data-value="<?php echo attr((string)$denom['value']); ?>"
                                        value="0"
                                    >
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <div class="form-row align-items-center mt-2 mb-2">
                            <div class="col-7 font-weight-bold small"><?php echo xlt('Calculated Cash Total'); ?></div>
                            <div class="col-5">
                                <input type="text" class="form-control form-control-sm font-weight-bold" id="col-total-cash" value="0.00" readonly>
                            </div>
                        </div>
                        <div class="form-group mb-2">
                            <label for="col-total-card"><?php echo xlt('Card / POS Total'); ?></label>
                            <input type="number" min="0" step="0.001" class="form-control form-control-sm" name="total_card" id="col-total-card" value="0">
                        </div>
                        <div class="form-group mb-2">
                            <label for="col-total-other"><?php echo xlt('Other Payments Total'); ?></label>
                            <input type="number" min="0" step="0.001" class="form-control form-control-sm" name="total_other" id="col-total-other" value="0">
                        </div>
                        <div class="form-group mb-3">
                            <label for="col-remarks"><?php echo xlt('Remarks'); ?></label>
                            <textarea class="form-control form-control-sm" name="remarks" id="col-remarks" rows="2"></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm"><?php echo xlt('Save Collection'); ?></button>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="<?php echo $canEdit ? 'col-lg-8' : 'col-12'; ?>">
            <div class="table-responsive">
                <table class="table table-sm table-striped table-bordered">
                    <thead>
                    <tr>
                        <th><?php echo xlt('Date'); ?></th>
                        <th><?php echo xlt('Facility'); ?></th>
                        <th><?php echo xlt('Cashier'); ?></th>
                        <th class="text-right"><?php echo xlt('Cash'); ?></th>
                        <th class="text-right"><?php echo xlt('Card'); ?></th>
                        <th class="text-right"><?php echo xlt('Other'); ?></th>
                        <th class="text-right"><?php echo xlt('Actual'); ?></th>
                        <th class="text-right"><?php echo xlt('Expected'); ?></th>
                        <th class="text-right"><?php echo xlt('Variance'); ?></th>
                        <th><?php echo xlt('Remarks'); ?></th>
                        <?php if ($canEdit) : ?>
                        <th class="d-print-none"><?php echo xlt('Actions'); ?></th>
                        <?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($rows === []) : ?>
                        <tr>
                            <td colspan="<?php echo $canEdit ? '11' : '10'; ?>" class="text-center text-muted py-3">
                                <?php echo xlt('No collection records found for the selected range.'); ?>
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($rows as $row) : ?>
                            <?php
                            $cashierName = trim((string)($row['cashier_fname'] ?? '') . ' ' . (string)($row['cashier_lname'] ?? ''));
                            if ($cashierName === '') {
                                $cashierName = (string)($row['cashier_username'] ?? '');
                            }
                            $variance = (float)$row['variance_total'];
                            ?>
                            <tr>
                                <td><?php echo text((string)$row['collected_date']); ?></td>
                                <td><?php echo text((string)($row['facility_name'] ?: xl('All'))); ?></td>
                                <td><?php echo text($cashierName); ?></td>
                                <td class="text-right"><?php echo text(number_format((float)$row['total_cash'], 2)); ?></td>
                                <td class="text-right"><?php echo text(number_format((float)$row['total_card'], 2)); ?></td>
                                <td class="text-right"><?php echo text(number_format((float)$row['total_other'], 2)); ?></td>
                                <td class="text-right font-weight-bold"><?php echo text(number_format((float)$row['actual_total'], 2)); ?></td>
                                <td class="text-right"><?php echo text(number_format((float)$row['expected_total'], 2)); ?></td>
                                <td class="text-right <?php echo abs($variance) > 0.009 ? 'text-danger font-weight-bold' : 'text-success'; ?>">
                                    <?php echo text(number_format($variance, 2)); ?>
                                </td>
                                <td><?php echo text((string)($row['remarks'] ?? '')); ?></td>
                                <?php if ($canEdit) : ?>
                                <td class="text-nowrap d-print-none">
                                    <button type="button" class="btn btn-xs btn-outline-primary btn-edit" data-id="<?php echo attr((string)$row['id']); ?>">
                                        <?php echo xlt('Edit'); ?>
                                    </button>
                                    <button type="button" class="btn btn-xs btn-outline-danger btn-delete" data-id="<?php echo attr((string)$row['id']); ?>">
                                        <?php echo xlt('Delete'); ?>
                                    </button>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/cashier-collections.js"></script>
</body>
</html>
