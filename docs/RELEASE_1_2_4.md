# Luna SmartCharge v1.2.4 (Build 10)

## Root cause of the unchanged smartphone interface

Releases through 1.2.3 updated the module metadata and the existing Symcon HTML tile, but the independently agreed smartphone HTML prototype had not yet been transferred to the module. A current version label is therefore not proof that the final smartphone design is installed.

## Changes

- The `SmartCharge/module.html` tile is now based on the agreed, reduced smartphone design rather than the earlier v1.2 tile layout.
- Actual Symcon values replace the demo values. The tile uses `__LUNA_INITIAL__` for startup data and `window.handleMessage()` for updates.
- UI actions use the existing `requestAction('UI', JSON.stringify({action,data}))` bridge. No new API credentials or additional cloud polling.
- The new vehicle image, start view, modes, departure planning, manual sessions, history, learning-model explanation, Light/Dark settings read from instance configuration, and subtle status glow are part of the installed tile.
- Glow: green while charging, yellow while paused, blue on OCPP Finishing or an estimated reached charge goal, no glow when disconnected/unknown.
- Existing SmartCharge instance, stored state, imported Symcon variable IDs, and separate Dashboard instance remain unchanged.
- No changes to the charging algorithm or live-control safety gating. Simulation remains the default.

## Updating the installed instance

1. Upload `library.json`, `SmartCharge/module.php`, `SmartCharge/module.html`, and `SmartCharge/form.json` from the update ZIP, keeping their repository paths.
2. Make a GitHub commit on the same branch configured in Symcon's Module Control.
3. In IP-Symcon Module Control, update the installed library.
4. Keep the existing controller instance, for example ID 14264. Call `IPS_ApplyChanges(14264)` only if needed, then reload the visualization (reopen its tile).
5. Open the Details page and choose Settings: the page must identify itself as `UI v1.2.4`.
6. If the user interface is still old, inspect server-side HTML with `IPS_GetVisualizationTile(14264)` and look for `id="hero-card"` and `UI v1.2.4`. If both are present, the client/tile is stale; re-add only the visualization tile, **not the instance**.

## Known limitations

- Symcon's module backend accepts the existing actions `mode`, `pause`, `skip`, `trip`, `entry`, and `createManual`. Only those actions are sent by this interface.
- Charging-finish color without an OCPP `Finishing` status is determined from an **estimated** vehicle SoC, not direct vehicle telemetry.
- The actual color/theme and photograph are configured in the Symcon instance, not persisted in the browser.
- Session timestamps already stored by the backend can be viewed but not edited from the vehicle popup; historical energy and battery readings can be corrected.
- Changes were tested with a mocked HTML-SDK bridge and the real module contract, but not on the user's running Symcon installation. Confirm safety settings before ever allowing live control.
