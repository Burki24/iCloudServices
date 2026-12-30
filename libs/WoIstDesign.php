<?php

declare(strict_types=1);

namespace ICloudServices;

use Burki24\SymconModuleHelper\IPSViewFontCatalogHelper;

require_once __DIR__ . '/WoIstColorGuide.php';

/** Map-specific design properties; HTML output lifecycle belongs to the central helper. */
trait WoIstDesign
{
    use WoIstColorGuide;
    private const MAP_DESIGN = [
        'Height'       => [0, 'Fallback map height in pixels (0 = automatic)'],
        'FontSize'     => [14, ''],
        'StaleBorder'  => [1, ''],
        'MarkerSize'   => [9, ''],
        'CurrentColor' => [0x168D80, 'Current position color'],
        'StaleColor'   => [0xB47722, 'Last known position color'],
        'ShowTitle'    => [true, 'Show heading'],
        'ShowDevices'  => [true, 'Show device list'],
        'ShowControls' => [true, 'Show map controls']
    ];

    /** Proposes saved Tile settings in the open IPSView designer. */
    public function CopyTileDesignToIPSView(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        {
            $this->UpdateFormField('IPSViewUseTileDesign', 'value', false);
            $this->UpdateIPSViewDesignAvailability(false);
            $locked = $this->WoIstLinkedMarkerFields();
            foreach ($this->IPSViewMapDesignFields() as $name) {
                if (isset($locked['IPSView' . $name])) {
                    continue;
                }
                $this->UpdateFormField('IPSView' . $name, 'value', IPS_GetProperty($this->InstanceID, 'Tile' . $name));
            }
        }, true);
    }

    /** Updates editor availability without saving settings or querying Apple. */
    public function UpdateIPSViewDesignAvailability(bool $UseTileDesign): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($UseTileDesign): void
        {
            $locked = $this->WoIstLinkedMarkerFields();
            foreach ($this->IPSViewMapDesignFields() as $name) {
                $this->UpdateFormField('IPSView' . $name, 'enabled', !$UseTileDesign && !isset($locked['IPSView' . $name]));
            }
        }, true);
    }

    /** @return list<string> Tile frame and controls, independent of position and map colors. */
    protected function VisualizationThemeFormColorRoles(): array
    {
        return ['Text', 'Heading', 'Subheading', 'Background', 'Accent', 'Warning'];
    }

    /** @return list<string> Exclude the two separate position colors from the HTML style. */
    protected function IPSViewStyleFormColorRoles(): array
    {
        return [...array_diff(array_keys(self::WOIST_GUIDE_ROLES), ['CurrentColor', 'StaleColor', 'ShadowColor']), 'Shadow'];
    }

    /** The HTML widget uses semantic CSS roles and no native IPSView controls. */
    protected function IPSViewStyleNativeFamilyNames(): array
    {
        return [];
    }

    /** Keep the designer's live field updates consistent with the saved color source. */
    private function WoIstLinkedMarkerFields(): array
    {
        $fields = [];
        if (method_exists($this, 'VisuToolkitColors')) {
            foreach ($this->VisuToolkitColors(true) as $key => $color) {
                if (isset(self::VISU_TOOLKIT_BINDINGS[$key][1])) {
                    $fields[self::VISU_TOOLKIT_BINDINGS[$key][1]] = true;
                }
            }
        }
        return $fields;
    }

    private function IPSViewMapDesignFields(): array
    {
        return array_merge(array_diff(array_keys(self::MAP_DESIGN), ['FontSize']), $this->OpenFreeMapPropertyNames());
    }

    private function RegisterWoIstDesignProperties(): void
    {
        $this->RegisterPropertyBoolean('IPSViewUseTileDesign', true);
        foreach (['Tile', 'IPSView'] as $prefix) {
            $this->RegisterPropertyString($prefix . 'FilterOnOpen', 'last');
            $this->RegisterPropertyString($prefix . 'DefaultStatus', 'all');
            $this->RegisterPropertyString($prefix . 'DefaultPosition', 'all');
            $this->RegisterPropertyInteger($prefix . 'DefaultAccount', 0);
            $this->RegisterOpenFreeMapProperties($prefix);
            foreach (self::MAP_DESIGN as $name => [$default]) {
                if (is_bool($default)) {
                    $this->RegisterPropertyBoolean($prefix . $name, $default);
                } else {
                    $this->RegisterPropertyInteger($prefix . $name, $default);
                }
            }
        }
    }

    private function WoIstDefaultAccountOptions(string $prefix): array
    {
        $options = [['caption' => 'All accounts', 'value' => 0]];
        $selected = $this->ReadPropertyInteger($prefix . 'DefaultAccount');
        if ($this->HasWoIstAccounts()) {
            foreach ($this->WoIstAccountIDs() as $id) {
                if ($this->IsWoIstAccount($id)) {
                    $options[] = ['caption' => \IPS_GetName($id) . ' (#' . $id . ')', 'value' => $id];
                }
            }
        }
        if ($selected > 0 && !in_array($selected, array_column($options, 'value'), true)) {
            $options[] = ['caption' => $this->Translate('Unavailable account') . ' (#' . $selected . ')', 'value' => $selected];
        }
        return $options;
    }

    private function WoIstDesignForm(array $form): array
    {
        foreach (['Tile' => 'Tile designer', 'IPSView' => 'IPSView designer'] as $prefix => $caption) {
            $ipsView = $prefix === 'IPSView';
            $items = [];
            if ($ipsView) {
                $items = $this->IPSViewHTMLPageFormItems();
                $items[] = ['type' => 'ValidationTextBox', 'name' => 'IPSViewServerURL', 'caption' => 'Symcon server URL for IPSView (optional)'];
                $items[] = ['type' => 'Label', 'caption' => 'Use the reachable HTTP(S) server origin without a path. Required when IPSView does not provide an HTTP(S) page origin.'];
            }
            $items[] = ['type' => 'Select', 'name' => $prefix . 'FilterOnOpen', 'caption' => 'Filters on opening', 'options' => [
                ['caption' => 'Use last filters', 'value' => 'last'],
                ['caption' => 'Always use default filters', 'value' => 'defaults']
            ]];
            $items[] = ['type' => 'Label', 'caption' => 'If no saved selection is available, the default filters below apply.'];
            $items[] = ['type' => 'Select', 'name' => $prefix . 'DefaultStatus', 'caption' => 'Device status on opening', 'options' => [
                ['caption' => 'All', 'value' => 'all'],
                ['caption' => 'Online', 'value' => 'online'],
                ['caption' => 'Offline', 'value' => 'offline']
            ]];
            $items[] = ['type' => 'Select', 'name' => $prefix . 'DefaultPosition', 'caption' => 'Position on opening', 'options' => [
                ['caption' => 'All', 'value' => 'all'],
                ['caption' => 'Recent position', 'value' => 'current'],
                ['caption' => 'Last known position', 'value' => 'stale'],
                ['caption' => 'No position available', 'value' => 'noLocation']
            ]];
            $items[] = ['type' => 'Select', 'name' => $prefix . 'DefaultAccount', 'caption' => 'Account on opening', 'options' => $this->WoIstDefaultAccountOptions($prefix)];
            if ($ipsView) {
                $items[] = ['type' => 'CheckBox', 'name' => 'IPSViewUseTileDesign', 'caption' => 'Use Tile map settings',
                    'onChange'     => 'ICWI_UpdateIPSViewDesignAvailability($id, $IPSViewUseTileDesign);'];
                $items[] = ['type' => 'Label', 'caption' => 'Layout, markers and OpenFreeMap follow the tile while linked. IPSView style, typography and initial filters remain independent.'];
                $items[] = ['type' => 'Button', 'caption' => 'Copy saved Tile design and edit independently', 'onClick' => 'ICWI_CopyTileDesignToIPSView($id);'];
            }
            $style = $ipsView ? $this->IPSViewStyleFormItems() : $this->VisualizationThemeFormItems();
            $markers = [];
            $layout = [];
            $linked = $ipsView && $this->ReadPropertyBoolean('IPSViewUseTileDesign');
            foreach (self::MAP_DESIGN as $name => [, $label]) {
                if ($name === 'FontSize') {
                    continue;
                }
                $item = match ($name) {
                    'MarkerSize'                 => $this->MapMarkerSizeField($prefix, radius: true),
                    'StaleBorder'                => $this->MapBorderField($prefix . $name, ['off' => 0, 'custom' => 1, 'all' => 2]),
                    'CurrentColor', 'StaleColor' => $this->MapColorField($prefix . $name, $label),
                    'Height'                     => ['type' => 'NumberSpinner', 'name' => $prefix . $name, 'caption' => $label, 'minimum' => 0, 'maximum' => 1200],
                    default                      => ['type' => 'CheckBox', 'name' => $prefix . $name, 'caption' => $label]
                };
                if ($ipsView) {
                    $item['enabled'] = !$linked;
                }
                if (in_array($name, ['MarkerSize', 'StaleBorder', 'CurrentColor', 'StaleColor'], true)) {
                    $markers[$name] = $item;
                } else {
                    $layout[] = $item;
                }
            }
            $basemap = $this->OpenFreeMapFormSection($prefix, !$linked);
            $guide = $ipsView ? $this->WoIstColorGuideForm()
                : $this->WoIstTileColorGuide($this->MapDesignerColors([...$style, ...array_values($markers)]), $basemap);
            $form['elements'][] = $this->VisualizationDesignerPanel(
                $ipsView,
                $caption,
                $style,
                $this->WithToolkitLegend($guide, $ipsView, [
                    'blue'    => 'Current position, device stripe and accuracy circle',
                    'neutral' => 'Last known or missing position and offline filter',
                    'info'    => 'Empty device list',
                    'ok'      => 'Online filter',
                    'all'     => 'All devices and all positions',
                    'warning' => 'Map and address notices',
                    'error'   => 'Account, connection and sorting errors',
                    'violet'  => 'Selected device and marker outline'
                ]),
                output: $items,
                typography: $ipsView ? [] : [$this->MapFontSizeField($prefix)],
                layout: $layout,
                markers: [
                    $markers['MarkerSize'],
                    ['type' => 'Label', 'caption' => 'The diameter is twice the radius. A radius of 9 pixels gives an 18-pixel marker.'],
                    $markers['StaleBorder'],
                    $markers['CurrentColor'],
                    $markers['StaleColor']
                ],
                sections: [$basemap]
            );
        }
        return $form;
    }

    private function WoIstOpenFreeMap(bool $ipsView): array
    {
        return $this->ReadOpenFreeMapDesign($ipsView && !$this->ReadPropertyBoolean('IPSViewUseTileDesign') ? 'IPSView' : 'Tile');
    }

    private function WoIstDesign(bool $ipsView): array
    {
        $prefix = $ipsView && !$this->ReadPropertyBoolean('IPSViewUseTileDesign') ? 'IPSView' : 'Tile';
        $design = [];
        foreach (self::MAP_DESIGN as $name => [$default]) {
            $value = is_bool($default) ? $this->ReadPropertyBoolean($prefix . $name) : $this->ReadPropertyInteger($prefix . $name);
            $design[lcfirst($name)] = match ($name) {
                'Height'                     => max(0, min(1200, $value)),
                'FontSize'                   => $this->MapFontSize($value),
                'StaleBorder'                => max(0, min(2, $value)),
                'MarkerSize'                 => $this->MapMarkerDiameter($value, radius: true),
                'CurrentColor', 'StaleColor' => $this->MapColorCSS($value),
                default                      => $value
            };
        }
        // Older embedded pages still consume the radius and the numeric border mode.
        $design['markerDiameter'] = $design['markerSize'];
        $design['markerSize'] = intdiv($design['markerDiameter'], 2);
        $design['staleMarkerBorderMode'] = $this->MapBorderMode($design['staleBorder']);
        $design['themeCSS'] = $this->WoIstThemeCSS($ipsView);
        if ($ipsView) {
            // Typography is owned by the central IPSView style, independently of map geometry.
            $design['fontSize'] = (float) rtrim($this->IPSViewStyleRootFontSize(), 'px');
        }
        return $design;
    }

    /** Track only font names and media IDs. Never retain entire views or inspect them on each poll. */
    private function ConfigureWoIstViewFonts(): void
    {
        $previous = json_decode($this->GetBuffer('WoIstViewFonts'), true) ?? [];
        foreach (array_keys($previous) as $id) {
            $this->UnregisterMessage($id, MM_UPDATE);
            $this->UnregisterMessage($id, MM_DELETE);
        }
        if ($this->GetBuffer('WoIstViewFonts') !== '') {
            $this->UnregisterMessage(0, MM_CREATE);
        }
        $this->RegisterIPSViewStyleMediaMessages();
        if (!$this->IsIPSViewHTMLPageEnabled() || $this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_CUSTOM
            || trim($this->ReadPropertyString('IPSViewStyleFontFamily')) !== '') {
            $this->SetBuffer('WoIstViewFonts', '');
            $this->SetBuffer('WoIstViewFont', '');
            return;
        }
        $this->RegisterMessage(0, MM_CREATE);
        $this->StoreWoIstViewFonts($this->WatchWoIstViews([]));
    }

    private function WatchWoIstViews(array $fonts): array
    {
        foreach (array_diff(IPS_GetMediaListByType(MEDIATYPE_IPSVIEW), array_keys($fonts)) as $id) {
            $this->RegisterMessage($id, MM_UPDATE);
            $this->RegisterMessage($id, MM_DELETE);
            $fonts[$id] = $this->WoIstMediaFont($id);
        }
        return $fonts;
    }

    private function WoIstViewFontChanged(int $sender, int $message): bool
    {
        if (!in_array($message, [MM_CREATE, MM_UPDATE, MM_DELETE], true)) {
            return false;
        }
        $fonts = json_decode($this->GetBuffer('WoIstViewFonts'), true);
        if (!is_array($fonts)) {
            return false;
        }
        if ($message === MM_CREATE) {
            $fonts = $this->WatchWoIstViews($fonts);
        } elseif (!array_key_exists($sender, $fonts)) {
            return false;
        } elseif ($message === MM_DELETE) {
            unset($fonts[$sender]);
        } else {
            $fonts[$sender] = $this->WoIstMediaFont($sender);
        }
        return $this->StoreWoIstViewFonts($fonts);
    }

    /** A shared HTML variable has no client-specific view ID. Inherit only a unanimous default. */
    private function StoreWoIstViewFonts(array $fonts): bool
    {
        $families = array_unique(array_filter($fonts, static fn ($value) => $value !== null));
        $family = count($families) === 1 ? reset($families) : '';
        $changed = $family !== $this->GetBuffer('WoIstViewFont');
        $this->SetBuffer('WoIstViewFonts', json_encode($fonts, JSON_THROW_ON_ERROR));
        $this->SetBuffer('WoIstViewFont', $family);
        return $changed;
    }

    private function WoIstMediaFont(int $mediaID): ?string
    {
        $output = @$this->GetIDForIdent('IPSViewWoIst');
        try {
            if (!$output || !IPS_MediaExists($mediaID) || !IPS_GetMedia($mediaID)['MediaIsAvailable']) {
                return null;
            }
            $document = $this->ReadIPSViewStyleMediaObjectContent($mediaID);
            return str_contains($document, (string) $output) ? $this->WoIstDocumentFont($document, $output) : null;
        } catch (\Throwable) {
            // A view may have been removed or replaced while the media list was read.
            return null;
        }
    }

    /** Null denotes an unrelated view. An empty family explicitly requests the device font. */
    private function WoIstDocumentFont(string $document, ?int $output = null): ?string
    {
        $view = json_decode($document, true);
        if ($output !== null) {
            $matched = false;
            foreach ((array) ($view['pages'] ?? $view['Pages'] ?? []) as $page) {
                foreach ((array) ($page['controls'] ?? $page['Controls'] ?? []) as $control) {
                    if (($control['type'] ?? $control['Type'] ?? '') === 'IPSHTMLBox'
                        && ($control['objectId'] ?? $control['ObjectID'] ?? 0) === $output) {
                        $matched = true;
                        break 2;
                    }
                }
            }
            if (!$matched) {
                return null;
            }
        }
        $font = $view['styles']['defaultFontFamily'] ?? $view['DefaultFontFamily'] ?? '';
        if (!is_string($font) || !preg_match('/\A[\p{L}\p{N}][\p{L}\p{N} ._-]{0,99}\z/u', trim($font))) {
            return '';
        }
        return IPSViewFontCatalogHelper::normalizeFamily($font) ?? '"' . trim($font) . '", sans-serif';
    }

    private function WoIstThemeCSS(bool $ipsView): string
    {
        return $ipsView ? $this->VisualizationBaseThemeCSS() . "\n" . $this->IPSViewStyleCSSVariables(':root')
            : $this->VisualizationThemeCSS();
    }

    private function WoIstDesignCSS(bool $ipsView): string
    {
        $design = $this->WoIstDesign($ipsView);
        $css = ':root{--woist-height:' . ($design['height'] > 0 ? $design['height'] : 480) . 'px;--woist-font-size:' . $design['fontSize']
            . 'px;--woist-current:' . $design['currentColor'] . ';--woist-stale:' . $design['staleColor'] . ';}';
        return $css;
    }
}
