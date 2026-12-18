# Catalog migration

Reference FECS main b3ca20e543fd3fca6967cf86d92045216198a966. Target codex/catalog-parity from eec4c7f.

## Completed work and verification
- 01 Hierarchy, banner and landing editors, ID links. Catalog controllers, repositories, services, native page, assets, content migration, CatalogBehaviorTest. MySQL 6 passed (65 assertions). EGO loaded Products and created and reopened a category with banner text.
- 02 ProductSeriesSummaryService and repository, SeriesSpecificationSummary, SeriesTestFrequency, CatalogBehaviorTest. MySQL 7 passed (79 assertions), including unit conversion, visibility, metadata, defaults and validation.
- 03 CSV column maps, import/export, ordering and truncate repositories, CatalogBehaviorTest. 15 MySQL tests passed across targeted runs, including 6,101-row snapshot, 6 Node tests passed. EGO exported and displayed history.
- 04 Media Library page, assets, controllers, routes, services, repositories, six-table migration, upload retention and tests. 4 media flows (49 assertions), 9 related regressions and 6 Filament cases passed. EGO uploaded and previewed PNG. Purge stays protected as in FECS.
- 05 SpecSearchController, service and repository. Bound filters, pagination, natural ordering, inquiry IDs, SPQ and PDF fallback. MySQL 2 passed (26 assertions). FECS search controls and stylesheet already matched.
- 06 Typst and LaTeX services, controller, compiler, global variable picker and CatalogDocumentTest. MySQL 17 passed (196 assertions) with real compilers, image staging, immutable PDFs and media bindings. EGO selected and saved a library image variable.
- 07 PublicProductApiController and service, CatalogRepository, routes, media aliases, Artisan index and CatalogBehaviorTest. 7 MySQL cases (153 assertions) covered all 13 endpoints, exact IDs, visibility, facets, slugs, summaries, PDF delivery, CLI and access. EGO verified live API and Passport isolation.
- Approved rollout applied only the two Catalog migrations to the existing Catalog database (13 to 21 tables). Both are recorded as batch 2. Original counts unchanged, including 526 nodes, 6,101 products and 53,984 fields. This initial schema rollout did not import any files or data. Consolidated MySQL regression 119 passed (1,001 assertions). EGO CSV upsert, filter, PDF canvas and 390px Media Library passed.
- Final checks. After fixes, targeted MySQL reruns passed (45 tests with 564 assertions and 7 with 168, overlapping), including duplicate reuse, invalid atomic mapping, disabled routes and LaTeX PDF relationships. Against FECS on disposable data, 27/27 public response payloads, 10/10 search cases, 6/6 media folder/list cases excluding host-specific links, and CSV bytes matched. All 218 non-sidebar view IDs, six FECS stylesheets and 28 built asset hashes checked. Pint, Catalog PHPStan, Composer validation, isolated npm ci, build, 6 Node tests, four framework caches and git diff --check passed. FECS and both HEADs rechecked, local changes preserved.

## Media Library and catalog refresh

- Reimported the FECS catalog into the existing Hub schema with the original identifiers and relative paths. Compared every shared column against FECS. Atomically exchanged the 13 related tables with identical definitions and verified all previous rows in a separate recovery database. The Hub connection, migrations and FECS remain unchanged.
- Active inventory includes 44 categories, 496 series, 6,313 products, 19,954 fields, 41,344 product values and 16,667 series values. Verified all 2,418 images and 496 PDFs by SHA-256 in storage/app/catalog/media, plus two CSV exports in storage/app/catalog/csv. Verified 8,742 aliases, 3,508 linked fields and every public file path. Every series has an available product image and datasheet. The 44 unassigned FECS images remain searchable in the library.
- Replaced the fixed light media theme and PDF frame with native Filament controls, theme colors, image thumbnails and the shared PDF.js viewer. EGO checked dark and light layouts, grid and list, 390px drawers and focus, file picker, series deep link, image previews and PDF navigation using isolated sign-in with the refreshed catalog. No embedded frames. Public A4K summary and both files returned HTTP 200 on the configured Hub host and matched source bytes. Build, Pint, 9 Node tests, 40 targeted MySQL tests (341 assertions) and git diff --check passed.

- Current release phase keeps the LaTeX, global Typst and series Typst interfaces off by default. CATALOG_TEMPLATE_UI_ENABLED=true restores all three together. The APIs and data are unchanged. EGO verified four remaining Catalog entries, a working series editor and Media Library, and HTTP 403 on all three direct Filament URLs. 26 MySQL tests (182 assertions), 9 Node tests, build, Pint and targeted PHPStan passed.

## Superworld WP Pro compatibility review

Verified on 18 December 2026 with a separate loopback WordPress copy, isolated MySQL tables, mail disabled and live Hub API responses. The working WordPress installation still points to FECS. The source plugin, WordPress configuration and FECS checkout were preserved.

| Check | Status | Evidence |
| --- | --- | --- |
| Consumer contract | PASS | WordPress accepted all 17 operations. Its client refuses redirects, requests the four Spec Search directory URLs and validates two distinct JSON error formats. |
| Hub routes and permissions | PASS | Apache now sends Catalog slash URLs directly to Laravel. Only the four read-only Spec Search directory operations are public. The PHP adapters still require Passport and the admin mount still requires a session. Hidden fields are excluded from public results, filters, full-text matching and sort values. |
| HTTP comparisons | PASS | 65 public API cases matched FECS, including all 13 endpoints, query variants, validation and method errors. Ten Spec Search cases matched on status, data and media filenames. Media links use registered public aliases so private storage stays protected. |
| Catalog and media | PASS | All 3,188 FECS comparisons also passed the WordPress response validator across 44 categories, 496 series and 6,313 parts. The Laravel HTTP kernel served all 2,914 public aliases with the expected MIME type and SHA-256, including 2,418 images and 496 PDFs. |
| WordPress synchronization | PASS | Two consecutive full runs completed all 2,032 work items each. The snapshot contained 540 nodes, 496 series and 6,313 parts. WordPress generated 496 distinct series routes. Tree, series and unpaged search also worked from the snapshot during a simulated outage. |
| Browser | PASS | EGO verified the landing page, EMC category, A4K series, images, datasheet links, search, filters, paging, sorting, two-part loss analysis and inquiry cart. General and Automotive returned 4,708 and 1,605 parts. At 390 px, all five page types fit the viewport. Mobile selection and quantity changes persisted in the cart. |
| Inquiry submission and external mail | UNVERIFIED | Testing stopped at the populated cart. No inquiry was submitted or sent. |
| Regression suite | PASS | 123 Catalog and 11 Passport tests passed on isolated MySQL. Nine Node tests, a clean Node 24 build, Pint, targeted PHPStan, Composer validation and isolated framework caches passed. |
| Dependency audit | FAIL | Composer reported 129 existing advisories across 29 packages. No dependencies were changed. |
| Deployment checks | UNVERIFIED | No production cutover or Linux backup integration run. The code graph was unavailable, so the audit used current source, direct HTTP requests, application tests and the isolated WordPress site. |

Hub changes are confined to the Apache rewrite, Catalog route registration and service bindings, hierarchy output, specification queries and media resolution, plus Catalog behavior tests. The first parallel synchronization received two HTTP 500 responses during a Redis connection failure. It retained the earlier snapshot. Check Redis availability and the effective Hub environment before any approved cutover.

After a separately approved base URL change, run a full WordPress product sync. Snapshots are keyed by backend URL and Spec Search route style. The 362 absolute FECS image lookups will use Hub's public images unless remapped. The 496 series and 42 category attachment mappings are independent of the host. No remapping or live cutover was performed.

Current batch and exact next action — The migration, data refresh and isolated compatibility review are complete. Keep codex/catalog-parity unmerged and WordPress on FECS pending a separate switch decision. Preserve the recovery database.

Remaining blockers — No Catalog implementation blocker identified. LaTeX and series Typst previews have automated coverage only, per user decision after the EGO space closed. Composer audit found 129 advisories in 29 existing packages. Dependency updates were excluded.
