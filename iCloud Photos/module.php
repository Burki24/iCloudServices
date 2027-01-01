<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/helper/VisuToolkitHelper.php';

require_once __DIR__ . '/../libs/CloudDebug.php';
require_once __DIR__ . '/../libs/helper/ConfigurationFormHelper.php';
require_once __DIR__ . '/../libs/helper/ParentConnectionHelper.php';
require_once __DIR__ . '/../libs/helper/DataFlowHelper.php';
require_once __DIR__ . '/../libs/PhotosWidget.php';

/** Read-only album widget; all Apple access and image storage belong to the account. */
class iCloudPhotos extends IPSModuleStrict
{
    use \Burki24\SymconModuleHelper\VisuToolkitHelper;

    use \ICloudServices\CloudDebug;
    use \Burki24\SymconModuleHelper\ConfigurationFormHelper;
    use \Burki24\SymconModuleHelper\ParentConnectionHelper;
    use \Burki24\SymconModuleHelper\DataFlowHelper;
    use \ICloudServices\PhotosWidget;

    protected const VISU_TOOLKIT_DESIGN_OUTPUTS = ['tile', 'ipsview'];
    protected const VISU_TOOLKIT_SELECTION_OUTPUTS = ['tile', 'ipsview'];
    protected const VISU_TOOLKIT_ROLES = ['warning'];
    protected const VISU_TOOLKIT_IPSVIEW_ROLES = ['warning'];

    // The existing status-only assignments stay active until a color source is selected.
    protected const VISU_TOOLKIT_BINDINGS = [
        'info'    => [],
        'warning' => ['VisualizationThemeWarningColor', 'IPSViewStyleWarningColor'],
        'error'   => [],
        'violet'  => ['VisualizationThemeAccentColor', 'IPSViewStyleAccentColor']
    ];

    private const ACCOUNT_MODULE = '{10BF9A03-98A3-495A-B0FA-A4FA0B1002D5}';
    private const REQUEST_DATA = '{1E60F0BE-03E4-4AA4-A1CE-AA838725A4E2}';
    private const NOTIFICATION_DATA = '{FCE7780F-9520-4E52-92F3-60034FFAED6D}';

    public function Create(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        {
            parent::Create();
            $this->RegisterVisuToolkitProperties();
            $this->RegisterPropertyBoolean('Enabled', false);
            $this->RegisterPropertyString('AlbumID', '');
            $this->RegisterPropertyInteger('RefreshInterval', 900); // Legacy property retained for existing instances.
            $this->RegisterAttributeString('PhotoSource', '');
            $this->RegisterAttributeString('LastError', '');
            $this->RegisterTimer('Refresh', 0, '/* Photo synchronization is manual. */');
            $this->RegisterPhotoWidget();
        }, true);
    }

    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'connect', 'moduleIDs' => [self::ACCOUNT_MODULE]], JSON_THROW_ON_ERROR);
    }

    public function ApplyChanges(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        {
            parent::ApplyChanges();
            $this->ApplyVisuToolkit();
            $source = hash('sha256', json_encode([$this->GetParentID(), $this->ReadPropertyString('AlbumID'), $this->ReadPropertyBoolean('Enabled')], JSON_THROW_ON_ERROR));
            if ($source !== $this->ReadAttributeString('PhotoSource')) {
                $this->WriteAttributeString('PhotoSource', $source);
                $this->WriteAttributeString('PhotoToken', '');
                $this->WriteAttributeString('LastError', '');
            }
            $this->ConfigurePhotoWidget();
            $active = $this->ReadPropertyBoolean('Enabled') && $this->HasParent() && $this->ReadPropertyString('AlbumID') !== '';
            $this->CloudDebugTimer('Refresh', 0, __FUNCTION__, __LINE__);
            $this->CloudDebugStatus($active ? IS_ACTIVE : IS_INACTIVE, __FUNCTION__, __LINE__);
            $this->PublishPhotos();
            $this->RegenerateIPSViewHTMLPages();
        }, true);
    }

    /** Opening a form only reads the existing catalog; loading albums is explicit. */
    public function GetConfigurationForm(): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): string
        {
            $form = $this->LoadConfigurationForm();
            $options = [['caption' => $this->Translate('Select album'), 'value' => '']];
            $known = [];
            try {
                foreach ($this->PhotoAccountRequest('GetPhotoAlbums')['albums'] ?? [] as $album) {
                    $options[] = ['caption' => $album['kind'] === 'album' ? $album['name'] : $this->Translate($album['name']), 'value' => $album['id']];
                    $known[] = $album['id'];
                }
            } catch (Throwable) {
                // No login, discovery or remote request while editing configuration.
            }
            $selected = $this->ReadPropertyString('AlbumID');
            if ($selected !== '' && !in_array($selected, $known, true)) {
                $options[] = ['caption' => $this->Translate('Selected album (not available)'), 'value' => $selected];
            }
            $form['elements'][1]['options'] = $options;
            if ($selected !== '') {
                $local = $this->PhotoAccountRequest('GetPhotoPage');
                if (($local['success'] ?? false) === true) {
                    $form['actions'][] = ['type' => 'Label', 'caption' => sprintf($this->Translate('Locally synchronized previews: %d'), $local['total'])];
                    if ($local['limited']) {
                        $form['actions'][] = ['type' => 'Label', 'caption' => $this->Translate('The account storage limit was reached. Only the saved previews are shown.')];
                    }
                }
            }
            $form['actions'][] = ['type' => 'Label', 'caption' => $this->ReadAttributeString('LastError')];
            return $this->EncodeConfigurationForm($this->VisuToolkitForm($this->PhotoWidgetForm($form)));
        });
    }

    public function RefreshAlbums(): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): bool
        {
            $result = $this->PhotoAccountRequest('RefreshPhotoAlbums');
            $this->WriteAttributeString('LastError', $result['error'] ?? '');
            $this->ReloadForm();
            return ($result['success'] ?? false) === true;
        });
    }

    public function Refresh(): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): bool
        {
            if (!$this->ReadPropertyBoolean('Enabled') || $this->ReadPropertyString('AlbumID') === '') {
                $this->CloudDebugProblem('Photo instance disabled or album missing.', __FUNCTION__, __LINE__);
                return false;
            }
            if (!IPS_SemaphoreEnter('ICloudServices.Photos.' . $this->InstanceID, 1000)) {
                $this->CloudDebugProblem('busy', __FUNCTION__, __LINE__);
                return false;
            }
            try {
                $result = $this->PhotoAccountRequest('SyncPhotoAlbum');
                if (($result['success'] ?? false) === true) {
                    $this->WriteAttributeString('LastError', '');
                    $this->CloudDebugStatus(IS_ACTIVE, __FUNCTION__, __LINE__);
                    return true;
                }
                $this->WriteAttributeString('LastError', $result['error'] ?? $this->Translate('Photos unavailable.'));
                $this->CloudDebugStatus(202, __FUNCTION__, __LINE__);
                return false;
            } finally {
                try {
                    $this->PublishPhotos();
                    $this->ReloadForm();
                } finally {
                    IPS_SemaphoreLeave('ICloudServices.Photos.' . $this->InstanceID);
                }
            }
        });
    }

    public function ReceiveData(string $JSONString): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($JSONString): string
        {
            try {
                $this->DecodeDataFlowMessage($JSONString, self::NOTIFICATION_DATA);
                // Inventory pushes never trigger photo HTTP traffic.
                $this->PublishPhotos();
            } catch (Throwable) {
                return '';
            }
            return '';
        });
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($TimeStamp, $SenderID, $Message, $Data): void
        {
            parent::MessageSink($TimeStamp, $SenderID, $Message, $Data);
            if ($this->HandleVisuToolkitMessage($SenderID, $Message)) {
                return;
            }
            if ($this->IsIPSViewStyleMediaUpdate($SenderID, $Message)) {
                $this->PublishPhotos();
            }
        }, true);
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($Ident, $Value): void
        {
            if ($this->HandleIPSViewHTMLPageAction($Ident, $Value)) {
                return;
            }
            if ($Ident !== 'Refresh') {
                throw new InvalidArgumentException('Unsupported photo action.');
            }
            $this->Refresh();
        }, true);
    }

    public function Destroy(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        { parent::Destroy(); }, true);
    }

    /** WebHook evaluation has a synthetic reflection filename; keep the central asset loader. */
    protected function VisualizationAssetDirectory(): string
    {
        return __DIR__ . '/visualization';
    }

    /** Fixed account commands; browser input cannot select a different album or URL. */
    protected function PhotoAccountRequest(string $command, array $arguments = []): array
    {
        if (!$this->HasParent()) {
            $this->CloudDebugProblem('Connect an account first.', __FUNCTION__, __LINE__);
            return ['success' => false, 'albums' => [], 'error' => $this->Translate('Connect an account first.')];
        }
        if (in_array($command, ['SyncPhotoAlbum', 'GetPhotoPage', 'GetPhotoImage', 'GetPhotoImagePage'], true)) {
            $arguments['AlbumID'] = $this->ReadPropertyString('AlbumID');
        }
        try {
            return json_decode($this->CloudDebugParent(json_encode(['DataID' => self::REQUEST_DATA, 'Command' => $command] + $arguments, JSON_THROW_ON_ERROR), __FUNCTION__, __LINE__), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return ['success' => false, 'albums' => [], 'error' => $this->Translate('Photos unavailable.')];
        }
    }

    /** Apply inherited roles before native colors and contrast are derived. */
    private function IPSViewCustomStyle(): array
    {
        return $this->VisuToolkitIPSViewStyle($this->LocalIPSViewCustomStyle());
    }

    /** Refresh stored output independently of the open tile and its interaction state. */
    private function RefreshVisuToolkitPages(bool $tile, bool $ipsView): void
    {
        if ($ipsView && $this->IsIPSViewHTMLPageEnabled()) {
            $this->RegenerateIPSViewHTMLPages();
        }
    }
}
