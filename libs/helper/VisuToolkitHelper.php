<?php

declare(strict_types=1);

namespace Burki24\SymconModuleHelper;

use Throwable;

require_once __DIR__ . '/HelperTranslationHelper.php';

if (!trait_exists(VisuToolkitHelper::class, false)) {
    /**
     * Optional Wilkware Visu Core status colors. No parent connection or remote writes.
     *
     * @version 1.0.0
     */
    trait VisuToolkitHelper
    {
        use HelperTranslationHelper;

        private const VISU_TOOLKIT_MODULE = '{C0B877FD-7401-CC8A-068A-14DD88B619F5}';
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
            'error'      => 'Error and danger'
        ];
        private const VISU_TOOLKIT_MAP = [
            'info'    => ['info', 'Information', '#62AEE8'],
            'ok'      => ['success', 'Positive', '#56C881'],
            'warning' => ['warning', 'Warning', '#E6A93F'],
            'error'   => ['danger', 'Critical', '#E36D6D']
        ];

        /** Register independent, unlinked selectors for the supported outputs. */
        protected function RegisterVisuToolkitProperties(): void
        {
            $this->RegisterPropertyInteger('VisuToolkitInstance', 0);
            if (defined(static::class . '::VISU_TOOLKIT_IPSVIEW_ROLES')) {
                $this->RegisterPropertyInteger('IPSViewVisuToolkitInstance', 0);
            }
        }

        /** Validate schema 1, dropping invalid roles independently. No raw toolkit data is retained. */
        protected static function VisuToolkitDecode(string $json): array
        {
            if (strlen($json) > 65536) {
                return [];
            }
            $data = json_decode($json, true, 16);
            if (($data['version'] ?? null) !== 1 || !is_array($data['roles'] ?? null)) {
                return [];
            }
            $roles = [];
            foreach (self::VISU_TOOLKIT_MAP as $role => $_) {
                $value = $data['roles'][$role] ?? null;
                if (is_string($value) && preg_match('/^#[a-fA-F0-9]{6}$/D', $value)) {
                    $roles[$role] = strtoupper($value);
                }
            }
            $threshold = $data['contrast'] ?? null;
            return $roles === [] ? [] : [
                'roles'    => $roles,
                'contrast' => is_float($threshold) && $threshold >= 0.5 && $threshold <= 0.9 ? $threshold : 0.72
            ];
        }

        /** Update subscriptions after ApplyChanges. Never replace unrelated messages or references. */
        protected function ApplyVisuToolkit(): void
        {
            $this->VisuToolkitRefresh();
        }

        /** Handle only the selected instances. Let the module also process its own kernel-start message. */
        protected function HandleVisuToolkitMessage(int $sender, int $message): bool
        {
            if ($sender === 0 && $message === (defined('IPS_KERNELSTARTED') ? IPS_KERNELSTARTED : 10001)) {
                $this->VisuToolkitRefresh();
                return false;
            }
            if ($sender <= 0 || !in_array($sender, $this->VisuToolkitSelection(), true)
                || !in_array($message, self::VisuToolkitMessages(), true)) {
                return false;
            }
            if (!isset($this->VisuToolkitState()['sources'][$sender])) {
                return false;
            }
            $this->VisuToolkitRefresh($message === OM_UNREGISTER ? $sender : 0, $sender);
            return true;
        }

        /** Return the selected, existing Visu Core IDs for modules reconciling their own references. */
        protected function VisuToolkitReferences(): array
        {
            return array_values(array_filter(array_unique($this->VisuToolkitSelection()), fn (int $id): bool => $this->VisuToolkitCore($id) !== null));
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
            return $style;
        }

        /** CSS for additional static WebContent outputs with no HTML-SDK transport. */
        protected function VisuToolkitStatusCSS(bool $ipsView = false): string
        {
            $declarations = '';
            foreach ($this->VisuToolkitTokens($ipsView) as $key => $value) {
                $declarations .= $key . ':' . $value . ';';
            }
            return $declarations === '' ? '' : ':root{' . $declarations . '}';
        }

        /** Install a separate style layer. Consume palette updates without rebuilding the host page. */
        protected function VisuToolkitTileHTML(string $html): string
        {
            if (!str_contains($html, '</body>') || ($this->ReadPropertyInteger('VisuToolkitInstance') <= 0 && !$this->VisuToolkitAvailable())) {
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
                /^--symc-(on-)?(success|info|danger|warning)$/.test(key) && typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value));
            sheet.textContent = ':root{' + rules.map(([key, value]) => key + ':' + value).join(';') + '}';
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
            $items = [[
                'type'         => 'SelectInstance',
                'name'         => $ipsView ? 'IPSViewVisuToolkitInstance' : 'VisuToolkitInstance',
                'caption'      => $this->VisuToolkitText($ipsView ? 'source_ips' : 'source'),
                'validModules' => [self::VISU_TOOLKIT_MODULE]
            ]];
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
            $rows = [];
            $swatches = '';
            $y = 0;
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
                $rows[] = ['type' => 'Label', 'caption' => $label];
                $swatches .= '<rect x="4" y="' . ($y + 3) . '" width="40" height="22" rx="4" stroke="#828282" fill="' . $color . '"/>'
                    . '<text x="54" y="' . ($y + 20) . '">' . htmlspecialchars($label, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</text>';
                $y += 28;
            }
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="' . $y . '" viewBox="0 0 640 ' . $y
                . '" font-family="sans-serif" font-size="16"><rect width="100%" height="100%" fill="white"/>' . $swatches . '</svg>';
            $items[] = [
                'type'    => 'ExpansionPanel',
                'caption' => $this->VisuToolkitText('applied'),
                'items'   => [['type' => 'Image', 'image' => 'data:image/svg+xml;base64,' . base64_encode($svg), 'width' => '100%'], ...$rows]
            ];
            return $items;
        }

        private function VisuToolkitSelection(): array
        {
            $selection = [$this->ReadPropertyInteger('VisuToolkitInstance')];
            if (defined(static::class . '::VISU_TOOLKIT_IPSVIEW_ROLES')) {
                $selection[] = $this->ReadPropertyInteger('IPSViewVisuToolkitInstance');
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

        private function VisuToolkitRefresh(int $removed = 0, int $changed = 0): void
        {
            $selection = $this->VisuToolkitSelection();
            $old = $this->VisuToolkitState();
            if (!array_filter($selection) && !$old) {
                return;
            }
            $sources = [];
            foreach (array_unique($selection) as $id) {
                if ($id <= 0 || $id === $removed || ($status = $this->VisuToolkitCore($id)) === null) {
                    continue;
                }
                if ($changed && $changed !== $id && isset($old['sources'][$id])) {
                    $sources[$id] = $old['sources'][$id];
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
            }
            $messages = $this->GetMessageList();
            $refs = $this->GetReferenceList();
            foreach (array_diff(array_keys($old['sources'] ?? []), array_keys($sources)) as $id) {
                foreach (array_intersect(self::VisuToolkitMessages(), $messages[$id] ?? []) as $message) {
                    $this->UnregisterMessage($id, $message);
                }
                if (in_array($id, $refs, true)) {
                    $this->UnregisterReference($id);
                }
            }
            foreach (array_keys($sources) as $id) {
                foreach (array_diff(self::VisuToolkitMessages(), $messages[$id] ?? []) as $message) {
                    $this->RegisterMessage($id, $message);
                }
                if (!in_array($id, $refs, true)) {
                    $this->RegisterReference($id);
                }
            }
            $ownStart = $old['ownStart'] ?? false;
            if (array_filter($selection) && !in_array(IPS_KERNELSTARTED, $messages[0] ?? [], true)) {
                $this->RegisterMessage(0, IPS_KERNELSTARTED);
                $ownStart = true;
            } elseif (!array_filter($selection) && $ownStart) {
                $this->UnregisterMessage(0, IPS_KERNELSTARTED);
            }
            $state = array_filter($selection) ? ['sources' => $sources, 'ownStart' => $ownStart] : [];
            $tokens = $this->VisuToolkitTokens(false, $sources);
            $ipsColors = $this->VisuToolkitInherited(true, $sources) + $this->VisuToolkitTokens(true, $sources);
            $tile = ($old['tile'] ?? []) !== $tokens;
            $ips = ($old['ips'] ?? []) !== $ipsColors;
            if ($state) {
                $state['tile'] = $tokens;
                $state['ips'] = $ipsColors;
            }
            if ($state !== $old) {
                $this->SetBuffer('VisuToolkitColors', $state ? json_encode($state, JSON_THROW_ON_ERROR) : '');
            }
            if ($tile && method_exists($this, 'GetVisualizationTile')) {
                $this->UpdateVisualizationValue(json_encode(['type' => 'visu-toolkit-status', 'colors' => $tokens], JSON_THROW_ON_ERROR));
            }
            if ($changed && ($tile || $ips) && method_exists($this, 'RefreshVisuToolkitPages')) {
                $this->RefreshVisuToolkitPages($tile, $ips);
            }
        }

        private function VisuToolkitInherited(bool $ipsView, ?array $sources = null): array
        {
            $id = $this->VisuToolkitSelection()[(int) $ipsView] ?? 0;
            if ($id <= 0 || ($ipsView && $this->IPSViewStyleSource() !== self::IPSVIEW_STYLE_SOURCE_CUSTOM)) {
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

        /** OKLab lightness for the toolkit threshold, with a minimum 4.5:1 text contrast. */
        private static function VisuToolkitContrast(string $color, float $threshold): string
        {
            [$r, $g, $b] = array_map(static function (int $component): float
            {
                $c = $component / 255;
                return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, sscanf($color, '#%02x%02x%02x'));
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
