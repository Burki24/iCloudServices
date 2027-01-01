<?php

declare(strict_types=1);

namespace ICloudServices;

/** Shared form structure inside this library; illustrations and mappings remain module-specific. */
trait DesignerColorGuide
{
    /**
     * Uses the existing central translation and asset contracts. Labels are
     * [key, English fallback, optional catalog]; an empty key is module-owned.
     */
    protected function BuildDesignerColorGuide(string $name, string $title, string $hint, string $asset, array $roles, array $labels, array $notes = []): array
    {
        $german = $this->NormalizeHelperTranslationLanguage($this->ResolveHelperTranslationLanguage()) === 'de';
        $items = [
            ['type' => 'Label', 'caption' => $this->Translate($hint)],
            ['type' => 'Image', 'name' => $name, 'width' => '100%', 'image' => trim($this->VisualizationAsset($asset . ($german ? '-de' : '') . '.image'))]
        ];
        $number = 1;
        foreach ($roles as $role => $description) {
            [$key, $fallback] = $labels[$role];
            $label = $key === '' ? $this->Translate($fallback)
                : $this->TranslateHelperText($labels[$role][2] ?? 'IPSViewStyleHelper', $key, $fallback);
            $items[] = ['type' => 'Label', 'caption' => $number++ . '. ' . $label . ' (' . $role . '): ' . $this->Translate($description)];
        }
        foreach ($notes as $note) {
            $items[] = ['type' => 'Label', 'caption' => $this->Translate($note)];
        }
        return ['type' => 'ExpansionPanel', 'caption' => $this->Translate($title), 'items' => $items];
    }
    /** Explain each effective color next to the module's schematic example. */
    private function WithToolkitLegend(array $guide, bool $ipsView, array $uses): array
    {
        // Another library may already have loaded the status-only helper.
        if (!method_exists($this, 'VisuToolkitColors')) {
            return $guide;
        }
        foreach ($this->VisuToolkitColors($ipsView) as $key => $color) {
            if ($key === 'violet' && method_exists($this, 'VisuToolkitSelectionColors') && $this->VisuToolkitSelectionColors($ipsView)) {
                continue;
            }
            $guide['items'][] = [
                'type'    => 'Label',
                'caption' => $this->VisuToolkitColorLabel($key) . ' · ' . $color . ' — ' . $this->Translate($uses[$key])
            ];
        }
        return $guide;
    }
}
