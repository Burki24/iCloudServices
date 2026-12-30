<?php

declare(strict_types=1);

namespace ICloudServices;

require_once __DIR__ . '/DesignerColorGuide.php';
require_once __DIR__ . '/helper/IPSViewHTMLPageHelper.php';
require_once __DIR__ . '/helper/VisualizationThemeConfigurationHelper.php';
require_once __DIR__ . '/helper/ResponsiveVisualizationHelper.php';

/** Device-specific location card; shared rendering, theme and input remain helper-owned. */
trait DeviceWidget
{
    use DesignerColorGuide;
    use \Burki24\SymconModuleHelper\IPSViewHTMLPageHelper;
    use \Burki24\SymconModuleHelper\VisualizationThemeConfigurationHelper;
    use \Burki24\SymconModuleHelper\ResponsiveVisualizationHelper;

    protected const TILE_DESIGNER_AREAS = [
        'Text'       => [228, 42, 'Device name, position and button text'],
        'Heading'    => [164, 119, 'Location heading'],
        'Background' => [409, 44, 'Area around the location card'],
        'Accent'     => [328, 255, 'Sound button background'],
        'Warning'    => [307, 184, 'Location warnings and device errors']
    ];

    private const DEVICE_WIDGET_TEXT = [
        'title'       => 'Find phone', 'location' => 'Last known location', 'none' => 'No known location available.',
        'old'         => 'Location is old or currently unavailable.', 'time' => 'LocationTimestamp',
        'unknownTime' => 'Location time unknown.', 'accuracy' => 'Accuracy', 'battery' => 'BatteryLevel',
        'online'      => 'Online', 'offline' => 'Offline', 'play' => 'Play sound', 'busy' => 'Sending sound request...',
        'uncertain'   => 'Sound request could not be confirmed. Check the device before trying again.'
    ];

    /** @return string Native instance card, separate from the existing sound variable tile. */
    public function GetVisualizationTile(): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): string
        {
            $payload = $this->DeviceWidgetPayload();
            return $this->VisuToolkitTileHTML($this->RenderVisualizationHTMLPage(false, $payload + [
                'title'        => $this->Translate('Find phone'), 'visualizationTheme' => $this->VisualizationThemeCSS(),
                'language'     => $this->NormalizeHelperTranslationLanguage($this->ResolveHelperTranslationLanguage()),
                'rootFontSize' => '14px',
                'replacements' => ['{{RESPONSIVE_CSS}}' => $this->ResponsiveVisualizationCSS('#device-widget', 'device-widget', true)]
            ]));
        });
    }

    /** Retains one location with its matching address, never a fabricated default position. */
    protected function RememberDeviceLocation(): void
    {
        // Account pushes and explicit cache reads may arrive before ApplyChanges after an update.
        $this->registerAccuracyAvailability();
        // Preserve a migrated historical measurement before an incoming failure clears availability.
        $previous = $this->deviceLocationSnapshot();
        if (!$this->GetValue('AccuracyAvailable') && $previous !== null
            && $this->deviceSnapshotMatchesPosition($previous)) {
            return;
        }
        $this->captureDeviceLocation();
    }

    /** Uses local state and migrates legacy snapshots; no account request or geocoding. */
    protected function DeviceWidgetPayload(): array
    {
        return [
            'state' => [
                'name'              => $this->GetValue('DeviceName'), 'model' => $this->GetValue('Model'),
                'online'            => $this->GetValue('Online'), 'available' => $this->GetValue('DataAvailable'),
                'battery'           => $this->GetValue('BatteryAvailable') ? $this->GetValue('BatteryLevel') : null,
                'location'          => $this->deviceLocationSnapshot(),
                'locationAvailable' => $this->GetValue('LocationAvailable'), 'locationOld' => $this->GetValue('LocationIsOld'),
                'canPlaySound'      => $this->GetValue('DataAvailable'), 'result' => $this->ReadAttributeString('SoundResult'),
                'soundRevision'     => $this->ReadAttributeInteger('WidgetSoundRevision'),
                'error'             => $this->ReadAttributeString('LastError')
            ],
            'options'      => $this->ResponsiveVisualizationLayoutOptions(),
            'translations' => $this->IPSViewTranslationsFor(array_values(self::DEVICE_WIDGET_TEXT))
        ];
    }

    protected function PublishDeviceWidget(): void
    {
        $this->UpdateVisualizationValue($this->EncodeVisualizationHTMLJSON($this->DeviceWidgetPayload()));
    }

    /** Concrete path also works when Symcon evaluates a class under a synthetic filename. */
    protected function VisualizationAssetDirectory(): string
    {
        return __DIR__ . '/../iCloud Device/visualization';
    }

    /** Called after a successful cache application to capture its own quality, including unknown. */
    private function captureDeviceLocation(): void
    {
        if (!$this->GetValue('LocationAvailable') && !($this->ReadAttributeString('WidgetLocation') === 'null' && $this->GetValue('LocationTimestamp') > 0)) {
            return;
        }
        $this->WriteAttributeString('WidgetLocation', $this->EncodeVisualizationHTMLJSON([
            'latitude' => $this->GetValue('Latitude'), 'longitude' => $this->GetValue('Longitude'),
            'accuracy' => $this->GetValue('AccuracyAvailable') ? $this->GetValue('Accuracy') : null, 'timestamp' => $this->GetValue('LocationTimestamp'),
            'address'  => $this->GetValue('Address'), 'accuracyKnown' => $this->GetValue('AccuracyAvailable')
        ]));
    }

    /** Migrates only ambiguous historical accuracy; provenance stays inside the private snapshot. */
    private function deviceLocationSnapshot(): ?array
    {
        try {
            $location = json_decode($this->ReadAttributeString('WidgetLocation'), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Unreadable history is unavailable; a valid incoming measurement must still recover.
            return null;
        }
        if (!is_array($location)) {
            return null;
        }
        $this->registerAccuracyAvailability();
        if (!is_bool($location['accuracyKnown'] ?? null)) {
            $accuracy = $location['accuracy'] ?? null;
            $known = (is_int($accuracy) || is_float($accuracy)) && is_finite((float) $accuracy) && $accuracy > 0;
            // An old zero is trustworthy only when it matches a still-available measured zero.
            if ((is_int($accuracy) || is_float($accuracy)) && $accuracy == 0
                && $this->GetValue('LocationAvailable') && $this->GetValue('AccuracyAvailable') && $this->GetValue('Accuracy') == 0
                && $this->deviceSnapshotMatchesPosition($location)) {
                $known = true;
            }
            $location['accuracy'] = $known ? $accuracy : null;
            $location['accuracyKnown'] = $known;
            $this->WriteAttributeString('WidgetLocation', $this->EncodeVisualizationHTMLJSON($location));
        }
        unset($location['accuracyKnown']);
        return $location;
    }

    private function deviceSnapshotMatchesPosition(array $location): bool
    {
        return is_numeric($location['latitude'] ?? null) && (float) $location['latitude'] === $this->GetValue('Latitude')
            && is_numeric($location['longitude'] ?? null) && (float) $location['longitude'] === $this->GetValue('Longitude')
            && ($location['timestamp'] ?? null) === $this->GetValue('LocationTimestamp');
    }

    /** Show a synthetic example without loading live content. */
    private function DesignerGuide(bool $ipsView, array $style): array
    {
        $drawing = <<<'SVG'
        <rect x="14" y="12" width="452" height="296" rx="14" fill="#edf3f8"/>
        <rect x="36" y="28" width="30" height="46" rx="5" stroke="#32638a" stroke-width="3" fill="white"/>
        <circle cx="51" cy="68" r="2" fill="#32638a"/>
        <path d="M88 42h136M88 64h88" stroke="#203950" stroke-width="9"/>
        <rect x="36" y="93" width="408" height="108" rx="10" fill="white" stroke="#a9bfd2"/>
        <path d="M60 119h99" stroke="#2d557b" stroke-width="12"/><path d="M60 145h210M60 164h133" stroke="#485d75" stroke-width="7"/>
        <path d="M60 184h237" stroke="#ab540c" stroke-width="8"/>
        <rect x="36" y="228" width="408" height="57" rx="9" fill="#c6e8e4" stroke="#799ca8"/>
        <path d="M208 250h8l10-8v28l-10-8h-8z" fill="#274561"/><path d="M235 248q7 8 0 16M242 243q12 13 0 26" fill="none" stroke="#274561" stroke-width="3"/>
        SVG;
        return $this->VisualizationDesignerColorGuide(
            $ipsView,
            $style,
            'Find phone. The sound button uses a light accent tint. Its action stays unchanged.',
            $drawing,
            static::TILE_DESIGNER_AREAS
        );
    }
}
