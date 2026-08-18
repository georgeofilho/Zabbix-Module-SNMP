<?php

namespace Modules\ZabbixSnmp;




use CMenu;
use CMenuItem;

if (class_exists('Zabbix\Core\CModule')) {
    class ModuleBase extends \Zabbix\Core\CModule {}
} elseif (class_exists('Core\CModule')) {
    class ModuleBase extends \Core\CModule {}
} else {
    class ModuleBase {
        public function init(): void {}
    }
}

class Module extends ModuleBase {

    public function init(): void {
        try {
            if (class_exists('APP')) {
                $app = new \ReflectionClass('APP');

                if ($app->hasMethod('Component')) {
                    \APP::Component()->get('menu.main')
                        ->findOrAdd(_('SuporTI'))
                        ->setIcon('zi-server')
                        ->getSubmenu()
                        ->add(
                            (new CMenuItem(_('SNMP Assistant')))->setSubMenu(
                                new CMenu([
                                    (new CMenuItem(_('Zabbix Mibs')))->setAction('snmp'),
                                    (new CMenuItem(_('Zabbix Walk')))->setAction('snmp.walk')
                                ])
                            )
                        );
                }
            }
        } catch (\Exception $e) {
            error_log('Zabbix SNMP Module: Failed to register menu - ' . $e->getMessage());
        }
    }
}