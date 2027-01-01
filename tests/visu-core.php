<?php

declare(strict_types=1);

final class SyntheticVisuCore extends IPSModuleStrict
{
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyInteger('Visualization', 0);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetStatus(102);
    }
}

function WWXVT_GetColors(int $instanceID): string
{
    return json_encode($GLOBALS['testColors'], JSON_THROW_ON_ERROR);
}

$testColors = [
    'version' => 1,
    'roles'   => ['all' => '#554433', 'neutral' => '#909192', 'info' => '#2468AC', 'ok' => '#228877',
        'warning'       => '#AB731C', 'error' => '#C53756', 'event' => '#101112', 'task' => '#202122'],
    'palette' => ['blue' => '#1256BC', 'violet' => '#894CC1', 'orange' => '#D46633']
];
$coreModule = '{C0B877FD-7401-CC8A-068A-14DD88B619F5}';
$metadata = new ReflectionProperty(IPS\ModuleLoader::class, 'modules');
$modules = $metadata->getValue();
$modules[$coreModule] = array_replace($modules['{DEA72AD7-7877-4392-B64F-055B63D1E5C4}'], ['Class' => SyntheticVisuCore::class, 'ModuleID' => $coreModule, 'ModuleName' => 'Visu Core']);
$tileModule = '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}';
$modules[$tileModule] = array_replace($modules[$coreModule], ['ModuleID' => $tileModule, 'ModuleName' => 'Tile Visualization']);
$metadata->setValue(null, $modules);
$visualization = IPS_CreateInstance($tileModule);
IPS_ApplyChanges($visualization);
$coreID = IPS_CreateInstance($coreModule);
IPS_SetProperty($coreID, 'Visualization', $visualization);
IPS_ApplyChanges($coreID);
