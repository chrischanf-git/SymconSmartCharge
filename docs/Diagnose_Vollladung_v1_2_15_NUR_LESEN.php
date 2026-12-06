<?php
/**
 * SmartCharge 1.2.15: reine Abfrage der letzten Vollladungsentscheidung.
 * Keine RequestAction, keine Eigenschaftsaenderung, keine Cloud-Anfrage.
 */
declare(strict_types=1);
$smartChargeId = 14264;
$lunaParentId = 25848;
function diagValue(int $parent, string $ident): string
{
    if (!IPS_ObjectExists($parent)) return 'Kategorie/Instanz fehlt';
    $id = @IPS_GetObjectIDByIdent($ident, $parent);
    if ($id === false || !IPS_VariableExists((int)$id)) return 'Variable nicht vorhanden';
    $value = GetValue((int)$id);
    if (is_bool($value)) $value = $value ? 'TRUE' : 'FALSE';
    if (!is_scalar($value)) $value = json_encode($value);
    $last = (int)(IPS_GetVariable((int)$id)['VariableUpdated'] ?? 0);
    return (string)$value . ($last > 0 ? ' | letzter Wert vor ' . max(0, time() - $last) . ' s' : '');
}
echo "=== SmartCharge v1.2.15: 100%-Erkennung (NUR LESEN) ===\n";
foreach (['FullChargeStatus','VehicleSoC','ChargeEnergy','SessionSyncStatus','ActiveApiSession','Reason'] as $name) {
    echo str_pad('SmartCharge / ' . $name, 46) . diagValue($smartChargeId, $name) . "\n";
}
foreach (['CA_LUNA_CONNECTOR_STATUS','CA_LUNA_CP_STATUS','CA_LUNA_POWER_KW',
          'CA_LUNA_ENABLE','CA_LUNA_TOTAL_KWH','CA_LUNA_SESSION_ID','CA_LUNA_RAW'] as $name) {
    if ($name === 'CA_LUNA_RAW') {
        echo "Luna RAW: Statusaktualisierung und JSON-Inhalt bitte in der Konsole ansehen (kein Token-Dump).\n";
    } else {
        echo str_pad('Luna / ' . $name, 46) . diagValue($lunaParentId, $name) . "\n";
    }
}
echo "Hinweis: 100 % sind ohne Fahrzeug-API nur aus AC-Energie und Ladeende abgeschaetzt.\n";
