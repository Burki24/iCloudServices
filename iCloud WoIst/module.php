<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/helper/VisuToolkitHelper.php';

require_once __DIR__ . '/../libs/CloudDebug.php';
require_once __DIR__ . '/../libs/helper/ConfigurationFormHelper.php';
require_once __DIR__ . '/../libs/helper/DataFlowHelper.php';
require_once __DIR__ . '/../libs/helper/ParentConnectionHelper.php';
require_once __DIR__ . '/../libs/helper/VisualizationAssetHelper.php';
require_once __DIR__ . '/../libs/helper/VisualizationThemeConfigurationHelper.php';
require_once __DIR__ . '/../libs/helper/IPSViewStyleConfigurationHelper.php';
require_once __DIR__ . '/../libs/helper/ResponsiveVisualizationHelper.php';
require_once __DIR__ . '/../libs/helper/IPSViewHTMLPageHelper.php';
require_once __DIR__ . '/../libs/helper/MapVisualizationHelper.php';
if (!trait_exists(\Burki24\SymconModuleHelper\OpenFreeMapHelper::class, false)) {
    require_once __DIR__ . '/../libs/helper/OpenFreeMapHelper.php';
}
require_once __DIR__ . '/../libs/WoIstDesign.php';
require_once __DIR__ . '/../libs/WoIstIPSViewTransport.php';
require_once __DIR__ . '/../libs/helper/HttpResponseHelper.php';
require_once __DIR__ . '/../libs/helper/ReverseGeocodingHelper.php';
require_once __DIR__ . '/../libs/WoIstGeocoding.php';
require_once __DIR__ . '/../libs/IPSViewFrame.php';
require_once __DIR__ . '/../libs/WoIstAccounts.php';
require_once __DIR__ . '/../libs/WoIstDeviceSelection.php';
require_once __DIR__ . '/../libs/WoIstDeviceOrder.php';

/** Assigned account device positions, rendered through the authenticated HTML SDK. */
class iCloudWoIst extends IPSModuleStrict
{
    use \Burki24\SymconModuleHelper\VisuToolkitHelper;

    use \ICloudServices\CloudDebug;
    use \Burki24\SymconModuleHelper\ConfigurationFormHelper;
    use \Burki24\SymconModuleHelper\DataFlowHelper;
    use \Burki24\SymconModuleHelper\ParentConnectionHelper;
    use \Burki24\SymconModuleHelper\VisualizationAssetHelper;
    use \Burki24\SymconModuleHelper\VisualizationThemeConfigurationHelper;
    use \Burki24\SymconModuleHelper\IPSViewStyleConfigurationHelper {
        IPSViewCustomStyle as private LocalIPSViewCustomStyle;
        IPSViewResolvedStyle as private WoIstConfiguredStyle;
    }
    use \Burki24\SymconModuleHelper\ResponsiveVisualizationHelper;
    use \Burki24\SymconModuleHelper\IPSViewHTMLPageHelper;
    use \Burki24\SymconModuleHelper\MapVisualizationHelper;
    use \Burki24\SymconModuleHelper\OpenFreeMapHelper;
    use \ICloudServices\WoIstDesign;
    use \ICloudServices\WoIstIPSViewTransport;
    use \Burki24\SymconModuleHelper\HttpResponseHelper;
    use \Burki24\SymconModuleHelper\ReverseGeocodingHelper;
    use \ICloudServices\WoIstGeocoding;
    use \ICloudServices\IPSViewFrame;
    use \ICloudServices\WoIstAccounts;
    use \ICloudServices\WoIstDeviceSelection;
    use \ICloudServices\WoIstDeviceOrder;

    protected const VISU_TOOLKIT_DESIGN_OUTPUTS = ['tile', 'ipsview'];
    protected const VISU_TOOLKIT_SELECTION_OUTPUTS = ['tile', 'ipsview'];
    protected const VISU_TOOLKIT_ROLES = ['warning'];
    protected const VISU_TOOLKIT_IPSVIEW_ROLES = ['warning'];

    // The existing status-only assignments stay active until a color source is selected.
    protected const VISU_TOOLKIT_BINDINGS = [
        'info'    => [],
        'ok'      => [],
        'warning' => ['VisualizationThemeWarningColor', 'IPSViewStyleWarningColor'],
        'error'   => [],
        'neutral' => ['TileStaleColor', 'IPSViewStaleColor'],
        'all'     => [],
        'blue'    => ['TileCurrentColor', 'IPSViewCurrentColor'],
        'violet'  => ['VisualizationThemeAccentColor', 'IPSViewStyleAccentColor']
    ];

    private const ACCOUNT_MODULE = '{10BF9A03-98A3-495A-B0FA-A4FA0B1002D5}';
    private const REQUEST_DATA = '{1E60F0BE-03E4-4AA4-A1CE-AA838725A4E2}';
    private const NOTIFICATION_DATA = '{FCE7780F-9520-4E52-92F3-60034FFAED6D}';

    /** Registers map settings/cache polling; credentials and Apple refresh timers belong to accounts. */
    public function Create(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        {
            parent::Create();
            $this->RegisterVisuToolkitProperties();
            $this->RegisterIPSViewHTMLPageProperties();
            $this->RegisterWoIstIPSViewTransport();
            $this->RegisterWoIstDesignProperties();
            $this->RegisterVisualizationThemeProperties();
            $this->RegisterIPSViewStyleProperties();
            $this->RegisterPropertyInteger('StaleAfter', 900);
            $this->RegisterWoIstAccounts();
            $this->RegisterWoIstDeviceSelection();
            $this->RegisterPropertyString('MapZones', '[]');
            $this->RegisterPropertyString('PresenceSources', '[]');
            $this->RegisterAttributeString('WoIstDeviceOrder', '[]');
            $this->RegisterWoIstGeocoding();
            $this->RegisterPropertyString('TileURL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png');
            $this->RegisterPropertyString('TileAttribution', '© OpenStreetMap contributors');
            $this->SetVisualizationType(1);
        }, true);
    }

    /** Activates the HTML tile and reads the account cache without an Apple request. */
    public function ApplyChanges(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        {
            parent::ApplyChanges();
            $this->ApplyVisuToolkit();
            $this->SetVisualizationType(1);
            $this->EnsureVisualizationHook($this->WoIstIPSViewHookName(), 'WoIst');
            $this->MaintainIPSViewHTMLVariable('IPSViewWoIst', $this->Translate('WoIst for IPSView'), 100, '', false);
            $this->ConfigureWoIstViewFonts();
            $this->ConfigureWoIstIPSViewTransport();
            $this->CloudDebugTimer('UpdateAccounts', $this->configurationValid() && (count($this->WoIstAccountIDs()) > ($this->HasParent() ? 1 : 0) || !empty(json_decode($this->ReadPropertyString('PresenceSources'), true))) ? 5000 : 0, __FUNCTION__, __LINE__);
            if (!$this->ReadPropertyBoolean('EnableAddressResolution')) {
                $this->ClearReverseGeocodingCache();
            }
            $this->Update();
            if ($this->IsIPSViewHTMLPageEnabled()) {
                $this->RegenerateIPSViewHTMLPages();
            }
        }, true);
    }

    /** Refreshes the active IPSView media style without replacing the map page. */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($TimeStamp, $SenderID, $Message, $Data): void
        {
            parent::MessageSink($TimeStamp, $SenderID, $Message, $Data);
            if ($this->HandleVisuToolkitMessage($SenderID, $Message)) {
                return;
            }
            if ($this->IsIPSViewStyleMediaUpdate($SenderID, $Message) || $this->WoIstViewFontChanged($SenderID, $Message)) {
                $this->Update();
            }
        }, true);
    }

    /** @return string Official SDK descriptor for sharing an account splitter. */
    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'connect', 'moduleIDs' => [self::ACCOUNT_MODULE]], JSON_THROW_ON_ERROR);
    }

    /** @return string Static map settings without any Apple request. */
    public function GetConfigurationForm(): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): string
        {
            $form = $this->LoadConfigurationForm();
            foreach ($form['elements'] as &$element) {
                if (($element['name'] ?? '') === 'AddressResolution') {
                    foreach ($element['items'] as &$item) {
                        if (($item['name'] ?? '') === 'GeocodingConfigurationWarning') {
                            $item['visible'] = $this->ReadPropertyBoolean('EnableAddressResolution') && $this->WoIstGeocodingConfiguration() === null;
                        }
                        if (($item['name'] ?? '') === 'GeoapifyUsage') {
                            $item['visible'] = $this->ReadPropertyBoolean('EnableAddressResolution') && $this->ReadPropertyString('AddressProvider') === 'geoapify';
                            $limit = $this->ReadPropertyInteger('GeoapifyDailyLimit');
                            if ($limit >= 0 && $limit <= 1000000) {
                                $usage = $this->GeoapifyDailyUsage($limit);
                                $item['caption'] = $usage['available'] && $usage['used'] !== PHP_INT_MAX ? sprintf($this->Translate('Geoapify requests today (UTC): %d / %d'), $usage['used'], $limit)
                                    : $this->Translate('Geoapify usage counter unavailable. New requests are blocked until the next UTC day.');
                            }
                        }
                    }
                    unset($item);
                }
            }
            unset($element);
            array_push($form['actions'], ...$this->VisualizationHookFormItems());
            return $this->EncodeConfigurationForm($this->VisuToolkitForm($this->WoIstDesignForm($this->WoIstDeviceSelectionForm($form))));
        });
    }

    /** @return bool True if an authenticated cached account inventory was available. */
    public function Update(): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): bool
        {
            return $this->publish($this->request('GetDevices'));
        });
    }

    /** @return bool Availability after one explicit refresh per account, honoring each cooldown. */
    public function RefreshDevices(): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): bool
        {
            return $this->publish($this->request('RefreshDevices'));
        });
    }

    /** @return string Sanitized map bootstrap; reads only explicitly assigned account caches. */
    public function GetState(): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): string
        {
            return $this->encode($this->bootstrap($this->request('GetDevices')));
        });
    }

    /** @return string Initial HTML tile with bundled assets and escaped device data. */
    public function GetVisualizationTile(): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): string
        {
            if (!$this->IsVisualizationHookAvailable()) {
                return $this->VisualizationHookUnavailableHTML();
            }
            return $this->VisuToolkitTileHTML($this->renderPage(false, $this->bootstrap($this->request('GetDevices'))));
        });
    }

    /** @return string Standalone HTML shell; data updates are delivered separately through the cache endpoint. */
    public function GetIPSViewHTML(): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): string
        {
            if (!$this->IsVisualizationHookAvailable()) {
                return $this->VisualizationHookUnavailableHTML();
            }
            $this->ConfigureWoIstIPSViewTransport();
            $options = $this->WoIstIPSViewTransportOptions();
            return $this->RenderIPSViewFrame([
                'forwardViewID' => true,
                'url'           => isset($options['url']) ? $options['url'] . '/page' : '',
                'token'         => $options['token'] ?? '',
                'title'         => $this->Translate('WoIst'),
                'error'         => $this->Translate('Configure the Symcon server URL for IPSView live updates.')
            ]);
        });
    }

    /** @param string $JSONString Normalized account notification. @return string Empty acknowledgement. */
    public function ReceiveData(string $JSONString): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($JSONString): string
        {
            try {
                $data = $this->DecodeDataFlowMessage($JSONString, self::NOTIFICATION_DATA);
            } catch (Throwable) {
                $data = $this->unavailable();
            }
            $this->publish($this->request('GetDevices', $data));
            return '';
        });
    }

    /** @param string $Ident Allowlisted HTML-SDK/form action. @param mixed $Value Bounded JSON for ChangeDeviceOrder; otherwise unused. */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($Ident, $Value): void
        {
            if ($this->HandleIPSViewHTMLPageAction($Ident, $Value)) {
                return;
            }
            if ($Ident === 'ChangeDeviceOrder') {
                if (!$this->ChangeDeviceOrder(is_string($Value) ? $Value : '')) {
                    $snapshot = $this->bootstrap($this->request('GetDevices'));
                    $snapshot['state']['orderError'] = true;
                    $this->UpdateVisualizationValue($this->encode($snapshot));
                }
                return;
            }
            match ($Ident) {
                'GetState', 'Update' => $this->Update(),
                'RefreshDevices'     => $this->RefreshDevices(),
                default              => throw new InvalidArgumentException('Unsupported map action.')
            };
        }, true);
    }

    public function Destroy(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        { parent::Destroy(); }, true);
    }

    /** Resolves the map's font without writing inherited values into the designer. */
    protected function IPSViewResolvedStyle(?string $document = null): array
    {
        $source = $this->IPSViewStyleSource();
        if ($source === self::IPSVIEW_STYLE_SOURCE_MEDIA) {
            $document ??= $this->ReadIPSViewStyleMediaContent();
        }
        $style = $this->WoIstConfiguredStyle($document);
        if ($style['FontFamily'] !== self::IPSVIEW_STYLE_SYSTEM_FONT_FAMILY) {
            return $style;
        }
        $family = match ($source) {
            self::IPSVIEW_STYLE_SOURCE_CUSTOM => $this->GetBuffer('WoIstViewFont'),
            self::IPSVIEW_STYLE_SOURCE_MEDIA  => $this->WoIstDocumentFont($document),
            default                           => ''
        };
        if ($family !== '') {
            $style['FontFamily'] = $family;
            $style['FontStyle'] = $this->IPSViewNormalizeFontStyle($family, $style['FontStyle']);
        }
        return $style;
    }

    /** Symcon WebHooks evaluate classes with a synthetic reflection filename. */
    protected function VisualizationAssetDirectory(): string
    {
        return __DIR__ . '/visualization';
    }

    private function renderPage(bool $ipsView, array $bootstrap, bool $publicShell = false): string
    {
        $assets = $this->MapVisualizationAssets($this->OpenFreeMapAssets('/hook/' . $this->WoIstIPSViewHookName() . '/assets/maplibre-gl.js'));
        $bootstrap['mode'] = $ipsView ? 'ipsview' : 'symcon';
        $bootstrap['options']['viewStateKey'] = 'ICWI:' . $this->InstanceID . ':' . ($ipsView ? 'ipsview' : IPS_GetInstance($this->InstanceID)['ConnectionID']);
        $bootstrap['options']['openFreeMap'] = $publicShell ? null : $this->WoIstOpenFreeMap($ipsView);
        $bootstrap['options']['design'] = $this->WoIstDesign($ipsView);
        $prefix = $ipsView ? 'IPSView' : 'Tile';
        $bootstrap['options']['filterOnOpen'] = $this->ReadPropertyString($prefix . 'FilterOnOpen') === 'defaults' ? 'defaults' : 'last';
        $status = $this->ReadPropertyString($prefix . 'DefaultStatus');
        $position = $this->ReadPropertyString($prefix . 'DefaultPosition');
        $bootstrap['options']['defaultStatus'] = in_array($status, ['online', 'offline'], true) ? $status : 'all';
        $bootstrap['options']['defaultPosition'] = in_array($position, ['current', 'stale', 'noLocation'], true) ? $position : 'all';
        $themeCSS = $bootstrap['options']['design']['themeCSS'];
        if ($ipsView) {
            // Both initial JSON blocks share these options. Only the style element needs the embedded font.
            unset($bootstrap['options']['design']['themeCSS']);
        }
        $bootstrap['options'] = array_replace($bootstrap['options'], $this->ResponsiveVisualizationLayoutOptions(!$ipsView));
        if ($ipsView && $this->IsIPSViewHTMLPageEnabled()) {
            $bootstrap['options']['ipsViewTransport'] = [
                'url' => '/hook/' . $this->WoIstIPSViewHookName(), 'token' => '', 'fragmentToken' => true, 'pollInterval' => 5000
            ];
        }
        return $this->RenderVisualizationHTMLPage($ipsView, [
            'title'              => $this->Translate('WoIst'),
            'visualizationTheme' => $ipsView ? '' : $themeCSS,
            'ipsViewStyle'       => $ipsView ? $themeCSS : '',
            'state'              => $bootstrap['state'],
            'translations'       => $bootstrap['labels'],
            'options'            => $bootstrap['options'],
            'replacements'       => [
                '{{BOOTSTRAP}}'      => $this->encode($bootstrap),
                '{{VECTOR_CSS}}'     => $assets['css'],
                '{{VECTOR_JS}}'      => $assets['script'],
                '{{LEAFLET_CSS}}'    => (string) file_get_contents(__DIR__ . '/../libs/vendor/leaflet/leaflet.css'),
                '{{LEAFLET_JS}}'     => (string) file_get_contents(__DIR__ . '/../libs/vendor/leaflet/leaflet.js'),
                '{{RESPONSIVE_CSS}}' => $this->ResponsiveVisualizationCSS('#woist-app', 'woist-map', true),
                '{{DESIGN_CSS}}'     => $this->WoIstDesignCSS($ipsView)
            ]
        ]);
    }

    /** Public HTTP shell contains no account data, provider credentials or transport token. */
    private function renderIPSViewHTTPShell(): string
    {
        $bootstrap = $this->bootstrap($this->unavailable());
        $bootstrap['options'] = ['maxZoom' => 19];
        return $this->renderPage(true, $bootstrap, true);
    }

    private function request(string $command, ?array $notification = null): array
    {
        if (!$this->configurationValid()) {
            return $this->unavailable('Invalid map configuration.');
        }
        if (!$this->HasWoIstAccounts()) {
            return $this->unavailable('No iCloud account connected.');
        }
        try {
            return $this->CollectWoIstAccounts($command, $notification);
        } catch (Throwable) {
            // Never expose account exceptions or unprocessed transport responses.
        }
        return $this->unavailable();
    }

    private function publish(array $data): bool
    {
        $this->RememberWoIstDeviceOrder($data);
        $bootstrap = $this->bootstrap($data);
        $state = $bootstrap['state'];
        $this->CloudDebugStatus(!$this->configurationValid() ? 203 : (!$this->HasWoIstAccounts() ? 201 : ($state['success'] ? IS_ACTIVE : 202)), __FUNCTION__, __LINE__);
        $this->UpdateVisualizationValue($this->encode($bootstrap));
        $this->PublishWoIstIPSViewState($bootstrap);
        $this->ScheduleWoIstGeocoding($this->ReadPropertyBoolean('EnableAddressResolution') ? $this->bootstrap($data, false)['state'] : $state);
        $this->NotifyAddressDevices();
        return $state['success'];
    }

    private function WoIstZones(): array
    {
        $zones = [];
        $members = [];
        $rows = json_decode($this->ReadPropertyString('MapZones'), true, 8);
        $sources = json_decode($this->ReadPropertyString('PresenceSources'), true, 8);
        $rows = is_array($rows) ? array_slice($rows, 0, 100) : [];
        foreach (is_array($sources) ? array_slice($sources, 0, 20) : [] as $source) {
            $id = $source['InstanceID'] ?? 0;
            try {
                if (!is_int($id) || $id <= 0 || !IPS_InstanceExists($id)) {
                    continue;
                }
                $instance = IPS_GetInstance($id);
                $account = $instance['ConnectionID'];
                if ($instance['ModuleInfo']['ModuleID'] !== '{00438FA2-CF5C-45B0-AFF0-A5A5CE66595E}'
                    || !in_array($account, $this->WoIstAccountIDs(), true)) {
                    continue;
                }
                $snapshot = json_decode(\ICPR_GetMapSnapshot($id), true, 16, JSON_THROW_ON_ERROR);
                if (($snapshot['account'] ?? null) !== $account) {
                    continue;
                }
                foreach ($snapshot['zones'] as $zone) {
                    $zone['color'] = $source['color'] ?? -1;
                    $zone['hidden'] = $source['hidden'] ?? false;
                    $rows[] = $zone;
                }
                $members += $snapshot['members'];
            } catch (\Throwable) {
                // A missing presence source must not hide other accounts.
                continue;
            }
        }
        foreach ($rows as $zone) {
            $name = $zone['name'] ?? '';
            $lat = $zone['latitude'] ?? null;
            $lon = $zone['longitude'] ?? null;
            $radius = $zone['radius'] ?? null;
            if (!is_string($name) || trim($name) === '' || strlen($name) > 256
                || !$this->finiteNumber($lat) || abs($lat) > 90 || !$this->finiteNumber($lon) || abs($lon) > 180
                || !$this->finiteNumber($radius) || $radius <= 0 || $radius > 1000000) {
                continue;
            }
            $zones[] = ['name' => trim($name), 'latitude' => $lat, 'longitude' => $lon, 'radius' => $radius]
                + $this->MapZoneStyle($zone, 0x377AB8);
        }
        return [$zones, $members];
    }

    private function bootstrap(array $data, bool $filterDevices = true): array
    {
        if (!$this->configurationValid() || !$this->HasWoIstAccounts()) {
            $data = $this->unavailable(!$this->configurationValid() ? 'Invalid map configuration.' : 'No iCloud account connected.');
        } elseif ($filterDevices) {
            $data = $this->FilterWoIstDeviceData($this->OrderedWoIstData($data));
        }
        $updated = is_int($data['updatedAt'] ?? null) && $data['updatedAt'] > 0 ? $data['updatedAt'] : 0;
        $success = ($data['success'] ?? false) === true && ($data['state'] ?? '') === 'authenticated' && $updated > 0;
        [$zones, $members] = $filterDevices ? $this->WoIstZones() : [[], []];
        $styles = $this->WoIstMarkerSettings();
        $devices = [];
        $seen = [];
        foreach (is_array($data['devices'] ?? null) ? $data['devices'] : [] as $device) {
            if (!is_array($device) || !is_string($device['id'] ?? null) || $device['id'] === '' || isset($seen[$device['id']])) {
                continue;
            }
            $seen[$device['id']] = true;
            $location = null;
            $raw = $device['location'] ?? null;
            if (is_array($raw) && $this->finiteNumber($raw['latitude'] ?? null) && $this->finiteNumber($raw['longitude'] ?? null)
                && abs((float) $raw['latitude']) <= 90 && abs((float) $raw['longitude']) <= 180
                && is_int($raw['timestamp'] ?? null) && $raw['timestamp'] > 0 && $raw['timestamp'] <= time() + 300) {
                $accuracy = $raw['horizontalAccuracy'] ?? null;
                $location = ['latitude'  => (float) $raw['latitude'], 'longitude' => (float) $raw['longitude'],
                    'horizontalAccuracy' => $this->finiteNumber($accuracy) && $accuracy > 0 ? (float) $accuracy : null,
                    'timestamp'          => $raw['timestamp'], 'isOld' => ($raw['isOld'] ?? false) === true];
            }
            $battery = $device['batteryLevel'] ?? null;
            $member = $members[$device['selectionKey'] ?? ''] ?? [];
            $style = $styles[$device['selectionKey'] ?? ''] ?? [];
            $devices[] = [
                'marker'       => $style, 'zone' => $member['zone'] ?? '', 'stay' => $member['stay'] ?? null,
                'id'           => $device['id'], 'orderKey' => $device['selectionKey'] ?? '', 'name' => $this->WoIstDisplayName($device, $styles),
                'model'        => is_string($device['model'] ?? null) ? $device['model'] : '',
                'online'       => ($device['deviceStatus'] ?? 0) === 200,
                'accountId'    => $device['accountId'] ?? '', 'accountName' => $device['accountName'] ?? '', 'accountAvailable' => $device['accountAvailable'] ?? $success,
                'batteryLevel' => $this->finiteNumber($battery) && $battery >= 0 && $battery <= 1 ? (float) $battery : null,
                'location'     => $location, 'address' => $this->WoIstCachedAddress($location), 'addressNotice' => $this->WoIstAddressNotice($location)
            ];
        }
        $labels = [];
        foreach ([
            'all'                    => 'All', 'online' => 'Online', 'sort' => 'Sort', 'split' => 'List width',
            'status'                 => 'Device status', 'position' => 'Position', 'done' => 'Done',
            'title'                  => 'WoIst', 'refresh' => 'Refresh from Apple', 'fit' => 'Show all positions', 'devices' => 'Devices',
            'noDevices'              => 'No devices available.', 'noLocation' => 'No position available', 'stale' => 'Last known position',
            'current'                => 'Recent position', 'offline' => 'Offline', 'battery' => 'Battery', 'updated' => 'Account updated',
            'accounts'               => 'Account filter', 'allAccounts' => 'All accounts', 'unavailableAccount' => 'Unavailable account',
            'dragDevice'             => 'Drag to reorder', 'moveUp' => 'Move up', 'moveDown' => 'Move down', 'resetOrder' => 'Alphabetical order',
            'overlappingPositions'   => '%d overlapping positions',
            'orderError'             => 'Order could not be saved. Please try again.',
            'accuracy'               => 'Accuracy', 'mapUnavailable' => 'Map tiles unavailable. Device data is still shown.',
            'loadError'              => 'The map could not be loaded.', 'refreshing' => 'Refreshing…',
            'transportError'         => 'Live updates unavailable. Retrying…',
            'transportConfiguration' => 'Configure the Symcon server URL for IPSView live updates.',
            'cacheError'             => 'Account unavailable. Positions shown are last known.', 'ago' => 'ago', 'unknown' => 'Unknown'
        ] as $key => $text) {
            $labels[$key] = $this->Translate($text);
        }
        $bootstrap = [
            'state' => ['success' => $success, 'accountState' => is_string($data['state'] ?? null) ? $data['state'] : 'error',
                'error'           => is_string($data['error'] ?? null) ? $data['error'] : '', 'updatedAt' => $updated,
                'staleAfter'      => max(60, min(86400, $this->ReadPropertyInteger('StaleAfter'))), 'devices' => $devices, 'zones' => $zones,
                'geocoding'       => $this->WoIstGeocodingStatus(), 'accounts' => $data['accounts'] ?? []],
            'labels'  => $labels,
            'options' => [...$this->ResponsiveVisualizationLayoutOptions(), 'design' => $this->WoIstDesign(false), 'openFreeMap' => $this->WoIstOpenFreeMap(false), 'maxZoom' => 19]
        ];
        $this->ApplyWoIstDefaultAccount($bootstrap['state'], 'Tile');
        return $bootstrap;
    }

    private function finiteNumber(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value);
    }

    private function configurationValid(): bool
    {
        try {
            $this->WoIstAccountIDs();
            if (!$this->ReadPropertyBoolean('ShowAllDevices')) {
                $this->WoIstSelectedDeviceKeys();
            }
            return $this->ReadPropertyInteger('StaleAfter') >= 60 && $this->ReadPropertyInteger('StaleAfter') <= 86400;
        } catch (Throwable) {
            return false;
        }
    }

    private function unavailable(string $error = 'Account data unavailable.'): array
    {
        $this->CloudDebugProblem($error, __FUNCTION__, __LINE__);
        return ['success' => false, 'state' => 'error', 'updatedAt' => 0, 'devices' => [], 'error' => $this->Translate($error)];
    }

    private function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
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
            // The frame only contains the URL and token. Refresh the cached state without querying the account.
            $payload = json_decode($this->ReadAttributeString('IPSViewTransportState'), true);
            if (isset($payload['options']['design'])) {
                $payload['options']['design']['themeCSS'] = $this->WoIstThemeCSS(true) . $this->VisuToolkitStatusCSS(true);
                $this->WriteAttributeString('IPSViewTransportState', $this->encode($payload));
            }
        }
    }
}
