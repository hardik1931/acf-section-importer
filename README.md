# Flexible Content Layout Importer for ACF

Fill ACF **Flexible Content** sections from a JSON file instead of copy-pasting content field by field — and import new **layout definitions** into a Flexible Content field with duplicate checks and a full change preview.

Requires **WordPress 5.8+**, **PHP 7.4+** and **ACF PRO** (Flexible Content + Repeater). Also works with Secure Custom Fields.

---

## Install

1. Upload `flexible-content-layout-importer-for-acf.zip` in **Plugins → Add New → Upload Plugin**, then activate.
2. A new **Layout Importer** menu appears. If ACF PRO is missing, an admin notice tells you so.

## Screens

| Screen | Who can use it | What it does |
|---|---|---|
| **Import Data** | `edit_posts` and can edit the post | 4-step wizard: JSON → target page → map sections → preview & apply |
| **Import Layout** | `manage_options` (ACF capability) | Add layouts from a layout JSON to a Flexible Content field |
| **Bulk Apply** | `edit_posts` | Same data JSON into many pages at once |
| **Tools** | `edit_posts` | Sample JSON per layout, validate JSON against a layout, export a layout |
| **Import History** | per item | Every import with date, user, target and a one-click **Revert** |
| **Settings** | `manage_options` | History size, default mode, cleanup on uninstall |

---

## 1. Import Data (content)

1. **Data JSON** — drop a `.json` file or paste JSON. Syntax is checked as you type; the server then checks format, version and that every layout exists.
2. **Target page** — search by title or ID, filter by post type. Shows title, ID, type and status.
3. **Map sections** — existing rows are listed in order (the same layout used twice is shown as two rows). Each JSON section is auto-matched to the next unused row with the same layout slug. For each section you can:
   - include/exclude it,
   - **Update existing row** (pick any row with the same layout), or
   - **Add as new row** — at the end, at the beginning, or after a chosen row.
4. **Preview & apply** — a table per section: field, current value, new value, status. Choose **Overwrite all fields** or **Fill only empty fields**, optionally **Dry run**. Apply writes only the selected rows; every other row stays as it was. The report lists updated fields, skipped fields and warnings.

### Data JSON format

```json
{
  "format": "acf-section-data",
  "version": 1,
  "sections": [
    {
      "layout": "hero_section",
      "fields": {
        "hero_title": "Text here",
        "hero_description": "<p>WYSIWYG html</p>",
        "hero_image": "https://example.com/image.jpg",
        "hero_button": { "url": "https://example.com", "title": "Learn more", "target": "_blank" },
        "stats_rows": [ { "stats_number": "10+", "stats_label": "Years" } ],
        "additional_class": "",
        "section_divider": false
      }
    }
  ]
}
```

- Fields are matched by **field name** inside the layout (keys are resolved from the field group, including nested repeaters and groups).
- Unknown field names are skipped and listed as warnings.
- An array of several documents is also accepted; their sections are merged.
- `null` clears a field.

### Field types

| Type | Accepted value | Saved as |
|---|---|---|
| text, password, date/time pickers, color | string | `sanitize_text_field` |
| textarea | string | `sanitize_textarea_field` |
| number, range | number | number (warns if not numeric) |
| email | string | validated email (warns if invalid) |
| url, oembed | string | `esc_url_raw` |
| true_false | `true/false`, `1/0`, `"yes"/"no"` | `1` / `0` |
| wysiwyg | HTML | `wp_kses_post` (scripts removed) |
| image, file | attachment ID or URL | ID. URLs are downloaded to the Media Library; the same URL is reused on later imports |
| gallery | array of IDs/URLs | array of IDs |
| link | `{url, title, target}` or a URL string | link array |
| repeater | array of row objects | rows, nested fields resolved by name |
| group | object | sub fields resolved by name |
| flexible_content (nested) | `[{ "layout": "...", "fields": {...} }]` | rows |
| select, checkbox, radio, button group | choice key **or** label | validated against choices; invalid values warned and skipped |
| relationship, post_object, page_link, taxonomy, user | ID or array of IDs | IDs that exist (others warned) |

Image downloads use WordPress's safe HTTP API (internal/private hosts and non-standard ports are blocked).

---

## 2. Import Layout (field definitions)

1. **Layout JSON** — upload or paste. Accepted shapes:
   - `{ "format": "acf-layout", "version": 1, "layouts": [ ... ] }`
   - a single layout object, or an array of layouts
   - an ACF field group export (the layouts of its Flexible Content fields are used)
2. **Flexible Content field** — pick the target. Fields that already contain a layout with the same name are flagged.
3. **Review changes** — duplicates are checked before anything is saved:
   - **Layout name already exists** → choose **Update the existing layout**, **Add as a new layout (copy)** with a new name/label (a free name such as `hero_section_2` is suggested), or **Skip**.
   - **Field keys**: every incoming key is checked against all ACF fields on the site. A key that is already used elsewhere is given a new key (shown in the list, and that exact key is saved). Conditional logic is remapped to the new keys.
   - **Update mode** matches fields by key, then by name. You see every change: fields to add, settings that change (`label: "Hero Title" → "Main heading"`), and fields that are kept. Type and name changes show a warning, because content already saved may stop displaying.
   - When existing layouts would be modified you must tick **"I reviewed the changes"** before confirming.
4. **Done** — a summary of what was added and changed, with the history entry for revert.

**Nothing is ever deleted**: fields that exist but are not in your JSON are kept. Revert removes only the fields that import created and restores old settings.

Fields registered in PHP or loaded from local JSON that is not synced to the database cannot be edited; sync the group first (ACF → Field Groups → Sync). After a layout import the field group is re-saved, so ACF local JSON (if enabled) is updated too.

### Layout JSON example

```json
{
  "format": "acf-layout",
  "version": 1,
  "layouts": [
    {
      "name": "cta_banner",
      "label": "CTA Banner",
      "display": "block",
      "sub_fields": [
        { "key": "field_cta_title", "label": "Title", "name": "cta_title", "type": "text" },
        { "label": "Button", "name": "cta_button", "type": "link", "return_format": "array" },
        { "label": "Features", "name": "cta_features", "type": "repeater",
          "sub_fields": [ { "label": "Feature", "name": "feature_text", "type": "text" } ] }
      ]
    }
  ]
}
```

`key` is optional (a key is generated). `name` is required, except that it is created from `label` when missing. Any other ACF setting (`instructions`, `choices`, `return_format`, `wrapper`…) is copied.

---

## 3. Safety

- **Automatic backup** before every import, stored per post in the `{prefix}acfsi_history` table.
- **Revert** from Import History. If the field was edited after the import, you are asked to confirm, because reverting also removes those later edits.
- **Dry run** in the wizard, in Bulk Apply and in WP-CLI.
- Rows and fields that are not part of the import are never removed.
- Nonces on every request, capability checks (`edit_posts` + `edit_post` per post for content, ACF capability / `manage_options` for layouts and settings), and sanitized input per field type.
- Media downloaded by an import stays in the Media Library after a revert.

## 4. Tools

- **Download sample data JSON**, generated from the real field group (one layout or all).
- **Validate JSON against layout**: lists missing fields (in the layout but not in the JSON) and extra fields (in the JSON, will be skipped), including inside repeater rows.
- **Export layout definition** as layout JSON, which you can re-import on another site.

## 5. Bulk Apply

Paste one data JSON, select many posts, then choose:

- the Flexible Content field (by name), or the first one on each post,
- **Update the matching row, else add at the end**, or **Always add new rows**,
- overwrite or fill-empty, and dry run (on by default).

Each post gets its own history entry.

## 6. WP-CLI

```bash
wp acf-importer import file.json --post=123 --mode=fill-empty --user=1
wp acf-importer import file.json --post=12,15,18 --field=page_sections --strategy=append --dry-run --user=1
wp acf-importer history
wp acf-importer revert 42 [--force] --user=1
```

`--user` is needed because capability checks apply.

## Developer hooks

- `do_action( 'acfsi_data_imported', $post_id, $report )`
- `do_action( 'acfsi_layouts_imported', $fc_key, $report )`

## File structure

```
flexible-content-layout-importer-for-acf/
├── flexible-content-layout-importer-for-acf.php         Bootstrap, autoloader, activation
├── uninstall.php                 Optional data cleanup
├── includes/
│   ├── class-plugin.php          Requirement check, service wiring, capabilities
│   ├── class-admin.php           Menu, screens, assets, settings
│   ├── class-ajax.php            AJAX endpoints + downloads (nonce + caps)
│   ├── class-schema.php          Reads FC fields, layouts, rows; name → key
│   ├── class-converter.php       Per-field-type validation and sanitizing
│   ├── class-media.php           Image/file sideload with URL de-duplication
│   ├── class-data-importer.php   Parse, auto-map, preview, apply, revert (content)
│   ├── class-layout-importer.php Parse, duplicate check, change plan, apply, revert (layouts)
│   ├── class-history.php         Backup table, history, revert dispatcher
│   ├── class-tools.php           Sample generator + validator
│   └── class-cli.php             WP-CLI commands
├── admin/views/                  Screen templates
└── assets/css/admin.css, assets/js/admin.js   UI with no external libraries
```

See [`docs/TESTING.md`](docs/TESTING.md) for the test checklist.
