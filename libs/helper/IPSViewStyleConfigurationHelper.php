<?php

declare(strict_types=1);

namespace Burki24\SymconModuleHelper;

use InvalidArgumentException;
use JsonException;
use stdClass;

require_once __DIR__ . '/IPSViewStyleHelper.php';
require_once __DIR__ . '/IPSViewControlThemeHelper.php';

/**
 * Extends the shared IPSView style configuration with optional native color overrides.
 *
 * Consumers keep using RegisterIPSViewStyleProperties(), IPSViewStyleFormItems() and
 * InsertIPSViewStyleFormItems(). The base style stays compact and portable while the
 * collapsed advanced section exposes all known native IPSView color fields grouped by family.
 * Disabled native overrides always inherit their current semantic base color.
 *
 * @version 1.2.0
 */
trait IPSViewStyleConfigurationHelper
{
    use IPSViewStyleHelper {
        RegisterIPSViewStyleProperties as private RegisterIPSViewBaseStyleProperties;
        IPSViewStyleFormItems as private IPSViewBaseStyleFormItems;
        IPSViewResolvedStyle as private IPSViewBaseResolvedStyle;
        IPSViewStageCustomStyle as private IPSViewBaseStageCustomStyle;
        IPSViewStyleCustomPropertyValues as private IPSViewBaseStyleCustomPropertyValues;
    }

    private const IPSVIEW_NATIVE_FORM_PANEL = 'IPSViewStyleNativeColorsPanel';
    /** Chart defaults apply only to the base series, preserving minimum and maximum roles. */
    private const IPSVIEW_DESIGN_CHART_FIELDS = ['ChartGraphFillColor', 'ChartGraphLineColor'];

    /** @var array<string,string> */
    private const IPSVIEW_NATIVE_OVERRIDE_PROPERTIES = [
        IPSViewControlThemeHelper::FAMILY_BASE        => 'IPSViewStyleNativeBaseColors',
        IPSViewControlThemeHelper::FAMILY_ASSOCIATION => 'IPSViewStyleNativeAssociationColors',
        IPSViewControlThemeHelper::FAMILY_TABS        => 'IPSViewStyleNativeTabColors',
        IPSViewControlThemeHelper::FAMILY_SWITCH      => 'IPSViewStyleNativeSwitchColors',
        IPSViewControlThemeHelper::FAMILY_SLIDER      => 'IPSViewStyleNativeSliderColors',
        IPSViewControlThemeHelper::FAMILY_PROGRESSBAR => 'IPSViewStyleNativeProgressbarColors',
        IPSViewControlThemeHelper::FAMILY_CIRCLE      => 'IPSViewStyleNativeCircleColors',
        IPSViewControlThemeHelper::FAMILY_FLOW        => 'IPSViewStyleNativeFlowColors',
        IPSViewControlThemeHelper::FAMILY_GAUGE       => 'IPSViewStyleNativeGaugeColors',
        IPSViewControlThemeHelper::FAMILY_SHADOW_GRID => 'IPSViewStyleNativeShadowGridColors',
        IPSViewControlThemeHelper::FAMILY_DIALOG      => 'IPSViewStyleNativeDialogColors',
        IPSViewControlThemeHelper::FAMILY_CHART       => 'IPSViewStyleNativeChartColors',
        IPSViewControlThemeHelper::FAMILY_SCHEDULE    => 'IPSViewStyleNativeScheduleColors',
        IPSViewControlThemeHelper::FAMILY_EVENT       => 'IPSViewStyleNativeEventColors',
        IPSViewControlThemeHelper::FAMILY_CALENDAR    => 'IPSViewStyleNativeCalendarColors'
    ];

    /** @var array<string,string> */
    private const IPSVIEW_NATIVE_FAMILY_LABELS = [
        IPSViewControlThemeHelper::FAMILY_BASE        => 'Base colors',
        IPSViewControlThemeHelper::FAMILY_ASSOCIATION => 'Associations',
        IPSViewControlThemeHelper::FAMILY_TABS        => 'Tabs',
        IPSViewControlThemeHelper::FAMILY_SWITCH      => 'Switches',
        IPSViewControlThemeHelper::FAMILY_SLIDER      => 'Sliders',
        IPSViewControlThemeHelper::FAMILY_PROGRESSBAR => 'Progress bars',
        IPSViewControlThemeHelper::FAMILY_CIRCLE      => 'Circle controls',
        IPSViewControlThemeHelper::FAMILY_FLOW        => 'Flow controls',
        IPSViewControlThemeHelper::FAMILY_GAUGE       => 'Gauges',
        IPSViewControlThemeHelper::FAMILY_SHADOW_GRID => 'Shadows and grid',
        IPSViewControlThemeHelper::FAMILY_DIALOG      => 'Dialogs',
        IPSViewControlThemeHelper::FAMILY_CHART       => 'Charts',
        IPSViewControlThemeHelper::FAMILY_SCHEDULE    => 'Schedules',
        IPSViewControlThemeHelper::FAMILY_EVENT       => 'Events',
        IPSViewControlThemeHelper::FAMILY_CALENDAR    => 'Calendar'
    ];

    /** @var array<string,string> */
    private const IPSVIEW_NATIVE_STYLE_FIELD_LABEL_KEYS = [
        'ViewBackground'            => 'color.view_background',
        'PageBackground'            => 'color.page_background',
        'LabelBackground'           => 'color.label_background',
        'ControlBackground'         => 'color.control_background',
        'ControlActiveBackground'   => 'color.control_active_background',
        'ControlInactiveBackground' => 'color.control_inactive_background',
        'Text'                      => 'color.text_primary',
        'TextActive'                => 'color.text_active',
        'TextInactive'              => 'color.text_inactive',
        'LabelText'                 => 'color.label_text',
        'Icon'                      => 'color.icon',
        'Border'                    => 'color.border',
        'Line'                      => 'color.line',
        'PopupBackground'           => 'color.popup_background',
        'PopupBorder'               => 'color.popup_border',
        'Accent'                    => 'color.accent',
        'Information'               => 'color.information',
        'Positive'                  => 'color.positive',
        'Warning'                   => 'color.warning',
        'Critical'                  => 'color.critical',
        'ShadowColor'               => 'color.shadow'
    ];

    /**
     * Stages the visible style fields and reveals native overrides only when offered.
     * @return void
     */
    public function IPSViewStageCustomStyle(): void
    {
        if ($this->IPSViewStyleSource() === self::IPSVIEW_STYLE_SOURCE_CUSTOM) {
            return;
        }

        $this->IPSViewBaseStageCustomStyle();
        if ($this->IPSViewStyleConfigurationFormFamilies() === []) {
            return;
        }
        $this->UpdateFormField('IPSViewStyleNativeActiveFields', 'visible', false);
        $this->UpdateFormField('IPSViewStyleNativeCustomFields', 'visible', true);
    }

    /**
     * Registers the shared semantic style properties and all 15 native override-list properties.
     *
     * Existing IPSViewStyleHelper property names remain unchanged so consumers can migrate without
     * rewriting their stored base-style configuration.
     *
     * @return void
     */
    protected function RegisterIPSViewStyleProperties(): void
    {
        $this->RegisterIPSViewBaseStyleProperties();

        foreach (self::IPSVIEW_NATIVE_OVERRIDE_PROPERTIES as $propertyName) {
            $this->RegisterPropertyString($propertyName, '[]');
        }
    }

    /**
     * Returns the shared style form with one collapsed advanced native-color section.
     *
     * @param string $colorWidth Width used for the shared color controls.
     *
     * @return array<int,array<string,mixed>>
     */
    protected function IPSViewStyleFormItems(string $colorWidth = '240px'): array
    {
        $items = $this->IPSViewBaseStyleFormItems($colorWidth);
        if ($this->IPSViewStyleConfigurationFormFamilies() === []) {
            return $items;
        }
        $style = $this->IPSViewResolvedStyle();
        $editable = $this->IPSViewStyleSource() === self::IPSVIEW_STYLE_SOURCE_CUSTOM;
        $familyItems = $editable ? $this->IPSViewStyleNativeFormFields($style, true) : [
            [
                'type'  => 'ColumnLayout',
                'name'  => 'IPSViewStyleNativeActiveFields',
                'items' => $this->IPSViewStyleNativeFormFields($style, false)
            ],
            [
                'type'    => 'ColumnLayout',
                'name'    => 'IPSViewStyleNativeCustomFields',
                'visible' => false,
                'items'   => $this->IPSViewStyleNativeFormFields($style, true)
            ]
        ];

        $items[] = [
            'type'     => 'ExpansionPanel',
            'name'     => self::IPSVIEW_NATIVE_FORM_PANEL,
            'caption'  => $this->IPSViewStyleConfigurationText(
                'section.native_colors',
                'Advanced IPSView colors'
            ),
            'expanded' => false,
            'items'    => $familyItems
        ];

        return $items;
    }

    /**
     * Resolves the shared style while preserving native IPSView View/Page semantics.
     *
     * Current IPSView documents may omit ColorView until the View color differs from
     * the IPSView default. In that case the View background is #404040; ColorPage
     * remains the independent page background and is never used as a View fallback.
     *
     * @param ?string $document Optional raw or base64-encoded IPSView document used instead of the selected media source.
     *
     * @return array<string,string|float>
     */
    protected function IPSViewResolvedStyle(?string $document = null): array
    {
        if ($this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_MEDIA) {
            return $this->IPSViewBaseResolvedStyle($document);
        }

        $document ??= $this->ReadIPSViewStyleMediaContent();
        $style = $this->IPSViewBaseResolvedStyle($document);
        $viewColor = $this->IPSViewStyleConfigurationMediaViewColor($document);
        if ($viewColor !== null) {
            $style['ViewBackground'] = $viewColor;
            $style['ViewBackgroundOpacity'] = $this->IPSViewStyleConfigurationColorAlpha($viewColor);
        }
        return $style;
    }

    /**
     * @param string|null $document Optional native media or style profile content.
     * @return array<string,mixed> Active source values for the editable form, including the native View color.
     */
    protected function IPSViewStyleCustomPropertyValues(?string $document = null): array
    {
        if ($this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_MEDIA) {
            return $this->IPSViewBaseStyleCustomPropertyValues($document);
        }

        $document ??= $this->ReadIPSViewStyleMediaContent();
        $values = $this->IPSViewBaseStyleCustomPropertyValues($document);
        $viewColor = $this->IPSViewStyleConfigurationMediaViewColor($document);
        if ($viewColor !== null) {
            $values['IPSViewStyleViewBackgroundColor'] = $this->IPSViewStyleConfigurationColorToInt($viewColor);
            $values['IPSViewStyleViewBackgroundOpacity'] = (int) round($this->IPSViewStyleConfigurationColorAlpha($viewColor) * 100);
        }

        return $values;
    }

    /**
     * Returns only enabled native color overrides of the active custom style.
     *
     * @return array<string,string> Native field => #RRGGBB.
     */
    protected function IPSViewStyleNativeColorOverrides(): array
    {
        if ($this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_CUSTOM) {
            return [];
        }

        $overrides = [];
        foreach (self::IPSVIEW_NATIVE_OVERRIDE_PROPERTIES as $family => $propertyName) {
            foreach ($this->IPSViewStyleNativeStoredRows($propertyName) as $row) {
                $field = isset($row['Field']) && is_string($row['Field']) ? trim($row['Field']) : '';
                if ($field === '' || !IPSViewControlThemeHelper::isKnownField($field)) {
                    continue;
                }

                $definition = IPSViewControlThemeHelper::definition($field);
                if (($definition['family'] ?? null) !== $family || !$this->IPSViewStyleNativeBoolean($row['Override'] ?? false)) {
                    continue;
                }

                $overrides[$field] = $this->IPSViewStyleConfigurationColorToHex($row['Color'] ?? null);
            }
        }

        return $overrides;
    }

    /**
     * Resolves the native theme. Explicit per-field overrides take priority over the optional chart design.
     *
     * @param ?string $document Optional raw or base64-encoded IPSView document used while resolving a media style.
     *
     * @return array<string,mixed>
     */
    protected function IPSViewStyleNativeTheme(?string $document = null): array
    {
        $style = $this->IPSViewResolvedStyle($document);
        $styleColors = [];

        foreach (IPSViewControlThemeHelper::requiredStyleFields() as $styleField) {
            $styleColors[$styleField] = $this->IPSViewStyleNativeSourceColor($style, $styleField);
        }

        $overrides = $this->IPSViewStyleNativeColorOverrides();
        if (isset($style['Chart'])) {
            $overrides += array_fill_keys(self::IPSVIEW_DESIGN_CHART_FIELDS, $style['Chart']);
        }
        return IPSViewControlThemeHelper::fromStyleColors($styleColors, $overrides);
    }

    /**
     * Applies the active shared native color theme to an IPSView document.
     *
     * @param stdClass $document      Decoded IPSView document that receives the native colors.
     * @param ?string  $styleDocument Optional raw or base64-encoded source document used to resolve the active style.
     * @param bool     $createMissing Whether native fields missing from the target document may be created.
     *
     * @return array{knownApplied:int,unknownApplied:int,namedColorsApplied:int}
     */
    protected function ApplyIPSViewStyleNativeTheme(
        stdClass $document,
        ?string $styleDocument = null,
        bool $createMissing = false
    ): array {
        return IPSViewControlThemeHelper::apply(
            $document,
            $this->IPSViewStyleNativeTheme($styleDocument),
            $createMissing
        );
    }

    /**
     * Returns the property name used for each native IPSView color family.
     *
     * @return array<string,string>
     */
    protected function IPSViewStyleNativeOverrideProperties(): array
    {
        return self::IPSVIEW_NATIVE_OVERRIDE_PROPERTIES;
    }

    /**
     * @param array<string,string|float> $style
     * @param bool $editable Whether the native fields are bound to properties.
     * @return list<array<string,mixed>>
     */
    private function IPSViewStyleNativeFormFields(array $style, bool $editable): array
    {
        $familyItems = [
            [
                'type'    => 'Label',
                'caption' => $this->IPSViewStyleConfigurationText(
                    'description.native_overrides',
                    'Optional native overrides are derived from the base colors above. Enable only the individual IPSView fields that should use a different color.'
                )
            ]
        ];

        foreach ($this->IPSViewStyleConfigurationFormFamilies() as $family => $fields) {
            $familyItems[] = [
                'type'     => 'ExpansionPanel',
                'name'     => ($editable ? 'IPSViewStyleNativeFamily_' : 'IPSViewStyleNativePreviewFamily_') . $family,
                'caption'  => $this->IPSViewStyleConfigurationText(
                    'family.' . $family,
                    self::IPSVIEW_NATIVE_FAMILY_LABELS[$family] ?? $family
                ),
                'expanded' => false,
                'items'    => [
                    $this->IPSViewStyleNativeFamilyList($family, $fields, $style, $editable)
                ]
            ];
        }

        return $familyItems;
    }

    /**
     * ColorPage is independent from ColorView even when the latter uses its default.
     * @param string $document Native IPSView media content.
     * @return string|null The View color, or null if the document cannot be decoded.
     */
    private function IPSViewStyleConfigurationMediaViewColor(string $document): ?string
    {
        $decoded = $this->IPSViewStyleConfigurationDecodeDocument($document);
        return $decoded === null ? null : ($this->IPSViewStyleConfigurationNativeColorToCSS($decoded['ColorView'] ?? null) ?? '#404040');
    }

    /**
     * Returns the native IPSView families exposed by this consumer's form.
     *
     * Consumers may implement IPSViewStyleNativeFamilyNames() and return a
     * list of supported family identifiers. The catalogue, storage and theme
     * transport remain complete so existing configurations stay lossless.
     *
     * @return array<string,list<string>>
     */
    private function IPSViewStyleConfigurationFormFamilies(): array
    {
        $families = IPSViewControlThemeHelper::families();
        if (!method_exists($this, 'IPSViewStyleNativeFamilyNames')) {
            return $families;
        }

        $selected = $this->IPSViewStyleNativeFamilyNames();
        if (!is_array($selected)) {
            return $families;
        }

        $filtered = [];
        foreach ($selected as $family) {
            if (is_string($family) && isset($families[$family])) {
                $filtered[$family] = $families[$family];
            }
        }

        return $filtered;
    }

    /**
     * Builds one read-only or editable native-color family list for the configuration form.
     *
     * @param string                    $family   Canonical native family identifier.
     * @param list<string>              $fields   Native IPSView fields belonging to the family.
     * @param array<string,string|float> $style    Fully resolved semantic style.
     * @param bool                      $editable Whether native overrides may be edited.
     *
     * @return array<string,mixed>
     */
    private function IPSViewStyleNativeFamilyList(
        string $family,
        array $fields,
        array $style,
        bool $editable
    ): array {
        $propertyName = self::IPSVIEW_NATIVE_OVERRIDE_PROPERTIES[$family] ?? null;
        if ($propertyName === null) {
            throw new InvalidArgumentException('Unsupported IPSView native color family: ' . $family);
        }

        $stored = [];
        if ($editable) {
            foreach ($this->IPSViewStyleNativeStoredRows($propertyName) as $row) {
                $field = isset($row['Field']) && is_string($row['Field']) ? trim($row['Field']) : '';
                if ($field !== '') {
                    $stored[$field] = $row;
                }
            }
        }

        $values = [];
        foreach ($fields as $field) {
            $definition = IPSViewControlThemeHelper::definition($field);
            if ($definition === null) {
                continue;
            }

            $styleField = isset($style['Chart']) && in_array($field, self::IPSVIEW_DESIGN_CHART_FIELDS, true)
                ? 'Chart' : $definition['styleField'];
            $baseColor = $this->IPSViewStyleConfigurationColorToInt(
                $this->IPSViewStyleNativeSourceColor($style, $styleField)
            );
            $row = $stored[$field] ?? [];
            $override = $editable && $this->IPSViewStyleNativeBoolean($row['Override'] ?? false);
            $color = $override
                ? $this->IPSViewStyleConfigurationColorToInt($row['Color'] ?? $baseColor)
                : $baseColor;

            $values[] = [
                'Override'    => $override,
                'Field'       => $field,
                'DerivedFrom' => $this->IPSViewStyleNativeStyleFieldCaption($styleField),
                'Color'       => $color
            ];
        }

        $overrideColumn = [
            'caption' => $this->IPSViewStyleConfigurationText('column.override', 'Override'),
            'name'    => 'Override',
            'width'   => '90px'
        ];
        $colorColumn = [
            'caption' => $this->IPSViewStyleConfigurationText('column.color', 'Color'),
            'name'    => 'Color',
            'width'   => '150px'
        ];
        if ($editable) {
            $overrideColumn['edit'] = ['type' => 'CheckBox'];
            $colorColumn['edit'] = [
                'type'             => 'SelectColor',
                'allowTransparent' => false
            ];
        }

        return [
            'type'        => 'List',
            'name'        => $editable ? $propertyName : 'IPSViewStyleNativePreview_' . $family,
            'caption'     => '',
            'rowCount'    => min(8, max(3, count($values))),
            'add'         => false,
            'delete'      => false,
            'changeOrder' => false,
            'values'      => $values,
            'columns'     => [
                $overrideColumn,
                [
                    'caption' => $this->IPSViewStyleConfigurationText('column.field', 'IPSView field'),
                    'name'    => 'Field',
                    'width'   => '280px'
                ],
                [
                    'caption' => $this->IPSViewStyleConfigurationText('column.derived_from', 'Derived from'),
                    'name'    => 'DerivedFrom',
                    'width'   => '220px'
                ],
                $colorColumn
            ]
        ];
    }

    /**
     * Reads and normalizes the stored override rows for one native family property.
     *
     * @param string $propertyName Symcon property that stores the family list as JSON.
     *
     * @return list<array<string,mixed>>
     */
    private function IPSViewStyleNativeStoredRows(string $propertyName): array
    {
        $json = trim($this->ReadPropertyString($propertyName));
        if ($json === '') {
            return [];
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_filter($decoded, 'is_array'));
    }

    /**
     * Resolves the semantic source color used to derive one native IPSView field.
     *
     * @param array<string,string|float> $style      Fully resolved semantic style.
     * @param string                     $styleField Semantic Style Profile field name.
     *
     * @return string Normalized #RRGGBB color.
     */
    private function IPSViewStyleNativeSourceColor(array $style, string $styleField): string
    {
        if (array_key_exists($styleField, $style)) {
            return $this->IPSViewStyleConfigurationColorToHex($style[$styleField]);
        }

        if ($styleField === 'ShadowColor' && is_string($style['Shadow'] ?? null)) {
            $shadow = trim($style['Shadow']);
            if (preg_match(
                '/(#[0-9A-Fa-f]{6}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(?:\s*,\s*[0-9.]+)?\s*\))\s*$/i',
                $shadow,
                $matches
            ) === 1) {
                return $this->IPSViewStyleConfigurationColorToHex($matches[1]);
            }
        }

        throw new InvalidArgumentException(
            'Resolved IPSView style is missing native source field ' . $styleField . '.'
        );
    }

    /**
     * Decodes a raw or base64-encoded IPSView JSON document.
     *
     * @param string $document Raw or base64-encoded document content.
     *
     * @return array<string,mixed>|null Decoded document or null when the input is invalid.
     */
    private function IPSViewStyleConfigurationDecodeDocument(string $document): ?array
    {
        $document = trim($document);
        if ($document === '') {
            return null;
        }

        $decoded = json_decode($document, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $raw = base64_decode($document, true);
        if ($raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Converts one native IPSView ARGB object into a CSS color.
     *
     * @param mixed $color Native IPSView color candidate.
     *
     * @return ?string #RRGGBB/rgba() color or null for invalid input.
     */
    private function IPSViewStyleConfigurationNativeColorToCSS(mixed $color): ?string
    {
        if (!is_array($color)) {
            return null;
        }
        foreach (['A', 'R', 'G', 'B'] as $channel) {
            if (!isset($color[$channel]) || !is_int($color[$channel])) {
                return null;
            }
            if ($color[$channel] < 0 || $color[$channel] > 255) {
                return null;
            }
        }

        if ($color['A'] >= 255) {
            return sprintf('#%02X%02X%02X', $color['R'], $color['G'], $color['B']);
        }

        return sprintf(
            'rgba(%d, %d, %d, %.3F)',
            $color['R'],
            $color['G'],
            $color['B'],
            $color['A'] / 255
        );
    }

    /**
     * Extracts a normalized alpha value from a CSS color.
     *
     * @param string $color CSS color string.
     *
     * @return float Alpha in the range 0.0..1.0.
     */
    private function IPSViewStyleConfigurationColorAlpha(string $color): float
    {
        if (preg_match('/^rgba\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*([0-9.]+)\s*\)$/i', $color, $matches) === 1) {
            return max(0.0, min(1.0, (float) $matches[1]));
        }

        return 1.0;
    }

    /**
     * Returns the localized caption for one semantic source field.
     *
     * @param string $styleField Semantic Style Profile field name.
     *
     * @return string Localized caption or the field name as fallback.
     */
    private function IPSViewStyleNativeStyleFieldCaption(string $styleField): string
    {
        if ($styleField === 'Chart') {
            return $this->IPSViewStyleConfigurationText('family.chart', 'Charts');
        }
        $key = self::IPSVIEW_NATIVE_STYLE_FIELD_LABEL_KEYS[$styleField] ?? null;
        if ($key === null) {
            return $styleField;
        }

        return $this->IPSViewStyleText($key);
    }

    /**
     * Resolves one helper-owned configuration translation.
     *
     * @param string $key      Stable translation key.
     * @param string $fallback English fallback text.
     *
     * @return string Localized helper text.
     */
    private function IPSViewStyleConfigurationText(string $key, string $fallback): string
    {
        return $this->TranslateHelperTextFromDirectory(
            __DIR__ . '/translations',
            'IPSViewStyleConfigurationHelper',
            $key,
            $fallback
        );
    }

    /**
     * Normalizes supported semantic or form colors to #RRGGBB.
     *
     * @param mixed $color Color value as integer, float or CSS string.
     *
     * @return string Normalized #RRGGBB value.
     */
    private function IPSViewStyleConfigurationColorToHex(mixed $color): string
    {
        if (is_int($color) || is_float($color)) {
            $value = max(0, min(0xFFFFFF, (int) $color));

            return sprintf('#%06X', $value);
        }
        if (!is_string($color)) {
            return '#000000';
        }

        $color = trim($color);
        if (preg_match('/^#?([0-9A-Fa-f]{6})$/', $color, $matches) === 1) {
            return '#' . strtoupper($matches[1]);
        }
        if (preg_match(
            '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})(?:\s*,\s*[0-9.]+)?\s*\)$/i',
            $color,
            $matches
        ) === 1) {
            return sprintf(
                '#%02X%02X%02X',
                max(0, min(255, (int) $matches[1])),
                max(0, min(255, (int) $matches[2])),
                max(0, min(255, (int) $matches[3]))
            );
        }

        return '#000000';
    }

    /**
     * Normalizes a supported color value to the integer representation used by SelectColor.
     *
     * @param mixed $color Color value as integer, float or CSS string.
     *
     * @return int RGB value in the range 0x000000..0xFFFFFF.
     */
    private function IPSViewStyleConfigurationColorToInt(mixed $color): int
    {
        return hexdec(substr($this->IPSViewStyleConfigurationColorToHex($color), 1));
    }

    /**
     * Normalizes form/list values to a boolean override flag.
     *
     * @param mixed $value Value returned by the Symcon configuration form.
     *
     * @return bool Normalized boolean value.
     */
    private function IPSViewStyleNativeBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value !== 0;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
        }

        return false;
    }
}
