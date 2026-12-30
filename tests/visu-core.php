<?php

declare(strict_types=1);

final class SyntheticVisuCore extends IPSModuleStrict
{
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
$metadata->setValue(null, $modules);
$coreID = IPS_CreateInstance($coreModule);
IPS_ApplyChanges($coreID);
