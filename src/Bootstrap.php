<?php

/**
 * Bootstrap listener registration for Cashier Collections Reconciliation.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\CashierCollections;

use OpenEMR\Menu\MenuEvent;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Bootstrap
{
    public const MODULE_INSTALLATION_PATH = '/interface/modules/custom_modules/oe-module-cashier-collections';
    public const MODULE_NAME = 'oe-module-cashier-collections';

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function subscribeToEvents(): void
    {
        $this->eventDispatcher->addListener(MenuEvent::MENU_UPDATE, $this->addMenuItem(...));
    }

    public function addMenuItem(MenuEvent $event): MenuEvent
    {
        $menu = $event->getMenu();

        $menuItem = new stdClass();
        $menuItem->requirement = 0;
        $menuItem->target = 'rep';
        $menuItem->menu_id = 'rep_cashier_collections';
        $menuItem->label = xlt('Daily Cashier Collections');
        $menuItem->url = self::MODULE_INSTALLATION_PATH . '/public/index.php';
        $menuItem->children = [];
        $menuItem->acl_req = ['acct', 'rep'];
        $menuItem->global_req = [];

        foreach ($menu as $topLevel) {
            if (($topLevel->menu_id ?? '') === 'repimg' && !empty($topLevel->children)) {
                foreach ($topLevel->children as $child) {
                    if (($child->label ?? '') === 'Financial') {
                        $child->children[] = $menuItem;
                        break 2;
                    }
                }
            }
        }

        $event->setMenu($menu);

        return $event;
    }
}
