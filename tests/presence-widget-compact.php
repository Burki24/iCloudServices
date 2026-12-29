<?php

declare(strict_types=1);

ob_start();
require __DIR__ . '/presence-widget.php';
IPS_SetProperty($widgetID, 'IPSViewServerURL', '');
IPS_SetProperty($widgetID, 'EnableIPSView', true);
IPS_ApplyChanges($widgetID);
$compactID = IPS_GetObjectIDByIdent('IPSViewPresenceCompact', $widgetID);
$normalID = IPS_GetObjectIDByIdent('IPSViewPresence', $widgetID);
$check($compactID !== $normalID, 'WidgetCompact must be an additional output, retaining the normal variable.');
$check(str_contains(GetValue($compactID), '/compact/page') && !str_contains(GetValue($normalID), '/compact/page'), 'Both IPSView widgets must keep independent HTTP page routes.');
$check($request('GET', '', '/compact/page')[0] === 200, 'The compact HTTP shell must load.');
$shellCompact = $decodeWidget($request('GET', '', '/compact/page')[1]);
$check($shellCompact['state']['members'] === [] && $shellCompact['options']['variant'] === 'WidgetCompact', 'The public compact shell is private and explicitly identified.');
$token = $readAttribute->invoke($widget, 'StatusWidgetToken');
$compactModel = json_decode($request('POST', $token, '/compact')[1], true, 512, JSON_THROW_ON_ERROR);
$normalModel = json_decode($request('POST', $token)[1], true, 512, JSON_THROW_ON_ERROR);
$check($compactModel['options']['variant'] === 'WidgetCompact' && $normalModel['options']['variant'] === 'Widget', 'Cache routes must return the appropriate variant.');
$check(isset($compactModel['state']['members'][0]['zone']), 'Compact devices need an explicit zone without parsing localized status text.');
$check($compactModel['state']['members'][0]['detail'] === '' && $compactModel['state']['members'][0]['reason'] === '' && $compactModel['state']['summary']['detail'] === '', 'Compact state omits per-device details and aggregate counts.');
$check($compactModel['state']['members'][0]['detailLines'] === [], 'Compact payloads omit the separate distance and stay values too.');
$check($normalModel['state']['members'][0]['detail'] !== '', 'The normal widget retains its existing details.');
$check($normalModel['options']['design']['showSummary'] === true && $compactModel['options']['design']['showSummary'] === true, 'Both IPSView variants show the summary by default.');
$normalHTML = GetValue($normalID);
$compactHTML = GetValue($compactID);
ICPR_Update($widgetID);
$check(GetValue($normalID) === $normalHTML && GetValue($compactID) === $compactHTML, 'Data updates must not rewrite either HTML variable.');
IPS_SetProperty($widgetID, 'TileWidgetVariant', 'WidgetCompact');
IPS_SetProperty($widgetID, 'TileWidgetShowSummary', false);
IPS_ApplyChanges($widgetID);
$nativeCompact = $decodeWidget($widget->GetVisualizationTile());
$check($nativeCompact['options']['variant'] === 'WidgetCompact', 'The native tile follows the variant configured in the designer.');
$check(!str_contains($widget->GetVisualizationTile(), 'variant-switch') && !isset($nativeCompact['options']['variantStorageKey']), 'The tile has no variant toolbar or local preference overriding the designer.');
$check($nativeCompact['state']['members'][0]['detail'] === '' && $nativeCompact['state']['summary']['detail'] === '', 'Native compact output omits details and aggregate counts.');
$check($nativeCompact['options']['design']['pictureSize'] <= 36 && $nativeCompact['options']['design']['spacing'] <= 8, 'Native compact output retains its compact picture and spacing limits.');
$check($nativeCompact['options']['design']['showSummary'] === false && $nativeCompact['state']['summary']['label'] === $compactModel['state']['summary']['label'], 'Hiding the native summary must preserve the overall presence value.');
$check(json_decode($request('POST', $token, '/compact')[1], true, 512, JSON_THROW_ON_ERROR)['options']['design']['showSummary'] === true, 'The native setting must not hide either IPSView summary.');
IPS_SetProperty($widgetID, 'TileWidgetShowSummary', true);
IPS_SetProperty($widgetID, 'IPSViewWidgetShowSummary', false);
IPS_ApplyChanges($widgetID);
$check($decodeWidget($widget->GetVisualizationTile())['options']['design']['showSummary'] === true, 'The tile can restore its summary independently of IPSView.');
foreach (['', '/compact'] as $suffix) {
    $model = json_decode($request('POST', $token, $suffix)[1], true, 512, JSON_THROW_ON_ERROR);
    $check($model['options']['design']['showSummary'] === false && $model['state']['summary']['label'] !== '', 'The IPSView setting hides the summary in both variants without losing the aggregate.');
}
$check($widget->GetIPSViewHTML() !== $widget->GetIPSViewCompactHTML(), 'Native variant selection must not replace the full IPSView output.');
$widget->RequestAction('IPSViewHTMLRegenerateVariables', '');
$check(str_contains(GetValue($compactID), '/compact/page'), 'Regeneration must not overwrite compact HTML with normal HTML.');
$check(IPS_GetObjectIDByIdent('IPSViewPresence', $widgetID) === $normalID && IPS_GetObjectIDByIdent('IPSViewPresenceCompact', $widgetID) === $compactID, 'Reapplying configuration preserves both output IDs.');
$check($request('POST', '', '/compact')[0] === 403 && $request('GET', '', '/compact/page?x')[0] === 404, 'Compact endpoints require the same authentication and exact-path checks.');
IPS_SetProperty($widgetID, 'TileWidgetVariant', 'WidgetPictures');
IPS_SetProperty($widgetID, 'TileWidgetPhotos', false);
IPS_SetProperty($widgetID, 'IPSViewCompactPicturesOnly', true);
IPS_ApplyChanges($widgetID);
foreach ([$decodeWidget($widget->GetVisualizationTile()), json_decode($request('POST', $token, '/compact')[1], true, 512, JSON_THROW_ON_ERROR)] as $pictures) {
    $check($pictures['options']['variant'] === 'WidgetPictures' && $pictures['options']['design']['photos'] && !$pictures['options']['design']['showSummary'], 'Picture mode must suppress summary and enable photos.');
    $design = $pictures['options']['design'];
    $check(($design['autoSize'] ?? false) && $design['pictureSize'] === 96 && $design['ringWidth'] === 3 && $design['spacing'] === 10, 'Picture defaults are independent of text widget settings.');
    $check(array_keys($pictures['state']) === ['members'] && count($pictures['state']['members']) > 0, 'Picture mode must only deliver members.');
    foreach ($pictures['state']['members'] as $member) {
        $check(count($member) === 4 && !array_diff(array_keys($member), ['id', 'tone', 'presenceLabel', 'image']), 'No names or location details may reach the picture renderer.');
    }
}
foreach (['Tile', 'IPSView'] as $prefix) {
    $check(($fields[$prefix . 'PicturesAutoSize']['type'] ?? '') === 'CheckBox', 'Each designer needs its own automatic sizing switch.');
    foreach (['Size' => [24, 256], 'RingWidth' => [1, 10], 'Spacing' => [0, 50]] as $key => [$min, $max]) {
        $field = $fields[$prefix . 'Pictures' . $key];
        $check($field['type'] === 'NumberSpinner' && $field['minimum'] === $min && $field['maximum'] === $max, 'Incorrect picture control limits for ' . $prefix . $key);
    }
}
$full = json_decode($request('POST', $token)[1], true, 512, JSON_THROW_ON_ERROR)['options'];
foreach (['TilePicturesAutoSize' => false, 'TilePicturesSize' => 180, 'TilePicturesRingWidth' => 6, 'TilePicturesSpacing' => 0,
    'IPSViewPicturesSize'        => 300, 'IPSViewPicturesRingWidth' => 0, 'IPSViewPicturesSpacing' => 60] as $property => $value) {
    IPS_SetProperty($widgetID, $property, $value);
}
IPS_ApplyChanges($widgetID);
$tileDesign = $decodeWidget($widget->GetVisualizationTile())['options']['design'];
$webDesign = json_decode($request('POST', $token, '/compact')[1], true, 512, JSON_THROW_ON_ERROR)['options']['design'];
$check(!$tileDesign['autoSize'] && $tileDesign['pictureSize'] === 180 && $tileDesign['ringWidth'] === 6 && $tileDesign['spacing'] === 0, 'Manual tile values and zero gap must survive.');
$check($webDesign['autoSize'] && $webDesign['pictureSize'] === 256 && $webDesign['ringWidth'] === 1 && $webDesign['spacing'] === 50, 'Compact picture values must be bounded independently.');
$check($full['variant'] === 'Widget' && $full === json_decode($request('POST', $token)[1], true, 512, JSON_THROW_ON_ERROR)['options'], 'The full IPSView widget remains independent.');
IPS_SetProperty($widgetID, 'IPSViewPicturesAutoSize', false);
IPS_SetProperty($widgetID, 'IPSViewPicturesSize', 10);
IPS_SetProperty($widgetID, 'IPSViewPicturesRingWidth', 12);
IPS_SetProperty($widgetID, 'IPSViewPicturesSpacing', -1);
IPS_ApplyChanges($widgetID);
$webDesign = json_decode($request('POST', $token, '/compact')[1], true, 512, JSON_THROW_ON_ERROR)['options']['design'];
$check(!$webDesign['autoSize'] && $webDesign['pictureSize'] === 24 && $webDesign['ringWidth'] === 10 && $webDesign['spacing'] === 0, 'Manual IPSView values must respect the other limits.');
$check($tileDesign === $decodeWidget($widget->GetVisualizationTile())['options']['design'], 'Changing IPSView must preserve the tile settings.');
IPS_SetProperty($widgetID, 'TileWidgetVariant', 'Widget');
IPS_SetProperty($widgetID, 'IPSViewCompactPicturesOnly', false);
IPS_ApplyChanges($widgetID);
$restored = $decodeWidget($widget->GetVisualizationTile())['options']['design'];
$check(!$restored['photos'] && $restored['spacing'] === 20 && $restored['pictureSize'] === 48 && !isset($restored['autoSize']), 'The original tile settings must return after leaving picture mode.');
$check(json_decode($request('POST', $token, '/compact')[1], true, 512, JSON_THROW_ON_ERROR)['options']['design']['pictureSize'] === 36, 'The compact text widget keeps its existing size limit.');
IPS_SetProperty($widgetID, 'EnableIPSView', false);
IPS_ApplyChanges($widgetID);
$check($request('POST', $token, '/compact')[0] === 404 && IPS_VariableExists($compactID), 'Disabling output revokes compact access while retaining its variable.');
ob_end_clean();
echo "Additional WidgetCompact output, routes, privacy and native selection passed.\n";
