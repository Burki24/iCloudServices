<?php

declare(strict_types=1);

require_once (getenv('SYMCON_MODULE_CI_ROOT') ?: dirname(__DIR__, 2) . '/Symcon_ModuleCI') . '/php-tests/scripts/VisuToolkitCheck.php';
VisuToolkitCheck::colors(dirname(__DIR__));

ob_start();
require __DIR__ . '/modules.php';
ob_end_clean();
require __DIR__ . '/visu-core.php';

$firstBoundary->result = $envelope;
$firstBoundary->commands = [];
$ids = ['Device' => $createDevice($firstAccount)];
foreach (['WoIst', 'Presence', 'Photos'] as $name) {
    $module = json_decode(file_get_contents(dirname(__DIR__) . '/iCloud ' . $name . '/module.json'), true, 16, JSON_THROW_ON_ERROR);
    $id = IPS_CreateInstance($module['id']);
    $ids[$name] = $id;
    if ($name !== 'Photos') {
        IPS_ConnectInstance($id, $firstAccount);
    }
    IPS_SetProperty($id, 'EnableIPSView', true);
    if ($name === 'WoIst') {
        IPS_SetProperty($id, 'IPSViewUseTileDesign', true);
        IPS_SetProperty($id, 'TileCurrentColor', 0x332211);
    }
    IPS_ApplyChanges($id);
}

$ipsCSS = static function (object $instance, string $name, bool $compact = false): string
{
    $call = static fn (string $method, ...$args) => (new ReflectionMethod($instance, $method))->invoke($instance, ...$args);
    if ($name === 'WoIst') {
        return json_decode($call('ReadAttributeString', 'IPSViewTransportState'), true, 64, JSON_THROW_ON_ERROR)['options']['design']['themeCSS'];
    }
    if ($name === 'Photos') {
        return $call('PhotoModelOptions', true)['themeCSS'];
    }
    $_SERVER = [
        'REQUEST_METHOD'             => 'POST',
        'REQUEST_URI'                => '/hook/' . $call('StatusWidgetHookName') . ($compact ? '/compact' : ''),
        'HTTP_X_STATUS_WIDGET_TOKEN' => $call('ReadAttributeString', 'StatusWidgetToken')
    ];
    ob_start();
    $call('ProcessHookData');
    $response = ob_get_clean();
    if (http_response_code() !== 200) {
        throw new RuntimeException('Authenticated presence state was unavailable.');
    }
    return json_decode($response, true, 64, JSON_THROW_ON_ERROR)['options']['themeCSS'];
};
$lookup = static function (array $items) use (&$lookup): array
{
    $fields = [];
    foreach ($items as $item) {
        if (isset($item['name'])) {
            $fields[$item['name']] = $item;
        }
        $fields += $lookup($item['items'] ?? []);
    }
    return $fields;
};
$keys = [
    'WoIst'    => ['info', 'ok', 'warning', 'error', 'neutral', 'all', 'blue', 'violet'],
    'Presence' => ['info', 'ok', 'warning', 'error', 'neutral', 'violet'],
    'Photos'   => ['info', 'warning', 'error', 'violet'],
    'Device'   => ['info', 'ok', 'warning', 'error', 'neutral', 'violet']
];
foreach ($ids as $name => $id) {
    $instance = IPS\InstanceManager::getInstanceInterface($id);
    $hasIPSView = $name !== 'Device';
    $form = static fn () => $lookup(json_decode($instance->GetConfigurationForm(), true, 128, JSON_THROW_ON_ERROR)['elements']);
    VisuToolkitCheck::form(json_decode($instance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR)['elements'], $coreID, $hasIPSView);
    $fields = $form();
    $check(isset($fields['VisuToolkitDesignSelection'], $fields['TileAutoSelectionContrast']) && isset($fields['IPSViewVisuToolkitDesignSelection'], $fields['IPSViewAutoSelectionContrast']) === $hasIPSView, $name . ' must offer a single selector per available output.');
    IPS_SetProperty($id, 'VisuToolkitInstance', $coreID);
    IPS_ApplyChanges($id);
    $legacy = $instance->GetVisualizationTile();
    $check(str_contains($legacy, '--symc-warning:#AB731C') && !str_contains($legacy, '--visu-toolkit-warning:'), $name . ' preserves status-only links.');
    IPS_SetProperty($id, 'VisualizationThemeUseCustomColors', true);
    IPS_SetProperty($id, 'VisualizationThemeWarningColor', 0x123456);
    IPS_ApplyChanges($id);
    $check(!str_contains($instance->GetVisualizationTile(), '--symc-warning:#AB731C'), $name . ' keeps the local priority in legacy mode.');
    $before = $hasIPSView ? $ipsCSS($instance, $name) : '';
    IPS_SetProperty($id, 'VisuToolkitColorSource', $coreID);
    IPS_ApplyChanges($id);
    $tile = $instance->GetVisualizationTile();
    $styles = [$tile];
    if ($hasIPSView) {
        $check($before === $ipsCSS($instance, $name), $name . ' keeps IPSView independent.');
        IPS_SetProperty($id, 'IPSViewVisuToolkitColorSource', $coreID);
        IPS_ApplyChanges($id);
        $styles[] = $ipsCSS($instance, $name);
        if ($name === 'Presence') {
            $styles[] = $ipsCSS($instance, $name, true);
        }
    }
    foreach ($styles as $style) {
        foreach ($testColors['roles'] + $testColors['palette'] as $key => $color) {
            $check(str_contains($style, '--visu-toolkit-' . $key . ':' . $color) === in_array($key, $keys[$name], true), $name . ' unexpected binding for ' . $key);
        }
    }
    $savedColors = $testColors;
    $testColors['design'] = ['accentColor' => '#00CDAB', 'onAccentColor' => '#FFFFFF', 'defaultCardColor' => '#FFFFFF', 'onDefaultCardColor' => '#000000'];
    IPS_SetProperty($id, 'VisuToolkitUseDesign', true);
    if ($hasIPSView) {
        IPS_SetProperty($id, 'IPSViewVisuToolkitUseDesign', true);
    }
    IPS_ApplyChanges($id);
    $check(str_contains($instance->GetVisualizationTile(), '--visu-toolkit-design-accent:#00CDAB;'), $name . ' inherits the design accent.');
    if ($hasIPSView) {
        $check(str_contains($ipsCSS($instance, $name), '--visu-toolkit-selection-text:#FFFFFF;'), $name . ' keeps the supplied foreground by default.');
        IPS_SetProperty($id, 'IPSViewAutoSelectionContrast', true);
        IPS_ApplyChanges($id);
        foreach ($name === 'Presence' ? [false, true] : [false] as $compact) {
            $check(str_contains($ipsCSS($instance, $name, $compact), '--visu-toolkit-selection-text:#000000;'), $name . ' corrects IPSView text.');
        }
        IPS_SetProperty($id, 'IPSViewVisuToolkitUseDesign', false);
    }
    $check(str_contains($instance->GetVisualizationTile(), '--visu-toolkit-on-accent:#FFFFFF;'), $name . ' keeps tile contrast independent.');
    IPS_SetProperty($id, 'TileAutoSelectionContrast', true);
    $testColors['design']['onDefaultCardColor'] = '#FFFFFF';
    IPS_ApplyChanges($id);
    $check(str_contains($instance->GetVisualizationTile(), '--visu-toolkit-selection-text:#000000;'), $name . ' corrects white on a light tile.');
    $testColors = $savedColors;
    IPS_SetProperty($id, 'VisuToolkitUseDesign', false);
    IPS_ApplyChanges($id);
    if ($name === 'Presence') {
        $check(str_contains($tile, '[data-tone="neutral"] { --status-color: var(--visu-toolkit-neutral, var(--symc-info))'), 'Absence uses neutral with the existing local information color as fallback.');
        $check(str_contains($tile, '#empty { color: var(--visu-toolkit-info,'), 'Information is reserved for the empty list.');
        $testColors['roles']['info'] = $testColors['roles']['ok'];
        $instance->MessageSink(time(), $coreID, IM_CHANGESETTINGS, []);
        $fields = $form();
        $check(!$fields['VisualizationThemeInformationColor']['enabled'] && !$fields['IPSViewStyleInformationColor']['enabled'], 'Neutral locks both local absence colors.');
        foreach (['TileDesignerGuide', 'IPSViewDesignerGuide'] as $guide) {
            $legend = implode(' ', array_column($fields[$guide]['items'], 'caption'));
            $check(str_contains($legend, '#909192 — Absent members'), $guide . ' must identify absent members even when info and ok match.');
            $check(str_contains($legend, '#228877 — Empty member list'), $guide . ' must identify the empty list.');
        }
        foreach ([false, true] as $compact) {
            $css = $ipsCSS($instance, $name, $compact);
            $check(str_contains($css, '--visu-toolkit-neutral:#909192') && str_contains($css, '--visu-toolkit-ok:#228877'), 'Both IPSView variants distinguish absence from presence.');
        }
        unset($testColors['roles']['neutral']);
        $instance->MessageSink(time(), $coreID, IM_CHANGESETTINGS, []);
        $fields = $form();
        $check(($fields['VisualizationThemeInformationColor']['enabled'] ?? true) && ($fields['IPSViewStyleInformationColor']['enabled'] ?? true), 'Missing neutral unlocks both local absence colors even when info is available.');
        $check(!str_contains($instance->GetVisualizationTile(), '--visu-toolkit-neutral:') && !str_contains($ipsCSS($instance, $name), '--visu-toolkit-neutral:'), 'No stale neutral override remains.');
    }
    $testColors = ['version' => 1, 'roles' => []];
    $instance->MessageSink(time(), $coreID, IM_CHANGESETTINGS, []);
    $check(!str_contains($instance->GetVisualizationTile(), '--visu-toolkit-warning:') && $form()['VisualizationThemeWarningColor']['enabled'], $name . ' unlocks local colors when the palette is unavailable.');
    $check(!$hasIPSView || $before === $ipsCSS($instance, $name), $name . ' removes stale IPSView colors.');
    $testColors = $savedColors;
    $instance->MessageSink(time(), $coreID, IM_CHANGESETTINGS, []);
    $fields = $form();
    foreach ($hasIPSView ? ['TileDesignerGuide', 'IPSViewDesignerGuide'] : ['TileDesignerGuide'] as $guide) {
        $legend = implode(' ', array_column($fields[$guide]['items'], 'caption'));
        foreach ($keys[$name] as $key) {
            $check(str_contains($legend, ($testColors['roles'] + $testColors['palette'])[$key]), $name . ' missing ' . $key . ' in ' . $guide);
        }
    }
    $check(!$fields['VisualizationThemeWarningColor']['enabled'] && !$fields['VisualizationThemeAccentColor']['enabled'] && $fields['VisualizationThemeTextColor']['enabled'], $name . ' locks only linked fields.');
    if ($name === 'WoIst') {
        $calls = $firstBoundary->commands;
        $testColors['palette']['blue'] = '#AABBCC';
        $instance->MessageSink(time(), $coreID, IM_CHANGESETTINGS, []);
        $check(str_contains($ipsCSS($instance, $name), '--visu-toolkit-blue:#AABBCC') && $calls === $firstBoundary->commands, 'Refresh the cached map style without polling the account.');
        $testColors['palette']['blue'] = 'invalid';
        $instance->MessageSink(time(), $coreID, IM_CHANGESETTINGS, []);
        $check(!str_contains($ipsCSS($instance, $name), '--visu-toolkit-blue:') && ($form()['TileCurrentColor']['enabled'] ?? true), 'A partial palette unlocks the missing marker color.');
        $check(IPS_GetProperty($id, 'TileCurrentColor') === 0x332211, 'The map keeps its saved current color.');
        $testColors['palette']['blue'] = '#1256BC';
    }
    if ($hasIPSView) {
        IPS_SetProperty($id, 'IPSViewStyleSource', $instance::IPSVIEW_STYLE_SOURCE_PRESET_DARK);
        IPS_ApplyChanges($id);
        $check(!str_contains($ipsCSS($instance, $name), '--visu-toolkit-'), $name . ' keeps the protected style.');
        IPS_SetProperty($id, 'IPSViewStyleSource', $instance::IPSVIEW_STYLE_SOURCE_CUSTOM);
        IPS_SetProperty($id, 'IPSViewVisuToolkitColorSource', 0);
    }
    IPS_SetProperty($id, 'VisuToolkitColorSource', 0);
    IPS_ApplyChanges($id);
    $check((!$hasIPSView || $before === $ipsCSS($instance, $name)) && IPS_GetProperty($id, 'VisualizationThemeWarningColor') === 0x123456, $name . ' restores saved styles.');
    $check(!in_array($coreID, IPS_GetReferenceList($id), true) && !str_contains($instance->GetVisualizationTile(), '--visu-toolkit-warning:'), $name . ' releases the source.');
}
echo "Visu Toolkit color bindings passed.\n";
