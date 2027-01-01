<?php

declare(strict_types=1);

namespace Burki24\SymconModuleHelper;

use Throwable;

require_once __DIR__ . '/HelperTranslationHelper.php';

if (!trait_exists(VisuToolkitHelper::class, false)) {
    /**
     * Optional Wilkware Visu Core colors. No parent connection or remote writes.
     *
     * Modules can opt into automatic colors with VISU_TOOLKIT_BINDINGS.
     * Each role or palette key maps to [tile property, IPSView property]
     * or [] for CSS only. Without bindings the status-only contract applies.
     *
     * @version 1.3.0
     */
    trait VisuToolkitHelper
    {
        use HelperTranslationHelper;

        private const VISU_TOOLKIT_MODULE = '{C0B877FD-7401-CC8A-068A-14DD88B619F5}';
        private const VISU_TOOLKIT_TILE_MODULE = '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}';
        private const VISU_TOOLKIT_DESIGN_COLORS = [
            'primaryBackgroundColor', 'primaryTextColor', 'secondaryBackgroundColor', 'secondaryTextColor',
            'accentColor', 'onAccentColor', 'defaultCardColor', 'onDefaultCardColor', 'onDarkCardColor',
            'onLightCardColor', 'errorColor', 'onErrorColor', 'defaultChartColor'
        ];
        private const VISU_TOOLKIT_TRANSLATION_SOURCES = [
            'source'     => 'Status colors from Visu Core',
            'source_ips' => 'Status colors from Visu Core (IPSView)',
            'hint'       => 'Optional. Applied local color changes take priority. Clear the selection to restore the previous colors.',
            'inactive'   => 'Visu Core is unavailable or incompatible. The previous colors apply. You can clear the selection.',
            'custom'     => 'Visu Core applies only to the custom IPSView style. Presets and media stay unchanged.',
            'applied'    => 'Applied status colors after saving',
            'local'      => 'Custom color',
            'base'       => 'Default',
            'core'       => 'Visu Core',
            'info'       => 'Information',
            'ok'         => 'Success',
            'warning'    => 'Warning',
            'error'      => 'Error',
            'event'      => 'Event',
            'task'       => 'Task',
            'neutral'    => 'Neutral',
            'all'        => 'All',
            'green'      => 'Green',
            'blue'       => 'Blue',
            'yellow'     => 'Yellow',
            'orange'     => 'Orange',
            'red'        => 'Red',
            'violet'     => 'Violet',
            'gray'       => 'Gray',
            'brown'      => 'Brown',
            'colors'     => 'Colors from Visu Toolkit',
            'disabled'   => 'Off',
            'enabled'    => 'Use Visu Toolkit colors',
            'legacy'     => 'Previous setting (status colors only)',
            'missing'    => 'Unavailable',
            'auto_hint'  => 'After saving, Visu Toolkit supplies the colors listed below. Other colors and individual markers keep their settings. Switching off restores your colors.',
            'mode'       => 'Design source',
            'own'        => 'Use local design',
            'use_colors' => 'Use colors from Visu Toolkit',
            'use_design' => 'Use full design from Visu Toolkit',
            'mode_hint'  => 'Save to apply the selection. Local settings are retained.',
            'old_core'   => 'This Visu Core only provides colors. Full designs require Visu Toolkit 1.5 or later.',
            'no_design'  => 'No custom design is available. Link a tile visualization with a custom design in Visu Core. Available toolkit colors still apply.',
            'partial'    => 'The design is incomplete. Missing settings keep their previous values.',
            'palette'    => 'Colors from Visu Toolkit after saving',
            'fields'     => 'Design values after saving',
            'contrast'   => 'Automatically correct selection text contrast (design accent)',
            'received'   => 'Design parameters received'
        ];
        private const VISU_TOOLKIT_KEYS = ['info', 'ok', 'warning', 'error', 'event', 'task', 'neutral', 'all'];
        private const VISU_TOOLKIT_PALETTE = ['green', 'blue', 'yellow', 'orange', 'red', 'violet', 'gray', 'brown'];

        // Compatibility with the original tile tokens and IPSView properties.
        private const VISU_TOOLKIT_MAP = [
            'info'    => ['info', 'Information', '#62AEE8'],
            'ok'      => ['success', 'Positive', '#56C881'],
            'warning' => ['warning', 'Warning', '#E6A93F'],
            'error'   => ['danger', 'Critical', '#E36D6D']
        ];

        /**
         * Register independent selectors. A color source of -1 preserves the original
         * instance selection, 0 disables it and a positive ID enables automatic colors.
         * VISU_TOOLKIT_DESIGN_OUTPUTS opts individual outputs into the additional design flag.
         * VISU_TOOLKIT_SELECTION_OUTPUTS adds selection colors and opt-in text contrast per designer.
         */
        protected function RegisterVisuToolkitProperties(): void
        {
            $this->RegisterPropertyInteger('VisuToolkitInstance', 0);
            foreach ([false, true] as $ipsView) {
                if ($this->VisuToolkitHasSelection($ipsView)) {
                    $this->RegisterPropertyBoolean(($ipsView ? 'IPSView' : 'Tile') . 'AutoSelectionContrast', false);
                }
            }
            if (defined(static::class . '::VISU_TOOLKIT_BINDINGS')) {
                // -1 preserves the original status-only assignment without migrating stored IDs.
                $this->RegisterPropertyInteger('VisuToolkitColorSource', -1);
                if ($this->VisuToolkitDesignPicker(false)) {
                    $this->RegisterPropertyBoolean('VisuToolkitUseDesign', false);
                }
                if (defined(static::class . '::VISU_TOOLKIT_IPSVIEW_ROLES')) {
                    $this->RegisterPropertyInteger('IPSViewVisuToolkitColorSource', -1);
                    if ($this->VisuToolkitDesignPicker(true)) {
                        $this->RegisterPropertyBoolean('IPSViewVisuToolkitUseDesign', false);
                    }
                }
            }
            if (defined(static::class . '::VISU_TOOLKIT_IPSVIEW_ROLES')) {
                $this->RegisterPropertyInteger('IPSViewVisuToolkitInstance', 0);
            }
        }

        /** Validate schema 1. An optional design key identifies capable cores even before a custom design is loaded. */
        protected static function VisuToolkitDecode(string $json): array
        {
            if (strlen($json) > 65536) {
                return [];
            }
            $data = json_decode($json, true, 16);
            if (($data['version'] ?? null) !== 1 || !is_array($data['roles'] ?? null)) {
                return [];
            }
            $roles = self::VisuToolkitFilter($data['roles'], self::VISU_TOOLKIT_KEYS);
            $palette = self::VisuToolkitFilter((array) ($data['palette'] ?? []), self::VISU_TOOLKIT_PALETTE);
            $threshold = $data['contrast'] ?? null;
            $result = [
                'roles'    => $roles,
                'palette'  => $palette,
                'contrast' => is_float($threshold) && $threshold >= 0.5 && $threshold <= 0.9 ? $threshold : 0.72
            ];
            if (array_key_exists('design', $data)) {
                $design = is_array($data['design']) ? $data['design'] : [];
                $result['design'] = self::VisuToolkitFilter($design, self::VISU_TOOLKIT_DESIGN_COLORS);
                foreach (['borderRadius' => 10, 'titleSizeStrategy' => 2, 'fixedTitleSizeIndex' => 2] as $key => $limit) {
                    $value = $design[$key] ?? null;
                    if (is_int($value) && $value >= 0 && $value <= $limit) {
                        $result['design'][$key] = $value;
                    }
                }
            }
            return !$roles && !$palette && empty($result['design']) ? [] : $result;
        }

        /** Use the shared designer selection unless the module supplies its own per-output hook. */
        protected function VisuToolkitDesignEnabled(bool $ipsView): bool
        {
            return $this->VisuToolkitDesignPicker($ipsView)
                && $this->ReadPropertyBoolean(($ipsView ? 'IPSView' : '') . 'VisuToolkitUseDesign');
        }

        /**
         * Cached custom design for this output, using Symcon keys. Missing fields retain local defaults.
         *
         * @return array<string,string|int>
         */
        protected function VisuToolkitDesign(bool $ipsView): array
        {
            return $this->VisuToolkitState()['designs'][(int) $ipsView] ?? [];
        }

        /** Update subscriptions after ApplyChanges. Never replace unrelated messages or references. */
        protected function ApplyVisuToolkit(): void
        {
            $this->VisuToolkitRefresh();
        }

        /**
         * Check the sender before resolving instance message constants.
         * Leave unrelated updates and the kernel-start message available to the host.
         */
        protected function HandleVisuToolkitMessage(int $sender, int $message): bool
        {
            if ($sender === 0 && $message === (defined('IPS_KERNELSTARTED') ? IPS_KERNELSTARTED : 10001)) {
                $this->VisuToolkitRefresh(kernelStart: true);
                return false;
            }
            if ($sender <= 0) {
                return false;
            }
            $state = $this->VisuToolkitState();
            if (!isset($state['sources'][$sender]) && !in_array($sender, $state['visualizations'] ?? [], true)) {
                return false;
            }
            if (!in_array($message, self::VisuToolkitMessages(), true)) {
                return false;
            }
            $selection = $this->VisuToolkitSelection();
            $linked = array_intersect_key($state['visualizations'] ?? [], array_flip($selection));
            $visualization = in_array($sender, $linked, true);
            if (!$visualization && !in_array($sender, $selection, true)) {
                return false;
            }
            $this->VisuToolkitRefresh($message === OM_UNREGISTER ? $sender : 0, $sender);
            return !$visualization || in_array($message, $state['ownedMessages'][$sender] ?? [], true);
        }

        /** Return selected cores and their tracked tile visualizations for modules reconciling references. */
        protected function VisuToolkitReferences(): array
        {
            $cores = array_filter(array_unique($this->VisuToolkitSelection()), fn (int $id): bool => $this->VisuToolkitCore($id) !== null);
            $linked = array_intersect_key($this->VisuToolkitState()['visualizations'] ?? [], array_flip($cores));
            return array_values(array_unique([...$cores, ...$linked]));
        }

        /** Append the instance selectors and the applied color legend to the existing designer panels. */
        protected function VisuToolkitForm(array $form): array
        {
            $selection = $this->VisuToolkitSelection();
            if (!array_filter($selection)) {
                try {
                    if (!$this->VisuToolkitAvailable() || !IPS_GetInstanceListByModuleID(self::VISU_TOOLKIT_MODULE)) {
                        return $form;
                    }
                } catch (Throwable) {
                    return $form;
                }
            }
            if (defined(static::class . '::VISU_TOOLKIT_BINDINGS')) {
                $locks = [];
                foreach (array_keys($selection) as $index) {
                    $locks += $this->VisuToolkitDesignFields((bool) $index);
                    foreach ($this->VisuToolkitColors((bool) $index) as $key => $color) {
                        $property = static::VISU_TOOLKIT_BINDINGS[$key][$index] ?? '';
                        if ($property !== '') {
                            $locks[$property] = true;
                        }
                    }
                }
                $this->VisuToolkitLockFields($form['elements'], $locks);
            }
            foreach ($form['elements'] as &$panel) {
                $this->VisuToolkitPanel($panel, $selection);
            }
            unset($panel);
            return $form;
        }

        /** Supply only inherited colors before the IPSView helper derives soft and native colors. */
        protected function VisuToolkitIPSViewStyle(array $style): array
        {
            foreach ($this->VisuToolkitInherited(true) as $role => $color) {
                $style[self::VISU_TOOLKIT_MAP[$role][1]] = $color;
            }
            foreach ($this->VisuToolkitColors(true) as $key => $color) {
                $property = static::VISU_TOOLKIT_BINDINGS[$key][1] ?? '';
                if (preg_match('/^IPSViewStyle([A-Za-z]+)Color$/D', $property, $match) && isset($style[$match[1]])) {
                    $style[$match[1]] = $color;
                }
            }
            return $style;
        }

        /** Initial and static CSS. Only tiles get the Symcon theme layer. IPSView resolves its own style. */
        protected function VisuToolkitStatusCSS(bool $ipsView = false): string
        {
            $declarations = '';
            $tokens = $this->VisuToolkitTokens($ipsView) + $this->VisuToolkitSelectionColors($ipsView);
            if (!$ipsView) {
                $tokens += $this->VisuToolkitTileTheme($this->VisuToolkitDesign(false));
            }
            foreach ($tokens as $key => $value) {
                $declarations .= $key . ':' . $value . ';';
            }
            return $declarations === '' ? '' : ':root{' . $declarations . '}';
        }

        /** Replace the complete palette and design layer without rebuilding the host page. */
        protected function VisuToolkitTileHTML(string $html): string
        {
            if (!str_contains($html, '</body>') || ($this->VisuToolkitSelection()[0] <= 0 && !$this->VisuToolkitAvailable())) {
                return $html;
            }
            $css = $this->VisuToolkitStatusCSS();
            $script = <<<'JS'
<script>
(() => {
    const original = window.handleMessage;
    const sheet = document.getElementById('visu-toolkit-status');
    window.handleMessage = function (message) {
        let data = message;
        if (typeof data === 'string' && data.includes('"visu-toolkit-status"')) {
            try { data = JSON.parse(data); } catch {}
        }
        if (data && data.type === 'visu-toolkit-status') {
            const rules = Object.entries(data.colors || {}).filter(([key, value]) =>
                /^--(?:symc-(?:on-)?(?:success|info|danger|warning)|visu-toolkit-(?:info|ok|warning|error|event|task|neutral|all|green|blue|yellow|orange|red|violet|gray|brown|design-accent|on-accent|selection|selection-text))$/.test(key) && typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value));
            for (const [key, value] of Object.entries(data.theme || {})) {
                if (typeof value !== 'string') continue;
                const color = /^--symc-(?:(?:appbar-|page-)?(?:background|text)|on-(?:dark-card|light-card|accent|error)|accent|error-background|chart)$/.test(key)
                    && /^#[0-9a-f]{6}$/i.test(value);
                const radius = /^--symc-radius-(?:small|medium|large)$/.test(key) && /^(?:[0-9]|[1-3][0-9]|40)px$/.test(value);
                const title = /^--symc-(?:title-size-strategy|fixed-title-size-index)$/.test(key) && /^[0-2]$/.test(value);
                if (color || radius || title) rules.push([key, value]);
            }
            sheet.textContent = ':root{' + rules.map(([key, value]) => key + ':' + value).join(';') + '}';
            window.dispatchEvent(new Event('visu-toolkit-colors'));
            if (data.design) window.dispatchEvent(new CustomEvent('visu-toolkit-design', {detail: data.design}));
            return;
        }
        if (typeof original === 'function') return original.apply(this, arguments);
    };
})();
</script>
JS;
            $insert = '<style id="visu-toolkit-status">' . $css . '</style>' . $script;
            return substr_replace($html, $insert, strrpos($html, '</body>'), 0);
        }

        /** Controls for legacy forms and named designer sections. Keep broken links removable. */
        protected function VisuToolkitFormItems(bool $ipsView, array $style = []): array
        {
            $id = $this->VisuToolkitSelection()[(int) $ipsView] ?? 0;
            if ($id <= 0) {
                try {
                    if (!$this->VisuToolkitAvailable() || !IPS_GetInstanceListByModuleID(self::VISU_TOOLKIT_MODULE)) {
                        return [];
                    }
                } catch (Throwable) {
                    return [];
                }
            }
            if (defined(static::class . '::VISU_TOOLKIT_BINDINGS')) {
                $items = $this->VisuToolkitSourceItems($ipsView, $style);
                if ($this->VisuToolkitHasSelection($ipsView)) {
                    $items[] = [
                        'type'    => 'CheckBox',
                        'name'    => ($ipsView ? 'IPSView' : 'Tile') . 'AutoSelectionContrast',
                        'caption' => $this->VisuToolkitText('contrast'),
                        'enabled' => !$ipsView || $this->IPSViewStyleSource() === self::IPSVIEW_STYLE_SOURCE_CUSTOM
                    ];
                }
                if ($this->VisuToolkitSource($ipsView) >= 0 || !$id) {
                    return $items;
                }
            } else {
                $items = [[
                    'type'         => 'SelectInstance',
                    'name'         => $ipsView ? 'IPSViewVisuToolkitInstance' : 'VisuToolkitInstance',
                    'caption'      => $this->VisuToolkitText($ipsView ? 'source_ips' : 'source'),
                    'validModules' => [self::VISU_TOOLKIT_MODULE]
                ]];
            }
            $locked = $ipsView && $this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_CUSTOM;
            $items[] = ['type' => 'Label', 'caption' => $this->VisuToolkitText($locked ? 'custom' : 'hint')];
            if (!$id) {
                return $items;
            }
            if (empty($this->VisuToolkitState()['sources'][$id]['roles'])) {
                $items[] = ['type' => 'Label', 'caption' => $this->VisuToolkitText('inactive')];
            }
            if ($locked) {
                return $items;
            }
            $names = [];
            while ($style) {
                $item = array_pop($style);
                if (($item['type'] ?? '') === 'SelectColor' && isset($item['name'])) {
                    $names[$item['name']] = $item['caption'];
                }
                if (isset($item['items'])) {
                    array_push($style, ...$item['items']);
                }
            }
            $palette = $this->VisuToolkitInherited($ipsView);
            $local = !$ipsView && method_exists($this, 'VisualizationThemeColorOverrides') ? $this->VisualizationThemeColorOverrides() : [];
            $labels = [];
            foreach ($ipsView ? static::VISU_TOOLKIT_IPSVIEW_ROLES : static::VISU_TOOLKIT_ROLES as $role) {
                [$token, $field, $default] = self::VISU_TOOLKIT_MAP[$role];
                $property = $ipsView ? 'IPSViewStyle' . $field . 'Color' : 'VisualizationTheme' . ($role === 'info' ? 'Information' : ucfirst($token)) . 'Color';
                $custom = $local['--symc-' . $token] ?? null;
                if ($ipsView) {
                    $default = sprintf('#%06X', self::IPSVIEW_STYLE_CUSTOM_DEFAULTS[$field]);
                    $value = $this->ReadPropertyInteger($property);
                    if ($value >= 0 && $value <= 0xFFFFFF && $value !== self::IPSVIEW_STYLE_CUSTOM_DEFAULTS[$field]) {
                        $custom = sprintf('#%06X', $value);
                    }
                }
                $origin = $custom !== null ? 'local' : (isset($palette[$role]) ? 'core' : 'base');
                $color = $custom ?? $palette[$role] ?? $default;
                $label = ($names[$property] ?? $this->VisuToolkitText($role)) . ' · ' . $this->VisuToolkitText($origin) . ' · ' . $color;
                $labels[$label] = $color;
            }
            return [...$items, $this->VisuToolkitSwatches($labels)];
        }

        /** Localized labels for toolkit keys in module-specific color guides. */
        protected function VisuToolkitColorLabel(string $key): string
        {
            return in_array($key, self::VISU_TOOLKIT_KEYS, true) || in_array($key, self::VISU_TOOLKIT_PALETTE, true)
                ? $this->VisuToolkitText($key) : '';
        }

        /** Colors actually supplied to this output, keyed by the original Visu Toolkit names. */
        protected function VisuToolkitColors(bool $ipsView): array
        {
            if ($this->VisuToolkitSource($ipsView) <= 0) {
                return [];
            }
            return $this->VisuToolkitBoundColors($ipsView, $this->VisuToolkitState()['sources'] ?? []);
        }

        /**
         * CSS colors for a linked design. Use design-accent for outlines and on-accent
         * for text on solid accents. Selection and selection-text form a pair, with
         * an 18% accent over the card on tiles and a solid accent in IPSView.
         * Returns no overrides for a missing accent, protected styles or palette-only mode.
         *
         * @return array<string,string>
         */
        protected function VisuToolkitSelectionColors(bool $ipsView): array
        {
            return $this->VisuToolkitSelectionTokens($ipsView, $this->VisuToolkitDesign($ipsView));
        }

        /** Use a single mapping for initial CSS and push messages, including mixed or older helper bundles. */
        private function VisuToolkitTileTheme(array $design): array
        {
            return $design && method_exists($this, 'VisualizationThemeDesignTokens')
                ? $this->VisualizationThemeDesignTokens($design) : [];
        }

        private static function VisuToolkitFilter(array $input, array $keys): array
        {
            $colors = [];
            foreach ($keys as $key) {
                $value = $input[$key] ?? null;
                if (is_string($value) && preg_match('/^#[a-fA-F0-9]{6}$/D', $value)) {
                    $colors[$key] = strtoupper($value);
                }
            }
            return $colors;
        }

        private function VisuToolkitSwatches(array $labels, string $caption = 'applied', array $details = []): array
        {
            $rows = [];
            $swatches = '';
            $y = 0;
            foreach ($labels as $label => $color) {
                $rows[] = ['type' => 'Label', 'caption' => $label];
                $swatches .= '<rect x="4" y="' . ($y + 3) . '" width="40" height="22" rx="4" stroke="#828282" fill="' . $color . '"/>'
                    . '<text x="54" y="' . ($y + 20) . '">' . htmlspecialchars($label, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</text>';
                $y += 28;
            }
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="' . $y . '" viewBox="0 0 640 ' . $y
                . '" font-family="sans-serif" font-size="16"><rect width="100%" height="100%" fill="white"/>' . $swatches . '</svg>';
            if ($labels) {
                array_unshift($rows, ['type' => 'Image', 'image' => 'data:image/svg+xml;base64,' . base64_encode($svg), 'width' => '100%']);
            }
            return [
                'type'    => 'ExpansionPanel',
                'caption' => $this->VisuToolkitText($caption),
                'items'   => [...$details, ...$rows]
            ];
        }

        private function VisuToolkitBoundColors(bool $ipsView, array $sources): array
        {
            $id = $this->VisuToolkitSource($ipsView);
            if ($id <= 0 || !isset($sources[$id]) || ($ipsView && $this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_CUSTOM)) {
                return [];
            }
            $data = $sources[$id];
            return array_intersect_key(($data['roles'] ?? []) + ($data['palette'] ?? []), static::VISU_TOOLKIT_BINDINGS);
        }

        private function VisuToolkitSource(bool $ipsView): int
        {
            if (!defined(static::class . '::VISU_TOOLKIT_BINDINGS') || ($ipsView && !defined(static::class . '::VISU_TOOLKIT_IPSVIEW_ROLES'))) {
                return -1;
            }
            return $this->ReadPropertyInteger(($ipsView ? 'IPSView' : '') . 'VisuToolkitColorSource');
        }

        /** The new selection is opt-in. Consumers with their own forms keep the original scalar Select. */
        private function VisuToolkitDesignPicker(bool $ipsView): bool
        {
            return defined(static::class . '::VISU_TOOLKIT_DESIGN_OUTPUTS')
                && is_array(static::VISU_TOOLKIT_DESIGN_OUTPUTS)
                && in_array($ipsView ? 'ipsview' : 'tile', static::VISU_TOOLKIT_DESIGN_OUTPUTS, true)
                && defined(static::class . '::VISU_TOOLKIT_BINDINGS')
                && (!$ipsView || defined(static::class . '::VISU_TOOLKIT_IPSVIEW_ROLES'));
        }

        private function VisuToolkitHasSelection(bool $ipsView): bool
        {
            return $this->VisuToolkitDesignPicker($ipsView)
                && defined(static::class . '::VISU_TOOLKIT_SELECTION_OUTPUTS')
                && in_array($ipsView ? 'ipsview' : 'tile', static::VISU_TOOLKIT_SELECTION_OUTPUTS, true);
        }

        private function VisuToolkitSelectionTokens(bool $ipsView, array $design): array
        {
            $accent = $design['accentColor'] ?? null;
            if ($accent === null || !$this->VisuToolkitHasSelection($ipsView)) {
                return [];
            }
            $auto = $this->ReadPropertyBoolean(($ipsView ? 'IPSView' : 'Tile') . 'AutoSelectionContrast');
            $colors = ['--visu-toolkit-design-accent' => $accent];
            $onAccent = $design['onAccentColor'] ?? null;
            if ($onAccent !== null || $auto) {
                $colors['--visu-toolkit-on-accent'] = self::VisuToolkitSelectionText($accent, $onAccent, $auto);
            }
            $background = $accent;
            $foreground = $onAccent;
            if (!$ipsView) {
                // Emit the composed sRGB value so the rendered color is also the measured color.
                if (!isset($design['defaultCardColor'])) {
                    return $colors;
                }
                $card = sscanf($design['defaultCardColor'], '#%02x%02x%02x');
                $channels = sscanf($accent, '#%02x%02x%02x');
                $background = vsprintf('#%02X%02X%02X', array_map(static fn (int $a, int $b): int => (int) round($a * 0.18 + $b * 0.82), $channels, $card));
                $foreground = $design['onDefaultCardColor'] ?? null;
            }
            $colors['--visu-toolkit-selection'] = $background;
            if ($foreground !== null || $auto) {
                $colors['--visu-toolkit-selection-text'] = self::VisuToolkitSelectionText($background, $foreground, $auto);
            }
            return $colors;
        }

        private static function VisuToolkitSelectionText(string $background, ?string $foreground, bool $auto): string
        {
            if (!$auto && $foreground !== null) {
                return $foreground;
            }
            $surface = self::VisuToolkitLuminance($background) + 0.05;
            if ($foreground !== null) {
                $text = self::VisuToolkitLuminance($foreground) + 0.05;
                if (max($surface, $text) / min($surface, $text) >= 4.5) {
                    return $foreground;
                }
            }
            return $surface / 0.05 >= 1.05 / $surface ? '#000000' : '#FFFFFF';
        }

        private static function VisuToolkitLuminance(string $color): float
        {
            [$r, $g, $b] = self::VisuToolkitLinearRGB($color);
            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        }

        /** Read only effective properties from the same mappings as the two renderers. */
        private function VisuToolkitDesignFields(bool $ipsView): array
        {
            if (!$this->VisuToolkitDesignPicker($ipsView) || ($ipsView && $this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_CUSTOM)) {
                return [];
            }
            $design = $this->VisuToolkitDesign($ipsView);
            if ($ipsView) {
                return $design && method_exists($this, 'IPSViewDesignPropertyValues') ? $this->IPSViewDesignPropertyValues($design) : [];
            }
            return $design && method_exists($this, 'VisualizationThemeDesignPropertyValues') && method_exists($this, 'VisualizationThemeDesignTokens')
                ? $this->VisualizationThemeDesignPropertyValues($design) : [];
        }

        private function VisuToolkitLockFields(array &$items, array $locks): void
        {
            if (!$locks) {
                return;
            }
            foreach ($items as &$item) {
                if (in_array($item['type'] ?? '', ['SelectColor', 'NumberSpinner'], true) && isset($locks[$item['name'] ?? ''])) {
                    $item['enabled'] = false;
                }
                if (isset($item['items'])) {
                    $this->VisuToolkitLockFields($item['items'], $locks);
                }
            }
            unset($item);
        }

        /** A single selection stores a concrete core ID, even when only one core exists. */
        private function VisuToolkitSourceItems(bool $ipsView, array $style): array
        {
            $prefix = $ipsView ? 'IPSView' : '';
            $legacy = $this->ReadPropertyInteger($prefix . 'VisuToolkitInstance');
            $source = $this->VisuToolkitSource($ipsView);
            $picker = $this->VisuToolkitDesignPicker($ipsView);
            $items = [$this->VisuToolkitSourceSelect($ipsView, $picker, $legacy, $source)];
            if ($source < 0 && $legacy > 0) {
                return $items;
            }
            if ($ipsView && $this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_CUSTOM) {
                $items[] = ['type' => 'Label', 'caption' => $this->VisuToolkitText('custom')];
                return $items;
            }
            $colors = $this->VisuToolkitColors($ipsView);
            if ($source > 0 && !$colors && (!$picker || empty($this->VisuToolkitState()['sources'][$source]))) {
                $items[] = ['type' => 'Label', 'caption' => $this->VisuToolkitText('inactive')];
                return $items;
            }
            if ($picker) {
                $items[] = ['type' => 'Label', 'caption' => $this->VisuToolkitText('mode_hint')];
                if ($source > 0 && $this->VisuToolkitDesignEnabled($ipsView)) {
                    if (isset($this->VisuToolkitState()['sources'][$source]['design'])) {
                        array_push($items, ...$this->VisuToolkitDesignLegend($ipsView, $style));
                    } else {
                        $items[] = ['type' => 'Label', 'caption' => $this->VisuToolkitText('old_core')];
                    }
                }
            }
            if ($colors) {
                if (!$picker) {
                    $items[] = ['type' => 'Label', 'caption' => $this->VisuToolkitText('auto_hint')];
                }
                $labels = [];
                foreach ($colors as $key => $hex) {
                    $labels[$this->VisuToolkitText($key) . ' · ' . $hex] = $hex;
                }
                $items[] = $this->VisuToolkitSwatches($labels, $picker ? 'palette' : 'applied');
            }
            return $items;
        }

        /** Symcon multi-value Select commits the source and mode together on Apply, without a change script. */
        private function VisuToolkitSourceSelect(bool $ipsView, bool $picker, int $legacy, int $source): array
        {
            $prefix = ($ipsView ? 'IPSView' : '') . 'VisuToolkit';
            try {
                $cores = $this->VisuToolkitAvailable() ? IPS_GetInstanceListByModuleID(self::VISU_TOOLKIT_MODULE) : [];
            } catch (Throwable) {
                $cores = [];
            }
            $option = static function (int $id, string $caption, bool $design = false) use ($picker, $prefix): array
            {
                $value = $picker ? [
                    ['name' => $prefix . 'ColorSource', 'value' => $id],
                    ['name' => $prefix . 'UseDesign', 'value' => $design]
                ] : $id;
                return ['value' => $value, 'caption' => $caption];
            };
            $options = [];
            if ($legacy > 0) {
                $options[] = $option(-1, $this->VisuToolkitText('legacy') . ' · #' . $legacy);
            }
            $options[] = $option($legacy === 0 && $source < 0 ? -1 : 0, $this->VisuToolkitText($picker ? 'own' : 'disabled'));
            $missing = $source > 0 && !in_array($source, $cores, true);
            foreach ($cores as $id) {
                $name = '';
                if (count($cores) > 1 || ($picker && $missing)) {
                    try {
                        $name = IPS_GetName($id) . ' · #' . $id;
                    } catch (Throwable) {
                        $name = '#' . $id;
                    }
                }
                if (!$picker) {
                    $options[] = $option($id, $name !== '' ? $name : $this->VisuToolkitText('enabled'));
                    continue;
                }
                $suffix = $name === '' ? '' : ' · ' . $name;
                $options[] = $option($id, $this->VisuToolkitText('use_colors') . $suffix);
                $options[] = $option($id, $this->VisuToolkitText('use_design') . $suffix, true);
            }
            if ($missing) {
                $design = $picker && $this->VisuToolkitDesignEnabled($ipsView);
                $caption = $this->VisuToolkitText('missing') . ' · #' . $source;
                if ($picker) {
                    $caption = $this->VisuToolkitText($design ? 'use_design' : 'use_colors') . ' · ' . $caption;
                }
                $options[] = $option($source, $caption, $design);
            }
            $select = [
                'type'    => 'Select',
                'name'    => $prefix . ($picker ? 'DesignSelection' : 'ColorSource'),
                'caption' => $this->VisuToolkitText($picker ? 'mode' : 'colors'),
                'options' => $options
            ];
            if ($picker) {
                $select['width'] = '100%';
                $select['enabled'] = !$ipsView || $this->IPSViewStyleSource() === self::IPSVIEW_STYLE_SOURCE_CUSTOM;
            }
            return $select;
        }

        /** Show the applied values beside the original localized control captions. */
        private function VisuToolkitDesignLegend(bool $ipsView, array $style): array
        {
            $design = $this->VisuToolkitDesign($ipsView);
            if (!$design) {
                return [['type' => 'Label', 'caption' => $this->VisuToolkitText('no_design')]];
            }
            $fields = $this->VisuToolkitDesignFields($ipsView);
            $total = count(self::VISU_TOOLKIT_DESIGN_COLORS) + 3;
            $details = [['type' => 'Label', 'caption' => $this->VisuToolkitText('received') . ' · ' . count($design) . '/' . $total]];
            $labels = [];
            while ($style) {
                $item = array_pop($style);
                $value = $fields[$item['name'] ?? ''] ?? null;
                if (isset($item['caption']) && $value !== null) {
                    $label = $item['caption'] . ' · ' . $value;
                    if (is_float($value)) {
                        $details[] = ['type' => 'Label', 'caption' => $label . ' px'];
                    } else {
                        $labels[$label] = $value;
                    }
                }
                if (isset($item['items'])) {
                    array_push($style, ...$item['items']);
                }
            }
            $items = [];
            if (count($design) < $total) {
                $items[] = ['type' => 'Label', 'caption' => $this->VisuToolkitText('partial')];
            }
            $items[] = $this->VisuToolkitSwatches(array_reverse($labels, true), 'fields', $details);
            return $items;
        }

        private function VisuToolkitSelection(): array
        {
            $selection = [$this->ReadPropertyInteger('VisuToolkitInstance')];
            if (defined(static::class . '::VISU_TOOLKIT_IPSVIEW_ROLES')) {
                $selection[] = $this->ReadPropertyInteger('IPSViewVisuToolkitInstance');
            }
            foreach (array_keys($selection) as $index) {
                $source = $this->VisuToolkitSource((bool) $index);
                if ($source >= 0) {
                    $selection[$index] = $source;
                }
            }
            return $selection;
        }

        private function VisuToolkitAvailable(): bool
        {
            return function_exists('WWXVT_GetColors');
        }

        private function VisuToolkitCore(int $id): ?int
        {
            try {
                if ($id > 0 && IPS_InstanceExists($id)) {
                    $instance = IPS_GetInstance($id);
                    if (($instance['ModuleInfo']['ModuleID'] ?? null) === self::VISU_TOOLKIT_MODULE) {
                        return $instance['InstanceStatus'] ?? null;
                    }
                }
            } catch (Throwable) {
                // A missing library or a concurrent removal is a normal unlinked state.
            }
            return null;
        }

        private static function VisuToolkitMessages(): array
        {
            return [IM_CHANGESETTINGS, IM_CHANGESTATUS, OM_UNREGISTER];
        }

        private function VisuToolkitState(): array
        {
            return method_exists($this, 'GetBuffer') ? (json_decode($this->GetBuffer('VisuToolkitColors'), true) ?: []) : [];
        }

        /** The core reads the design on demand. Only the tile instance announces edits to its design file. */
        private function VisuToolkitVisualization(int $core, int $removed, array &$source): int
        {
            try {
                $id = IPS_GetProperty($core, 'Visualization');
                if (is_int($id) && $id > 0 && $id !== $removed && IPS_InstanceExists($id)) {
                    $instance = IPS_GetInstance($id);
                    if (($instance['ModuleInfo']['ModuleID'] ?? null) === self::VISU_TOOLKIT_TILE_MODULE) {
                        if (($instance['InstanceStatus'] ?? null) !== 102) {
                            $source['design'] = [];
                        }
                        return $id;
                    }
                }
            } catch (Throwable) {
                // Older providers or concurrently removed instances still allow independent color fallback.
            }
            return 0;
        }

        /** Track only subscriptions we added. Preserve the previous cleanup rules for pre-upgrade buffers. */
        private function VisuToolkitSubscriptions(array $old, array &$state): void
        {
            $ids = array_unique([...array_keys($state['sources'] ?? []), ...($state['visualizations'] ?? [])]);
            $previous = array_keys($old['sources'] ?? []);
            $owned = $old['ownedMessages'] ?? array_fill_keys($previous, self::VisuToolkitMessages());
            $references = $old['ownedReferences'] ?? $previous;
            $messages = $this->GetMessageList();
            $ownStart = $old['ownStart'] ?? false;
            if ($state && !in_array(IPS_KERNELSTARTED, $messages[0] ?? [], true)) {
                $this->RegisterMessage(0, IPS_KERNELSTARTED);
                $ownStart = true;
            } elseif (!$state && $ownStart) {
                $this->UnregisterMessage(0, IPS_KERNELSTARTED);
            }
            $refs = $this->GetReferenceList();
            foreach (array_diff(array_keys($owned), $ids) as $id) {
                foreach (array_intersect($owned[$id], $messages[$id] ?? []) as $message) {
                    $this->UnregisterMessage($id, $message);
                }
                unset($owned[$id]);
            }
            foreach (array_intersect(array_diff($references, $ids), $refs) as $id) {
                $this->UnregisterReference($id);
            }
            $references = array_intersect($references, $ids);
            foreach ($ids as $id) {
                foreach (array_diff(self::VisuToolkitMessages(), $messages[$id] ?? []) as $message) {
                    $this->RegisterMessage($id, $message);
                    $owned[$id][$message] = $message;
                }
                if (!in_array($id, $refs, true)) {
                    $this->RegisterReference($id);
                    $references[] = $id;
                }
            }
            if ($state) {
                $state['ownStart'] = $ownStart;
                $state['ownedMessages'] = $owned;
                $state['ownedReferences'] = array_values(array_unique($references));
            }
        }

        private function VisuToolkitRefresh(int $removed = 0, int $changed = 0, bool $kernelStart = false): void
        {
            $selection = $this->VisuToolkitSelection();
            $old = $this->VisuToolkitState();
            if (!array_filter($selection) && !$old) {
                return;
            }
            $outputs = [];
            foreach ($selection as $index => $id) {
                if ($id > 0 && $this->VisuToolkitSource((bool) $index) > 0 && $this->VisuToolkitDesignEnabled((bool) $index)
                    && (!$index || $this->IPSViewStyleSource() === self::IPSVIEW_STYLE_SOURCE_CUSTOM)) {
                    $outputs[$index] = $id;
                }
            }
            $sources = $visualizations = [];
            foreach (array_unique($selection) as $id) {
                if ($id <= 0 || $id === $removed || ($status = $this->VisuToolkitCore($id)) === null) {
                    continue;
                }
                $linked = $old['visualizations'][$id] ?? 0;
                if ($changed && $changed !== $id && $changed !== $linked && isset($old['sources'][$id])) {
                    $sources[$id] = $old['sources'][$id];
                    if ($linked) {
                        $visualizations[$id] = $linked;
                    }
                    continue;
                }
                $sources[$id] = [];
                try {
                    if ($status === 102 && $this->VisuToolkitAvailable()) {
                        $sources[$id] = self::VisuToolkitDecode(WWXVT_GetColors($id));
                    }
                } catch (Throwable) {
                    // A broken optional provider must never interrupt the consuming module.
                }
                if (!in_array($id, $outputs, true)) {
                    unset($sources[$id]['design']);
                } elseif (isset($sources[$id]['design'])) {
                    $visualization = $this->VisuToolkitVisualization($id, $removed, $sources[$id]);
                    if ($visualization) {
                        $visualizations[$id] = $visualization;
                    }
                } elseif (!$sources[$id] && $linked && $linked !== $removed && IPS_InstanceExists($linked)) {
                    // A temporarily unreadable core can recover on the next design edit.
                    $visualizations[$id] = $linked;
                }
            }
            $designs = [];
            foreach ($outputs as $index => $id) {
                if (isset($visualizations[$id]) && !empty($sources[$id]['design'])) {
                    $designs[$index] = $sources[$id]['design'];
                }
            }
            $state = array_filter($selection) ? compact('sources', 'visualizations', 'designs') : [];
            $this->VisuToolkitSubscriptions($old, $state);
            $tokens = $this->VisuToolkitTokens(false, $sources) + $this->VisuToolkitSelectionTokens(false, $designs[0] ?? []);
            $ipsColors = $this->VisuToolkitInherited(true, $sources) + $this->VisuToolkitTokens(true, $sources) + $this->VisuToolkitSelectionTokens(true, $designs[1] ?? []);
            $tileDesignChanged = ($old['designs'][0] ?? []) !== ($designs[0] ?? []);
            $tile = $tileDesignChanged || ($old['tile'] ?? []) !== $tokens;
            $ipsDesignChanged = ($old['designs'][1] ?? []) !== ($designs[1] ?? []);
            $ips = $ipsDesignChanged || ($old['ips'] ?? []) !== $ipsColors;
            if ($state) {
                $state['tile'] = $tokens;
                $state['ips'] = $ipsColors;
            }
            if ($state !== $old) {
                $this->SetBuffer('VisuToolkitColors', $state ? json_encode($state, JSON_THROW_ON_ERROR) : '');
            }
            if ($tile && method_exists($this, 'GetVisualizationTile')) {
                $payload = ['type' => 'visu-toolkit-status', 'colors' => $tokens];
                // Every color push replaces the entire stylesheet, including unchanged design tokens.
                $theme = $this->VisuToolkitTileTheme($designs[0] ?? []);
                if ($theme) {
                    $payload['theme'] = $theme;
                }
                if ($tileDesignChanged) {
                    $payload['design'] = (object) ($designs[0] ?? []);
                }
                $this->UpdateVisualizationValue(json_encode($payload, JSON_THROW_ON_ERROR));
            }
            if (($changed || ($kernelStart && ($tileDesignChanged || $ipsDesignChanged))) && ($tile || $ips) && method_exists($this, 'RefreshVisuToolkitPages')) {
                $this->RefreshVisuToolkitPages($tile, $ips);
            }
        }

        private function VisuToolkitInherited(bool $ipsView, ?array $sources = null): array
        {
            $id = $this->VisuToolkitSelection()[(int) $ipsView] ?? 0;
            if ($id <= 0 || $this->VisuToolkitSource($ipsView) >= 0 || ($ipsView && $this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_CUSTOM)) {
                return [];
            }
            $sources ??= $this->VisuToolkitState()['sources'] ?? [];
            $roles = $sources[$id]['roles'] ?? [];
            $local = !$ipsView && method_exists($this, 'VisualizationThemeColorOverrides') ? $this->VisualizationThemeColorOverrides() : [];
            $inherited = [];
            foreach ($ipsView ? static::VISU_TOOLKIT_IPSVIEW_ROLES : static::VISU_TOOLKIT_ROLES as $role) {
                [$token, $field] = self::VISU_TOOLKIT_MAP[$role];
                if (isset($roles[$role]) && ($ipsView
                    ? $this->ReadPropertyInteger('IPSViewStyle' . $field . 'Color') === self::IPSVIEW_STYLE_CUSTOM_DEFAULTS[$field]
                    : !isset($local['--symc-' . $token]))) {
                    $inherited[$role] = $roles[$role];
                }
            }
            return $inherited;
        }

        private function VisuToolkitTokens(bool $ipsView, ?array $sources = null): array
        {
            $tokens = [];
            $id = $this->VisuToolkitSelection()[(int) $ipsView] ?? 0;
            if ($id <= 0) {
                return [];
            }
            $sources ??= $this->VisuToolkitState()['sources'] ?? [];
            if ($this->VisuToolkitSource($ipsView) > 0) {
                foreach ($this->VisuToolkitBoundColors($ipsView, $sources) as $key => $color) {
                    $tokens['--visu-toolkit-' . $key] = $color;
                }
                return $tokens;
            }
            $roles = $this->VisuToolkitInherited($ipsView, $sources);
            if (!$roles) {
                return [];
            }
            $threshold = $sources[$id]['contrast'];
            foreach ($roles as $role => $color) {
                [$token, $field] = self::VISU_TOOLKIT_MAP[$role];
                if (!$ipsView) {
                    $tokens['--symc-' . $token] = $color;
                }
                $tokens['--symc-on-' . $token] = self::VisuToolkitContrast($color, $threshold);
            }
            return $tokens;
        }

        private static function VisuToolkitLinearRGB(string $color): array
        {
            return array_map(static function (int $component): float
            {
                $c = $component / 255;
                return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, sscanf($color, '#%02x%02x%02x'));
        }

        /** OKLab lightness for the toolkit threshold, with a minimum 4.5:1 text contrast. */
        private static function VisuToolkitContrast(string $color, float $threshold): string
        {
            [$r, $g, $b] = self::VisuToolkitLinearRGB($color);
            $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
            $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
            $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
            $lightness = 0.2104542553 * $l + 0.793617785 * $m - 0.0040720468 * $s;
            $luminance = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
            return $luminance > 1.05 / 4.5 - 0.05 || ($lightness >= $threshold && $luminance >= 0.175) ? '#000000' : '#FFFFFF';
        }

        private function VisuToolkitPanel(array &$panel, array $selection): void
        {
            $name = $panel['name'] ?? '';
            $ipsView = $name === 'IPSViewDesignerStyle';
            if ($ipsView || $name === 'TileDesignerColors') {
                if (isset($selection[(int) $ipsView])) {
                    $panel['items'] = [...$this->VisuToolkitFormItems($ipsView, $panel['items']), ...$panel['items']];
                }
                return;
            }
            if (isset($panel['items'])) {
                foreach ($panel['items'] as &$child) {
                    $this->VisuToolkitPanel($child, $selection);
                }
                unset($child);
            }
        }

        private function VisuToolkitText(string $key): string
        {
            return $this->TranslateHelperTextFromDirectory(__DIR__ . '/translations', 'VisuToolkitHelper', $key, self::VISU_TOOLKIT_TRANSLATION_SOURCES[$key]);
        }
    }
}
