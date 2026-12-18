# Frontend visual and interaction follow-up — 18 December 2026

## Scope of this patch

This follow-up targets defects confirmed in the repository source. It is a focused correction pass, not a claim that every frontend/backend path has been manually exercised in a live WordPress browser session.

## Confirmed findings and corrections

### HelpCenter search overlay

The critical header stylesheet lowered the header to `z-index:900` when search became active, applied `filter:blur(6px)` to the entire header, and disabled its pointer events. The backdrop was at `z-index:1000`. The dropdown's higher child z-index could not escape the header's lower stacking context, so suggestions could appear blurred or inaccessible.

The replacement layer keeps the backdrop at z-index 1200, the sticky header at 1300, the hero search portal at 1301, and the suggestion list at 1302/1303. The active header is not filtered or pointer-disabled; the suggestion list gets a solid white surface and no backdrop filter. The hero portal JavaScript now assigns the same z-index order.

### Header search alignment

The desktop header previously used unequal left and right grid tracks (`1fr` and `auto`), so the search field was not geometrically centered. It now uses equal flexible side tracks around a bounded center search track. At narrow widths, the existing two-row layout is retained: logo/navigation on row one and the search field centered across row two.

### Icon and button alignment

A shared Font Awesome 7.3.1 stylesheet is now used by the HelpCenter and HCK admin/customer shells. HCK previously loaded 6.5.1 while HelpCenter loaded 7.3.1.

The HelpCenter customer/admin and HCK admin/customer stylesheets now normalize known icon tiles and inline SVG/glyph alignment. Primary action buttons center their icon/text content and allow long labels to wrap rather than forcing adjacent controls to overlap.

## Automated regression coverage added

`tests/test-frontend-search-icons-layout.mjs` checks:
- symmetric desktop header tracks and the compact mobile header rows;
- backdrop/header/portal/dropdown stacking order;
- absence of the active-header blur and pointer-blocking regression;
- Font Awesome version consistency across both product shells;
- icon-box, SVG, and button-label alignment rules.

The test is wired into `.github/workflows/test-plugin.yml`.

## Areas not represented as end-to-end browser verification

- Actual icon font delivery/rendering depends on the production browser, CSP, CDN availability and cache state.
- Real visual centering/overlap needs browser screenshots across representative desktop/tablet/mobile viewport widths.
- Every dashboard control still requires its corresponding live workflow check (agent claim/reply/assignment, ticket lifecycle, notifications, settings persistence, queue transitions, etc.). Existing repository regression tests cover many of those behaviours, but this patch does not claim that each was clicked manually in production.
- PHP/JavaScript syntax and regression results are pending the pull-request CI run for this branch.
