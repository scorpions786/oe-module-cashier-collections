<?php

/**
 * Authenticated, CSRF-protected JSON API for Daily Cashier Collections.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once dirname(__DIR__, 4) . '/globals.php';

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Modules\CashierCollections\Services\CashierCollectionService;

header('Content-Type: application/json; charset=UTF-8');

$session = SessionWrapperFactory::getInstance()->getActiveSession();

if (!AclMain::aclCheckCore('acct', 'rep')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => xl('Access denied.')]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => xl('Method not allowed.')]);
    exit;
}

$csrfToken = (string)($_POST['csrf_token_form'] ?? '');
if (!CsrfUtils::verifyCsrfToken($csrfToken, $session)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => xl('Invalid CSRF token.')]);
    exit;
}

$service = new CashierCollectionService();
$action = (string)($_POST['action'] ?? '');
$authUserId = (int)$session->get('authUserID');

try {
    switch ($action) {
        case 'get':
            $id = (int)($_POST['id'] ?? 0);
            $record = $service->findById($id);
            if ($record === null) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => xl('Record not found.')]);
                exit;
            }
            echo json_encode(['ok' => true, 'data' => $record]);
            break;

        case 'save':
            if (!AclMain::aclCheckCore('acct', 'bill')) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => xl('Write permission (acct/bill) is required to save collections.')]);
                exit;
            }
            $savedId = $service->save($_POST, $authUserId);
            echo json_encode(['ok' => true, 'id' => $savedId, 'data' => $service->findById($savedId)]);
            break;

        case 'delete':
            if (!AclMain::aclCheckCore('acct', 'bill')) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => xl('Write permission (acct/bill) is required to delete collections.')]);
                exit;
            }
            $service->delete((int)($_POST['id'] ?? 0));
            echo json_encode(['ok' => true]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => xl('Unknown action.')]);
            break;
    }
} catch (\InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
} catch (\Throwable $e) {
    error_log('CashierCollections AJAX error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => xl('An unexpected server error occurred.')]);
}
