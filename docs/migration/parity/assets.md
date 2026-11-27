# Asset Management: side-by-side review

Spec §11.3. Reviewers: an `inventory` user of some academies whose role holds `asset_inventory`, `add_asset_inventory`,
`delete_asset_inventory`, `receive_asset`, `asset`, `add_asset`, `delete_asset`, `add_asset_type`, `delete_asset_type`,
`unit`, `add_unit` and `delete_unit` (menu group 9), and an admin.
Open CI3 (`/transport/inventory/asset_inventory`) and Laravel (`/transport2/assets`) on the same database.

- [ ] Stock: the same rows for the user's academies (CI3 shows every academy's), newest first, with academy, type,
      asset, last action, quantity, cost and date; the same rows for an academy, a type, an asset and a keyword (room
      or quantity).
- [ ] A stock row's page shows the same history as CI3's history pop-up (date, action, cost, opening, value, balance).
- [ ] Receive on the row's page and on the Receive page: CI3's list shows the new quantity and cost and a "Received"
      line with the date and remarks; an asset the academy did not have gets a new row.
- [ ] Scrap more than in stock is refused; Shift to another academy: the sending row goes down ("Shifted"), the
      receiving academy's row goes up ("Received", remarks "Shifted from …"), both visible in CI3.
- [ ] Add a stock row: a second row for the same academy and asset is refused; edit keeps the creator; the quantity is
      locked once the row has moved. Delete works only for a row that never moved.
- [ ] Import: the template downloads; a file with an unknown asset or academy shows the problem per row; saving
      records only the good rows, visible in CI3 as receipts.
- [ ] Summary: an academy's stock grouped by type, matching CI3's list filtered to that academy; the print page.
- [ ] CSVs (admin / inventory): CI3's columns; the stock CSV finishes (CI3's does not on the real data); history lines
      name the stock row's academy as CI3 does, and each line its own action (CI3 labelled scrap lines "Received").
- [ ] Asset types, units, assets: add, rename, deactivate (CI3 shows the status); delete refused while in use.
- [ ] Another academy's stock cannot be opened, edited, moved or deleted by URL (CI3 allowed it).
- [ ] `php artisan migration:compare assets` reports "All 10 cases match."

Deliberate differences from CI3 (AS1–AS6): `docs/superpowers/plans/2026-11-26-assets.md`.
