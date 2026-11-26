# Map Management, part 2: route maps — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Port the route half of CI3 Map Management: Map (`map/map`), All Vehicle Map (`student/view_vehicle_wise_route`, with add/remove students on stops) and Student's Heatmap (`map/academy_heatmap`), on Google Maps, with the route panel extra, server-side road legs and saved road distances, and CI3 hotfix round 8.

**Architecture:** Spec §9 module pattern, routes `maps.*`, `app/Livewire/Maps/*`, `app/Services/Maps/*`, `app/Queries/Maps/RouteQuery`. Road shapes come from CI3's `leg_route_cache` (`RouteLegs`, a port of `CommonModel::get_cached_leg_route`: one Google Directions call per new pair, shortest-km and least-time picks stored together, never expired). Distances from the academy come from Google Distance Matrix, 25 stops a call, saved in `lv_stop_distances` (user decision). Google is called from PHP only with the page's permission, at most a few calls per request; legs or distances not fetched yet are drawn straight / shown as "not measured yet" and fetched on the next load. Staff see only their academies (`App\Auth\StaffAcademies`), as CI3's pages but also on every data request (CI3's feeds had no check).

**Tech Stack:** Laravel 13, Livewire 4, Google Maps JS (`x-ui.google-map`), Laravel HTTP client (faked in tests), Pest 4 (+ browser).

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`. Facts: live CI3 `Map.php`, `Student.php` (`view_vehicle_wise_route` and its AJAX methods), `CommonModel::get_cached_leg_route`, views `map_management/map_view.php`, `academy_heatmap_view.php`, `student_management/view_vehicle_wise_route.php`.

## User decisions (2026-11-18)

- Google Maps; route panel on All Vehicle Map (stops in order, students per stop, route km from the saved road legs); **distance from academy = road distance, fetched once and saved**.

## CI3 facts

| Page (slug) | CI3 | Laravel |
|---|---|---|
| Map (`map`) | academies (multi, staff's academies) and/or one vehicle; each vehicle's assigned stoppages (`assign_stoppage_to_vehicle`, `unassigned=0`, `sort_order`) after its academy's location; show all / academy markers / route lines / stoppages; road legs km or least time | `/maps/routes` |
| All Vehicle Map (`view_vehicle_wise_route`) | academy and vehicle filters; each vehicle's latest route this year (`route_apk` status 1 since the financial year start; CI3 hard-coded 2026-04-06) with its stops (`students_route_apk`) and students, start point, parking (`last_parking_apk`); distance filter 0–10…50–100 km from the academy; route or students-only view; CSV; add a student to a stop / remove one by admission number (removing the last one deletes the stop row, as CI3) | `/maps/vehicles` |
| Student's Heatmap (`academy_heatmap`) | academies (multi) and zones; stops of the latest routes with student counts (stop location from the `stoppage` master when its name matches), academy totals, vehicle routes, self-transport students (home coordinates), saved schools; layers: stops, academies, routes, boundaries, heat, schools, self students | `/maps/heatmap` |

## Global Constraints

- Only `lv_` tables created; legacy tables written only where CI3 writes them (`students_route_apk.students`, delete of an emptied stop row).
- Every page, action and download: its slug (`map`, `view_vehicle_wise_route`, `academy_heatmap`) and the staff's academies.
- Google calls from PHP only through `RouteLegs` / `StopDistances`, with a timeout, a per-request cap, and never in tests (`Http::fake`).
- Student data (names, admission numbers, fathers' names, mobiles) only for the academies the user holds; all text escaped.
- TDD for every behaviour.

## Review Focus

1. A staff member never sees or changes stops, students or vehicles of an academy they do not hold, through any page, action or CSV.
2. Add/remove student: the stop must belong to the vehicle's latest route; the student active; a duplicate refused; removing the last student deletes the stop only after a confirmation that says so.
3. Road legs: cache hit never calls Google; a Google failure serves the cached km leg, else draws straight; zero-distance legs cached.
4. Distances: 25 per Distance Matrix call; a failed call stores nothing; "not measured yet" shown, never 0.
5. Latest route = this financial year (April–March), not a hard-coded date.

---

### Task 1: Foundation — RouteLegs, StopDistances, RouteQuery
### Task 2: Map page
### Task 3: All Vehicle Map (route panel, CSV, add/remove students)
### Task 4: Student's Heatmap
### Task 5: Wiring, parity, CI3 hotfix round 8, docs, review
