<?php

declare(strict_types=1);

// Use the production documents and transport envelope with the offline account stub.
ob_start();
require __DIR__ . '/modules.php';
ob_end_clean();

$now = time();
$firstBoundary->result = $envelope;
$firstBoundary->result['updatedAt'] = $now;
$firstBoundary->result['devices'] = [];
for ($index = 0; $index < 27; $index++) {
    $device = $syntheticDevice;
    $device['id'] = 'fixture-' . $index;
    $device['name'] = sprintf('Test %02d', $index);
    $device['model'] = 'iPhone';
    $device['deviceStatus'] = in_array($index, [3, 5], true) ? 201 : 200;
    $device['location']['timestamp'] = $now;
    $device['location']['isOld'] = in_array($index, [1, 5], true);
    if ($index === 2) {
        $device['location'] = null;
    } elseif ($index > 4) {
        $device['location']['longitude'] += 0.008;
    }
    $firstBoundary->result['devices'][] = $device;
}

$id = IPS_CreateInstance('{B67E8FEF-2144-4D93-88D0-FF6FEE4FC92F}');
IPS_ConnectInstance($id, $firstAccount);
IPS_SetProperty($id, 'EnableIPSView', true);
IPS_SetProperty($id, 'IPSViewUseTileDesign', false);
if (in_array('--toolkit', $argv, true)) {
    require __DIR__ . '/visu-core.php';
    IPS_SetProperty($id, 'VisuToolkitColorSource', $coreID);
    IPS_SetProperty($id, 'IPSViewVisuToolkitColorSource', $coreID);
    if (in_array('--design', $argv, true)) {
        $testColors['design'] = ['accentColor' => '#00CDAB', 'onAccentColor' => '#FFFFFF', 'defaultCardColor' => '#FFFFFF', 'onDefaultCardColor' => '#000000'];
        if (in_array('--dark-fixture', $argv, true)) {
            $testColors['design']['defaultCardColor'] = '#000000';
            $testColors['design']['onDefaultCardColor'] = '#FFFFFF';
        }
        IPS_SetProperty($id, 'VisuToolkitUseDesign', true);
        IPS_SetProperty($id, 'IPSViewVisuToolkitUseDesign', true);
        IPS_SetProperty($id, 'IPSViewAutoSelectionContrast', true);
    }
}
IPS_SetProperty($id, 'TileMarkerSize', 17);
IPS_SetProperty($id, 'IPSViewMarkerSize', 13);
if (in_array('--dark-fixture', $argv, true)) {
    IPS_SetProperty($id, 'IPSViewStyleSource', iCloudWoIst::IPSVIEW_STYLE_SOURCE_PRESET_DARK);
}
IPS_SetProperty($id, 'SelectedDevices', json_encode([[
    'DeviceKey' => 'account:' . $firstAccount . ':' . hash('sha256', 'fixture-1'),
    'Color'     => 0xFFEE11,
    'Symbol'    => 'initials',
    'Initials'  => 'T01'
]], JSON_THROW_ON_ERROR));
IPS_SetProperty($id, 'MapZones', json_encode([
    ['name' => 'North', 'latitude' => 51.25, 'longitude' => 7.5, 'radius' => 100],
    ['name' => 'South', 'latitude' => 51.2498, 'longitude' => 7.5, 'radius' => 90, 'color' => 0x268865]
], JSON_THROW_ON_ERROR));
IPS_ApplyChanges($id);
$map = IPS\InstanceManager::getInstanceInterface($id);
if (!in_array('--dark-fixture', $argv, true)) {
    $view = IPS_CreateMedia(MEDIATYPE_IPSVIEW);
    $map->MessageSink(time(), 0, MM_CREATE, [$view]);
    $output = IPS_GetObjectIDByIdent('IPSViewWoIst', $id);
    IPS_SetMediaContent($view, base64_encode(json_encode([
        'styles' => ['defaultFontFamily' => 'Roboto'],
        'pages'  => [['controls' => [['type' => 'IPSHTMLBox', 'objectId' => $output]]]]
    ], JSON_THROW_ON_ERROR)));
    $map->MessageSink(time(), $view, MM_UPDATE, []);
}
$map->Update();
$attribute = new ReflectionMethod($map, 'ReadAttributeString');
$path = '/hook/ICloudServicesWoIst' . $id;
$_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path . '/page'];
ob_start();
(new ReflectionMethod($map, 'ProcessHookData'))->invoke($map);
$page = ob_get_clean();
$check(http_response_code() === 200, 'The map shell must be available.');
if (isset($view)) {
    $check(strlen($page) < 1048576 && substr_count($page, '@font-face') === 1 && str_contains($page, 'font-family: "Roboto"'), 'The map shell must embed the inherited Roboto font once within the output limit.');
}
echo json_encode([
    'tile'    => $map->GetVisualizationTile(),
    'frame'   => $map->GetIPSViewHTML(),
    'page'    => $page,
    'state'   => $attribute->invoke($map, 'IPSViewTransportState'),
    'options' => ['page' => $path . '/page', 'token' => $attribute->invoke($map, 'IPSViewTransportToken')]
], JSON_THROW_ON_ERROR);
