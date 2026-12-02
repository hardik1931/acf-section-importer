# Layout Usage + Layout Find & Replace — design

Date: 2026-12-02 · Plugin: Flexible Layout Importer for ACF (slug `flexible-layout-importer-for-acf`, namespace `ACFSI`, prefix `acfsi`)

## Intent and why

The site uses many ACF Flexible Content layouts across pages, posts and custom post types. Changing the same text inside one layout today means opening every page by hand. The owner wants two new admin tools so that this becomes one search and one reviewed update:

1. **Layout Usage** — find every place a layout is used, with its position on each page.
2. **Find & Replace** — replace text inside the fields of chosen layouts only, across the site or only on pasted URLs, with a dry run first and a full log with undo.

Hard rule from the owner: **nothing that works today may change.** New features are additive and isolated; existing features, hooks, options, AJAX actions and data structures keep their behavior.

## Goals

- Search a layout by name or label; list every post/page/CPT item that uses it: title, post type, ID, edit link, position (1-based) within that Flexible Content field. A layout used twice on one page is listed twice (e.g. Position 2 and Position 5).
- Find & Replace inside layout fields:
  - Old value (required), New value (may be empty).
  - Layouts: one, several, or **All layouts** with an exclude list.
  - Scope: whole site, or **only pasted URLs** (one per line).
  - Match: **exact case (default)** or case-insensitive, visible option.
  - **Dry run is the default** and always runs first: shows, per match, post, layout + position, field (label + name), current text, resulting text. Nothing is saved.
  - Real update only via a deliberate second step, per item ("Update this post") or "Update all matched".
  - **Empty new value** → an in-page confirmation panel stating the matched text will be deleted, listing the selected layouts and every affected post/URL; proceeds only after the user ticks "I understand" and confirms.
  - Batches so large sites do not time out.
  - Every saved post is logged (who, when, post ID, layouts, old value, new value, each field changed) and can be reverted in one click.
  - Clear notices for success, errors and skipped items (with the reason).

## Non-goals (v1)

- Options pages, terms, users, widgets (only posts/pages/CPTs, as asked).
- Regex, whole-word matching.
- Replacing outside Flexible Content layouts (post content, titles, other ACF fields).
- WP-CLI commands for the new tools.
- Replacing inside non-text field values (select/radio/checkbox values, image/file IDs, relationships, true/false, numbers, dates, colors, oEmbed). Changing those would break data.

## Anti-goals (failure even if it "works")

- Any change to an existing screen's behavior, existing AJAX action, existing option or the History table schema.
- Touching any meta row outside the matched layout row(s).
- Breaking serialized data (e.g. link arrays).
- Saving anything during a dry run, or saving with an empty new value without the explicit confirmation.
- A replace that cannot be undone.

## How layouts are stored (verified on a live site)

ACF stores a Flexible Content field as post meta:

```
page_sections            = a:3:{i:0;s:4:"hero";i:1;s:8:"features";i:2;s:10:"text_block";}   ← layout order
_page_sections           = field_ffd_sections                                                ← field key reference
page_sections_0_title    = Welcome…            _page_sections_0_title  = field_ffd_hero_title
page_sections_0_button   = a:3:{…link array…}  _page_sections_0_button = field_ffd_hero_button
page_sections_1_items_0_title = Fast           (repeater inside a layout)
```

Consequences:
- **Usage scan:** one prepared query finds every `_{name}` meta whose value is the key of a Flexible Content field → gives each FC instance on each post, including FC fields nested inside groups/repeaters (the meta key is then e.g. `group_sections`). Reading that instance's layout list gives the layouts and their positions.
- **Fields of one layout row** are the meta rows whose key starts with `{instance}_{index}_`; each has a `_`-prefixed reference to its field key, which tells us the field type.

## Approaches considered

| | Approach | Trade-off | Decision |
|---|---|---|---|
| A | **Edit only the matched meta rows** with `get_post_meta` / `update_post_meta` (WordPress serializes arrays) | Precise; never touches other rows; needs our own walk of meta keys | **Chosen** |
| B | Rebuild the whole FC value via `get_field(…, false)` + `update_field()` (how imports save) | Reuses proven code, but re-saves every field of every row, so unrelated data could be normalized/changed | Rejected — conflicts with "replace only inside matched fields" |
| C | SQL `REPLACE()` on `wp_postmeta` | Fast, but corrupts serialized string lengths and bypasses caches/hooks | Rejected |

Logging/undo (owner chose): **reuse Import History** with a new entry type `replace`, so Revert works the same way as for imports.

Batching: **client-driven batches** (JS loops over AJAX calls, 20 posts per call, progress bar), matching how the existing screens call AJAX. Server-side cron/queues rejected: more moving parts, harder to show live dry-run results.

## Design

### Where the code lives

New files (all new behavior):

| File | Purpose |
|---|---|
| `includes/class-layout-scanner.php` (`ACFSI\Layout_Scanner`) | Read-only engine: list known layouts; find FC instances on posts; usage positions; collect text fields of a layout row; compute matches and resulting text. |
| `includes/class-layout-replacer.php` (`ACFSI\Layout_Replacer`) | Write engine: re-scan one post, write changed meta rows, backup + History entry, report. |
| `includes/class-replace-ajax.php` (`ACFSI\Replace_Ajax`) | New AJAX endpoints (nonce + capability on every call). |
| `admin/views/usage.php` | Layout Usage screen. |
| `admin/views/replace.php` | Find & Replace screen. |
| `assets/js/layout-tools.js` | UI for both screens (vanilla JS, same patterns/helpers style as `admin.js`, own small helper copies). |

Classes load through the existing autoloader (`ACFSI\Layout_Scanner` → `includes/class-layout-scanner.php`); no bootstrap change needed.

### Minimal, additive edits to existing files

| File | Edit | Effect on existing behavior |
|---|---|---|
| `includes/class-plugin.php` `boot()` | `new Replace_Ajax();` next to `new Ajax();` | none |
| `includes/class-admin.php` `menu()` | 2 new submenu entries: **Layout Usage** (`acfsi-usage`, `edit_posts`), **Find & Replace** (`acfsi-replace`, `edit_posts`), placed before Import History; 2 new page methods `page_usage()`, `page_replace()` | existing pages, slugs and order of existing items unchanged |
| `includes/class-admin.php` `assets()` | additionally enqueue `layout-tools.js` only on the 2 new screens | `admin.js` still enqueued everywhere as before |
| `includes/class-admin.php` `page_history()` | type whitelist `data, layout` → `data, layout, replace`; the non-admin restricted view (added in the review fix) currently forces `type = data` — it must also include `replace` entries for posts the user can edit (query both types) | existing filters behave the same; non-admins additionally see their replacements |
| `admin/views/header.php` | 2 new tabs | existing tabs unchanged |
| `admin/views/history.php` | label "Replace" for `replace` entries + a "Replacements" filter link; Revert button shown for `replace` like `data` | data/layout rows render exactly as before |
| `readme.txt` | document the 2 tools | — |

Untouched: `class-ajax.php`, `class-data-importer.php`, `class-layout-importer.php`, `class-converter.php`, `class-media.php`, `class-schema.php`, `class-tools.php`, `class-cli.php`, `class-history.php` (schema and `revert()` unchanged — see Undo), `admin.js`, `admin.css` (new screens reuse existing classes; any new styles go in `layout-tools.js`-scoped classes appended to the end of `admin.css` only if a reused class is insufficient), all existing views except header/history, uninstall.

### Layout identity

A layout is identified by its **name** (e.g. `hero`). The same name can exist in several FC fields; the selector shows `Label (name) — field label` per FC field, and results always show which FC field the row lives in. "All layouts" = every layout of every FC field known to ACF.

### Which posts are scanned

- All post types except `revision`, `nav_menu_item`, `attachment` and other internal types (`show_ui` false is still included if it has FC meta, because the scan is meta-driven).
- Statuses: publish, draft, pending, private, future. Not trash, not auto-draft.
- Results only include posts the current user can `edit_post`; others are counted as "skipped (no permission)".

### Which fields are replaced

Inside the matched layout row, including fields nested in repeaters, groups and nested flexible content within that row:

- `text`, `textarea`, `wysiwyg`, `email`, `url` → the string value.
- `link` (array) → its `title` and `url` keys only.
- Everything else is skipped and never written.
- WYSIWYG is matched on its stored HTML (what is saved). The dry run shows exactly what would change, so accidental matches inside markup are visible before saving.

### Matching and replacing

- Plain substring, no regex. Exact case by default (`str_replace`); case-insensitive option (`str_ireplace`).
- All occurrences in a field are replaced; the dry run shows the count per field.
- Old value is required (min 1 char). New value may be empty.
- Inputs: old/new values are read with `wp_unslash` and kept as raw strings (not `sanitize_text_field`, which would strip tags/whitespace users may legitimately search for); the result is written as-is because it is only a substring swap of existing stored content. For `email`/`url`/link url the result is passed through `sanitize_email` / `esc_url_raw`; if that changes or empties the value, the field is **skipped** with a reason instead of saving a broken value.
- Output to the screen always escaped (`esc_html` in PHP, `esc()` in JS).

### Flow — Layout Usage screen

1. Search box (debounced) filters the layout list by name/label; pick one layout (or type its name).
2. "Find usage" → batched scan → table: Title (edit link), Post type, ID, Status, FC field, Position. One row per occurrence.
3. Count summary ("hero is used 7 times on 5 items"), and a "Use in Find & Replace" link that preselects the layout.

### Flow — Find & Replace screen

1. **What to find:** Old value, New value (with "leave empty to delete the text" hint), Match case checkbox (checked by default).
2. **Where:** Layouts — multi-select list with search + "All layouts" toggle; when All is on, the list becomes "exclude these". Scope — "Whole site" (default) or "Only these URLs" textarea. URLs resolve with `url_to_postid()`; unresolved or other-site URLs are listed as skipped.
3. **Run dry run** (only action available at first). Batched; progress bar; results grouped by post: post title/type/ID/edit link → rows of Layout (label, position), Field (label + name), Current text, Result text (changed part highlighted), occurrences.
4. **Update** step, enabled only after a dry run with matches and while inputs are unchanged (any input change disables updates until a new dry run):
   - "Update this post" button per post group.
   - "Update all N posts" button.
   - If New value is empty: an inline confirmation panel lists the selected layouts and all affected posts/URLs, states the matched text will be deleted, requires ticking "I understand this deletes the text" + "Delete text in N posts".
   - Otherwise a normal inline confirm ("Replace in N posts? Each post gets a backup in History.").
5. Real updates run in batches; each post re-scans its current data server-side (never trusts the browser's dry-run list), so edits made in between are respected. Per-post result: updated (N fields), skipped (reason), error.
6. Final notice: "Updated N posts (M fields). K skipped." + link to Import History filtered to Replacements.

### Undo and logging

For each FC instance actually changed on a post, one History entry (usually one per post; see below):

- `type` = `replace`, `object_id` = post ID, `object_label` = "Title (#ID, type)", `user_id`/`created_at` as today.
- `summary` = one line per changed field: `Hero #2 › title: "old" → "new"`.
- `backup` = per affected FC instance: `{ fc_key, fc_name, rows }` taken with `Schema::raw_rows()` before writing — the same shape Data_Importer backups use, so the **existing** `History::revert()` → `Data_Importer::revert()` path restores it unchanged.
- `after_hash` = `Data_Importer::hash()` of the rows after writing, so the existing "edited after the import" warning also works for replacements.
- `report` = `{ find, replace, match_case, layouts, fields_changed, counts }`.

If one post has the matched layouts in **more than one** FC instance, the entry stores one backup per instance and the History revert path is called per instance — this is the only case the existing `revert()` signature cannot cover with a single backup. **Decision:** create **one History entry per FC instance** per post (same run) so every entry fits the existing backup shape and revert needs no change.

### Security

- Every AJAX action: `check_ajax_referer( 'acfsi_ajax', 'nonce' )` (existing nonce) + `current_user_can( 'edit_posts' )`; per post `current_user_can( 'edit_post', $id )` before reading results into the response and before writing.
- All DB reads via `$wpdb->prepare`; writes via `update_post_meta`.
- No input is used in SQL except prepared placeholders; layout names validated against the known layout list.

### Performance

- Candidate discovery: one prepared query on `postmeta` joined to `posts` for status/type, returns post IDs (+ FC instance meta keys), ordered by ID.
- Batches of 20 posts per AJAX call; client loops with progress; server per batch reads all meta of those posts once (`get_post_meta( $id )`).
- Dry-run results kept in the browser only; update calls send post IDs + the same inputs and re-compute server-side.

### Notices

Reuse existing message styles (`acfsi-msg-success|warning|error`). Skipped reasons: no permission, post not found, URL not resolved, value would become invalid (url/email), field changed since dry run (no match anymore), nothing matched.

## Testing (definition of done)

1. **Regression:** the existing 34-check suite passes unchanged; every existing screen loads with 0 PHP notices; Plugin Check clean.
2. **New engine tests** (PHP script against a real WP + ACF, like the existing suite): usage positions incl. same layout twice on a page and FC inside a group; case-sensitive vs insensitive; only selected layouts change; exclude list; URL scope incl. a bad URL; link array title/url; repeater inside layout; non-text fields untouched; serialized data still valid after save; empty new value; dry run writes nothing; per-post and all updates; permission (author cannot update others' posts); History entry content; Revert restores exact previous rows; batch boundaries (e.g. 45 posts).
3. **Browser walkthrough** in Chrome on the local site: both screens, dry run, empty-value confirmation, update one, update all, History filter + revert.

## Left to the builder

- Exact markup of the two views (reuse `acfsi-card`, `acfsi-table`, `acfsi-field`, `acfsi-msg`, `acfsi-pill` classes).
- Batch size tuning (start at 20).
- Highlighting style for the changed part in the dry-run table.

## Decisions made during the build (reviewer questions)

The owner asked to proceed without further questions; these were decided by the builder:

1. **History pruning:** a real update is refused when the number of posts in the run is larger than the "History limit" setting (0 = keep all), with a message pointing to Settings, so a run never prunes its own backups. Pruning of older entries keeps working as it does for imports.
2. **Scope:** both tools cover **top-level** Flexible Content fields only (`Schema::all_flexible_fields()`), because the existing revert path restores top-level fields only. Nested FC instances are not scanned.
3. **Layout identity:** a choice is a pair "FC field key | layout name"; the same layout name in another FC field is never touched.
4. **Undo:** one History entry per changed FC field per post; revert is per entry (existing Revert). Run-level revert is not in v1.
5. **Changed since dry run:** the update sends a per-post fingerprint of the previewed changes; the server recomputes and skips the post if anything differs ("changed since the dry run"). An update without a fingerprint is refused.
6. **Side effects:** only matched meta rows are written; `post_modified` is bumped directly (no `wp_update_post`, which would re-filter the post body) and `clean_post_cache()` runs; new action `acfsi_layout_text_replaced`.

Found while testing:
- ACF caches loaded values per request; the replacer resets the ACF value store before taking the before/after snapshots (otherwise the after-hash was stale and Revert always warned).
- The existing revert path writes with `update_field()`, which unslashes, so backslashes in text were lost on revert. Replace backups are stored pre-slashed so Revert restores them exactly. **Pre-existing:** the same loss already affects data imports and their reverts (unchanged, reported to the owner).
- Replace History entries store their counts under `report.replaced` (not `report.counts`) so the existing History view renders them unchanged.
