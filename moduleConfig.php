<?php

/**
 * Cashier Collections Reconciliation Module Information.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

return [
    'name' => 'Cashier Collections Reconciliation',
    'description' => 'Tracks end-of-day cashier drawer counts by configurable currency denominations and reconciles actual collected cash, card, and other payments against posted AR activity.',
    'version' => '1.0.0',
    'license' => 'GPL-3.0',
    'acl_category' => 'acct',
    'acl_section' => 'rep',
    'require' => [
        'openemr' => '>=8.0.0',
    ],
    'tables' => [
        'oe_cashier_collections',
    ],
    'menu' => [
        [
            'label' => 'Daily Cashier Collections',
            'menu_id' => 'rep_cashier_collections',
            'acl' => ['acct', 'rep'],
            'url' => '/interface/modules/custom_modules/oe-module-cashier-collections/public/index.php',
        ],
    ],
    'install' => [
        'sql' => 'sql/install.sql',
    ],
    'uninstall' => [
        'sql' => 'sql/uninstall.sql',
    ],
];
