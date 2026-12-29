=== RepoLens – Analytics for Tainacan ===
Contributors: mariliafreitas
Tags: tainacan, dashboard, statistics, metadata, digital collections
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dashboards, metadata quality reports, CSV exports and privacy-friendly visit statistics for Tainacan digital repositories.

== Description ==

RepoLens turns the data of your [Tainacan](https://wordpress.org/plugins/tainacan/) collections into public dashboards, internal data-quality reports and spreadsheets ready to be edited and imported back into Tainacan.

RepoLens is an independent add-on by Marília Augusta de Freitas. It is not affiliated with or endorsed by the Tainacan project.

The user interface is currently in Brazilian Portuguese.

= Dashboards =

* Guided dashboard builder: pick one collection, several collections or a taxonomy, and start from an automatic dashboard, a ready-made template or a blank one.
* Dashboards across collections: shared metadata are combined automatically (same taxonomy, or same name and type) and can be adjusted per collection.
* Merge several metadata into one chart, or cross them (stacked columns, heat map).
* Live preview while editing, with drag and drop to reorder the cards.
* Chart assistant that recommends chart types for each metadatum (number, bars, columns, line, donut, table, treemap, word cloud, map, stacked columns, heat map, bipartite network and metadata fill rate).
* Colour palettes (including a colour-blind-safe palette), custom colours per chart and per category, card styles and a gap-free "masonry" layout.
* Filters for visitors and click-to-filter on chart categories.
* Publish anywhere with the `[repolens id="..."]` shortcode. Only published, public items and public metadata are shown.

= Data quality (internal) =

* Fill rate of every metadatum, including private metadata and, optionally, drafts and private items.
* Detection of spelling variants, invalid dates, URLs, e-mails and numbers, broken relationships and duplicated titles.
* Correction spreadsheet with suggested values, in the Tainacan CSV importer format (`special_item_id`).
* Taxonomy reports: items linked to a taxonomy across all collections, unused terms and duplicated terms.
* Bulk deletion of unused terms with preview, backup spreadsheet, permission checks and history. Terms that are in use, or that have descendants in use, are never deleted.

= Spreadsheet export =

* Choose metadata from a collection and download a CSV with `special_item_id`, title and URL, ready to edit and re-import.

= Visit statistics =

* Optional, local and cookie-free page view counting, with daily views, most viewed pages, devices, traffic sources, searches and file clicks.
* Optional country of origin, using a local IP-to-country database. The IP address is used only during the request and is never stored.
* CSV download of the visit data for any period.
* Optional box on each item page with the number of views and the countries of origin, for all collections or only the ones you choose. Off by default; also available as the `[repolens_item_stats]` shortcode.

== Installation ==

1. Install and activate [Tainacan](https://wordpress.org/plugins/tainacan/).
2. Install RepoLens from the plugin directory, or upload the plugin folder to `/wp-content/plugins/`, and activate it.
3. Open the new "RepoLens" menu in the WordPress admin and choose "Criar painel" (create dashboard).
4. Copy the dashboard shortcode and paste it into a "Shortcode" block on any page.

To count visits, enable "Contar os acessos ao site" under RepoLens > Configurações. To see visitors' countries, import the free DB-IP "IP to Country Lite" database on the same screen.

== Frequently Asked Questions ==

= Who can use the plugin screens? =

Users with the `manage_options` capability (administrators). Developers can change it with the `aftn_capability` filter. Deleting taxonomy terms also requires permission to edit the taxonomy in Tainacan.

= Does the visit counter use cookies or store IP addresses? =

No. It stores only daily totals (per page, device type, traffic source, event and country). It does not identify visitors, does not set cookies, does not count logged-in users and respects the browser's "Do Not Track" setting. When the country option is enabled, the visitor's IP address is looked up in a database stored on your own server during the request and then discarded.

= Does the dashboard show private data? =

No. Public dashboards use only published items that are not password-protected, and only public metadata. Private metadata, drafts and private items appear only in the internal data quality screens.

= Can visitors see how many times an item was viewed? =

Only if you want. Under RepoLens > Configurações, "Acessos na página do item" adds a small box at the end of each published item page with its total views and, optionally, the countries of origin. It is off by default and can be limited to some collections. If your theme builds the item page in a way that hides the box, use the `[repolens_item_stats]` shortcode in the item template instead.

= What happens to my data if I delete the plugin? =

The cache and the country database are always removed. Dashboards and visit statistics are kept unless you enable "apagar também os painéis e a contagem de acessos" under RepoLens > Configurações.

== External services ==

This plugin can connect to DB-IP (https://db-ip.com) to download the free "IP to Country Lite" database, which is used to show the country of origin of visits.

* When: only when an administrator clicks "Baixar e importar a base do mês" under RepoLens > Configurações, or when the administrator enables the optional monthly automatic update (WP-Cron).
* What is sent: a regular download request (HTTPS GET) to `https://download.db-ip.com/free/`. No visitor data and no site content are sent; as with any download, DB-IP receives your server's IP address and the request headers.
* Alternatively, the administrator can download the file manually and upload it, so the plugin never connects to DB-IP.
* The database is provided by DB-IP under the Creative Commons Attribution 4.0 International license. Terms of service: https://db-ip.com/tos.php - Privacy policy: https://db-ip.com/privacy.php

Country lookups for visits are made against the copy stored in your own database; no external request is made for each visit.

No other external service is used. All scripts, styles, flags and map data are bundled with the plugin.

== Privacy ==

Visit counting is disabled by default. When enabled, the plugin stores aggregated daily counts only, without IP addresses, cookies, user agents or any identifier of the visitor. Site owners should still mention the visit counting in their privacy policy. If the item page box is enabled, only these aggregated totals (views and countries) are shown to visitors.

== Screenshots ==

1. Home screen with the main tasks.
2. Choosing the data source: one collection, several collections or a taxonomy.
3. Dashboard editor with live preview.
4. Chart assistant with recommended chart types.
5. Appearance options: palettes, card styles and layout.
6. Dashboard across collections, with combined metadata that can be adjusted per collection.
7. Visit statistics with countries and CSV download.
8. Views and countries of origin on an item page.

== Credits ==

* Country flags from [flag-icons](https://github.com/lipis/flag-icons) by Panayiotis Lipiridis, MIT license (see `assets/flags/LICENSE-flag-icons.txt`).
* World map outline derived from [Natural Earth](https://www.naturalearthdata.com/) (public domain).
* IP geolocation data, when imported by the site administrator: [IP Geolocation by DB-IP](https://db-ip.com), CC BY 4.0.

== Changelog ==

= 1.2.0 =
* First release in the WordPress.org plugin directory.
* Dashboards for one collection, several collections or a taxonomy, with automatic dashboards, templates, chart assistant, live preview and drag and drop.
* Combined metadata across collections, merged metadata in one chart and cross tables.
* Appearance options: palettes, per-chart and per-category colours, card styles and masonry layout.
* Data quality, taxonomy reports, unused term cleanup and CSV exports for re-import.
* Cookie-free visit statistics with optional country lookup and CSV download.
* Optional views and countries box on item pages.

== Upgrade Notice ==

= 1.2.0 =
First release in the WordPress.org plugin directory.
