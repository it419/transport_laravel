# Management blocks Home: design

Date: 2026-11-17. Status: approved in conversation (user, 2026-11-17). Revised the same day from the user's reference
picture (a bento grid of dark blocks with big numbers and round-icon blocks): **the sidebar stays for now**, Home after
login becomes the blocks, and today's dashboard of charts opens from the sidebar.

## Purpose

Staff should reach their work from **blocks of the managements** they use, and inside each management from **blocks
of its pages**. Most users are on desktop PCs and laptops; pages should use the full width.

## What the user decided

| Question | Decision |
|---|---|
| Sidebar | **Kept** (for now), unchanged except a Dashboard link. |
| After login | Home (`/`) shows the **blocks**: a bento grid like the reference picture, then every management as a block. |
| Today's dashboard | Moves to `/dashboard`; opened from **Dashboard** in the sidebar (and a Dashboard block on Home). |
| A management | Clicking its block opens a page with **all its pages as blocks**; each opens the page. |
| Block content | Name, icon and **one live figure** where real data exists; otherwise the number of pages. |
| Colours | The app's **Navy + Gold** design system (navy blocks, gold for the most urgent figure), dark mode included. |

## Terms

- **Area**: one of the headings in `App\Shell\MenuArea::AREAS` (Fleet, People, Attendance, Fuel & Billing, Routes &
  Students, Office, Reports, More; "Home" holds My Incentive and is shown as "Personal").
- **Management**: a CI3 menu group (`management_type`, 53 active), placed in an area by `MenuArea::for()`.
- **Page**: a CI3 menu item (`menu`, `is_menu = 1`, 314), opened in Laravel when ported (`App\Shell\PortedPages`), else
  in CI3 through the SSO bridge (`sso.to-legacy`).

Who sees what is unchanged: `App\Shell\LegacyMenu::forUser()` (CI3's sidebar rule: admins everything; others the groups
in their `management_type_id` and the items whose slug they hold; nothing for staff with a disabled `staff_academy`).

## Design

### 1. Sidebar

- Stays as it is. Its Home section gains **Dashboard** (`route('dashboard')`, the charts page) under Home. CI3's own
  dashboard link, also called "Dashboard" today, is shown as "Dashboard (old system)" so the two are not confused.

### 2. Home (`/`, route `home`): the blocks

- **Top: a bento grid** in the picture's spirit (blocks of different sizes, big numbers):
  - a large **welcome block** (navy): greeting with the user's first name, role and today's date, how many managements
    and pages they can open, and a "Find any page" button that opens the Ctrl K palette;
  - one **figure block** per live figure the user has (number, label, management name; links to the filtered page). The
    most urgent (largest number above 0) is the tall **gold** block; the others are navy;
  - a light **Dashboard block** opening `/dashboard`.
- **Below: every management** the user can open, under its area heading: a block with the management's icon in a ring,
  its name, and its figure or page count. Clicking opens the management's page.
- No made-up charts or decorative shapes that look like data: numbers only where real data exists (design-system rule
  "show only real data").
- A user with no menu sees the welcome and Dashboard blocks and the CI3 message "You are not authorised to access this
  page."

### 3. A management's page (`/managements/{management}`, route `managements.show`)

- `{management}` is the `management_type_id`. A user who may not see that management gets 404 (not 403: it does not
  exist for them), using the same `LegacyMenu` data.
- Header: the management's name and area, page count; breadcrumb Home › Management.
- One block per page, in CI3 menu order: the page name; ported pages open the Laravel page; the others open CI3 through
  the bridge and carry a small "old system" mark. The management's live figure, if any, is shown in the header.

### 4. Live figures

- A registry `App\Shell\ManagementFigures` maps a management (by its CI3 menu paths, not by name, so renaming a group
  in CI3 does not break it) to one figure: a number, a short label, and the URL of the filtered page it comes from.
  Initial figures, all from queries the ported modules already have:
  - Vehicle Parking: last-parking reports to approve (`LastParkingQuery::pendingCount`, the user's academies).
  - Service Schedule: vehicles overdue for service (`ServiceScheduleQuery::overdueCounts`, the user's academies).
  - Strike & Settlement: pending strikes (`StrikeSettlementQuery::pendingCount`).
  - Document Management: vehicles with papers out (`DocumentQuery::issuedOut`).
- A figure is shown only if the user may open the page it links to; otherwise the block shows its page count.
- Figures are cached per user for 5 minutes (as the dashboard is today); a failing figure is logged and the block falls
  back to the page count, so Home never fails because of one module.
- New modules add their figure to the registry as they are ported.

### 5. Look

- `x-ui` styles, `MenuIcon` icons, semantic tokens plus the navy/gold palette tokens; dark mode (navy blocks become
  graphite surfaces). Desktop: 4–6 blocks per row; tablets 2–3; phones 1–2. No raw hex, no `{!! !!}`.

## Out of scope

- Removing the sidebar (a later step, once the blocks have been used).
- Favourites, recently used pages, or reordering blocks.
- Changing CI3's own menu or its permissions.
- New figures for modules not yet ported (they come with each module).

## Testing (test-first)

- Feature: which areas and management blocks an admin, a role with some groups, and staff with no menu see; the
  management page lists exactly the user's pages with ported/old-system links; 404 for a management the user cannot
  see; each figure (value, label, link) and its permission and academy limits; the fallback when a figure fails; the
  most urgent figure is the gold block; the dashboard at `/dashboard` and in the sidebar.
- Browser: Home → management → ported page; the old-system mark; Ctrl K from the welcome block; phone width and dark
  mode.
- Existing tests that open the dashboard through `route('home')` move to `route('dashboard')`.
