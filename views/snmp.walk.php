<?php

require_once dirname(__DIR__) . '/lib/MibRepository.php';
require_once dirname(__DIR__) . '/lib/ViewRenderer.php';

use Modules\ZabbixSnmp\Lib\MibRepository;
use Modules\ZabbixSnmp\Lib\ViewRenderer;

$pageTitle = $data['title'] ?? _('SNMP Walk');
$groupid = $data['groupid'] ?? '';
$hostid = $data['hostid'] ?? '';
$hostGroups = $data['host_groups'] ?? [];
$hosts = $data['hosts'] ?? [];
$hostConnection = $data['host_connection'] ?? [];
$walkOid = $data['walk_oid'] ?? '';
$customCommunity = $data['custom_community'] ?? '';
$walkResult = $data['walk_result'] ?? null;
$templateGroups = $data['template_groups'] ?? [];

function walkShellQuote(string $value): string {
    return "'" . str_replace("'", "'\"'\"'", $value) . "'";
}

function buildWalkGetCommand(array $connection, string $oid): string {
    $oid = ltrim(trim($oid), '.');
    if ($oid === '' || $oid === '-') {
        return '# OID is empty';
    }

    $address = trim((string) ($connection['address'] ?? ''));
    if ($address === '') {
        return '# SNMP target is empty';
    }

    $port = trim((string) ($connection['port'] ?? '161'));
    $target = $address . ':' . ($port !== '' ? $port : '161');
    $version = strtolower(trim((string) ($connection['version'] ?? '2c')));

    if ($version === '1') {
        $community = (string) ($connection['community'] ?? 'public');
        return 'snmpget -v1 -c ' . walkShellQuote($community) . ' ' . walkShellQuote($target) . ' ' . walkShellQuote($oid);
    }

    if ($version === '3') {
        $securityName = (string) ($connection['securityname'] ?? '');
        $securityLevel = (string) ($connection['securitylevel'] ?? 'noAuthNoPriv');
        $authProtocol = strtoupper((string) ($connection['authprotocol'] ?? 'SHA'));
        $authPass = (string) ($connection['authpassphrase'] ?? '');
        $privProtocol = strtoupper((string) ($connection['privprotocol'] ?? 'AES'));
        $privPass = (string) ($connection['privpassphrase'] ?? '');

        $cmd = 'snmpget -v3 -u ' . walkShellQuote($securityName) . ' -l ' . walkShellQuote($securityLevel);
        if ($securityLevel === 'authNoPriv' || $securityLevel === 'authPriv') {
            $cmd .= ' -a ' . walkShellQuote($authProtocol) . ' -A ' . walkShellQuote($authPass);
        }
        if ($securityLevel === 'authPriv') {
            $cmd .= ' -x ' . walkShellQuote($privProtocol) . ' -X ' . walkShellQuote($privPass);
        }

        return $cmd . ' ' . walkShellQuote($target) . ' ' . walkShellQuote($oid);
    }

    $community = (string) ($connection['community'] ?? 'public');
    return 'snmpget -v2c -c ' . walkShellQuote($community) . ' ' . walkShellQuote($target) . ' ' . walkShellQuote($oid);
}

function getWalkCommandOid(array $entry): string {
    $numericOid = trim((string) ($entry['oid_numeric'] ?? ''));
    if ($numericOid !== '' && $numericOid !== '-') {
        return $numericOid;
    }

    return trim((string) ($entry['oid'] ?? ''));
}

$styleTag = null;

$content = (new CDiv())->addClass('snmp-walk-page');

$top = (new CDiv())->addClass('snmp-top');

$top->addItem((new CTag('h2', true, _('SNMP Connection Test')))->addClass('snmp-test-title'));

$filterForm = new CTag('form', true);
$filterForm->setAttribute('method', 'get');
$filterForm->setAttribute('action', 'zabbix.php');
$filterForm->addItem((new CTag('input'))->setAttribute('type', 'hidden')->setAttribute('name', 'action')->setAttribute('value', 'snmp.walk'));
$filterForm->addClass('snmp-form-row');

$groupField = (new CDiv())->addClass('snmp-field');
$groupField->addItem((new CSpan(_('Host Group')))->addClass('snmp-field-label'));
$groupSelect = (new CTag('select', true))
    ->addClass('snmp-select')
    ->setAttribute('name', 'groupid')
    ->setAttribute('onchange', 'this.form.submit()');
foreach ($hostGroups as $group) {
    $option = (new CTag('option', true, htmlspecialchars((string) ($group['name'] ?? ''), ENT_QUOTES, 'UTF-8')))
        ->setAttribute('value', (string) ($group['groupid'] ?? ''));
    if ((string) ($group['groupid'] ?? '') === (string) $groupid) {
        $option->setAttribute('selected', 'selected');
    }
    $groupSelect->addItem($option);
}
$groupField->addItem($groupSelect);
$filterForm->addItem($groupField);

$hostField = (new CDiv())->addClass('snmp-field');
$hostField->addItem((new CSpan(_('Host')))->addClass('snmp-field-label'));
$hostSelect = (new CTag('select', true))
    ->addClass('snmp-select')
    ->setAttribute('name', 'hostid')
    ->setAttribute('onchange', 'this.form.submit()');

if (empty($hosts)) {
    $hostSelect->addItem(
        (new CTag('option', true, _('No hosts in selected group')))
            ->setAttribute('value', '')
            ->setAttribute('selected', 'selected')
    );
} else {
    foreach ($hosts as $host) {
        $name = (string) ($host['name'] ?? '');
        if (!empty($host['has_snmp'])) {
            $name .= ' [SNMP]';
        } elseif (!empty($host['has_agent'])) {
            $name .= ' [Agent]';
        } else {
            $name .= ' [' . _('No interface') . ']';
        }
        
        $option = (new CTag('option', true, htmlspecialchars($name, ENT_QUOTES, 'UTF-8')))
            ->setAttribute('value', (string) ($host['hostid'] ?? ''));
        if ((string) ($host['hostid'] ?? '') === (string) $hostid) {
            $option->setAttribute('selected', 'selected');
        }
        $hostSelect->addItem($option);
    }
}
$hostField->addItem($hostSelect);
$filterForm->addItem($hostField);

$top->addItem($filterForm);

$selectedHostHasSnmp = false;
$selectedHostHasAgent = false;
foreach ($hosts as $host) {
    if ((string) ($host['hostid'] ?? '') === (string) $hostid) {
        $selectedHostHasSnmp = !empty($host['has_snmp']);
        $selectedHostHasAgent = !empty($host['has_agent']);
        break;
    }
}

if ($hostid !== '' && !$selectedHostHasSnmp) {
    $warningMsg = $selectedHostHasAgent 
        ? _('Host via Agent: This host does not have an active SNMP interface.') 
        : _('No Interface: This host does not have an active SNMP interface.');
    $top->addItem((new CDiv($warningMsg))->addClass('snmp-warning-msg'));
}

if (!empty($hostConnection)) {
    $profile = (new CDiv())->addClass('snmp-profile');
    $profile->addItem((new CDiv(_('Host') . ': ' . ($hostConnection['host_name'] ?? '-')))->addClass('snmp-profile-item'));
    $profile->addItem((new CDiv(_('Address') . ': ' . (($hostConnection['address'] ?? '-') . ':' . ($hostConnection['port'] ?? '161'))))->addClass('snmp-profile-item'));
    $profile->addItem((new CDiv(_('Version') . ': ' . ($hostConnection['version'] ?? '-')))->addClass('snmp-profile-item'));

    if (($hostConnection['version'] ?? '') === '3') {
        $profile->addItem((new CDiv(_('SecName') . ': ' . ($hostConnection['securityname'] ?? '-')))->addClass('snmp-profile-item'));
        $profile->addItem((new CDiv(_('SecLevel') . ': ' . ($hostConnection['securitylevel'] ?? '-')))->addClass('snmp-profile-item'));
    } else {
        $profile->addItem((new CDiv(_('Community') . ': ' . ($hostConnection['community'] ?? 'public')))->addClass('snmp-profile-item'));
    }
    $top->addItem($profile);
}

$runForm = new CTag('form', true);
$runForm->setAttribute('method', 'get');
$runForm->setAttribute('action', 'zabbix.php');
$runForm->addClass('snmp-run-form');
$runForm->addItem((new CTag('input'))->setAttribute('type', 'hidden')->setAttribute('name', 'action')->setAttribute('value', 'snmp.walk'));
$runForm->addItem((new CTag('input'))->setAttribute('type', 'hidden')->setAttribute('name', 'groupid')->setAttribute('value', (string) $groupid));
$runForm->addItem((new CTag('input'))->setAttribute('type', 'hidden')->setAttribute('name', 'hostid')->setAttribute('value', (string) $hostid));
$runForm->addItem((new CTag('input'))->setAttribute('type', 'hidden')->setAttribute('name', 'run')->setAttribute('value', '1'));

$oidInput = (new CTag('input'))
    ->addClass('snmp-input')
    ->setAttribute('type', 'text')
    ->setAttribute('name', 'walk_oid')
    ->setAttribute('value', (string) $walkOid)
    ->setAttribute('placeholder', _('Enter OID (e.g. 1.3.6.1.2.1 or empty for all)'));
$runForm->addItem($oidInput);

$communityInput = (new CTag('input'))
    ->addClass('snmp-input')
    ->setAttribute('type', 'text')
    ->setAttribute('name', 'custom_community')
    ->setAttribute('value', (string) $customCommunity)
    ->setAttribute('placeholder', _('Community (Optional)'));
$runForm->addItem($communityInput);

$runForm->addItem((new CTag('button', true, _('Run')))->addClass('snmp-btn')->setAttribute('type', 'submit'));

$top->addItem((new CSpan(_('Walk Configuration')))->addClass('snmp-field-label'));
$top->addItem($runForm);

$content->addItem($top);

if ($walkResult !== null) {
    $isOk = !empty($walkResult['ok']);
    $lines = is_array($walkResult['lines'] ?? null) ? $walkResult['lines'] : [];
    $entries = is_array($walkResult['entries'] ?? null) ? $walkResult['entries'] : [];
    if ($isOk && empty($entries) && !empty($lines)) {
        $entries = MibRepository::parseWalkLines($lines);
    }

    $rawData = (string) ($walkResult['raw'] ?? implode("\n", $lines));

    $resultBlock = (new CDiv())->addClass('snmp-walk-result');

    $head = (new CDiv())->addClass('snmp-result-head');
    $head->addItem((new CTag('h2', true, _('SNMP Walk Results')))->addClass('snmp-result-title'));

    $headRight = (new CDiv())->addClass('snmp-result-head-right');
    $headRight->addItem(
        (new CDiv($isOk ? _('Success') : _('Failed')))
            ->addClass('snmp-result-badge')
            ->addClass($isOk ? 'snmp-success' : 'snmp-notice')
    );
    if ($rawData !== '') {
        $headRight->addItem(
            (new CTag('button', true, _('View Raw Data')))
                ->addClass('snmp-result-rawbtn js-walk-view-raw')
                ->setAttribute('type', 'button')
        );
    }
    $head->addItem($headRight);
    $resultBlock->addItem($head);

    if ($isOk) {
        $walkTableRows = [];
        foreach ($entries as $index => $entry) {
            $commandOid = getWalkCommandOid($entry);
            $walkTableRows[] = [
                'no' => $index + 1,
                'oid' => (string) ($entry['oid'] ?? '-'),
                'oid_numeric' => (string) ($entry['oid_numeric'] ?? '-'),
                'mib_file' => (string) ($entry['mib_file'] ?? '-'),
                'module' => (string) ($entry['module'] ?? '-'),
                'data_type' => (string) ($entry['data_type'] ?? '-'),
                'value' => (string) ($entry['value'] ?? '-'),
                'command' => buildWalkGetCommand($hostConnection, $commandOid),
                'command_oid' => $commandOid,
                'label_oid' => (string) ($entry['oid'] ?? '-')
            ];
        }

        if (!empty($walkTableRows)) {
            $toolbar = (new CDiv())->addClass('snmp-walk-toolbar');
            $toolbar->addItem(
                (new CSpan(''))->addClass('snmp-walk-selected-info')->setAttribute('id', 'snmp-walk-selected-info')
            );
            $toolbarActions = (new CDiv())->addClass('snmp-walk-toolbar-actions');
            $toolbarActions->addItem(
                (new CTag('button', true, _('Clear selection')))
                    ->addClass('snmp-walk-toolbar-btn snmp-walk-toolbar-clear')
                    ->setAttribute('type', 'button')
                    ->setAttribute('id', 'snmp-walk-clear-selection')
            );
            $toolbarActions->addItem(
                (new CTag('button', true, _('Create Template')))
                    ->addClass('snmp-walk-toolbar-btn snmp-walk-toolbar-create')
                    ->setAttribute('type', 'button')
                    ->setAttribute('id', 'snmp-create-template-btn')
                    ->setAttribute('disabled', 'disabled')
            );
            $toolbar->addItem($toolbarActions);
            $resultBlock->addItem($toolbar);
        }

        $tableWrap = (new CDiv())->addClass('snmp-walk-table-wrap');
        $table = new CTag('table', true);
        $table->addClass('snmp-walk-table');

        $thead = new CTag('thead', true);
        $headerRow = new CTag('tr', true);
        $selectTh = (new CTag('th', true))->addClass('snmp-col-select');
        $selectTh->addItem(
            (new CTag('input'))
                ->addClass('snmp-walk-checkbox')
                ->setAttribute('type', 'checkbox')
                ->setAttribute('id', 'snmp-walk-select-all')
                ->setAttribute('title', _('Select all'))
        );
        $headerRow->addItem($selectTh);
        foreach ([
            _('No.'),
            _('OID'),
            _('Resolved OID'),
            _('MIB File'),
            _('Module'),
            _('Data Type'),
            _('Value'),
            _('Action')
        ] as $header) {
            $headerRow->addItem(new CTag('th', true, $header));
        }
        $thead->addItem($headerRow);
        $table->addItem($thead);

        $tbody = (new CTag('tbody', true))->setAttribute('id', 'snmp-walk-tbody');
        if (empty($walkTableRows)) {
            $row = new CTag('tr', true);
            $emptyCell = new CTag('td', true, _('No walk results'));
            $emptyCell->setAttribute('colspan', '9');
            $row->addItem($emptyCell);
            $tbody->addItem($row);
        }
        $table->addItem($tbody);
        $tableWrap->addItem($table);
        $resultBlock->addItem($tableWrap);

        if (!empty($walkTableRows)) {
            $pager = (new CDiv())->addClass('snmp-walk-pager');
            $pager->addItem((new CDiv())->addClass('snmp-walk-pager-left')->setAttribute('id', 'snmp-walk-pager-info'));
            $pagerRight = (new CDiv())->addClass('snmp-walk-pager-right');
            $pagerRight->addItem(
                (new CTag('button', true, _('Previous')))
                    ->addClass('snmp-walk-pager-btn')
                    ->setAttribute('type', 'button')
                    ->setAttribute('id', 'snmp-walk-prev')
            );
            $pagerRight->addItem(
                (new CTag('button', true, _('Next')))
                    ->addClass('snmp-walk-pager-btn')
                    ->setAttribute('type', 'button')
                    ->setAttribute('id', 'snmp-walk-next')
            );
            $pageSizeSelect = (new CTag('select', true))->addClass('snmp-walk-pager-select')->setAttribute('id', 'snmp-walk-page-size');
            foreach ([50, 100, 200] as $pageSizeOption) {
                $option = (new CTag('option', true, (string) $pageSizeOption))
                    ->setAttribute('value', (string) $pageSizeOption);
                if ($pageSizeOption === 100) {
                    $option->setAttribute('selected', 'selected');
                }
                $pageSizeSelect->addItem($option);
            }
            $pagerRight->addItem((new CSpan(_('Per page')))->addClass('snmp-field-label'));
            $pagerRight->addItem($pageSizeSelect);
            $pager->addItem($pagerRight);
            $resultBlock->addItem($pager);
        }

        if (!empty($walkTableRows)) {
            $resultBlock->addItem(
                (new CTag('script', true, json_encode($walkTableRows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)))
                    ->setAttribute('type', 'application/json')
                    ->setAttribute('id', 'snmp-walk-rows-data')
            );
        }

        if ($rawData !== '') {
            $resultBlock->addItem(
                (new CTag('script', true, json_encode($rawData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)))
                    ->setAttribute('type', 'application/json')
                    ->setAttribute('id', 'snmp-walk-raw-data')
            );
        }
    } else {
        $errorMessage = $walkResult['message'] ?? _('Unknown error');
        $errorDiv = (new CDiv($errorMessage))->addClass('snmp-walk-error-msg');
        $resultBlock->addItem($errorDiv);
    }

    $content->addItem($resultBlock);
}

$rawModal = (new CDiv())->addClass('snmp-modal')->setAttribute('id', 'snmp-walk-raw-modal');
$rawModalCard = (new CDiv())->addClass('snmp-modal-card');
$rawModalHead = (new CDiv())->addClass('snmp-modal-head');
$rawModalHead->addItem((new CTag('h3', true, _('Raw Data')))->addClass('snmp-modal-title'));
$rawModalHead->addItem((new CTag('button', true, _('Close')))->addClass('snmp-modal-close')->setAttribute('type', 'button')->setAttribute('id', 'snmp-walk-raw-close'));
$rawModalCard->addItem($rawModalHead);
$rawModalCard->addItem((new CTag('pre', true, ''))->addClass('snmp-modal-pre')->setAttribute('id', 'snmp-walk-raw-content'));
$rawModal->addItem($rawModalCard);
$content->addItem($rawModal);

$createPopover = (new CDiv())->addClass('snmp-create-popover')->setAttribute('id', 'snmp-create-popover');
$createPopover->addItem((new CTag('label', true, _('Item Name')))->addClass('snmp-create-popover-label')->setAttribute('for', 'snmp-create-name-input'));
$createPopover->addItem(
    (new CTag('input'))
        ->addClass('snmp-create-popover-input')
        ->setAttribute('type', 'text')
        ->setAttribute('id', 'snmp-create-name-input')
);
$popoverActions = (new CDiv())->addClass('snmp-create-popover-actions');
$popoverActions->addItem((new CTag('button', true, _('Cancel')))->addClass('snmp-create-popover-btn snmp-create-popover-cancel')->setAttribute('type', 'button')->setAttribute('id', 'snmp-create-cancel'));
$popoverActions->addItem((new CTag('button', true, _('Confirm')))->addClass('snmp-create-popover-btn snmp-create-popover-confirm')->setAttribute('type', 'button')->setAttribute('id', 'snmp-create-confirm'));
$createPopover->addItem($popoverActions);
$content->addItem($createPopover);

$tplModal = (new CDiv())->addClass('snmp-modal')->setAttribute('id', 'snmp-template-modal');
$tplCard = (new CDiv())->addClass('snmp-modal-card snmp-template-card');

$tplHead = (new CDiv())->addClass('snmp-modal-head');
$tplHead->addItem((new CTag('h3', true, _('Create Template')))->addClass('snmp-modal-title'));
$tplHead->addItem((new CTag('button', true, _('Close')))->addClass('snmp-modal-close')->setAttribute('type', 'button')->setAttribute('id', 'snmp-template-close'));
$tplCard->addItem($tplHead);

$tplBody = (new CDiv())->addClass('snmp-template-body');

$tplBody->addItem((new CTag('label', true, _('Template Name')))->addClass('snmp-template-label')->setAttribute('for', 'snmp-template-name'));
$tplBody->addItem(
    (new CTag('input'))
        ->addClass('snmp-template-input')
        ->setAttribute('type', 'text')
        ->setAttribute('id', 'snmp-template-name')
        ->setAttribute('placeholder', _('Enter template name'))
        ->setAttribute('pattern', '[a-zA-Z0-9._-]+')
        ->setAttribute('autocomplete', 'off')
);
$tplBody->addItem((new CDiv(_('Template name hint')))->addClass('snmp-template-hint'));
$tplBody->addItem((new CDiv(''))->addClass('snmp-template-error')->setAttribute('id', 'snmp-template-name-error'));

$tplBody->addItem((new CTag('label', true, _('Template Group')))->addClass('snmp-template-label')->setAttribute('for', 'snmp-template-group'));
$tplBody->addItem(
    (new CTag('input'))
        ->addClass('snmp-template-input')
        ->setAttribute('type', 'text')
        ->setAttribute('id', 'snmp-template-group')
        ->setAttribute('list', 'snmp-template-group-list')
        ->setAttribute('placeholder', _('Enter template group'))
);
$tplDatalist = (new CTag('datalist', true))->setAttribute('id', 'snmp-template-group-list');
foreach ($templateGroups as $tplGroup) {
    $tplGroupName = (string) ($tplGroup['name'] ?? '');
    if ($tplGroupName === '') {
        continue;
    }
    $tplDatalist->addItem((new CTag('option', true))->setAttribute('value', $tplGroupName));
}
$tplBody->addItem($tplDatalist);

$tplItemsHead = (new CDiv())->addClass('snmp-template-items-head');
$tplItemsHead->addItem(new CSpan(_('Selected items')));
$tplItemsHead->addItem((new CSpan('0'))->addClass('snmp-template-count')->setAttribute('id', 'snmp-template-count'));
$tplBody->addItem($tplItemsHead);
$tplBody->addItem((new CDiv())->addClass('snmp-template-items')->setAttribute('id', 'snmp-template-items'));

$tplCard->addItem($tplBody);

$tplFoot = (new CDiv())->addClass('snmp-template-foot');
$tplFoot->addItem((new CTag('button', true, _('Cancel')))->addClass('snmp-create-popover-btn snmp-create-popover-cancel')->setAttribute('type', 'button')->setAttribute('id', 'snmp-template-cancel'));
$tplFoot->addItem((new CTag('button', true, _('Confirm')))->addClass('snmp-create-popover-btn snmp-create-popover-confirm')->setAttribute('type', 'button')->setAttribute('id', 'snmp-template-confirm'));
$tplCard->addItem($tplFoot);

$tplModal->addItem($tplCard);
$content->addItem($tplModal);

$content->addItem(new CJsScript('<script>
(function() {
    "use strict";

    var rawModal = document.getElementById("snmp-walk-raw-modal");
    var rawContent = document.getElementById("snmp-walk-raw-content");
    var rawClose = document.getElementById("snmp-walk-raw-close");
    var copiedLabel = ' . json_encode(_('Copied')) . ';
    var currentHostid = ' . json_encode((string) $hostid) . ';
    var createPopover = document.getElementById("snmp-create-popover");
    var createNameInput = document.getElementById("snmp-create-name-input");
    var createConfirmBtn = document.getElementById("snmp-create-confirm");
    var createCancelBtn = document.getElementById("snmp-create-cancel");
    var creatingLabel = ' . json_encode(_('Creating...')) . ';
    var createdLabel = ' . json_encode(_('Created')) . ';
    var selectHostLabel = ' . json_encode(_('Please select a host first.')) . ';
    var pendingCreateBtn = null;
    var walkRowsDataEl = document.getElementById("snmp-walk-rows-data");
    var walkRawDataEl = document.getElementById("snmp-walk-raw-data");
    var walkTbody = document.getElementById("snmp-walk-tbody");
    var walkPagerInfo = document.getElementById("snmp-walk-pager-info");
    var walkPrevBtn = document.getElementById("snmp-walk-prev");
    var walkNextBtn = document.getElementById("snmp-walk-next");
    var walkPageSizeSelect = document.getElementById("snmp-walk-page-size");
    var walkSelectAll = document.getElementById("snmp-walk-select-all");
    var walkSelectedInfo = document.getElementById("snmp-walk-selected-info");
    var walkClearBtn = document.getElementById("snmp-walk-clear-selection");
    var createTemplateBtn = document.getElementById("snmp-create-template-btn");
    var tplModal = document.getElementById("snmp-template-modal");
    var tplCloseBtn = document.getElementById("snmp-template-close");
    var tplCancelBtn = document.getElementById("snmp-template-cancel");
    var tplConfirmBtn = document.getElementById("snmp-template-confirm");
    var tplNameInput = document.getElementById("snmp-template-name");
    var tplNameError = document.getElementById("snmp-template-name-error");
    var tplGroupInput = document.getElementById("snmp-template-group");
    var tplItemsEl = document.getElementById("snmp-template-items");
    var tplCountEl = document.getElementById("snmp-template-count");
    var walkRows = [];
    var walkCurrentPage = 1;
    var walkPageSize = 100;
    var selectedRows = {};
    var selectedCount = 0;
    var walkLabels = {
        copyCommand: ' . json_encode(_('Copy Command')) . ',
        copyOid: ' . json_encode(_('Copy OID')) . ',
        createItem: ' . json_encode(_('Create Item')) . ',
        showing: ' . json_encode(_('Showing %d-%d of %d')) . ',
        selected: ' . json_encode(_('Selected %d items')) . ',
        noSelection: ' . json_encode(_('No items selected.')) . ',
        enterName: ' . json_encode(_('Please enter a template name.')) . ',
        enterGroup: ' . json_encode(_('Please enter a template group.')) . ',
        creatingTpl: ' . json_encode(_('Creating template...')) . ',
        createTpl: ' . json_encode(_('Create Template')) . ',
        invalidName: ' . json_encode(_('Invalid template name.')) . '
    };

    var templateNamePattern = /^[a-zA-Z0-9._-]+$/;

    function isValidTemplateName(name) {
        return name !== "" && templateNamePattern.test(name);
    }

    function setTemplateNameError(message) {
        if (!tplNameInput || !tplNameError) {
            return;
        }
        if (message) {
            tplNameInput.classList.add("is-invalid");
            tplNameError.textContent = message;
            tplNameError.classList.add("visible");
        } else {
            tplNameInput.classList.remove("is-invalid");
            tplNameError.textContent = "";
            tplNameError.classList.remove("visible");
        }
    }

    function validateTemplateName(showError) {
        if (!tplNameInput) {
            return false;
        }
        var name = tplNameInput.value.trim();
        if (name === "") {
            if (showError) {
                setTemplateNameError(walkLabels.enterName);
            }
            return false;
        }
        if (!isValidTemplateName(name)) {
            if (showError) {
                setTemplateNameError(walkLabels.invalidName);
            }
            return false;
        }
        setTemplateNameError("");
        return true;
    }

    function escapeHtml(text) {
        return String(text)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function formatShowing(from, to, total) {
        return walkLabels.showing
            .replace("%d", String(from))
            .replace("%d", String(to))
            .replace("%d", String(total));
    }

    function renderWalkPage() {
        if (!walkTbody || walkRows.length === 0) {
            return;
        }

        var total = walkRows.length;
        var totalPages = Math.max(1, Math.ceil(total / walkPageSize));
        if (walkCurrentPage > totalPages) {
            walkCurrentPage = totalPages;
        }
        if (walkCurrentPage < 1) {
            walkCurrentPage = 1;
        }

        var start = (walkCurrentPage - 1) * walkPageSize;
        var end = Math.min(start + walkPageSize, total);
        var html = [];

        for (var i = start; i < end; i++) {
            var row = walkRows[i];
            html.push("<tr>");
            html.push("<td class=\"snmp-col-select\"><input type=\"checkbox\" class=\"snmp-walk-checkbox js-walk-row-check\" data-index=\"" + i + "\"" + (selectedRows[i] ? " checked" : "") + "></td>");
            html.push("<td class=\"snmp-col-no\">" + escapeHtml(row.no) + "</td>");
            html.push("<td class=\"snmp-walk-oid snmp-cell-primary\">" + escapeHtml(row.oid) + "</td>");
            html.push("<td class=\"snmp-walk-resolved-oid snmp-cell-secondary snmp-cell-mono\">" + escapeHtml(row.oid_numeric) + "</td>");
            html.push("<td>" + escapeHtml(row.mib_file) + "</td>");
            html.push("<td>" + escapeHtml(row.module) + "</td>");
            html.push("<td>" + escapeHtml(row.data_type) + "</td>");
            html.push("<td class=\"snmp-walk-value\">" + escapeHtml(row.value) + "</td>");
            html.push("<td><div class=\"snmp-walk-actions\">");
            html.push("<button type=\"button\" class=\"snmp-row-btn js-walk-copy\" data-copy=\"" + escapeHtml(row.command) + "\">" + escapeHtml(walkLabels.copyCommand) + "</button>");
            html.push("<button type=\"button\" class=\"snmp-row-btn js-walk-copy\" data-copy=\"" + escapeHtml(row.command_oid) + "\">" + escapeHtml(walkLabels.copyOid) + "</button>");
            html.push("<button type=\"button\" class=\"snmp-row-test js-walk-create-item\" data-oid=\"" + escapeHtml(row.command_oid) + "\" data-label-oid=\"" + escapeHtml(row.label_oid) + "\" data-type=\"" + escapeHtml(row.data_type) + "\" data-value=\"" + escapeHtml(row.value) + "\">" + escapeHtml(walkLabels.createItem) + "</button>");
            html.push("</div></td>");
            html.push("</tr>");
        }

        walkTbody.innerHTML = html.join("");

        if (walkPagerInfo) {
            walkPagerInfo.textContent = total > 0
                ? formatShowing(start + 1, end, total)
                : "";
        }
        if (walkPrevBtn) {
            walkPrevBtn.disabled = walkCurrentPage <= 1;
        }
        if (walkNextBtn) {
            walkNextBtn.disabled = walkCurrentPage >= totalPages;
        }

        syncSelectAllState();
    }

    function syncSelectAllState() {
        if (!walkSelectAll) {
            return;
        }

        var total = walkRows.length;
        var start = (walkCurrentPage - 1) * walkPageSize;
        var end = Math.min(start + walkPageSize, total);
        var pageHasRows = end > start;
        var allChecked = pageHasRows;

        for (var i = start; i < end; i++) {
            if (!selectedRows[i]) {
                allChecked = false;
                break;
            }
        }

        walkSelectAll.checked = allChecked;
    }

    function updateSelectionUi() {
        if (walkSelectedInfo) {
            walkSelectedInfo.textContent = walkLabels.selected.replace("%d", String(selectedCount));
        }
        if (createTemplateBtn) {
            createTemplateBtn.disabled = selectedCount === 0;
        }
    }

    function setRowSelected(index, checked) {
        if (checked) {
            if (!selectedRows[index]) {
                selectedRows[index] = true;
                selectedCount += 1;
            }
        } else if (selectedRows[index]) {
            delete selectedRows[index];
            selectedCount -= 1;
        }
    }

    function clearSelection() {
        selectedRows = {};
        selectedCount = 0;
        renderWalkPage();
        updateSelectionUi();
    }

    function initWalkTable() {
        if (!walkRowsDataEl) {
            return;
        }

        try {
            walkRows = JSON.parse(walkRowsDataEl.textContent || "[]");
        } catch (err) {
            walkRows = [];
        }

        if (walkPageSizeSelect) {
            walkPageSize = parseInt(walkPageSizeSelect.value, 10) || 100;
        }

        requestAnimationFrame(renderWalkPage);
    }

    function openRawModal(text) {
        if (!rawModal || !rawContent) {
            return;
        }
        rawContent.textContent = text || "";
        rawModal.classList.add("open");
    }

    function closeRawModal() {
        if (!rawModal) {
            return;
        }
        rawModal.classList.remove("open");
    }

    function copyText(text, btn) {
        if (!text) {
            return;
        }

        var originalLabel = btn.textContent;
        var finishCopy = function() {
            btn.textContent = copiedLabel;
            setTimeout(function() {
                btn.textContent = originalLabel;
            }, 1000);
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(finishCopy).catch(function() {
                fallbackCopy(text);
                finishCopy();
            });
        } else {
            fallbackCopy(text);
            finishCopy();
        }
    }

    function fallbackCopy(text) {
        var ta = document.createElement("textarea");
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand("copy");
        document.body.removeChild(ta);
    }

    document.addEventListener("click", function(e) {
        var rawBtn = e.target.closest(".js-walk-view-raw");
        if (rawBtn) {
            e.preventDefault();
            var rawText = "";
            if (walkRawDataEl) {
                try {
                    rawText = JSON.parse(walkRawDataEl.textContent || "\"\"");
                } catch (err) {
                    rawText = walkRawDataEl.textContent || "";
                }
            }
            openRawModal(rawText);
            return;
        }

        var copyBtn = e.target.closest(".js-walk-copy");
        if (copyBtn) {
            e.preventDefault();
            copyText(copyBtn.getAttribute("data-copy") || "", copyBtn);
            return;
        }

        var createBtn = e.target.closest(".js-walk-create-item");
        if (createBtn) {
            e.preventDefault();
            openCreatePopover(createBtn);
            return;
        }

        if (createPopover && !e.target.closest("#snmp-create-popover") && !e.target.closest(".js-walk-create-item")) {
            closeCreatePopover();
        }

        if (rawModal && e.target === rawModal) {
            closeRawModal();
        }
    });

    function openCreatePopover(btn) {
        if (!currentHostid) {
            alert(selectHostLabel);
            return;
        }

        if (!createPopover || !createNameInput) {
            return;
        }

        var oid = btn.getAttribute("data-oid") || "";
        var labelOid = btn.getAttribute("data-label-oid") || oid;
        if (!oid) {
            return;
        }

        pendingCreateBtn = btn;
        createNameInput.value = "SNMP " + labelOid;
        positionCreatePopover(btn);
        createPopover.classList.add("open");
        createNameInput.focus();
        createNameInput.select();
    }

    function positionCreatePopover(btn) {
        if (!createPopover) {
            return;
        }

        var margin = 8;
        createPopover.style.visibility = "hidden";
        createPopover.style.display = "block";

        var rect = btn.getBoundingClientRect();
        var popRect = createPopover.getBoundingClientRect();

        var left = rect.left;
        if (left + popRect.width > window.innerWidth - margin) {
            left = window.innerWidth - popRect.width - margin;
        }
        if (left < margin) {
            left = margin;
        }

        var top = rect.top - popRect.height - margin;
        if (top < margin) {
            top = rect.bottom + margin;
        }
        if (top + popRect.height > window.innerHeight - margin) {
            top = window.innerHeight - popRect.height - margin;
        }

        createPopover.style.left = left + "px";
        createPopover.style.top = top + "px";
        createPopover.style.visibility = "visible";
    }

    function closeCreatePopover() {
        if (!createPopover) {
            return;
        }
        createPopover.classList.remove("open");
        createPopover.style.display = "";
        pendingCreateBtn = null;
    }

    function createItem(btn, itemName) {
        if (!currentHostid) {
            alert(selectHostLabel);
            return;
        }

        if (btn.disabled) {
            return;
        }

        var oid = btn.getAttribute("data-oid") || "";
        var value = btn.getAttribute("data-value") || "";
        var dataType = btn.getAttribute("data-type") || "";
        if (!oid) {
            return;
        }

        closeCreatePopover();

        btn.disabled = true;
        var originalLabel = btn.textContent;
        btn.textContent = creatingLabel;

        var params = new URLSearchParams();
        params.append("hostid", currentHostid);
        params.append("oid", oid);
        params.append("name", itemName);
        params.append("value", value);
        params.append("data_type", dataType);

        fetch("zabbix.php?action=snmp.item.create", {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body: params.toString()
        })
            .then(function(resp) { return resp.json(); })
            .then(function(data) {
                if (data && data.ok) {
                    btn.textContent = createdLabel;
                    setTimeout(function() {
                        btn.textContent = originalLabel;
                        btn.disabled = false;
                    }, 1500);
                } else {
                    alert((data && data.message) ? data.message : "Error");
                    btn.textContent = originalLabel;
                    btn.disabled = false;
                }
            })
            .catch(function(err) {
                alert(String(err));
                btn.textContent = originalLabel;
                btn.disabled = false;
            });
    }

    if (rawClose) {
        rawClose.addEventListener("click", closeRawModal);
    }

    if (createCancelBtn) {
        createCancelBtn.addEventListener("click", function(e) {
            e.preventDefault();
            closeCreatePopover();
        });
    }

    if (createConfirmBtn) {
        createConfirmBtn.addEventListener("click", function(e) {
            e.preventDefault();
            if (!pendingCreateBtn || !createNameInput) {
                return;
            }
            var itemName = createNameInput.value.trim();
            if (itemName === "") {
                var labelOid = pendingCreateBtn.getAttribute("data-label-oid")
                    || pendingCreateBtn.getAttribute("data-oid")
                    || "";
                itemName = "SNMP " + labelOid;
            }
            createItem(pendingCreateBtn, itemName);
        });
    }

    if (createNameInput) {
        createNameInput.addEventListener("keydown", function(e) {
            if (e.key === "Enter" && createConfirmBtn) {
                e.preventDefault();
                createConfirmBtn.click();
            }
            if (e.key === "Escape") {
                e.preventDefault();
                closeCreatePopover();
            }
        });
    }

    if (walkPrevBtn) {
        walkPrevBtn.addEventListener("click", function(e) {
            e.preventDefault();
            if (walkCurrentPage > 1) {
                walkCurrentPage -= 1;
                renderWalkPage();
            }
        });
    }

    if (walkNextBtn) {
        walkNextBtn.addEventListener("click", function(e) {
            e.preventDefault();
            var totalPages = Math.max(1, Math.ceil(walkRows.length / walkPageSize));
            if (walkCurrentPage < totalPages) {
                walkCurrentPage += 1;
                renderWalkPage();
            }
        });
    }

    if (walkPageSizeSelect) {
        walkPageSizeSelect.addEventListener("change", function() {
            walkPageSize = parseInt(walkPageSizeSelect.value, 10) || 100;
            walkCurrentPage = 1;
            renderWalkPage();
        });
    }

    if (walkTbody) {
        walkTbody.addEventListener("change", function(e) {
            var cb = e.target.closest(".js-walk-row-check");
            if (!cb) {
                return;
            }
            var idx = parseInt(cb.getAttribute("data-index"), 10);
            if (isNaN(idx)) {
                return;
            }
            setRowSelected(idx, cb.checked);
            syncSelectAllState();
            updateSelectionUi();
        });
    }

    if (walkSelectAll) {
        walkSelectAll.addEventListener("change", function() {
            var total = walkRows.length;
            var start = (walkCurrentPage - 1) * walkPageSize;
            var end = Math.min(start + walkPageSize, total);
            for (var i = start; i < end; i++) {
                setRowSelected(i, walkSelectAll.checked);
            }
            renderWalkPage();
            updateSelectionUi();
        });
    }

    if (walkClearBtn) {
        walkClearBtn.addEventListener("click", function(e) {
            e.preventDefault();
            clearSelection();
        });
    }

    if (createTemplateBtn) {
        createTemplateBtn.addEventListener("click", function(e) {
            e.preventDefault();
            openTemplateModal();
        });
    }

    function getSelectedItems() {
        var items = [];
        for (var key in selectedRows) {
            if (!selectedRows.hasOwnProperty(key)) {
                continue;
            }
            var row = walkRows[parseInt(key, 10)];
            if (!row) {
                continue;
            }
            items.push({
                oid: row.command_oid,
                name: "SNMP " + row.label_oid,
                value: row.value,
                data_type: row.data_type
            });
        }
        return items;
    }

    function openTemplateModal() {
        if (selectedCount === 0) {
            alert(walkLabels.noSelection);
            return;
        }
        if (!tplModal) {
            return;
        }

        var items = getSelectedItems();
        if (tplCountEl) {
            tplCountEl.textContent = String(items.length);
        }
        if (tplItemsEl) {
            var html = [];
            for (var i = 0; i < items.length; i++) {
                html.push("<div class=\"snmp-template-item\">");
                html.push("<span class=\"snmp-template-item-name\">" + escapeHtml(items[i].name) + "</span>");
                html.push("<span class=\"snmp-template-item-oid\">" + escapeHtml(items[i].oid) + "</span>");
                html.push("</div>");
            }
            tplItemsEl.innerHTML = html.join("");
        }
        setTemplateNameError("");
        tplModal.classList.add("open");
        if (tplNameInput) {
            tplNameInput.focus();
        }
    }

    function closeTemplateModal() {
        if (tplModal) {
            tplModal.classList.remove("open");
        }
        setTemplateNameError("");
    }

    function submitTemplate() {
        var name = tplNameInput ? tplNameInput.value.trim() : "";
        var group = tplGroupInput ? tplGroupInput.value.trim() : "";

        if (!validateTemplateName(true)) {
            if (tplNameInput) {
                tplNameInput.focus();
            }
            return;
        }
        if (group === "") {
            alert(walkLabels.enterGroup);
            return;
        }

        var items = getSelectedItems();
        if (items.length === 0) {
            alert(walkLabels.noSelection);
            return;
        }

        if (!tplConfirmBtn) {
            return;
        }

        tplConfirmBtn.disabled = true;
        var originalLabel = tplConfirmBtn.textContent;
        tplConfirmBtn.textContent = walkLabels.creatingTpl;

        var params = new URLSearchParams();
        params.append("name", name);
        params.append("group", group);
        params.append("items", JSON.stringify(items));

        fetch("zabbix.php?action=snmp.template.create", {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body: params.toString()
        })
            .then(function(resp) { return resp.json(); })
            .then(function(data) {
                tplConfirmBtn.disabled = false;
                tplConfirmBtn.textContent = originalLabel;
                if (data && data.ok) {
                    alert((data && data.message) ? data.message : "OK");
                    closeTemplateModal();
                    clearSelection();
                } else {
                    alert((data && data.message) ? data.message : "Error");
                }
            })
            .catch(function(err) {
                tplConfirmBtn.disabled = false;
                tplConfirmBtn.textContent = originalLabel;
                alert(String(err));
            });
    }

    if (tplCloseBtn) {
        tplCloseBtn.addEventListener("click", function(e) { e.preventDefault(); closeTemplateModal(); });
    }
    if (tplCancelBtn) {
        tplCancelBtn.addEventListener("click", function(e) { e.preventDefault(); closeTemplateModal(); });
    }
    if (tplConfirmBtn) {
        tplConfirmBtn.addEventListener("click", function(e) { e.preventDefault(); submitTemplate(); });
    }
    if (tplNameInput) {
        tplNameInput.addEventListener("input", function() {
            validateTemplateName(tplNameInput.value.trim() !== "");
        });
        tplNameInput.addEventListener("blur", function() {
            if (tplNameInput.value.trim() !== "") {
                validateTemplateName(true);
            }
        });
    }
    if (tplModal) {
        tplModal.addEventListener("click", function(e) {
            if (e.target === tplModal) {
                closeTemplateModal();
            }
        });
    }

    initWalkTable();
    updateSelectionUi();
})();
</script>'));

$footer = (new CDiv([
	'© 2006-2026 by ',
	(new CLink('George Filho - SuporTI Soluções Técnicas', 'https://georgeofilho.github.io'))->setAttribute('target', '_blank'),
	'. All rights reserved.'
]))->setAttribute('style', 'text-align: center; padding: 15px; font-size: 12px; opacity: 0.5; margin-top: 10px; font-weight: bold; width: 100%; align-self: center;');
$content->addItem($footer);

ViewRenderer::render($pageTitle, null, $content);
