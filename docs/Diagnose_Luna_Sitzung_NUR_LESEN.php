<?php
/**
 * Standalone IP-Symcon diagnostic for ongoing Luna charging sessions.
 * Read-only: no API calls, no RequestAction, no credentials/RAW JSON output.
 */
declare(strict_types=1);
$parent = 25848; // category with CA_LUNA_* variables
$smart = 14264;  // existing SmartCharge instance
$ids = [
    'CA_LUNA_CP_STATUS', 'CA_LUNA_CONNECTOR_STATUS',
    'CA_LUNA_SESSION_ID', 'CA_LUNA_START', 'CA_LUNA_END',
    'CA_LUNA_TOTAL_KWH', 'CA_LUNA_POWER_KW', 'CA_LUNA_RAW'
];
echo "=== SMARTCHARGE / LUNA SESSION - NUR LESEN ===\n";
echo 'Zeit: ' . date('Y-m-d H:i:s') . "\n";
if (!IPS_ObjectExists($parent)) {
    echo "Fehler: Kategorie {$parent} nicht vorhanden.\n";
} else {
    foreach ($ids as $ident) {
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        if ($id === false || !IPS_VariableExists((int)$id)) {
            echo str_pad($ident, 30) . " NICHT VORHANDEN\n";
            continue;
        }
        $meta = IPS_GetVariable((int)$id);
        $age = max(0, time() - (int)($meta['VariableUpdated'] ?? 0));
        // Do not output RAW payload: may include sensitive account metadata.
        $value = ($ident === 'CA_LUNA_RAW') ? '[Inhalt aus Datenschutzgruenden ausgeblendet]' : GetValue((int)$id);
        echo str_pad($ident, 30) . ' ID=' . $id . ' | ' . (string)$value . ' | Alter=' . $age . "s\n";
    }
}
if (IPS_InstanceExists($smart)) {
    echo "\nSmartCharge Instanz {$smart}:\n";
    foreach (['ChargeEnergy','ActiveApiSession','SessionSyncStatus','DataQuality'] as $ident) {
        $id = @IPS_GetObjectIDByIdent($ident, $smart);
        if ($id !== false && IPS_VariableExists((int)$id)) {
            echo str_pad($ident, 23) . ': ' . (string)GetValue((int)$id) . "\n";
        }
    }
}
echo "\nHinweis: CA_LUNA_TOTAL_KWH ist ein Cloud-Feld. Bitte am echten Ladevorgang pruefen,\n";
echo "ob es ein pro-Session-Zaehler oder ein Gesamtzaehler ist.\n";
