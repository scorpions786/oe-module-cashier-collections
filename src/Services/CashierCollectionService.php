<?php

/**
 * Service layer for Daily Cashier Collections Reconciliation.
 *
 * Replaces legacy unparameterized queries and hardcoded clinic/currency values
 * with parameterized QueryUtils calls and configurable currency denominations.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\CashierCollections\Services;

use InvalidArgumentException;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Core\OEGlobalsBag;

class CashierCollectionService
{
    /**
     * Default denomination list (override via global `oe_cashier_denominations_json`).
     * Supports decimal currencies (e.g., BHD 0.500 / 0.100) as well as USD/EUR/etc.
     *
     * @return array<int, array{key: string, label: string, value: float}>
     */
    public function getDenominations(): array
    {
        $configured = OEGlobalsBag::getInstance()->getString('oe_cashier_denominations_json', '');
        if ($configured !== '') {
            $decoded = json_decode($configured, true);
            if (is_array($decoded) && $decoded !== []) {
                $result = [];
                foreach ($decoded as $item) {
                    if (
                        is_array($item)
                        && isset($item['key'], $item['label'], $item['value'])
                        && is_numeric($item['value'])
                    ) {
                        $result[] = [
                            'key' => preg_replace('/[^a-zA-Z0-9_]/', '', (string)$item['key']),
                            'label' => (string)$item['label'],
                            'value' => max(0.0, (float)$item['value']),
                        ];
                    }
                }
                if ($result !== []) {
                    return $result;
                }
            }
        }

        return [
            ['key' => 'n_100', 'label' => '100 Notes', 'value' => 100.0],
            ['key' => 'n_50', 'label' => '50 Notes', 'value' => 50.0],
            ['key' => 'n_20', 'label' => '20 Notes', 'value' => 20.0],
            ['key' => 'n_10', 'label' => '10 Notes', 'value' => 10.0],
            ['key' => 'n_5', 'label' => '5 Notes', 'value' => 5.0],
            ['key' => 'n_1', 'label' => '1 Notes', 'value' => 1.0],
            ['key' => 'coins', 'label' => 'Coins (Amount)', 'value' => 1.0],
        ];
    }

    /**
     * Validate YYYY-MM-DD date string strictly.
     */
    public static function validateDate(string $date): string
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', trim($date));
        if ($dt === false || $dt->format('Y-m-d') !== trim($date)) {
            throw new InvalidArgumentException('Invalid date format. Expected YYYY-MM-DD.');
        }

        return $dt->format('Y-m-d');
    }

    /**
     * Fetch active facilities from the core `facility` table.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFacilities(): array
    {
        return QueryUtils::fetchRecords(
            'SELECT `id`, `name` FROM `facility` ORDER BY `name` ASC'
        );
    }

    /**
     * Fetch active users who can act as cashiers.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCashiers(): array
    {
        return QueryUtils::fetchRecords(
            "SELECT `id`, `username`, `fname`, `lname`, `title`
             FROM `users`
             WHERE `active` = 1 AND `username` IS NOT NULL AND `username` != ''
             ORDER BY `lname` ASC, `fname` ASC"
        );
    }

    /**
     * Fetch a single collection record by primary key.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = QueryUtils::querySingleRow(
            'SELECT * FROM `oe_cashier_collections` WHERE `id` = ?',
            [$id]
        );

        if (!$row) {
            return null;
        }

        $row['denominations'] = json_decode((string)($row['denominations_json'] ?? '{}'), true) ?: [];

        return $row;
    }

    /**
     * Create or update a cashier collection record.
     * Server recomputes `total_cash` from the configured denominations so client values cannot tamper with totals.
     *
     * @param array<string, mixed> $input
     */
    public function save(array $input, int $authUserId): int
    {
        $id = max(0, (int)($input['id'] ?? 0));
        $collectedDate = self::validateDate((string)($input['collected_date'] ?? date('Y-m-d')));
        $cashierId = (int)($input['cashier_id'] ?? 0);
        $facilityId = max(0, (int)($input['facility_id'] ?? 0));
        $currencyCode = substr(preg_replace('/[^A-Za-z]/', '', (string)($input['currency_code'] ?? '')), 0, 10);
        $remarks = trim((string)($input['remarks'] ?? ''));

        if ($cashierId <= 0) {
            throw new InvalidArgumentException('A valid cashier must be selected.');
        }

        $cashierExists = QueryUtils::fetchSingleValue(
            'SELECT `id` FROM `users` WHERE `id` = ?',
            'id',
            [$cashierId]
        );
        if (!$cashierExists) {
            throw new InvalidArgumentException('Selected cashier does not exist.');
        }

        if ($facilityId > 0) {
            $facilityExists = QueryUtils::fetchSingleValue(
                'SELECT `id` FROM `facility` WHERE `id` = ?',
                'id',
                [$facilityId]
            );
            if (!$facilityExists) {
                throw new InvalidArgumentException('Selected facility does not exist.');
            }
        }

        $rawCounts = is_array($input['denominations'] ?? null) ? $input['denominations'] : [];
        $sanitizedCounts = [];
        $totalCash = 0.0;

        foreach ($this->getDenominations() as $denom) {
            $qty = max(0.0, (float)($rawCounts[$denom['key']] ?? 0));
            $sanitizedCounts[$denom['key']] = $qty;
            $totalCash += $qty * $denom['value'];
        }

        $totalCash = round($totalCash, 3);
        $totalCard = round(max(0.0, (float)($input['total_card'] ?? 0)), 3);
        $totalOther = round(max(0.0, (float)($input['total_other'] ?? 0)), 3);
        $denomJson = json_encode($sanitizedCounts, JSON_THROW_ON_ERROR);

        if ($id === 0) {
            return (int)QueryUtils::sqlInsert(
                'INSERT INTO `oe_cashier_collections`
                    (`collected_date`, `cashier_id`, `facility_id`, `currency_code`,
                     `denominations_json`, `total_cash`, `total_card`, `total_other`,
                     `remarks`, `created_by`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $collectedDate,
                    $cashierId,
                    $facilityId,
                    $currencyCode,
                    $denomJson,
                    $totalCash,
                    $totalCard,
                    $totalOther,
                    $remarks,
                    $authUserId,
                ]
            );
        }

        QueryUtils::sqlStatementThrowException(
            'UPDATE `oe_cashier_collections`
             SET `collected_date` = ?,
                 `cashier_id` = ?,
                 `facility_id` = ?,
                 `currency_code` = ?,
                 `denominations_json` = ?,
                 `total_cash` = ?,
                 `total_card` = ?,
                 `total_other` = ?,
                 `remarks` = ?,
                 `updated_by` = ?
             WHERE `id` = ?',
            [
                $collectedDate,
                $cashierId,
                $facilityId,
                $currencyCode,
                $denomJson,
                $totalCash,
                $totalCard,
                $totalOther,
                $remarks,
                $authUserId,
                $id,
            ]
        );

        return $id;
    }

    /**
     * Delete a collection record by ID (fixes legacy bug where argument was ignored).
     */
    public function delete(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Invalid collection record ID.');
        }

        QueryUtils::sqlStatementThrowException(
            'DELETE FROM `oe_cashier_collections` WHERE `id` = ?',
            [$id]
        );
    }

    /**
     * List actual collections for a date range along with expected AR totals per cashier/date.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listByDateRange(
        string $fromDate,
        string $toDate,
        int $cashierId = 0,
        int $facilityId = 0
    ): array {
        $from = self::validateDate($fromDate);
        $to = self::validateDate($toDate);

        $where = ['c.`collected_date` BETWEEN ? AND ?'];
        $binds = [$from, $to];

        if ($cashierId > 0) {
            $where[] = 'c.`cashier_id` = ?';
            $binds[] = $cashierId;
        }
        if ($facilityId > 0) {
            $where[] = 'c.`facility_id` = ?';
            $binds[] = $facilityId;
        }

        $sql = 'SELECT c.*,
                       u.`fname` AS cashier_fname,
                       u.`lname` AS cashier_lname,
                       u.`username` AS cashier_username,
                       f.`name` AS facility_name
                FROM `oe_cashier_collections` c
                LEFT JOIN `users` u ON u.`id` = c.`cashier_id`
                LEFT JOIN `facility` f ON f.`id` = c.`facility_id`
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY c.`collected_date` DESC, c.`id` DESC';

        $rows = QueryUtils::fetchRecords($sql, $binds);

        foreach ($rows as &$row) {
            $expected = $this->getExpectedPostedPayments(
                (string)$row['collected_date'],
                (int)$row['cashier_id'],
                (int)$row['facility_id']
            );
            $row['expected_cash'] = $expected['cash'];
            $row['expected_card'] = $expected['card'];
            $row['expected_other'] = $expected['other'];
            $row['expected_total'] = $expected['total'];
            $row['actual_total'] = round(
                (float)$row['total_cash'] + (float)$row['total_card'] + (float)$row['total_other'],
                3
            );
            $row['variance_total'] = round($row['actual_total'] - $expected['total'], 3);
        }
        unset($row);

        return $rows;
    }

    /**
     * Sum active (non-deleted) patient AR payments posted by a cashier on a given date,
     * split into cash, card, and other payment methods.
     *
     * @return array{cash: float, card: float, other: float, total: float}
     */
    public function getExpectedPostedPayments(string $date, int $cashierId, int $facilityId = 0): array
    {
        $validDate = self::validateDate($date);
        $start = $validDate . ' 00:00:00';
        $end = $validDate . ' 23:59:59';

        $sql = "SELECT
                    LOWER(COALESCE(ars.`payment_method`, '')) AS method,
                    SUM(aa.`pay_amount`) AS amount
                FROM `ar_activity` aa
                INNER JOIN `ar_session` ars ON ars.`session_id` = aa.`session_id`
                LEFT JOIN `form_encounter` fe ON fe.`pid` = aa.`pid` AND fe.`encounter` = aa.`encounter`
                WHERE aa.`deleted` IS NULL
                  AND aa.`payer_type` = 0
                  AND aa.`post_user` = ?
                  AND aa.`post_time` BETWEEN ? AND ?";
        $binds = [$cashierId, $start, $end];

        if ($facilityId > 0) {
            $sql .= ' AND fe.`facility_id` = ?';
            $binds[] = $facilityId;
        }

        $sql .= ' GROUP BY LOWER(COALESCE(ars.`payment_method`, \'\'))';

        $cash = 0.0;
        $card = 0.0;
        $other = 0.0;

        foreach (QueryUtils::fetchRecords($sql, $binds) as $row) {
            $amt = (float)($row['amount'] ?? 0);
            $method = (string)($row['method'] ?? '');
            if ($method === 'cash') {
                $cash += $amt;
            } elseif (in_array($method, ['credit_card', 'card', 'debit', 'pos', 'visa', 'mastercard'], true)) {
                $card += $amt;
            } else {
                $other += $amt;
            }
        }

        return [
            'cash' => round($cash, 3),
            'card' => round($card, 3),
            'other' => round($other, 3),
            'total' => round($cash + $card + $other, 3),
        ];
    }

    /**
     * Guard against spreadsheet CSV formula injection (CWE-1236).
     */
    public static function sanitizeCsvCell(string|int|float|null $value): string
    {
        $str = (string)($value ?? '');
        if ($str !== '' && str_contains("=+-@\t\r", $str[0])) {
            return "'" . $str;
        }

        return $str;
    }
}
