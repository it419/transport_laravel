# Material Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Move CI3's Material Management (three master lists: material types, material units, materials) into Laravel, writing the same rows CI3 and the billing screens (generator bills, trust-vehicle bills) read.

**Architecture:** The pattern of the Interview and Formats ports: Query + Service + Livewire pages with `x-ui` components, `LegacyIds` for ids (none of the three tables has `AUTO_INCREMENT`), `StorableText` on names, `PortedPages` + `Navigation::ROUTE_AREAS`, a `migration:compare material` case, a parity checklist. One shared Livewire component pattern for the three lists keeps them consistent.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` (§6, §8, §9 + amendment, §11). Module facts: `docs/migration/modules.md` § 3. CI3 source: `legacy/application/controllers/Material.php`, `legacy/application/views/admin/material_management/*.php`.

## CI3 facts

- `material_type` (28 rows): `material_type_id` PK, `material_type` varchar(100), `created_by` int, `added_date` datetime, `status` int.
- `material_unit` (15 rows): `material_unit_id` PK, `material_type_id` int (CI3 no longer writes it: the line is commented out, so new units get 0), `material_unit` varchar(100), `created_by`, `added_date`, `status`.
- `material` (789 rows): `material_id` PK, `material_name` varchar(100), `material_type_id`, `material_unit_id`, `created_by`, `added_date`, `status`.
- Referenced by `generator_bill_material` and `trust_vehicle_material` (type, unit and material ids).
- Menu (management type 5): `add_material_type`, `material_type`, `add_material_unit`, `material_unit`, `add_material`, `material`. There are no separate edit/delete/status slugs: the list permission allows everything on the list, the add permission opens the form (also for edits).
- Lists: all rows (active and inactive), newest `added_date` first; types and units search by name; materials filter by type and unit and show type and unit names ("NA" when missing). Each row: status toggle (confirm), delete (hard `DELETE` through `delete_row`, which takes the table and key from the request), edit.
- Duplicate rules: type name unique; unit name unique (on add: within the posted type, which is never stored; on edit: globally); material name + type + unit unique (on edit the check does not exclude the row itself, so saving an unchanged material fails with "This material already exist").
- Edit overwrites `created_by` and `added_date` and sets `status = 1` (re-activates the row).

## Decisions

| # | CI3 today | Laravel |
|---|---|---|
| M1 | Ids from the empty insert (no `AUTO_INCREMENT`). | `LegacyIds`. |
| M2 | Delete is a hard `DELETE` on any table named in the request; materials used on bills would leave those bills pointing at nothing. | Delete only rows nothing refers to (types/units: no material and no bill line; materials: no bill line), otherwise the button explains why and offers Deactivate. |
| M3 | Status is a GET link to `change_status` (any table). | Activate/Deactivate is a Livewire action on that table only, with a confirm, behind the list's add permission (Task 1 ruling: edit, status and delete need `add_material_type` / `add_material_unit` / `add_material`). |
| M4 | Edit overwrites `created_by`/`added_date` and re-activates the row; the material edit refuses unchanged saves. | Edit keeps `created_by`, `added_date` and `status`; duplicate checks exclude the row being edited. |
| M5 | Duplicate checks are exact-match SQL (MySQL's collation makes them case-insensitive). | Same rule through the same collation (`where name = ?`), trimmed. |
| M6 | Unit add posts a type that is never saved. | The unit form has no type field (new units keep `material_type_id = 0`, as CI3 writes today). |
| M7 | Lists load every row into a DataTable. | Server-side pagination (25), search, filters; the material form's type and unit lists show active rows only (CI3). |

## Tasks

- [ ] **1. Queries + service** (`app/Queries/Material/*`, `app/Services/Material/MaterialCatalog`): create/update/setStatus/delete for each list, duplicate checks (M4/M5), in-use checks (M2). Tests for each rule, ids, row shape like CI3, in-use refusal.
- [ ] **2. Types list + form** (`/material/types`, `/material/types/create`, `/material/types/{id}/edit`): permissions `material_type` / `add_material_type`; search; status toggle; delete with in-use message. Tests.
- [ ] **3. Units list + form** (`/material/units…`): same with `material_unit` / `add_material_unit`. Tests.
- [ ] **4. Materials list + form** (`/material`, `/material/create`, `/material/{id}/edit`): filters type/unit, names shown; form with active types/units. Tests.
- [ ] **5. Wiring + parity + docs**: `PortedPages` (6 paths), `ROUTE_AREAS`, `migration:compare material` (each list, plus each type filter), parity checklist, modules.md, CLAUDE.md, build, graphify, browser look-over.
