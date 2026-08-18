<?php

namespace Modules\ZabbixSnmp\Actions;

use CController;
use CControllerResponseData;
use API;

require_once dirname(__DIR__) . '/lib/MibRepository.php';
require_once dirname(__DIR__) . '/lib/SnmpConnectionMapper.php';

use Modules\ZabbixSnmp\Lib\MibRepository;
use Modules\ZabbixSnmp\Lib\SnmpConnectionMapper;

class SnmpWalk extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'groupid' => 'string',
            'hostid' => 'string',
            'walk_oid' => 'string',
            'custom_community' => 'string',
            'run' => 'in 0,1'
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        $groupid = trim((string) $this->getInput('groupid', ''));
        $hostid = trim((string) $this->getInput('hostid', ''));
        $walkOid = trim((string) $this->getInput('walk_oid', ''));
        $customCommunity = trim((string) $this->getInput('custom_community', ''));
        $run = ((string) $this->getInput('run', '0') === '1');

        $hostGroups = $this->getHostGroups();
        if ($groupid === '' && !empty($hostGroups)) {
            $groupid = (string) $hostGroups[0]['groupid'];
        }

        $hosts = $this->getHostsByGroup($groupid);

        $hostExists = false;
        foreach ($hosts as $h) {
            if ((string)$h['hostid'] === $hostid) {
                $hostExists = true;
                break;
            }
        }

        if (!$hostExists && !empty($hosts)) {
            $hostid = (string) $hosts[0]['hostid'];
        }

        $hostConnection = $this->getHostSnmpConnection($hostid);
        if ($customCommunity !== '') {
            $hostConnection['community'] = $customCommunity;
        }

        $walkResult = null;
        if ($run) {
            $walkResult = MibRepository::walkOid($walkOid, $hostConnection);
        }

        $response = new CControllerResponseData([
            'title' => _('SNMP Walk'),
            'groupid' => $groupid,
            'hostid' => $hostid,
            'host_groups' => $hostGroups,
            'hosts' => $hosts,
            'host_connection' => $hostConnection,
            'walk_oid' => $walkOid,
            'custom_community' => $customCommunity,
            'walk_result' => $walkResult,
            'template_groups' => $this->getTemplateGroups()
        ]);

        $response->setTitle(_('SNMP Walk'));
        $this->setResponse($response);
    }

    private function getHostGroups(): array {
        try {
            $groups = API::HostGroup()->get([
                'output' => ['groupid', 'name'],
                'with_monitored_hosts' => true,
                'sortfield' => 'name',
                'sortorder' => 'ASC'
            ]);

            return is_array($groups) ? $groups : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function getTemplateGroups(): array {
        try {
            $groups = API::TemplateGroup()->get([
                'output' => ['groupid', 'name'],
                'sortfield' => 'name',
                'sortorder' => 'ASC'
            ]);

            if (is_array($groups)) {
                return $groups;
            }
        } catch (\Throwable $e) {
            // Older Zabbix without TemplateGroup API.
        }

        return [];
    }

    private function getHostsByGroup(string $groupid): array {
        if ($groupid === '') {
            return [];
        }

        try {
            $hosts = API::Host()->get([
                'output' => ['hostid', 'name', 'host'],
                'selectInterfaces' => ['type'],
                'groupids' => [$groupid],
                'sortfield' => 'name',
                'sortorder' => 'ASC'
            ]);

            if (!is_array($hosts)) {
                return [];
            }

            $enrichedHosts = [];
            foreach ($hosts as $host) {
                $hid = (string) ($host['hostid'] ?? '');
                if ($hid !== '') {
                    $hasSnmp = false;
                    $hasAgent = false;
                    
                    if (isset($host['interfaces']) && is_array($host['interfaces'])) {
                        foreach ($host['interfaces'] as $iface) {
                            $type = (int) ($iface['type'] ?? 0);
                            if ($type === 2) {
                                $hasSnmp = true;
                            } elseif ($type === 1) {
                                $hasAgent = true;
                            }
                        }
                    }
                    
                    $host['has_snmp'] = $hasSnmp;
                    $host['has_agent'] = $hasAgent;
                    $enrichedHosts[] = $host;
                }
            }

            return $enrichedHosts;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function getHostSnmpConnection(string $hostid): array {
        if ($hostid === '') {
            return [];
        }

        try {
            $hosts = API::Host()->get([
                'output' => ['hostid', 'name', 'host'],
                'hostids' => [$hostid],
                'selectInterfaces' => ['interfaceid', 'type', 'main', 'ip', 'dns', 'port', 'details'],
                'limit' => 1
            ]);
        } catch (\Throwable $e) {
            return [];
        }

        if (empty($hosts) || !isset($hosts[0])) {
            return [];
        }

        $host = $hosts[0];
        $interfaces = $host['interfaces'] ?? [];
        $snmpInterface = null;

        foreach ($interfaces as $interface) {
            if ((int) ($interface['type'] ?? -1) === 2 && (int) ($interface['main'] ?? 0) === 1) {
                $snmpInterface = $interface;
                break;
            }
        }

        if ($snmpInterface === null) {
            foreach ($interfaces as $interface) {
                if ((int) ($interface['type'] ?? -1) === 2) {
                    $snmpInterface = $interface;
                    break;
                }
            }
        }

        if ($snmpInterface === null) {
            return [];
        }

        $details = is_array($snmpInterface['details'] ?? null) ? $snmpInterface['details'] : [];

        return [
            'host_name' => $host['name'] ?? ($host['host'] ?? ''),
            'address' => ($snmpInterface['ip'] ?? '') !== '' ? $snmpInterface['ip'] : ($snmpInterface['dns'] ?? ''),
            'port' => (string) ($snmpInterface['port'] ?? '161'),
            'version' => $this->mapVersion((string) ($details['version'] ?? '2')),
            'community' => $this->resolveMacros((string) ($details['community'] ?? ''), $hostid),
            'securityname' => $this->resolveMacros((string) ($details['securityname'] ?? ''), $hostid),
            'securitylevel' => SnmpConnectionMapper::normalizeSecurityLevel($details['securitylevel'] ?? 'noAuthNoPriv'),
            'authprotocol' => SnmpConnectionMapper::normalizeAuthProtocol($details['authprotocol'] ?? 'SHA'),
            'authpassphrase' => $this->resolveMacros((string) ($details['authpassphrase'] ?? ''), $hostid),
            'privprotocol' => SnmpConnectionMapper::normalizePrivProtocol($details['privprotocol'] ?? 'AES'),
            'privpassphrase' => $this->resolveMacros((string) ($details['privpassphrase'] ?? ''), $hostid),
            'contextname' => $this->resolveMacros((string) ($details['contextname'] ?? ''), $hostid)
        ];
    }

    private function resolveMacros(string $value, string $hostid): string {
        if (!preg_match('/\{\$[^}]+\}/', $value)) {
            return $value;
        }

        try {
            $macroMap = [];

            $globalMacros = API::UserMacro()->get([
                'output' => ['macro', 'value'],
                'globalmacro' => true
            ]);
            if (is_array($globalMacros)) {
                foreach ($globalMacros as $macro) {
                    $macroMap[$macro['macro']] = $macro['value'];
                }
            }

            $hostMacros = API::UserMacro()->get([
                'output' => ['macro', 'value'],
                'hostids' => [$hostid]
            ]);
            if (is_array($hostMacros)) {
                foreach ($hostMacros as $macro) {
                    $macroMap[$macro['macro']] = $macro['value'];
                }
            }

            foreach ($macroMap as $macro => $macroValue) {
                $value = str_replace($macro, $macroValue, $value);
            }
        } catch (\Throwable $e) {
        }

        return $value;
    }

    private function mapVersion(string $version): string {
        $version = trim($version);

        if ($version === '1') {
            return '1';
        }

        if ($version === '3') {
            return '3';
        }

        return '2c';
    }
}
