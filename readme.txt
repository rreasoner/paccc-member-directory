=== PACCC Member Directory ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPL-2.0-or-later

Member directory for the Professional Animal Care Certification Council.

== Description ==

Admin side (Member Directory in the left sidebar):
* Sortable, searchable members table: State, Business Name, Member Name, Certification(s), Unique Link (member number + "Copy Unique Link" button).
* Edit / Delete row actions, "Add New" at the top.
* Add/Edit form: Member Number (auto-assigned, 7 digits, unique, editable), Business Name, Member Name, Certification(s) checklist (defaults: CPACP, CPACM, CPACO) with "+ Add a certification", Address 1, Address 2, City, State dropdown (all US states + DC), Zip.
* Directory Settings box: pick the frontend page unique links should point at (auto-detected from the shortcode if left alone), choose the map label font + weight, and set the member-state color.

Frontend:
* Add the [paccc_directory] shortcode to a page.
* US state map (jsVectorMap): white states, black outlines, black state labels; states with members are filled #ffe399. Hovering shows the state name + member count; clicking a highlighted state filters the list below.
* Directory list in "Business Name, Member Name, Certification(s)" format with a "View Member" accordion revealing Member Number, Business Name, Member Name, Certification(s), Address, and a Google map of the address (loaded only when opened).
* "Filter by state" dropdown lists all 50 states + DC (member counts shown in parentheses). Default is All States. Clicking a highlighted state on the map sets the dropdown to match.
* The list paginates at 20 members per page; choosing a state resets to page 1. Change the page size with the paccc_md_per_page filter.
* Unique links (?paccc_member=1000001) auto-open and scroll to that member.

== 2.43.0 — Number of CEUs up to 40 ==

* The "Number of CEUs" dropdown now goes up to 40 CEU, with every whole
  number from 5 to 40 (it used to stop at 24 and skip some numbers). This
  applies to the portal's "+ Add a CEU" form and the CEU course edit screen.

== 2.42.0 — Date of Completion on member-added CEUs ==

* The portal's "+ Add a CEU" form has a new required field, Date of
  Completion (a date picker). It can't be in the future or before 2000.
  Required: Program Code, Program Name, Number of CEUs, Date of Completion.
* For a CEU the member added, the Date column now shows the Date of
  Completion instead of the day the member added it -- in the portal table,
  the CSV download, the member edit screen and the member export. The day it
  was added is still stored with the record.
* CEUs members added before this version have no Date of Completion, so they
  keep showing the day they were added.

== 2.41.1 — Program Name required on Add a CEU ==

* In the portal's "+ Add a CEU" form, Program Name is now required and
  Presenter is optional. Required: Program Code, Program Name, Number of
  CEUs. Optional: Presenter, Contact Person, Contact Email.

== 2.41.0 — members add their own CEUs ==

* The member portal has an "+ Add a CEU" form: Program Code, Presenter and
  Number of CEUs (required), Program Name, Contact Person and Contact Email
  (optional). Number of CEUs uses the same list as the All CEUs screen.
* Member-added CEUs are stored on the member (meta paccc_member_added_ceus)
  and are private, like imported CEUs: shown in the member's portal, CSV
  download and to admins, never on public pages or the directory.
* The CEU column shows the Program Name the member entered; if they left it
  blank and the Program Code matches an approved program on the All CEUs
  screen, that program's name is shown. The Date column is the day the
  member added it.
* Members can remove CEUs they added themselves (and nothing else). Admins see
  member-added CEUs on the member edit screen, marked "Added by the member"
  with the contact details, and can remove them with the ×.
* The portal's CEU section now sits below "Save changes" in its own block
  (forms can't be nested).
* The member export has a new member_added_ceus column.
* Fix: on the edit screen of a member who has a portal login, Update did
  nothing (the Member Login box held a nested form whose "action" replaced
  WordPress's), and "Set password" didn't work either. Both work now.

== 2.40.0 — one CEU list ==

* Imported and catalog CEUs are now one list everywhere, with no separate
  "old site" section or labels: one table on the member edit screen (CEU,
  Provider, Code, Hours / CEUs, Date, Public page, ×), and one table + CSV in
  the portal (CEU, Provider, Code, Hours / CEUs, Date).
* Any single CEU can be removed with its ×. A removed imported record is kept
  in paccc_legacy_ceus_removed (not deleted) and is never re-imported. The
  "remove all" link is gone.
* Visibility is unchanged: imported CEUs stay private (portal only); the admin
  table's "Public page" column shows which CEUs appear publicly.
* The member export's old_site_ceus column is now imported_ceus.

== 2.39.0 — CEU table + CSV download in the member portal ==

* The portal's CEU(s) line is now a table of every CEU on the member, with
  all the detail: CEU, Provider, Code, Hours / CEUs, Date and Source (PACCC
  catalog, or "Old site" for imported records, shown exactly as entered).
  Every record is listed, including repeats.
* "Download CSV" next to it downloads the same table. Members can only ever
  download their own (the member comes from the login, not the request).

== 2.38.0 — pick member CEUs from the CEU catalog ==

* On the member edit screen, "+ Add a CEU" now offers every program on the
  All CEUs page: type part of a name or program code and pick it. Each member
  keeps their own list (paccc_member_ceu_ids meta: catalog ID => name), with
  an × to remove one. Free text is no longer accepted, and the old site-wide
  CEU checklist (one checkbox per CEU for every member) is gone.
* Picked CEUs are the member's public CEU(s): member page, portal,
  [paccc_member_field key="ceus"], and the directory with ceus="true".
  Renaming a program in the catalog updates it everywhere; a program the
  catalog sync moves to Trash stays on members who completed it.
* Any names saved by the old checklist are still shown and kept.

== 2.37.2 — old-site CEUs shown with the member's CEU(s) ==

* On the member edit screen, the old-site CEU list moved from its own box
  (below Yoast) into the CEU(s) row of Member Details, under "From the old
  site". Still read-only, admins only, and still private on the front end.

== 2.37.1 — old-site CEUs are private ==

* CEUs imported from the old site are members' own free-text entries, some of
  them personal notes, so they no longer appear anywhere public: not on member
  pages, the directory (even with ceus="true") or [paccc_member_field
  key="ceus"]. They show only in the logged-in member's portal, and to admins
  on the member edit screen. Public pages show only the CEU(s) set by an admin.
* On the first admin page load after updating, the directory cache and WP
  Rocket's page cache are emptied once so no cached page still lists them.

== 2.37 — old-site CEUs + CSV exports ==

* PACCC Suite > Import Old CEUs: adds the CEUs members logged on the old site
  (wpDataTables "My CEUs" CSV + old users CSV) to their member profiles. Matches
  by email, then by first + last name for members with no email; a
  match-overrides CSV (old_user_id, member_post_id) settles the rest. Preview
  first; the import only adds, is keyed on the old wdt_ID, and is safe to re-run.
* Old-site CEUs are stored as entered (paccc_legacy_ceus member meta) apart from
  the admin CEU(s) checklist, and shown by name only, once per name, alongside
  it on the directory, member page and portal. A read-only box on the member
  edit screen lists them in full, with a "remove all" for wrong matches.
* "Export members (CSV)" and "Export CEUs (CSV)" buttons on the All Members and
  All CEUs screens.
* [paccc_member_field key="ceus"] outputs the member's CEU names.
* [paccc_directory] no longer lists CEUs unless you add ceus="true"
  (e.g. [paccc_directory ceus="true"]). Member pages and the portal still
  show them.

== 2.0 — member pages ==

Members are now a custom post type: each member has its own URL
(/paccc-certified-members/business-name/), its own title, meta description, and
LocalBusiness schema. This is the change that lets individual members rank in search.

* Existing members are migrated automatically from the old wp_paccc_members
  table the first time an admin page loads. The old table is NOT dropped — it
  stays as a backup. Migration is idempotent (tracked per row).
* Old unique links (?paccc_member=1000001) 301-redirect to the member's page,
  so links already shared keep working.
* The admin list lives under Member Directory, using WordPress's own list
  table (search, sorting, trash). Settings moved to Member Directory > Settings.
* Business Name is the post title. Everything else is in the Member Details box.
* The post type has no archive — an archive at the base would duplicate the
  shortcode directory page, which stays the hub linking to each member. Members
  share the directory page's base: /paccc-certified-members/business-name/.
* Permalink slug is filterable via paccc_md_permalink_slug.

== Updates via GitHub ==

The plugin self-updates from GitHub using the bundled Plugin Update Checker (lib/plugin-update-checker, MIT).

1. Create a GitHub repo and push this folder's CONTENTS to the repo root.
2. In paccc-member-directory.php, set your repo URL in two places: the Update URI header and the PucFactory::buildUpdateChecker() call.
3. To ship an update: bump the Version header and PACCC_MD_VERSION, note changes, commit, then publish a GitHub Release tagged v1.0.1 (etc.).
4. Sites see the update on the Plugins screen within ~12 hours; Dashboard → Updates → "Check again" forces it immediately.
5. Private repo: create a fine-grained personal access token (read-only Contents, this repo only) and add define( 'PACCC_MD_GITHUB_TOKEN', '...' ); to each site's wp-config.php.

== Implementation notes ==

* Data lives in {prefix}paccc_members. The state column stores indexed 2-letter codes, so the future interactive map can query:
  SELECT state, COUNT(*) AS members FROM wp_paccc_members GROUP BY state;
* Member numbers auto-increment from 1000001 (always 7 digits, no leading zeros to lose in exports).
* Certifications are stored in the paccc_certifications option; per-member selections are comma-separated in the certifications column.
* Map assets are self-hosted in /assets/vendor (jsvectormap 1.7.0 core + CSS, MIT, and the us-aea-en.js state map data). The US map data is not published to npm, so jsDelivr/CDN paths for it return 404 — keep these files bundled.
* The map is hidden at 1000px and below (51 full state names need width to stay legible); the state dropdown still filters on small screens. The map is built lazily the first time its container is visible, because getBBox() returns zeros inside a display:none container and would mis-place every label.
* State label positions: jsVectorMap anchors a label at the region's bounding-box center, which falls outside the state for panhandle shapes (OK, ID, FL, AK...). The offsets in assets/frontend.js were computed from the map's own path data as the "pole of inaccessibility" of each state's largest polygon minus that bbox center. Nudge any pair by hand if you want a different spot.
* The map label font list (includes/fonts.php) is a curated set of Google Fonts with each family's real published weights. Only the selected family + weight is loaded, from fonts.googleapis.com.
* The member-state color also sets the --paccc-accent CSS variable used by the View Member buttons and pagination. To pin those to #ffe399 instead, replace the three var(--paccc-accent, #ffe399) rules in assets/frontend.css.
* Address maps use Google's keyless embed (google.com/maps?q=...&output=embed). Swap in the official Maps Embed API + key later if traffic warrants it.
* Deleting the plugin (uninstall) drops the table and options. Deactivating keeps all data.
* Strings are not run through translation functions — wrap in __() if this ever needs localization.
