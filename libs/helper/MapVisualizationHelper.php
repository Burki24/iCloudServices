<?php

declare(strict_types=1);

namespace Burki24\SymconModuleHelper;

require_once __DIR__ . '/HelperTranslationHelper.php';
if (!class_exists(SVGPreviewHelper::class, false)) {
    require_once __DIR__ . '/SVGPreviewHelper.php';
}

if (!trait_exists(MapVisualizationHelper::class, false)) {
    /**
     * Shared Leaflet presentation and map designer components.
     * Consumers own their persisted property names, defaults and profile inheritance.
     *
     * @version 1.0.0
     */
    trait MapVisualizationHelper
    {
        use HelperTranslationHelper;

        private const MAP_VISUALIZATION_TRANSLATION_SOURCES = [
            'font'     => 'Font size in pixels',
            'radius'   => 'Marker radius in pixels',
            'diameter' => 'Marker diameter in pixels',
            'border'   => 'Dashed border for last known positions',
            'off'      => 'Off',
            'custom'   => 'Only for individual marker colors',
            'all'      => 'For all last known positions',
            'unused'   => 'Additional shared style colors without an assigned element in this view',
            'palette'  => 'The light and dark palettes color the corresponding visible vector layers when custom map colors are enabled.'
        ];

        private const MARKER_SIZE_LIMITS = ['radius' => [4, 48], 'diameter' => [18, 96]];
        private const FONT_SIZE_LIMITS = [10, 28];
        private const BORDER_MODES = ['off', 'custom', 'all'];

        /**
         * Append the shared style and script after the optional basemap bootstrap.
         * Load Leaflet before this bundle and the consumer application afterwards.
         *
         * @param array{css:string,script:string}|array{} $base Optional OpenFreeMapAssets result.
         * @return array{css:string,script:string}
         */
        protected function MapVisualizationAssets(array $base = []): array
        {
            $load = static function (string $file): string
            {
                $content = file_get_contents(__DIR__ . '/maps/' . $file);
                if ($content === false || $content === '') {
                    throw new \RuntimeException('Required map visualization asset unavailable.');
                }
                return $content;
            };
            return [
                'css'    => ($base['css'] ?? '') . "\n" . $load('markers.css') . "\n" . $load('controls.css'),
                'script' => ($base['script'] ?? '') . "\n;" . $load('markers.js') . "\n;" . $load('controls.js')
            ];
        }

        /** Build the numeric pixel field for an output with its own map font. */
        protected function MapFontSizeField(string $prefix): array
        {
            [$minimum, $maximum] = self::FONT_SIZE_LIMITS;
            return ['type' => 'NumberSpinner', 'name' => $prefix . 'FontSize', 'caption' => $this->MapDesignerText('font'),
                'minimum'  => $minimum, 'maximum' => $maximum];
        }

        /** Clamp an independent font size, leaving inherited typography to the host. */
        protected function MapFontSize(int $size): int
        {
            [$minimum, $maximum] = self::FONT_SIZE_LIMITS;
            return max($minimum, min($maximum, $size));
        }

        /** Expose the stored unit without changing the property name or editing limits. */
        protected function MapMarkerSizeField(string $prefix, bool $radius = false): array
        {
            $unit = $radius ? 'radius' : 'diameter';
            [$minimum, $maximum] = self::MARKER_SIZE_LIMITS[$unit];
            return ['type' => 'NumberSpinner', 'name' => $prefix . 'MarkerSize', 'caption' => $this->MapDesignerText($unit),
                'minimum'  => $minimum, 'maximum' => $maximum];
        }

        /** Convert a stored radius or diameter to a CSS pixel diameter exactly once. */
        protected function MapMarkerDiameter(int $size, bool $radius = false): int
        {
            [$minimum, $maximum] = self::MARKER_SIZE_LIMITS[$radius ? 'radius' : 'diameter'];
            return max($minimum, min($maximum, $size)) * ($radius ? 2 : 1);
        }

        /** Resolve numeric or named modes, with the old boolean retained for unset string modes. */
        protected function MapBorderMode(int|string $mode, bool $legacyOutline = false): string
        {
            if (is_int($mode)) {
                return self::BORDER_MODES[max(0, min(2, $mode))];
            }
            return in_array($mode, self::BORDER_MODES, true) ? $mode : ($legacyOutline ? 'all' : 'custom');
        }

        /** @param array{off:int|string,custom:int|string,all:int|string} $values Stored values for each visible choice. */
        protected function MapBorderField(string $name, array $values): array
        {
            $options = [];
            foreach (self::BORDER_MODES as $mode) {
                $options[] = ['caption' => $this->MapDesignerText($mode), 'value' => $values[$mode]];
            }
            return ['type' => 'Select', 'name' => $name, 'caption' => $this->MapDesignerText('border'), 'options' => $options];
        }

        /** Build an output-specific color selector using the consumer's role caption. */
        protected function MapColorField(string $name, string $caption): array
        {
            return ['type' => 'SelectColor', 'name' => $name, 'caption' => $caption];
        }

        /** Convert a designer RGB integer to a bounded six-digit CSS color. */
        protected function MapColorCSS(int $color): string
        {
            return sprintf('#%06x', max(0, min(0xFFFFFF, $color)));
        }

        /** Return optional drawing overrides separately from the geometry used by geofencing. */
        protected function MapZoneStyle(array $row, ?int $defaultColor = null): array
        {
            $color = $row['color'] ?? null;
            if (!is_int($color) || $color < 0 || $color > 0xFFFFFF) {
                $color = $defaultColor;
            }
            $style = $color === null ? [] : ['color' => $this->MapColorCSS($color)];
            if (($row['hidden'] ?? false) === true) {
                $style['hidden'] = true;
            }
            return $style;
        }

        /** @return array<string,string> Localized color captions indexed by form property. */
        protected function MapDesignerColors(array $items): array
        {
            $fields = [];
            foreach ($items as $item) {
                if ($item['type'] === 'SelectColor' && isset($item['name'], $item['caption'])) {
                    $fields[$item['name']] = $this->Translate($item['caption']);
                }
                if (isset($item['items'])) {
                    $fields += $this->MapDesignerColors($item['items']);
                }
            }
            return $fields;
        }

        /**
         * Pair a consumer illustration with a matching text legend and optional OpenFreeMap palettes.
         *
         * @param string $drawing Trusted, escaped SVG fragment in the upper 640 x 204 pixels.
         * @param array<string,string> $legend Numbered localized field captions mapped to their descriptions.
         * @param list<string> $unused Localized captions of fields with no effect in this output.
         */
        protected function MapColorGuidePanel(
            string $name,
            string $caption,
            string $hint,
            string $title,
            string $drawing,
            array $legend,
            array $basemap,
            array $unused,
            array $notes = []
        ): array {
            $palettes = [];
            foreach ($basemap['items'] ?? [] as $panel) {
                $fields = $panel['type'] === 'ExpansionPanel' ? $this->MapDesignerColors($panel['items']) : [];
                if ($fields !== []) {
                    $palettes[$panel['caption']] = array_values($fields);
                }
            }
            $svg = $this->MapGuideSVG($title, $drawing, array_keys($legend), $palettes);
            $items = [
                ['type' => 'Label', 'caption' => $hint],
                ['type' => 'Image', 'name' => $name, 'width' => '100%', 'image' => SVGPreviewHelper::dataUri($svg)]
            ];
            foreach ($legend as $field => $area) {
                $items[] = ['type' => 'Label', 'caption' => $field . ' – ' . $area];
            }
            foreach ($palettes as $palette => $fields) {
                $items[] = ['type' => 'Label', 'caption' => $palette . ' – ' . implode(', ', $fields)];
            }
            foreach ($notes as $note) {
                $items[] = ['type' => 'Label', 'caption' => $note];
            }
            if ($palettes !== []) {
                $items[] = ['type' => 'Label', 'caption' => $this->MapDesignerText('palette')];
            }
            if ($unused !== []) {
                $items[] = ['type' => 'Label', 'caption' => $this->MapDesignerText('unused') . ' – ' . implode(', ', $unused)];
            }
            return ['type' => 'ExpansionPanel', 'caption' => $caption, 'items' => $items];
        }

        private function MapGuideSVG(string $title, string $drawing, array $roles, array $palettes): string
        {
            $label = SVGPreviewHelper::escape(...);
            $title = $label($title);
            $colorRows = (int) ceil(count($roles) / 2);
            $paletteY = 222 + $colorRows * 18;
            $height = $paletteY + ($palettes === [] ? 0 : 138);
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 $height" role="img">
  <title>$title</title>
  <rect width="640" height="$height" rx="14" fill="#ffffff"/>
  <g font-family="Arial, sans-serif" fill="#19292e">
    <text x="18" y="26" font-size="19" font-weight="bold">$title</text>
    $drawing
SVG;
            foreach ($roles as $i => $caption) {
                $x = $i < $colorRows ? 20 : 320;
                $y = 222 + ($i % $colorRows) * 18;
                $svg .= '<text x="' . $x . '" y="' . $y . '" font-size="13">' . $label($caption) . '</text>';
            }
            $swatches = ['#d6e5ce', '#a8cde6', '#b1cd97', '#f6edaf', '#c6cdc2', '#374249'];
            $x = 20;
            foreach ($palettes as $caption => $fields) {
                $svg .= '<text x="' . $x . '" y="' . ($paletteY + 5) . '" font-size="14" font-weight="bold">' . $label($caption) . '</text>';
                foreach ($fields as $i => $field) {
                    $y = $paletteY + 25 + $i * 16;
                    $color = $x === 20 ? $swatches[$i] : ['#293233', '#264957', '#395741', '#817960', '#4d5255', '#d7dee1'][$i];
                    $svg .= '<rect x="' . $x . '" y="' . ($y - 11) . '" width="12" height="12" rx="2" fill="' . $color . '"/>';
                    $svg .= '<text x="' . ($x + 20) . '" y="' . $y . '" font-size="13">' . $label($field) . '</text>';
                }
                $x += 300;
            }
            return $svg . '</g></svg>';
        }

        private function MapDesignerText(string $key): string
        {
            return $this->TranslateHelperTextFromDirectory(__DIR__ . '/translations', 'MapVisualizationHelper', $key, self::MAP_VISUALIZATION_TRANSLATION_SOURCES[$key]);
        }
    }
}
