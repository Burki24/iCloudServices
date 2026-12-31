<?php

declare(strict_types=1);

namespace Burki24\SymconModuleHelper;

use InvalidArgumentException;

require_once __DIR__ . '/HelperTranslationHelper.php';
require_once __DIR__ . '/VisualizationThemeHelper.php';
if (!class_exists(SVGPreviewHelper::class, false)) {
    require_once __DIR__ . '/SVGPreviewHelper.php';
}

/**
 * Adds optional, reusable color settings to the Symcon HTML-SDK theme.
 *
 * Native Symcon colors remain active by default. Consumers explicitly register
 * the properties and insert the form items only when their tile should expose
 * the shared customization UI.
 *
 * @version 1.1.0
 */
trait VisualizationThemeConfigurationHelper
{
    use HelperTranslationHelper;
    use VisualizationThemeHelper {
        VisualizationThemeCSS as private VisualizationBaseThemeCSS;
    }

    private const VISUALIZATION_THEME_TRANSLATION_SOURCES = [
        'description.native'  => 'The tile follows the native Symcon content, card and accent colors. When custom colors are enabled, only values changed from their defaults are fixed; all unchanged roles continue to follow Symcon.',
        'field.custom_colors' => 'Use custom tile colors',
        'color.text'          => 'Primary text',
        'color.heading'       => 'Headings',
        'color.subheading'    => 'Subheadings and secondary text',
        'color.background'    => 'Background',
        'color.accent'        => 'Accent',
        'color.information'   => 'Information',
        'color.success'       => 'Success',
        'color.warning'       => 'Warning',
        'color.danger'        => 'Error and danger',
        'section.output'      => 'Output and connection',
        'section.colors'      => 'Colors',
        'section.style'       => 'Style, colors and typography',
        'section.typography'  => 'Typography',
        'section.layout'      => 'Layout and content',
        'section.markers'     => 'Map markers',
        'section.guide'       => 'Color guide'
    ];

    private const VISUALIZATION_THEME_FORM_MARKER =
        'Configure the shared Symcon tile theme used by the HTML-SDK visualization.';

    /** @var array<string,array{property:string,token:string,default:int}> */
    private const VISUALIZATION_THEME_COLORS = [
        'Text' => [
            'property' => 'VisualizationThemeTextColor',
            'token'    => '--symc-text',
            'default'  => 0x202124
        ],
        'Heading' => [
            'property' => 'VisualizationThemeHeadingColor',
            'token'    => '--symc-heading',
            'default'  => 0x202124
        ],
        'Subheading' => [
            'property' => 'VisualizationThemeSubheadingColor',
            'token'    => '--symc-subheading',
            'default'  => 0x6F7378
        ],
        'Background' => [
            'property' => 'VisualizationThemeBackgroundColor',
            'token'    => '--symc-background',
            'default'  => 0xFFFFFF
        ],
        'Accent' => [
            'property' => 'VisualizationThemeAccentColor',
            'token'    => '--symc-accent',
            'default'  => 0x55CBB5
        ],
        'Information' => [
            'property' => 'VisualizationThemeInformationColor',
            'token'    => '--symc-info',
            'default'  => 0x62AEE8
        ],
        'Success' => [
            'property' => 'VisualizationThemeSuccessColor',
            'token'    => '--symc-success',
            'default'  => 0x56C881
        ],
        'Warning' => [
            'property' => 'VisualizationThemeWarningColor',
            'token'    => '--symc-warning',
            'default'  => 0xE6A93F
        ],
        'Danger' => [
            'property' => 'VisualizationThemeDangerColor',
            'token'    => '--symc-danger',
            'default'  => 0xE36D6D
        ]
    ];

    /** Registers the opt-in switch and all shared semantic color properties. */
    protected function RegisterVisualizationThemeProperties(): void
    {
        $this->RegisterPropertyBoolean('VisualizationThemeUseCustomColors', false);
        foreach (self::VISUALIZATION_THEME_COLORS as $definition) {
            $this->RegisterPropertyInteger($definition['property'], $definition['default']);
        }
    }

    /**
     * Optional VisualizationThemeFormColorRoles() or TILE_DESIGNER_AREAS restrict the visible selectors
     * to the consumer's semantic roles without changing registration or CSS.
     *
     * @return array<int,array<string,mixed>> Symcon configuration-form items.
     */
    protected function VisualizationThemeFormItems(string $colorWidth = '260px'): array
    {
        $colorWidth = trim($colorWidth);
        if ($colorWidth === '') {
            throw new InvalidArgumentException('Visualization theme color-control width must not be empty.');
        }

        $custom = $this->ReadPropertyBoolean('VisualizationThemeUseCustomColors');
        $items = [
            [
                'type'    => 'Label',
                'caption' => $this->VisualizationThemeText('description.native')
            ],
            [
                'type'    => 'CheckBox',
                'name'    => 'VisualizationThemeUseCustomColors',
                'caption' => $this->VisualizationThemeText('field.custom_colors')
            ]
        ];

        $colors = self::VISUALIZATION_THEME_COLORS;
        $columns = 3;
        if (method_exists($this, 'VisualizationThemeFormColorRoles') || defined(static::class . '::TILE_DESIGNER_AREAS')) {
            $areas = method_exists($this, 'VisualizationThemeFormColorRoles')
                ? array_flip($this->VisualizationThemeFormColorRoles())
                : static::TILE_DESIGNER_AREAS;
            $colors = array_intersect_key($colors, $areas);
            $columns = 2;
        }
        foreach (array_chunk($colors, $columns, true) as $definitions) {
            $row = [];
            foreach ($definitions as $key => $definition) {
                $row[] = [
                    'type'             => 'SelectColor',
                    'name'             => $definition['property'],
                    'caption'          => $this->VisualizationThemeText('color.' . strtolower($key)),
                    'allowTransparent' => false,
                    'enabled'          => $custom,
                    'width'            => $colorWidth
                ];
            }
            $items[] = ['type' => 'RowLayout', 'items' => $row];
        }

        return $items;
    }

    /**
     * Assemble a tile or IPSView designer from the existing form controls.
     * The caller supplies the localized title, output-specific style, optional
     * controls and illustrated guide. No property values are read or written.
     *
     * @param list<array<string,mixed>> $style
     * @param array<string,mixed> $guide
     * @param list<array<string,mixed>> $output
     * @param list<array<string,mixed>> $typography
     * @param list<array<string,mixed>> $layout
     * @param list<array<string,mixed>> $markers
     * @param list<array<string,mixed>> $sections Additional module panels in display order.
     * @return array<string,mixed>
     */
    protected function VisualizationDesignerPanel(
        bool $ipsView,
        string $caption,
        array $style,
        array $guide,
        array $output = [],
        array $typography = [],
        array $layout = [],
        array $markers = [],
        array $sections = []
    ): array {
        $prefix = $ipsView ? 'IPSViewDesigner' : 'TileDesigner';
        $items = [];
        foreach ([
            'output'                        => $output,
            ($ipsView ? 'style' : 'colors') => $style,
            'typography'                    => $typography,
            'layout'                        => $layout,
            'markers'                       => $markers
        ] as $key => $controls) {
            if ($controls !== []) {
                $items[] = [
                    'type'    => 'ExpansionPanel',
                    'name'    => $prefix . ucfirst($key),
                    'caption' => $this->VisualizationThemeText('section.' . $key),
                    'items'   => $controls
                ];
            }
        }
        $guide['name'] = $prefix . 'Guide';
        $guide['caption'] = $this->VisualizationThemeText('section.guide');
        return [
            'type'    => 'ExpansionPanel',
            'caption' => $caption,
            'items'   => [...$items, ...$sections, $guide]
        ];
    }

    /**
     * Expand named TileSettings and IPSViewSettings panels after output controls
     * have been inserted. Static typography and layout groups are optional.
     * Other entries retain their order in the output section.
     *
     * @param list<array<string,mixed>> $elements
     * @param callable(bool,array):array $guide Returns the matching illustrated panel.
     */
    protected function InsertVisualizationDesigners(array &$elements, callable $guide): void
    {
        foreach ($elements as &$element) {
            $name = $element['name'] ?? '';
            if (!in_array($name, ['TileSettings', 'IPSViewSettings'], true)) {
                if (isset($element['items'])) {
                    $this->InsertVisualizationDesigners($element['items'], $guide);
                }
                continue;
            }

            $ipsView = $name === 'IPSViewSettings';
            $style = $ipsView ? $this->IPSViewStyleFormItems('220px') : $this->VisualizationThemeFormItems('220px');
            $groups = ['DesignerTypography' => [], 'DesignerLayout' => []];
            $output = [];
            foreach ($element['items'] as $item) {
                $group = $item['name'] ?? '';
                if (isset($groups[$group])) {
                    $groups[$group] = $item['items'];
                } else {
                    $output[] = $item;
                }
            }
            $element = $this->VisualizationDesignerPanel(
                $ipsView,
                $element['caption'],
                $style,
                $guide($ipsView, $style),
                output: $output,
                typography: $groups['DesignerTypography'],
                layout: $groups['DesignerLayout']
            ) + $element;
        }
    }

    /**
     * Pair the actual localized selectors with a module-specific color guide.
     * The module supplies trusted static SVG fragments in a 480 by 320 area.
     * Never pass device data or user-provided markup. Each role points to one
     * numbered location and a translatable description in the module locale.
     *
     * @param list<array<string,mixed>> $style Controls from the same designer.
     * @param array<string,array{int,int,string}> $areas Role => [x, y, explanation].
     * @return array<string,mixed>
     */
    protected function VisualizationDesignerColorGuide(
        bool $ipsView,
        array $style,
        string $hint,
        string $drawing,
        array $areas
    ): array {
        $prefix = $ipsView ? 'IPSViewStyle' : 'VisualizationTheme';
        $captions = [];
        $pending = $style;
        while ($pending !== []) {
            $item = array_pop($pending);
            if (isset($item['items'])) {
                array_push($pending, ...$item['items']);
            }
            if (($item['type'] ?? '') === 'SelectColor' && isset($item['name'])) {
                $captions[$item['name']] = $item['caption'];
            }
        }
        $height = max(320, 32 * count($areas) + 24);
        $hint = $this->Translate($hint);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="' . $height . '" viewBox="0 0 900 ' . $height . '" font-family="sans-serif">'
            . '<title>' . SVGPreviewHelper::escape($hint) . '</title>'
            . '<rect width="100%" height="100%" fill="#ffffff"/>'
            . '<g transform="translate(0 ' . (($height - 320) / 2) . ')">' . $drawing;
        $labels = '';
        $legend = [];
        foreach ($areas as $role => [$x, $y, $description]) {
            $property = $prefix . $role . 'Color';
            if (!isset($captions[$property])) {
                throw new InvalidArgumentException('Missing designer color selector ' . $property);
            }
            $number = count($legend) + 1;
            $caption = $number . ' · ' . $captions[$property];
            $svg .= '<circle cx="' . $x . '" cy="' . $y . '" r="12" fill="#162e45" stroke="white" stroke-width="2"/>'
                . '<text x="' . $x . '" y="' . ($y + 5) . '" text-anchor="middle" fill="#fff" font-size="14">' . $number . '</text>';
            $labels .= '<text x="492" y="' . ($number * 32) . '" fill="#162e45" font-size="17">' . SVGPreviewHelper::escape($caption) . '</text>';
            $legend[] = ['type' => 'Label', 'caption' => $caption . ' — ' . $this->Translate($description)];
        }
        return ['type' => 'ExpansionPanel', 'items' => [
            ['type' => 'Label', 'caption' => $hint],
            [
                'type'  => 'Image',
                'name'  => ($ipsView ? 'IPSView' : 'Tile') . 'DesignerColorGuide',
                'width' => '100%',
                'image' => SVGPreviewHelper::dataUri($svg . '</g>' . $labels . '</svg>')
            ],
            ...$legend
        ]];
    }

    /** Replaces a nested static form marker with the shared tile-theme controls. */
    protected function InsertVisualizationThemeFormItems(
        array &$elements,
        string $markerCaption = self::VISUALIZATION_THEME_FORM_MARKER,
        string $colorWidth = '260px'
    ): bool {
        $markerCaption = trim($markerCaption);
        if ($markerCaption === '') {
            throw new InvalidArgumentException('Visualization theme form marker caption must not be empty.');
        }

        foreach ($elements as $index => &$element) {
            if (($element['type'] ?? null) === 'Label' && ($element['caption'] ?? null) === $markerCaption) {
                array_splice($elements, $index, 1, $this->VisualizationThemeFormItems($colorWidth));
                unset($element);

                return true;
            }
            if (isset($element['items']) && is_array($element['items'])
                && $this->InsertVisualizationThemeFormItems($element['items'], $markerCaption, $colorWidth)) {
                unset($element);

                return true;
            }
        }
        unset($element);

        return false;
    }

    /**
     * List editable tile properties actually supplied by the design layer for the form legend.
     *
     * @param array<string,string|int> $design Validated design fields.
     * @return array<string,string> Property names mapped to their effective colors.
     */
    protected function VisualizationThemeDesignPropertyValues(array $design): array
    {
        $tokens = $this->VisualizationThemeDesignTokens($design);
        $values = [];
        foreach (self::VISUALIZATION_THEME_COLORS as $field) {
            if (isset($tokens[$field['token']])) {
                $values[$field['property']] = $tokens[$field['token']];
            }
        }
        return $values;
    }

    /** Returns the base theme plus active configured or explicitly supplied overrides. */
    protected function VisualizationThemeCSS(array $overrides = []): string
    {
        return $this->VisualizationBaseThemeCSS(array_replace($this->VisualizationThemeColorOverrides(), $overrides));
    }

    /** @return array<string,string> CSS token => #RRGGBB. */
    protected function VisualizationThemeColorOverrides(): array
    {
        if (!$this->ReadPropertyBoolean('VisualizationThemeUseCustomColors')) {
            return [];
        }

        $overrides = [];
        foreach (self::VISUALIZATION_THEME_COLORS as $definition) {
            $value = max(0, min(0xFFFFFF, $this->ReadPropertyInteger($definition['property'])));
            if ($value === $definition['default']) {
                continue;
            }

            $overrides[$definition['token']] = sprintf('#%06X', $value);
        }

        return $overrides;
    }

    private function VisualizationThemeText(string $key): string
    {
        return $this->TranslateHelperTextFromDirectory(__DIR__ . '/translations', 'VisualizationThemeConfigurationHelper', $key, self::VISUALIZATION_THEME_TRANSLATION_SOURCES[$key]);
    }
}
