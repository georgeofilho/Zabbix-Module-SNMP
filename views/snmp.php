<?php

require_once dirname(__DIR__) . '/lib/ViewRenderer.php';

use Modules\ZabbixSnmp\Lib\ViewRenderer;

$pageTitle = $data['title'] ?? _('SNMP Mibs');
$directories = $data['directories'] ?? [];
$files = $data['files'] ?? [];
$selectedDirectory = $data['selected_directory'] ?? '';
$selectedFile = $data['selected_file'] ?? null;
$selectedFilePath = $data['selected_file_path'] ?? '';
$search = $data['search'] ?? '';
$selectedMissing = !empty($data['selected_missing']);

$connMode = $data['conn_mode'] ?? 'host';
$groupid = $data['groupid'] ?? '';
$hostid = $data['hostid'] ?? '';
$hostGroups = $data['host_groups'] ?? [];
$hosts = $data['hosts'] ?? [];
$hostConnection = $data['host_connection'] ?? [];
$manualConnection = $data['manual_connection'] ?? [];
$testResult = $data['test_result'] ?? null;

function buildSnmpUrl(array $params, array $data): string {
    $url = 'zabbix.php?action=snmp';

    $carry = [
        'directory' => $data['selected_directory'] ?? '',
        'search' => $data['search'] ?? '',
        'conn_mode' => $data['conn_mode'] ?? 'host',
        'groupid' => $data['groupid'] ?? '',
        'hostid' => $data['hostid'] ?? '',
        'manual_address' => $data['manual_connection']['address'] ?? '',
        'manual_port' => $data['manual_connection']['port'] ?? '161',
        'manual_version' => $data['manual_connection']['version'] ?? '2c',
        'manual_community' => $data['manual_connection']['community'] ?? 'public',
        'manual_securityname' => $data['manual_connection']['securityname'] ?? '',
        'manual_securitylevel' => $data['manual_connection']['securitylevel'] ?? 'noAuthNoPriv',
        'manual_authprotocol' => $data['manual_connection']['authprotocol'] ?? 'SHA',
        'manual_authpassphrase' => $data['manual_connection']['authpassphrase'] ?? '',
        'manual_privprotocol' => $data['manual_connection']['privprotocol'] ?? 'AES',
        'manual_privpassphrase' => $data['manual_connection']['privpassphrase'] ?? '',
        'manual_contextname' => $data['manual_connection']['contextname'] ?? ''
    ];

    foreach ($carry as $key => $value) {
        if (!isset($params[$key]) && $value !== '' && $value !== null) {
            $params[$key] = $value;
        }
    }

    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            continue;
        }

        $url .= '&' . $key . '=' . urlencode((string) $value);
    }

    return $url;
}

$styleTag = null;

$content = (new CDiv())->addClass('snmp-page');

$top = (new CDiv())->addClass('snmp-top');

$topForm = new CTag('form', true);
$topForm->addClass('snmp-controls');
$topForm->setAttribute('method', 'get');
$topForm->setAttribute('action', 'zabbix.php');
$topForm->addItem((new CTag('input'))->setAttribute('type', 'hidden')->setAttribute('name', 'action')->setAttribute('value', 'snmp'));

$directorySelect = (new CTag('select', true))
    ->addClass('snmp-select')
    ->setAttribute('name', 'directory')
    ->setAttribute('onchange', 'this.form.submit()');
if (empty($directories)) {
    $directorySelect->addItem((new CTag('option', true, _('No directories with MIB files found.')))->setAttribute('value', ''));
} else {
    foreach ($directories as $directory) {
        $label = ($directory['path'] ?? '') . ' (' . (string) ($directory['file_count'] ?? 0) . ' ' . _('files') . ')';
        $option = (new CTag('option', true, htmlspecialchars($label, ENT_QUOTES, 'UTF-8')))
            ->setAttribute('value', $directory['path']);
        if ($directory['path'] === $selectedDirectory) {
            $option->setAttribute('selected', 'selected');
        }
        $directorySelect->addItem($option);
    }
}
$topForm->addItem($directorySelect);

$fileSelect = (new CTag('select', true))
    ->addClass('snmp-select')
    ->setAttribute('name', 'file')
    ->setAttribute('onchange', 'this.form.submit()');
if (empty($files)) {
    $fileSelect->addItem((new CTag('option', true, _('No MIB files found in this directory.')))->setAttribute('value', ''));
} else {
    foreach ($files as $file) {
        $option = (new CTag('option', true, htmlspecialchars((string) ($file['name'] ?? ''), ENT_QUOTES, 'UTF-8')))
            ->setAttribute('value', $file['path']);
        if ($selectedFilePath !== '' && $selectedFilePath === $file['path']) {
            $option->setAttribute('selected', 'selected');
        }
        $fileSelect->addItem($option);
    }
}
$topForm->addItem($fileSelect);

$topForm->addItem(
    (new CTag('button', true, _('View Source')))
        ->addClass('snmp-btn snmp-btn-outline js-view-source')
        ->setAttribute('type', 'button')
        ->setAttribute('data-file', $selectedFilePath)
        ->setAttribute('data-symbol', '')
        ->setAttribute('data-directory', $selectedDirectory)
        ->setAttribute('data-search', '')
);

$top->addItem($topForm);

$content->addItem($top);

$layout = (new CDiv())->addClass('snmp-layout');

$rightPanel = (new CDiv())->addClass('snmp-objects-section');
$rightPanelTitleWrap = (new CDiv())->addClass('snmp-panel-title-wrap');
$rightPanelTitle = (new CDiv())->addClass('snmp-panel-title-block');
$rightPanelTitle->addItem((new CTag('h2', true, _('SNMP Objects')))->addClass('snmp-panel-title'));
$rightPanelTitleWrap->addItem($rightPanelTitle);
$rightPanelTitleWrap->addItem(
    (new CDiv())->addClass('snmp-panel-actions')->addItem(
        (new CTag('button', true, _('Fullscreen')))
            ->addClass('snmp-panel-btn js-snmp-objects-fullscreen')
            ->setAttribute('type', 'button')
    )
);
$rightPanel->addItem($rightPanelTitleWrap);

$right = (new CDiv())->addClass('snmp-right')->setAttribute('id', 'snmp-right');
if ($testResult !== null) {
    $right->addClass('has-test-result');
}

if ($selectedMissing) {
    $right->addItem((new CDiv(_('The selected MIB file is unavailable.')))->addClass('snmp-notice'));
}



if ($selectedFile !== null) {
    $objects = $selectedFile['snmp_objects'] ?? [];
    if (!empty($objects)) {
        $tableWrap = (new CDiv())->addClass('snmp-table-wrap');
        $table = new CTag('table', true);
        $table->addClass('snmp-table');

        $thead = new CTag('thead', true);
        $headerRow = new CTag('tr', true);
        foreach ([
            _('Name'),
            _('Kind'),
            _('OID'),
            _('Attributes'),
            _('Description'),
            _('Line')
        ] as $headerIndex => $header) {
            $th = new CTag('th', true, $header);
            if ($headerIndex === 4) {
                $th->addClass('snmp-col-desc');
            }
            $headerRow->addItem($th);
        }
        $thead->addItem($headerRow);
        $table->addItem($thead);

        $tbody = new CTag('tbody', true);
        foreach ($objects as $object) {
            $row = new CTag('tr', true);
            $row->addItem(new CTag('td', true, htmlspecialchars((string) $object['name'])));
            $row->addItem(new CTag('td', true, htmlspecialchars((string) $object['kind'])));

            $oidCell = new CTag('td', true);
            $oidStack = (new CDiv())->addClass('snmp-cell-stack');
            $oidStack->addItem((new CDiv(htmlspecialchars((string) $object['oid'])))->addClass('snmp-cell-primary'));
            $oidStack->addItem((new CDiv(htmlspecialchars((string) ($object['oid_numeric'] ?? '-'))))->addClass('snmp-cell-secondary snmp-cell-mono'));
            $oidCell->addItem($oidStack);
            $row->addItem($oidCell);

            $attrCell = new CTag('td', true);
            $attrStack = (new CDiv())->addClass('snmp-cell-stack');
            foreach ([
                _('Syntax') => (string) $object['syntax'],
                _('Access') => (string) $object['access'],
                _('Status') => (string) $object['status']
            ] as $attrLabel => $attrValue) {
                $attrLine = (new CDiv())->addClass('snmp-cell-meta-line');
                $attrLine->addItem((new CTag('span', true, $attrLabel . ': '))->addClass('snmp-cell-label'));
                $attrLine->addItem(new CTag('span', true, htmlspecialchars($attrValue)));
                $attrStack->addItem($attrLine);
            }
            $attrCell->addItem($attrStack);
            $row->addItem($attrCell);

            $row->addItem((new CTag('td', true, htmlspecialchars((string) $object['description'])))->addClass('snmp-col-desc'));
            $row->addItem(new CTag('td', true, (string) ($object['start_line'] ?? '-')));



            $tbody->addItem($row);
        }

        $table->addItem($tbody);
        $tableWrap->addItem($table);
        $right->addItem($tableWrap);
    } else {
        $right->addItem((new CDiv(_('No SNMP objects parsed from this file.')))->addClass('snmp-empty'));
    }
} else {
    $right->addItem((new CDiv(_('Select a MIB file from the dropdown above.')))->addClass('snmp-empty'));
}

$rightPanel->addItem($right);

$layout->addItem($rightPanel);
$content->addItem($layout);

$modal = (new CDiv())->addClass('snmp-modal')->setAttribute('id', 'snmp-source-modal');
$modalCard = (new CDiv())->addClass('snmp-modal-card');
$modalHead = (new CDiv())->addClass('snmp-modal-head');
$modalHead->addItem((new CTag('h3', true, _('Source Preview')))->addClass('snmp-modal-title')->setAttribute('id', 'snmp-source-title'));
$modalHead->addItem((new CTag('button', true, _('Close')))->addClass('snmp-modal-close')->setAttribute('type', 'button')->setAttribute('id', 'snmp-source-close'));
$modalCard->addItem($modalHead);
$modalCard->addItem((new CTag('pre', true, _('Loading source...')))->addClass('snmp-modal-pre')->setAttribute('id', 'snmp-source-content'));
$modal->addItem($modalCard);
$content->addItem($modal);

$objectsModal = (new CDiv())->addClass('snmp-modal snmp-modal-fullscreen')->setAttribute('id', 'snmp-objects-modal');
$objectsModalCard = (new CDiv())->addClass('snmp-modal-card');
$objectsModalHead = (new CDiv())->addClass('snmp-modal-head');
$objectsModalHead->addItem((new CTag('h3', true, _('SNMP Objects')))->addClass('snmp-modal-title'));
$objectsModalHead->addItem((new CTag('button', true, _('Close')))->addClass('snmp-modal-close')->setAttribute('type', 'button')->setAttribute('id', 'snmp-objects-close'));
$objectsModalCard->addItem($objectsModalHead);
$objectsModalCard->addItem((new CDiv())->addClass('snmp-modal-body')->setAttribute('id', 'snmp-objects-modal-body'));
$objectsModal->addItem($objectsModalCard);
$content->addItem($objectsModal);

$noSourceAvailableText = json_encode(_('No source available'));

$content->addItem(new CJsScript('<script>
(function() {
    "use strict";

    var modal = document.getElementById("snmp-source-modal");
    var closeBtn = document.getElementById("snmp-source-close");
    var title = document.getElementById("snmp-source-title");
    var content = document.getElementById("snmp-source-content");
    var objectsModal = document.getElementById("snmp-objects-modal");
    var objectsModalBody = document.getElementById("snmp-objects-modal-body");
    var objectsModalClose = document.getElementById("snmp-objects-close");
    var noSourceAvailable = ' . $noSourceAvailableText . ';

    function openModal() {
        modal.classList.add("open");
    }

    function closeModal() {
        modal.classList.remove("open");
    }

    function openObjectsModal() {
        var right = document.querySelector("#snmp-right");
        if (!right || !objectsModal || !objectsModalBody) {
            return;
        }

        objectsModalBody.innerHTML = right.innerHTML;
        objectsModal.classList.add("open");
        document.body.style.overflow = "hidden";
    }

    function closeObjectsModal() {
        if (!objectsModal || !objectsModalBody) {
            return;
        }

        objectsModal.classList.remove("open");
        objectsModalBody.innerHTML = "";
        document.body.style.overflow = "";
    }

    function setSourceLoading() {
        content.textContent = ' . json_encode(_('Loading source...')) . ';
    }

    function setSourceText(text) {
        content.textContent = text || "";
    }

    function refreshRightPanel(url) {
        var currentRight = document.querySelector("#snmp-right");
        var tableWrap = currentRight ? currentRight.querySelector(".snmp-table-wrap") : null;
        var scrollTop = tableWrap ? tableWrap.scrollTop : 0;

        return fetch(url, { credentials: "same-origin" })
            .then(function(resp) { return resp.text(); })
            .then(function(html) {
                var parser = new DOMParser();
                var doc = parser.parseFromString(html, "text/html");
                var nextRight = doc.querySelector("#snmp-right");

                if (nextRight && currentRight) {
                    currentRight.innerHTML = nextRight.innerHTML;
                    bindTableWheelScope();

                    var newTableWrap = currentRight.querySelector(".snmp-table-wrap");
                    if (newTableWrap) {
                        newTableWrap.scrollTop = scrollTop;
                    }
                }
            });
    }

    function bindTableWheelScope() {
        var right = document.querySelector("#snmp-right");
        if (!right || right.dataset.wheelBound === "1") {
            return;
        }

        right.dataset.wheelBound = "1";
        right.addEventListener("wheel", function(evt) {
            var tableWrap = right.querySelector(".snmp-table-wrap");
            if (!tableWrap) {
                return;
            }

            evt.preventDefault();
            tableWrap.scrollTop += evt.deltaY;
        }, { passive: false });
    }

    bindTableWheelScope();

    document.addEventListener("click", function(e) {
        var fullscreenBtn = e.target.closest(".js-snmp-objects-fullscreen");
        if (fullscreenBtn) {
            e.preventDefault();
            openObjectsModal();
            return;
        }

        var sourceBtn = e.target.closest(".js-view-source");
        if (sourceBtn) {
            e.preventDefault();

            var file = sourceBtn.getAttribute("data-file") || "";
            var symbol = sourceBtn.getAttribute("data-symbol") || "";
            var directory = sourceBtn.getAttribute("data-directory") || "";
            var search = sourceBtn.getAttribute("data-search") || "";
            var fileName = file !== "" ? file.split(/[\\\/]/).pop() : "";
            var titleSuffix = fileName !== "" ? " - " + fileName : "";
            if (symbol !== "") {
                titleSuffix += " (" + symbol + ")";
            }

            title.textContent = ' . json_encode(_('Source Preview')) . ' + titleSuffix;
            setSourceLoading();
            openModal();

            var url = "zabbix.php?action=snmp.source"
                + "&directory=" + encodeURIComponent(directory)
                + "&file=" + encodeURIComponent(file)
                + "&symbol=" + encodeURIComponent(symbol)
                + "&search=" + encodeURIComponent(search);

            fetch(url, { credentials: "same-origin" })
                .then(function(resp) { return resp.json(); })
                .then(function(data) {
                    if (data && data.ok) {
                        setSourceText(data.source || "");
                    } else {
                        setSourceText((data && data.message) ? data.message : noSourceAvailable);
                    }
                })
                .catch(function(err) {
                    setSourceText(String(err));
                });
            return;
        }



        if (e.target === modal) {
            closeModal();
        }

        if (objectsModal && e.target === objectsModal) {
            closeObjectsModal();
        }
    });

    closeBtn.addEventListener("click", closeModal);
    if (objectsModalClose) {
        objectsModalClose.addEventListener("click", closeObjectsModal);
    }
})();
</script>'));

$footer = (new CDiv([
	'© 2006-2026 by ',
	(new CLink('George Filho - SuporTI Soluções Técnicas', 'https://georgeofilho.github.io'))->setAttribute('target', '_blank'),
	'. All rights reserved.'
]))->setAttribute('style', 'text-align: center; padding: 15px; font-size: 12px; opacity: 0.5; margin-top: 10px; font-weight: bold; width: 100%; align-self: center;');
$content->addItem($footer);

ViewRenderer::render($pageTitle, null, $content);
