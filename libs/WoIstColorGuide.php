<?php

declare(strict_types=1);

namespace ICloudServices;

require_once __DIR__ . '/DesignerColorGuide.php';

/** Color documentation for the actual WoIst map, controls, list and popup. */
trait WoIstColorGuide
{
    use DesignerColorGuide;

    private const WOIST_GUIDE_ROLES = [
        'ViewBackground'            => 'Background of the map widget around the toolbar and workspace.',
        'ControlBackground'         => 'Toolbar buttons, device-list panel, zoom buttons and the empty map surface.',
        'PageBackground'            => 'Background of a device card that is neither selected nor unlocated.',
        'ControlActiveBackground'   => 'Selected located device card and hovered toolbar buttons.',
        'ControlInactiveBackground' => 'Background of a device without a valid position.',
        'LabelText'                 => 'WoIst heading and device-list heading.',
        'Text'                      => 'Toolbar text, regular device names and popup titles.',
        'TextActive'                => 'Name of the selected located device; metadata keeps the inactive text color.',
        'TextInactive'              => 'Update time, device metadata, popup details and the stripe of unlocated devices.',
        'Border'                    => 'Map frame, toolbar-button borders and device-card borders.',
        'Accent'                    => 'Outline of the selected device card, selected marker and marker group.',
        'Warning'                   => 'Border of connection and address warnings, with an 18% soft background; the text keeps the primary text color.',
        'PopupBackground'           => 'Background of the map popup and its pointer.',
        'PopupBorder'               => 'Border of the map popup.',
        'Icon'                      => 'Plus and minus signs of the map zoom buttons.',
        'Line'                      => 'Separator lines between map zoom buttons.',
        'ShadowColor'               => 'Map-frame shadow. Popups additionally use their central popup shadow and opacity settings.',
        'CurrentColor'              => 'Current position markers, current-device stripes and the accuracy circle (8% fill opacity).',
        'StaleColor'                => 'Last-known-position markers and stale-device stripes.'
    ];
    private const WOIST_GUIDE_LABELS = [
        'ViewBackground'            => ['color.view_background', 'View background'],
        'ControlBackground'         => ['color.control_background', 'Control background'],
        'PageBackground'            => ['color.page_background', 'Page background'],
        'ControlActiveBackground'   => ['color.control_active_background', 'Active control background'],
        'ControlInactiveBackground' => ['color.control_inactive_background', 'Inactive control background'],
        'LabelText'                 => ['color.label_text', 'Label text'],
        'Text'                      => ['color.text_primary', 'Primary text'],
        'TextActive'                => ['color.text_active', 'Active text'],
        'TextInactive'              => ['color.text_inactive', 'Inactive text'],
        'Border'                    => ['color.border', 'Border color'],
        'Accent'                    => ['color.accent', 'Accent color'],
        'Warning'                   => ['color.warning', 'Warning status'],
        'PopupBackground'           => ['color.popup_background', 'Popup background'],
        'PopupBorder'               => ['color.popup_border', 'Popup border'],
        'Icon'                      => ['color.icon', 'Icon color'],
        'Line'                      => ['color.line', 'Line color'],
        'ShadowColor'               => ['color.shadow', 'Shadow color'],
        'CurrentColor'              => ['', 'Current position color'],
        'StaleColor'                => ['', 'Last known position color']
    ];

    private function WoIstTileColorGuide(array $fields, array $basemap): array
    {
        $roles = [
            'VisualizationThemeBackgroundColor' => 'Frame, cards and popup background',
            'VisualizationThemeTextColor'       => 'Device names and controls, including derived surfaces and borders',
            'VisualizationThemeHeadingColor'    => 'Map and list headings',
            'VisualizationThemeSubheadingColor' => 'Position time and device details',
            'VisualizationThemeAccentColor'     => 'Selected card, marker, group and sorting target',
            'VisualizationThemeWarningColor'    => 'Warning border and translucent warning background',
            'TileCurrentColor'                  => 'Current marker, device stripe and translucent accuracy circle',
            'TileStaleColor'                    => 'Last known marker and device stripe'
        ];
        $legend = [];
        foreach ($roles as $field => $description) {
            $legend[(count($legend) + 1) . ' · ' . $fields[$field]] = $this->Translate($description);
        }
        $label = \Burki24\SymconModuleHelper\SVGPreviewHelper::escape(...);
        $title = $label($this->Translate('WoIst'));
        $list = $label($this->Translate('Devices'));
        $fit = $label($this->Translate('Show all positions'));
        $current = $label($this->Translate('Recent position'));
        $stale = $label($this->Translate('Last known position'));
        $drawing = <<<SVG
    <rect x="18" y="40" width="604" height="163" rx="10" fill="#f3f6f7" stroke="#b7c7ce"/>
    <text x="30" y="66" font-size="16" font-weight="bold">$title</text>
    <rect x="225" y="46" width="184" height="26" rx="5" fill="#fff" stroke="#ccd7da"/>
    <text x="317" y="64" text-anchor="middle" font-size="12">$fit</text>
    <rect x="28" y="80" width="383" height="111" rx="7" fill="#d6e5ce"/>
    <path d="M32 138 Q112 109 230 139 T405 136" fill="none" stroke="#a8cde6" stroke-width="18"/>
    <path d="M55 168 L180 113 L275 122 L383 106" fill="none" stroke="#f6edaf" stroke-width="6"/>
    <circle cx="130" cy="142" r="36" fill="#168d80" fill-opacity="0.08" stroke="#168d80"/>
    <circle cx="130" cy="142" r="12" fill="#168d80" stroke="#fff" stroke-width="3"/>
    <circle cx="330" cy="115" r="10" fill="#b47722" stroke="#fff" stroke-width="2"/>
    <rect x="422" y="80" width="187" height="111" rx="7" fill="#fff"/>
    <text x="435" y="99" font-size="13" font-weight="bold">$list</text>
    <rect x="429" y="105" width="171" height="36" rx="4" fill="#f3f6f7" stroke="#168d80" stroke-width="2"/>
    <path d="M433 108v30" stroke="#168d80" stroke-width="4"/>
    <text x="441" y="120" font-size="12">$current</text>
    <text x="441" y="135" font-size="11" fill="#506268">12:00</text>
    <rect x="429" y="149" width="171" height="33" rx="4" fill="#fbf0d7"/>
    <path d="M433 151v29" stroke="#b47722" stroke-width="4"/>
    <text x="441" y="170" font-size="11">$stale</text>
SVG;
        foreach ([[188, 58], [396, 59], [590, 93], [494, 131], [590, 120], [590, 165], [150, 128], [348, 104]] as $i => [$x, $y]) {
            $drawing .= '<circle cx="' . $x . '" cy="' . $y . '" r="8" fill="#193b46"/>';
            $drawing .= '<text x="' . $x . '" y="' . ($y + 3) . '" text-anchor="middle" font-size="9" fill="#fff">' . ($i + 1) . '</text>';
        }
        return $this->MapColorGuidePanel(
            'WoIstTileColorGuide',
            $this->Translate('Tile color guide'),
            $this->Translate('Example map and list with sample colors.'),
            $this->Translate('Tile designer'),
            $drawing,
            $legend,
            $basemap,
            array_values(array_diff_key($fields, $roles)),
            [$this->Translate('Individual colors override position colors on markers and device stripes.')]
        );
    }

    private function WoIstColorGuideForm(): array
    {
        return $this->BuildDesignerColorGuide(
            'WoIstIPSViewColorGuide',
            'Color guide: WoIst map',
            'Schematic WoIst example: toolbar, map, popup and device list. These are example colors, not a live preview of unsaved settings.',
            'color-guide',
            self::WOIST_GUIDE_ROLES,
            self::WOIST_GUIDE_LABELS,
            [
                'IPSView style controls the surrounding HTML. Position colors and OpenFreeMap palettes are configured separately; Positive, Information and Critical do not replace position colors.',
                'When Tile map settings are used, position colors and the OpenFreeMap profile come from Tile. IPSView colors and typography remain independent.',
                'Custom land, water, green-area, road, building and label colors apply only when custom map colors are enabled, to compatible visible vector layers in the light or dark palette.',
                'Markers have a white border. The selected marker is larger and has an additional accent outline.'
            ]
        );
    }
}
