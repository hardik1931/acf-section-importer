# Test checklist

Run on a staging site with ACF PRO. ✅ = verified in the automated test run before release (WordPress + SQLite + Secure Custom Fields 6.9, PHP 8.3).

## Setup / requirements
- [x] ✅ Plugin activates; history table is created
- [ ] Deactivate ACF PRO → red admin notice "requires ACF PRO", no menu
- [x] ✅ Menu with 6 screens renders without PHP notices
- [x] ✅ Subscriber is blocked; Author cannot use Import Layout or target pages they cannot edit; invalid nonce is rejected

## JSON validation (Step 1)
- [x] ✅ Invalid JSON → "Invalid JSON: …"
- [x] ✅ Wrong `format` / `version` → clear error
- [x] ✅ Unknown layout → "unknown layout" error
- [ ] Upload a `.json` file via drag & drop and via click; "Format JSON" pretty-prints

## Target + mapping (Steps 2–3)
- [x] ✅ Search by title and by ID; drafts are listed with their status
- [x] ✅ Flexible Content field detected from location rules (fallback list + warning if none)
- [x] ✅ **Repeated layouts**: two `hero_section` rows are listed separately; two JSON hero sections map to row 1 and row 3
- [x] ✅ Exclude a section → that row stays untouched
- [x] ✅ Add a new row "after row #1" → inserted in the right position
- [x] ✅ Updating a row with a different layout is rejected
- [x] ✅ Two sections targeting the same row are rejected

## Field types (Step 4)
- [x] ✅ text / textarea / url / email / true_false sanitized; invalid email warned and skipped
- [x] ✅ WYSIWYG keeps safe HTML; `<script>` removed
- [x] ✅ **Image URL** downloaded to the Media Library and the ID saved
- [x] ✅ Image URL **without file extension** (CDN style) → type detected
- [x] ✅ **Same URL imported again reuses the attachment** (no duplicate)
- [x] ✅ Link array (url/title/target)
- [x] ✅ **Nested repeaters** (members › socials) saved correctly
- [x] ✅ Select: label "Dark" mapped to key `dark`; invalid choice "purple" warned and skipped
- [x] ✅ Unknown field name → warning, skipped
- [ ] Gallery / relationship / post_object with IDs (including a non-existent ID → warning)

## Modes
- [x] ✅ **Overwrite**: empty string replaces an existing value
- [x] ✅ **Fill only empty fields**: filled fields kept, **empty fields** filled, report lists "(not empty)"
- [x] ✅ Post with no rows: all sections created
- [x] ✅ **Dry run** writes nothing and downloads no media
- [x] ✅ Re-importing identical data shows "Unchanged"

## History / revert
- [x] ✅ Every import is listed (date, user, post, sections)
- [x] ✅ Revert restores the original rows exactly
- [x] ✅ Revert of an older import after later edits → confirmation required
- [x] ✅ Cannot revert twice

## Layout import
- [x] ✅ New layout added with nested repeaters and conditional logic
- [x] ✅ Incoming key already used elsewhere → new key; **the key shown in the preview is the key saved**
- [x] ✅ Existing layout name → must choose Update / Add as copy / Skip ("add" is blocked)
- [x] ✅ Copy name `hero_section_2` suggested; renaming to an existing name is blocked
- [x] ✅ Update: label change, new fields, nested repeater merge, type-change warning; fields not in the JSON kept
- [x] ✅ Confirm button stays disabled until "I reviewed the changes" is ticked
- [x] ✅ Revert removes the created fields and restores old settings; other imports stay intact
- [x] ✅ Accepts the plugin's own export, a single layout object, and ACF field group exports
- [ ] Field group with ACF local JSON enabled → `acf-json/group_*.json` updated after import
- [ ] Field group registered in PHP → shown as "not editable"

## Bulk / tools / CLI
- [x] ✅ Bulk apply to 2 posts (append strategy); dry run first
- [x] ✅ Sample JSON generated from the field group passes validation
- [x] ✅ Validator lists missing and extra fields, including inside repeater rows
- [ ] `wp acf-importer import file.json --post=123 --mode=fill-empty --user=1`
- [ ] `wp acf-importer history` and `wp acf-importer revert <id> --user=1`

## UI
- [x] ✅ Wizard flow end to end in Chromium (no JS errors from the plugin)
- [x] ✅ History table stacks into cards on mobile (390px)
- [ ] Keyboard only: tab through the wizard; radio groups and buttons are focusable
