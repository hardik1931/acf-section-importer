=== Flexible Content Layout Importer for ACF ===
Contributors: hardik2104
Tags: acf, flexible content, import, json, layouts
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import JSON content into ACF Flexible Content rows and add layout definitions, with preview, backups and one-click revert.

== Description ==

Flexible Content Layout Importer for ACF fills ACF **Flexible Content** sections from a JSON file instead of copy-pasting content field by field. It can also import new **layout definitions** into a Flexible Content field, with duplicate checks and a full change preview.

Requires ACF PRO (Flexible Content + Repeater) or Secure Custom Fields.

= Features =

* **Import Data** – a 4-step wizard: JSON, target page, map sections, then preview and apply. Update existing rows or add new ones at any position.
* **Overwrite or fill only empty fields**, with an optional dry run.
* **Import Layout** – add or update layouts in a Flexible Content field. Duplicate layout names and field keys are detected before anything is saved.
* **Bulk Apply** – apply one data JSON to many pages at once.
* **Tools** – download sample JSON generated from your real field group, validate JSON against a layout, and export a layout definition.
* **Import History** – every import is backed up and can be reverted in one click.
* **Layout Usage** – search a layout and see every page, post and custom post type that uses it, with its position on each page.
* **Find & Replace** – replace text inside the fields of one, several or all layouts (with exclusions), across the whole site or only on URLs you paste. Dry run first, exact or case-insensitive match, a confirmation when the new value is empty, and every change is logged in History with one-click revert.
* **WP-CLI** – `wp acf-importer import`, `history` and `revert` commands.
* Supports text, textarea, WYSIWYG, number, email, URL, true/false, image, file, gallery, link, repeater, group, nested flexible content, choice fields and relational fields.
* Image and file URLs are downloaded to the Media Library and reused on later imports.

= Safety =

* Automatic backup before every import, with one-click revert.
* Rows and fields that are not part of the import are never removed.
* Nonces on every request, capability checks, and sanitized input per field type.

Full documentation and JSON format examples: [GitHub repository](https://github.com/hardik1931/acf-section-importer).

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the zip from **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** screen.
3. Make sure ACF PRO or Secure Custom Fields is active.
4. Open the new **Layout Importer** menu.

== Frequently Asked Questions ==

= Does it work with the free version of ACF? =

It needs the Flexible Content and Repeater fields, which are included in ACF PRO and Secure Custom Fields.

= Will an import delete my existing rows or fields? =

No. Only the rows and fields you select are written. Everything else stays as it was, and every import can be reverted from Import History.

= What does the data JSON look like? =

`{ "format": "acf-section-data", "version": 1, "sections": [ { "layout": "hero_section", "fields": { "hero_title": "Text here" } } ] }`

Use **Tools → Download sample data JSON** to get a ready-made file for your own layouts.

= Which fields does Find & Replace change? =

Only text fields inside the chosen layouts: text, text area, WYSIWYG, email, URL and the title/URL of link fields, including those inside repeaters and groups in the layout. Select values, numbers, images and relationships are never changed. A result that would be an invalid URL or email is skipped and reported.

= Can I undo a Find & Replace? =

Yes. Each changed post gets a backup in Import History (filter: Replacements) and can be reverted in one click.

== Changelog ==

= 1.0.0 =
* Initial release.
