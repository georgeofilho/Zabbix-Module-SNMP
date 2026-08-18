<?php

namespace Modules\ZabbixSnmp\Actions;

use CController;
use CControllerResponseData;

require_once dirname(__DIR__) . '/lib/MibRepository.php';

use Modules\ZabbixSnmp\Lib\MibRepository;

class Snmp extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'directory' => 'string',
            'file' => 'string',
            'search' => 'string',
            'source' => 'in 0,1',
            'symbol' => 'string'
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        $requestedDirectory = trim((string) $this->getInput('directory', ''));
        $search = trim((string) $this->getInput('search', ''));
        $requestedFile = trim((string) $this->getInput('file', ''));
        $showSource = ((string) $this->getInput('source', '0') === '1');
        $symbol = trim((string) $this->getInput('symbol', ''));

        $directories = MibRepository::getDirectories($search);
        $selectedDirectory = MibRepository::resolveSelectedDirectory($requestedDirectory, $directories);
        $files = MibRepository::getFilesInDirectory($selectedDirectory, $directories);
        $selectedFile = MibRepository::getFileDetails($requestedFile, $files, $showSource, $symbol);

        if ($selectedFile === null && !empty($files)) {
            $selectedFile = MibRepository::getFileDetails($files[0]['path'], $files, $showSource, $symbol);
        }

        $response = new CControllerResponseData([
            'title' => _('SNMP Mibs'),
            'selected_directory' => $selectedDirectory,
            'search' => $search,
            'directories' => $directories,
            'files' => $files,
            'stats' => MibRepository::getStats($directories, $files),
            'selected_file' => $selectedFile,
            'selected_file_path' => $selectedFile['path'] ?? '',
            'selected_missing' => ($requestedFile !== '' && $selectedFile === null),
            'show_source' => $showSource,
            'symbol' => $symbol
        ]);

        $response->setTitle(_('SNMP Mibs'));
        $this->setResponse($response);
    }
}