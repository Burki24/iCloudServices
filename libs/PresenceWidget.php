<?php

declare(strict_types=1);

namespace ICloudServices;

use Burki24\SymconModuleHelper\SVGPreviewHelper;
use Throwable;

if (!class_exists(SVGPreviewHelper::class, false)) {
    require_once __DIR__ . '/helper/SVGPreviewHelper.php';
}

require_once __DIR__ . '/helper/IPSViewHTMLPageHelper.php';
require_once __DIR__ . '/helper/VisualizationAssetHelper.php';
require_once __DIR__ . '/helper/VisualizationThemeConfigurationHelper.php';
require_once __DIR__ . '/helper/IPSViewStyleConfigurationHelper.php';
require_once __DIR__ . '/helper/ResponsiveVisualizationHelper.php';
require_once __DIR__ . '/helper/HttpResponseHelper.php';
require_once __DIR__ . '/helper/RasterImageHelper.php';
require_once __DIR__ . '/IPSViewFrame.php';
require_once __DIR__ . '/DesignerColorGuide.php';

/**
 * ICloudServices presence widget layout, images and cached IPSView output.
 * Uses the existing shared theme, style, HTTP, interaction and layout helpers.
 * Remains local until used by at least two different libraries.
 */
trait PresenceWidget
{
    use IPSViewFrame;
    use DesignerColorGuide;
    use \Burki24\SymconModuleHelper\RasterImageHelper;

    // Property suffix => design key, default, minimum, maximum (CSS pixels).
    private const PRESENCE_PICTURE_FIELDS = [
        'Size'      => ['pictureSize', 96, 24, 256],
        'RingWidth' => ['ringWidth', 3, 1, 10],
        'Spacing'   => ['spacing', 10, 0, 50]
    ];

    private const PRESENCE_WIDGET_TEXT = [
        'tile'                 => 'Tile designer', 'ipsview' => 'IPSView designer', 'layout' => 'Layout and content',
        'picturesOnly'         => 'Pictures only',
        'compactPictures'      => 'WidgetCompact: pictures only',
        'autoSize'             => 'Automatically fit pictures',
        'picturesSize'         => 'Manual picture size including ring in pixels',
        'picturesRingWidth'    => 'Ring width in pixels',
        'picturesSpacing'      => 'Gap between pictures in pixels',
        'fitHint'              => 'Automatic sizing fits all pictures into the available space at 24 to 256 pixels. Turn it off to use the manual size.',
        'compactHint'          => 'For pictures only, use the Presence WidgetCompact for IPSView variable. The full widget keeps its text.',
        'variant'              => 'Widget variant',
        'variantsHint'         => 'IPSView provides Widget and WidgetCompact as separate HTML variables. WidgetCompact shows pictures with names and zones or just pictures with status rings.',
        'colors'               => 'Colors', 'style' => 'Colors and typography', 'font' => 'Font size in pixels',
        'summary'              => 'Show overall presence',
        'photos'               => 'Show device pictures', 'details' => 'Show details', 'size' => 'Picture size in pixels',
        'radius'               => 'Corner radius in pixels', 'spacing' => 'Spacing in pixels',
        'url'                  => 'Symcon server URL for IPSView (optional)',
        'urlHint'              => 'Normally the server address is detected automatically. Only enter an HTTP(S) origin without a path if the client cannot provide it.',
        'connection'           => 'Live updates unavailable. Retrying...', 'empty' => 'No devices selected.',
        'loader'               => 'Unable to open the IPSView widget. Check the server URL and apply the instance configuration.',
        'imageSizeError'       => 'Picture exceeds the 10 MiB upload limit. Choose a smaller file.',
        'imageFormatError'     => 'Invalid picture. Choose a PNG, JPEG, GIF or WebP file; this picture will not be displayed.',
        'imageDimensionsError' => 'Picture exceeds 8192 pixels per side or 16 million pixels. Choose a smaller image.',
        'imageUnavailable'     => 'Automatic picture preparation requires PHP GD on the Symcon server.',
        'imageConversionError' => 'The picture could not be prepared. Choose another image.',
        'imageHint'            => 'Optional PNG, JPEG, GIF or WebP pictures: choose a Symcon medium or a local file. Uploads up to 10 MiB and 16 million pixels are automatically reduced to at most 512 pixels per side and 128 KiB. Images are not enlarged. Invalid pictures use initials.'
    ];

    /** Call from Create(); volatile hook registration must survive output toggles. */
    protected function RegisterStatusWidget(): void
    {
        $this->RegisterIPSViewHTMLPageProperties();
        $this->RegisterVisualizationThemeProperties();
        $this->RegisterIPSViewStyleProperties();
        $this->RegisterPropertyString('IPSViewServerURL', '');
        $this->RegisterPropertyBoolean('IPSViewCompactPicturesOnly', false);
        $this->RegisterPropertyString('TileWidgetVariant', 'Widget');
        foreach (['Tile', 'IPSView'] as $prefix) {
            $this->RegisterPropertyBoolean($prefix . 'WidgetShowSummary', true);
            $this->RegisterPropertyBoolean($prefix . 'WidgetPhotos', true);
            $this->RegisterPropertyBoolean($prefix . 'WidgetDetails', true);
            $this->RegisterPropertyInteger($prefix . 'WidgetPictureSize', 48);
            $this->RegisterPropertyInteger($prefix . 'WidgetRadius', 12);
            $this->RegisterPropertyInteger($prefix . 'WidgetSpacing', 10);
            $this->RegisterPropertyBoolean($prefix . 'PicturesAutoSize', true);
            foreach (self::PRESENCE_PICTURE_FIELDS as $suffix => [, $default]) {
                $this->RegisterPropertyInteger($prefix . 'Pictures' . $suffix, $default);
            }
        }
        $this->RegisterPropertyInteger('TileWidgetFontSize', 14);
        $this->RegisterAttributeString('StatusWidgetState', '{}');
        $this->RegisterAttributeString('StatusWidgetPictures', '{}');
        $this->RegisterAttributeString('StatusWidgetToken', '');
        $this->RegisterAttributeInteger('StatusWidgetConnection', 0);
        $this->SetVisualizationType(1);
        $this->EnsureVisualizationHook($this->StatusWidgetHookName());
    }

    /** Call from ApplyChanges before publishing data; never changes domain state. */
    protected function ConfigureStatusWidget(string $ident, string $caption): void
    {
        $this->EnsureVisualizationHook($this->StatusWidgetHookName());
        $this->WriteAttributeString('StatusWidgetPictures', '{}');
        $this->SetVisualizationType(1);
        $this->RegisterIPSViewStyleMediaMessages();
        $this->MaintainIPSViewHTMLVariable($ident, $caption, 2000, '', false);
        $this->MaintainIPSViewHTMLVariable('IPSViewPresenceCompact', $this->Translate('Presence WidgetCompact for IPSView'), 2001, '', false);
        $connection = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if (!$this->IsVisualizationHookAvailable() || !$this->IsIPSViewHTMLPageEnabled() || !$this->StatusWidgetServerURLValid()) {
            $this->WriteAttributeString('StatusWidgetToken', '');
        } elseif ($this->ReadAttributeString('StatusWidgetToken') === '' || $connection !== $this->ReadAttributeInteger('StatusWidgetConnection')) {
            $this->WriteAttributeString('StatusWidgetToken', bin2hex(random_bytes(32)));
        }
        $this->WriteAttributeInteger('StatusWidgetConnection', $connection);
    }

    /** @return list<string> The tile has no separate critical status. */
    protected function VisualizationThemeFormColorRoles(): array
    {
        return ['Text', 'Heading', 'Subheading', 'Background', 'Accent', 'Information', 'Success', 'Warning'];
    }

    /** @return list<string> Colors used by the presence widgets. */
    protected function IPSViewStyleFormColorRoles(): array
    {
        return [
            'ViewBackground', 'ControlBackground', 'ControlActiveBackground', 'Text',
            'LabelText', 'TextInactive', 'Border', 'Accent', 'Information', 'Positive', 'Warning', 'Shadow'
        ];
    }

    /** This widget renders semantic HTML rather than native controls. */
    protected function IPSViewStyleNativeFamilyNames(): array
    {
        return [];
    }

    /** Create both designers with independent layout and picture settings. */
    protected function StatusWidgetForm(array $form): array
    {
        foreach (['Tile', 'IPSView'] as $prefix) {
            $items = $prefix === 'IPSView' ? array_merge($this->VisualizationHookFormItems(), $this->IPSViewHTMLPageFormItems()) : [];
            if ($prefix === 'IPSView') {
                $items[] = ['type' => 'ValidationTextBox', 'name' => 'IPSViewServerURL', 'caption' => $this->StatusWidgetText('url')];
                $items[] = ['type' => 'Label', 'caption' => $this->StatusWidgetText('urlHint')];
            }
            $ipsView = $prefix === 'IPSView';
            $style = $ipsView ? $this->IPSViewStyleFormItems() : $this->VisualizationThemeFormItems();
            $typography = [];
            $layout = [];
            if ($prefix === 'Tile') {
                $layout[] = ['type' => 'Select', 'name' => 'TileWidgetVariant', 'caption' => $this->StatusWidgetText('variant'),
                    'options'       => [['caption' => 'Widget', 'value' => 'Widget'], ['caption' => 'WidgetCompact', 'value' => 'WidgetCompact'], ['caption' => $this->StatusWidgetText('picturesOnly'), 'value' => 'WidgetPictures']]];
                $typography[] = ['type' => 'NumberSpinner', 'name' => 'TileWidgetFontSize', 'caption' => $this->StatusWidgetText('font'), 'minimum' => 10, 'maximum' => 28];
            } else {
                $layout[] = ['type' => 'CheckBox', 'name' => 'IPSViewCompactPicturesOnly', 'caption' => $this->StatusWidgetText('compactPictures')];
                $layout[] = ['type' => 'Label', 'caption' => $this->StatusWidgetText('compactHint')];
            }
            foreach (['ShowSummary' => 'summary', 'Photos' => 'photos', 'Details' => 'details'] as $property => $key) {
                $layout[] = ['type' => 'CheckBox', 'name' => $prefix . 'Widget' . $property, 'caption' => $this->StatusWidgetText($key)];
            }
            foreach (['PictureSize' => ['size', 24, 96], 'Radius' => ['radius', 0, 32], 'Spacing' => ['spacing', 4, 24]] as $property => [$key, $min, $max]) {
                $layout[] = ['type' => 'NumberSpinner', 'name' => $prefix . 'Widget' . $property, 'caption' => $this->StatusWidgetText($key), 'minimum' => $min, 'maximum' => $max];
            }
            $pictures = [
                ['type' => 'CheckBox', 'name' => $prefix . 'PicturesAutoSize', 'caption' => $this->StatusWidgetText('autoSize')],
                ['type' => 'Label', 'caption' => $this->StatusWidgetText('fitHint')]
            ];
            foreach (self::PRESENCE_PICTURE_FIELDS as $suffix => [, , $min, $max]) {
                $pictures[] = ['type' => 'NumberSpinner', 'name' => $prefix . 'Pictures' . $suffix, 'caption' => $this->StatusWidgetText('pictures' . $suffix), 'minimum' => $min, 'maximum' => $max];
            }
            $form['elements'][] = $this->VisualizationDesignerPanel(
                $ipsView,
                $this->StatusWidgetText(strtolower($prefix)),
                $style,
                $this->WithToolkitLegend($ipsView ? $this->StatusWidgetColorGuide() : $this->StatusWidgetTileColorGuide($style), $ipsView, [
                    'info'    => 'Absent members',
                    'ok'      => 'Present members',
                    'neutral' => 'Empty member list',
                    'error'   => 'Connection failure',
                    'warning' => 'Unknown presence',
                    'violet'  => 'Selected member outline'
                ]),
                output: $items,
                typography: $typography,
                layout: $layout,
                sections: [['type' => 'ExpansionPanel', 'caption' => $this->StatusWidgetText('picturesOnly'), 'items' => $pictures]]
            );
        }
        $form['elements'][] = ['type' => 'Label', 'caption' => $this->StatusWidgetText('imageHint')];
        $form['elements'][] = ['type' => 'Label', 'caption' => $this->StatusWidgetText('variantsHint')];
        return $form;
    }

    /** Publishes a read-only model. IPSView polls the cache; its HTML variable stays stable. */
    protected function PublishStatusWidget(array $state): void
    {
        $this->WriteAttributeString('StatusWidgetState', $this->EncodeVisualizationHTMLJSON($state));
        $this->UpdateVisualizationValue($this->EncodeVisualizationHTMLJSON($this->StatusWidgetBootstrap(false, $this->ReadPropertyString('TileWidgetVariant') === 'WidgetCompact')));
    }

    /** Compact HTML document, with no navigation or dashboard shell. */
    protected function RenderStatusWidget(bool $ipsView, bool $compact = false): string
    {
        if (!$ipsView) {
            return $this->RenderStatusWidgetPage(false, false, $compact);
        }
        if (!$this->IsVisualizationHookAvailable()) {
            return $this->VisualizationHookUnavailableHTML();
        }
        return $this->RenderIPSViewFrame([
            'url'   => $this->StatusWidgetServerURLValid() ? $this->ReadPropertyString('IPSViewServerURL') . '/hook/' . $this->StatusWidgetHookName() . ($compact ? '/compact/page' : '/page') : '',
            'token' => $this->ReadAttributeString('StatusWidgetToken'),
            'title' => $this->Translate('Overall presence'),
            'error' => $this->StatusWidgetText('loader')
        ]);
    }

    /** Safe inline image, no remote requests, file paths, SVG or arbitrary media content. */
    protected function StatusWidgetImage(int $mediaID): string
    {
        try {
            if ($mediaID <= 0 || !IPS_MediaExists($mediaID)) {
                return '';
            }
            $media = IPS_GetMedia($mediaID);
            if ($media['MediaType'] !== 1 || !$media['MediaIsAvailable'] || $media['MediaSize'] > 131072) {
                return '';
            }
            return $this->StatusWidgetUpload(IPS_GetMediaContent($mediaID));
        } catch (Throwable) {
            return '';
        }
    }

    /** SelectFile supplies Base64 bytes, never a client or server filesystem path. */
    protected function StatusWidgetUpload(string $content): string
    {
        return $this->InspectStatusWidgetUpload($content)['image'];
    }

    /** Same validation for the unsaved console draft and rendered images. */
    protected function StatusWidgetUploadIssue(string $content): string
    {
        return $this->InspectStatusWidgetUpload($content)['issue'];
    }

    /** Serves only the cached model, never runs a domain action or an external request. */
    protected function ProcessHookData(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Headers: X-Status-Widget-Token');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $path = '/hook/' . $this->StatusWidgetHookName();
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $compact = in_array($uri, [$path . '/compact', $path . '/compact/page'], true);
        $page = in_array($uri, [$path . '/page', $path . '/compact/page'], true);
        if (($uri !== $path && $uri !== $path . '/compact' && !$page) || !$this->IsIPSViewHTMLPageEnabled()
            || !$this->StatusWidgetServerURLValid() || $this->ReadAttributeInteger('StatusWidgetConnection') !== IPS_GetInstance($this->InstanceID)['ConnectionID']) {
            $this->SendPlainTextResponse(404, 'Not available.');
            return;
        }
        if ($page) {
            if ($method !== 'GET') {
                $this->SendPlainTextResponse(405, 'Method not allowed.');
                return;
            }
            header('Referrer-Policy: no-referrer');
            $this->SendResponse(200, 'text/html', $this->RenderStatusWidgetPage(true, true, $compact));
            return;
        }
        if ($method === 'OPTIONS') {
            $this->SendPlainTextResponse(204, '');
            return;
        }
        if ($method !== 'POST') {
            $this->SendPlainTextResponse(405, 'Method not allowed.');
            return;
        }
        $token = $this->ReadAttributeString('StatusWidgetToken');
        $provided = $_SERVER['HTTP_X_STATUS_WIDGET_TOKEN'] ?? '';
        if ($token === '' || !is_string($provided) || !hash_equals($token, $provided)) {
            $this->SendPlainTextResponse(403, 'Access denied.');
            return;
        }
        $payload = $this->StatusWidgetBootstrap(true, $compact);
        $payload['options']['themeCSS'] .= $this->VisuToolkitStatusCSS(true);
        $this->SendResponse(200, 'application/json', $this->EncodeVisualizationHTMLJSON($payload));
    }

    protected function StatusWidgetText(string $key): string
    {
        return $this->Translate(self::PRESENCE_WIDGET_TEXT[$key]);
    }

    /**
     * Draw the tile guide from the actual localized selectors. The example uses
     * artificial initials and positions only, even when devices are configured.
     *
     * @param list<array<string,mixed>> $style
     * @return array<string,mixed>
     */
    private function StatusWidgetTileColorGuide(array $style): array
    {
        $labels = [];
        foreach ($style as $row) {
            foreach ($row['items'] ?? [] as $field) {
                $labels[$field['name']] = $field['caption'];
            }
        }
        $roles = [
            'Background'  => [32, 24, 'Background around the cards and behind the summary.'],
            'Text'        => [327, 143, 'Base text color. Card surfaces and borders are derived from it.'],
            'Heading'     => [183, 125, 'Summary heading, device names and initials.'],
            'Subheading'  => [208, 155, 'Counts, distances and stay durations.'],
            'Accent'      => [330, 201, 'Selected card outline and tinted background.'],
            'Information' => [94, 245, 'Absent devices use this color for the picture ring, zone text and left stripe.'],
            'Success'     => [94, 151, 'Present devices use this color for the picture ring, zone text and left stripe. The header uses a 13% status tint.'],
            'Warning'     => [94, 339, 'Unknown status uses this color for the picture ring, status text and left stripe. Connection warnings also use it.']
        ];
        $hint = $this->Translate('Schematic tile with example colors. The picture-only view uses status rings instead of text and stripes.');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="760" height="390" viewBox="0 0 760 390">'
            . '<title>' . SVGPreviewHelper::escape($hint) . '</title>'
            . '<rect width="760" height="390" fill="#ffffff"/><rect x="14" y="12" width="360" height="366" rx="14" fill="#f3f6fa"/>'
            . '<rect x="32" y="38" width="324" height="49" rx="8" fill="#d7efe5"/>'
            . '<path d="M50 54h109M50 69h72" stroke="#30455b" stroke-width="6"/>'
            . '<text x="298" y="70" font-family="sans-serif" font-size="21" fill="#166246">1/3</text>';
        foreach (['#21815d', '#2c73ab', '#aa650c'] as $index => $color) {
            $fill = $index === 1 ? '#dceafa' : '#e5eaf0';
            $stroke = $index === 1 ? '#6453bc' : '#cbd3dd';
            $svg .= '<g transform="translate(32 ' . (107 + 94 * $index) . ')">'
                . '<rect width="324" height="68" rx="9" fill="' . $fill . '" stroke="' . $stroke . '" stroke-width="3"/>'
                . '<path d="M3 9v50M80 35h72" stroke="' . $color . '" stroke-width="5"/>'
                . '<circle cx="40" cy="34" r="23" fill="#fff" stroke="' . $color . '" stroke-width="4"/>'
                . '<text x="40" y="40" font-family="sans-serif" font-size="16" text-anchor="middle" fill="#30455b">' . ['AB', 'CD', 'EF'][$index] . '</text>'
                . '<path d="M80 18h108" stroke="#30455b" stroke-width="7"/><path d="M80 48h125" stroke="#758295" stroke-width="4"/></g>';
        }
        $legend = [];
        foreach ($roles as $role => [$x, $y, $description]) {
            $number = count($legend) + 1;
            $caption = $labels['VisualizationTheme' . $role . 'Color'];
            $svg .= '<circle cx="' . $x . '" cy="' . $y . '" r="12" fill="#18354b" stroke="white" stroke-width="2"/>'
                . '<text x="' . $x . '" y="' . ($y + 5) . '" text-anchor="middle" fill="#fff" font-size="14">' . $number . '</text>'
                . '<text x="390" y="' . (43 + 43 * count($legend)) . '" font-family="sans-serif" font-size="16" fill="#18354b">'
                . $number . ' · ' . SVGPreviewHelper::escape($caption) . '</text>';
            $legend[] = ['type' => 'Label', 'caption' => $number . ' · ' . $caption . ' — ' . $this->Translate($description)];
        }
        return ['type' => 'ExpansionPanel', 'items' => [
            ['type' => 'Label', 'caption' => $hint],
            ['type' => 'Image', 'name' => 'PresenceTileColorGuide', 'width' => '100%', 'image' => SVGPreviewHelper::dataUri($svg . '</svg>')],
            ...$legend
        ]];
    }

    /** Module-specific guide, encoded at build time with the central SVGPreviewHelper. */
    private function StatusWidgetColorGuide(): array
    {
        $roles = [
            'ViewBackground'          => 'Widget background behind the header and device cards.',
            'ControlBackground'       => 'Background of an unselected device card.',
            'LabelText'               => 'Device names, heading and avatar initials.',
            'TextInactive'            => 'Distance, stay duration, diagnostic text and summary counts in Widget.',
            'Positive'                => 'Present devices use this color for the picture ring, zone text and left stripe. The header uses a 13% status tint.',
            'Information'             => 'Absent devices use this color for the picture ring, zone text and left stripe.',
            'Warning'                 => 'Unknown status uses this color for the picture ring, status text and left stripe. Connection warnings also use it.',
            'Border'                  => 'Device card border; visible when border width is greater than zero.',
            'Accent'                  => 'Outline of the selected device card.',
            'AccentSoft'              => 'Selected card background, derived from Accent with 18% opacity.',
            'ControlActiveBackground' => 'Avatar background behind initials or transparent pictures.',
            'ShadowColor'             => 'Card shadow, depending on the configured shadow settings.'
        ];
        $labels = [
            'ViewBackground'          => ['color.view_background', 'View background'],
            'ControlBackground'       => ['color.control_background', 'Control background'],
            'LabelText'               => ['color.label_text', 'Label text'],
            'TextInactive'            => ['color.text_inactive', 'Inactive text'],
            'Positive'                => ['color.positive', 'Positive status'],
            'Information'             => ['color.information', 'Information color'],
            'Warning'                 => ['color.warning', 'Warning status'],
            'Border'                  => ['color.border', 'Border color'],
            'Accent'                  => ['color.accent', 'Accent color'],
            'AccentSoft'              => ['', 'Selection background derived from Accent color'],
            'ControlActiveBackground' => ['color.control_active_background', 'Active control background'],
            'ShadowColor'             => ['color.shadow', 'Shadow color']
        ];
        return $this->BuildDesignerColorGuide(
            'PresenceIPSViewColorGuide',
            'Color guide: Widget and WidgetCompact',
            'Schematic example colors. The numbered assignments apply to Widget, WidgetCompact and all light/dark styles; this image does not preview unsaved color changes.',
            'color-guide',
            $roles,
            $labels,
            ['Text is the base fallback; device names use LabelText and details use TextInactive. Popup, chart and Critical colors are not used by these widgets.']
        );
    }

    private function InspectStatusWidgetUpload(string $content): array
    {
        $key = hash('sha256', $content);
        $cache = json_decode($this->ReadAttributeString('StatusWidgetPictures'), true);
        $cache = is_array($cache) ? $cache : [];
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $result = $this->PrepareRasterImage($content);
        $issues = ['input_size' => 'imageSizeError', 'format' => 'imageFormatError', 'pixels' => 'imageDimensionsError',
            'unavailable'       => 'imageUnavailable', 'conversion' => 'imageConversionError'];
        $value = ['image' => $result['content'] === '' ? '' : 'data:' . $result['mime'] . ';base64,' . $result['content'],
            'issue'       => $result['error'] === '' ? '' : self::PRESENCE_WIDGET_TEXT[$issues[$result['error']]]];
        // Bounded to the maximum number of configured devices. Only compact
        // results and input fingerprints persist, never another original photo.
        if (count($cache) >= 64) {
            array_shift($cache);
        }
        if ($result['error'] !== 'unavailable') {
            $cache[$key] = $value;
            $this->WriteAttributeString('StatusWidgetPictures', json_encode($cache, JSON_THROW_ON_ERROR));
        }
        return $value;
    }

    /** The unauthenticated HTTP shell must never contain device data or its access token. */
    private function RenderStatusWidgetPage(bool $ipsView, bool $publicShell = false, bool $compact = false): string
    {
        $bootstrap = $this->StatusWidgetBootstrap($ipsView, $compact);
        if ($publicShell) {
            $bootstrap['state'] = ['title' => $this->Translate('Overall presence'), 'summary' => [], 'members' => []];
        }
        return $this->RenderVisualizationHTMLPage($ipsView, [
            'title'              => (string) ($bootstrap['state']['title'] ?? ''), 'state' => $bootstrap['state'],
            'options'            => $bootstrap['options'],
            'visualizationTheme' => $this->VisualizationThemeCSS(),
            'ipsViewStyle'       => $this->VisualizationBaseThemeCSS() . $this->IPSViewStyleCSSVariables(':root'),
            'rootFontSize'       => $bootstrap['options']['design']['fontSize'],
            'replacements'       => ['{{RESPONSIVE_CSS}}' => $this->ResponsiveVisualizationCSS('#status-widget', 'status-widget', true),
                '{{HTTP_ORIGIN_SCRIPT}}'                  => $this->VisualizationHTTPOriginScript()]
        ]);
    }

    private function StatusWidgetHookName(): string
    {
        return 'SymconStatusWidget' . $this->InstanceID;
    }

    private function StatusWidgetServerURLValid(): bool
    {
        $url = $this->ReadPropertyString('IPSViewServerURL');
        if ($url === '') {
            return true;
        }
        $parts = parse_url($url);
        return is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment'])
            && ($parts['path'] ?? '') === '' && !preg_match('/[\x00-\x20\x7f]/', $url);
    }

    private function StatusWidgetBootstrap(bool $ipsView, bool $compact = false): array
    {
        $prefix = $ipsView ? 'IPSView' : 'Tile';
        $design = [
            'showSummary' => $this->ReadPropertyBoolean($prefix . 'WidgetShowSummary'),
            'photos'      => $this->ReadPropertyBoolean($prefix . 'WidgetPhotos'),
            'details'     => $this->ReadPropertyBoolean($prefix . 'WidgetDetails')
        ];
        foreach (['PictureSize' => [24, 96], 'Radius' => [0, 32], 'Spacing' => [4, 24]] as $name => [$min, $max]) {
            $design[lcfirst($name)] = max($min, min($max, $this->ReadPropertyInteger($prefix . 'Widget' . $name)));
        }
        $design['fontSize'] = $ipsView ? $this->IPSViewStyleRootFontSize() : max(10, min(28, $this->ReadPropertyInteger('TileWidgetFontSize'))) . 'px';
        $picturesOnly = $ipsView ? $compact && $this->ReadPropertyBoolean('IPSViewCompactPicturesOnly') : $this->ReadPropertyString('TileWidgetVariant') === 'WidgetPictures';
        if ($picturesOnly) {
            $design['showSummary'] = false;
            $design['photos'] = true;
            $design['details'] = false;
            $design['autoSize'] = $this->ReadPropertyBoolean($prefix . 'PicturesAutoSize');
            foreach (self::PRESENCE_PICTURE_FIELDS as $suffix => [$key, , $min, $max]) {
                $design[$key] = max($min, min($max, $this->ReadPropertyInteger($prefix . 'Pictures' . $suffix)));
            }
        } elseif ($compact) {
            $design['pictureSize'] = min(36, $design['pictureSize']);
            $design['spacing'] = min(8, $design['spacing']);
        }
        $state = json_decode($this->ReadAttributeString('StatusWidgetState'), true, 512, JSON_THROW_ON_ERROR);
        if ($picturesOnly) {
            $pictures = [];
            foreach ($state['members'] ?? [] as $member) {
                $pictures[] = array_intersect_key($member, array_flip(['id', 'image', 'tone', 'presenceLabel']));
            }
            $state = ['members' => $pictures];
        } elseif ($compact) {
            $state['summary']['detail'] = '';
            foreach ($state['members'] ?? [] as $index => $member) {
                $state['members'][$index] = array_replace($member, ['status' => $member['zone'] ?? '', 'detail' => '', 'detailLines' => [], 'reason' => '']);
            }
        }
        return ['state' => $state,
            'options'   => array_merge($this->ResponsiveVisualizationLayoutOptions(!$ipsView), ['design' => $design, 'variant' => $picturesOnly ? 'WidgetPictures' : ($compact ? 'WidgetCompact' : 'Widget'),
                'themeCSS'                                                                               => $ipsView ? $this->VisualizationBaseThemeCSS() . $this->IPSViewStyleCSSVariables(':root') : $this->VisualizationThemeCSS(),
                'connectionError'                                                                        => $this->StatusWidgetText('connection'), 'empty' => $this->StatusWidgetText('empty'),
                'transport'                                                                              => $ipsView ? ['url' => '/hook/' . $this->StatusWidgetHookName() . ($compact ? '/compact' : ''), 'token' => '', 'fragmentToken' => true] : null])];
    }
}
