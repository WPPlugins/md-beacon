=== MD Beacon – Automatic Markdown & LLMs.txt ===
Contributors: slsdev
Tags: markdown, llms.txt, ai, content, documentation
Requires at least: 6.4
Tested up to: 7.2
Stable tag: 1.2.2
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage AI-readable Markdown files and an llms.txt index of those files.

== Description ==

MD Beacon is a Markdown content system for WordPress.
It creates a Markdown file for each eligible public page and keeps those files in one dashboard.
AI tools can read the Markdown copies.
Visitors still see the normal website.

Everything runs on your own server.
No content is sent to any outside AI service.

= What the plugin creates =

* A Markdown file for your homepage at `/index.md`
* A Markdown file for each public page at `/your-page/index.md`
* An `llms.txt` file that lists every generated Markdown file for pages, posts, and other supported public content

= Manage each Markdown file =

* Open any generated file from the Markdown Files screen.
* Preview the Markdown before you publish a change.
* Copy a Markdown file or its public address.
* Edit a Markdown file by hand.
* Keep a manual edit until you choose to regenerate that file.
* Regenerate one file without rebuilding the whole site.
* Delete a stored Markdown file from the dashboard without deleting the WordPress page.

= Cleaner Markdown output =

* Each generated file uses one page title heading.
* Repeated headings and duplicate blocks are removed when they are the same content.
* The converter keeps useful structure such as headings, lists, links, and tables.
* Manual Markdown is checked before it is saved, so unsafe HTML and unsafe link addresses are removed while normal Markdown stays intact.

= Generation you can watch =

* Builds Markdown files in the background.
* Shows live progress on the dashboard without reloading the page.
* Updates a file when you edit the matching page.
* Retries failed files on a schedule.
* Lets you exclude pages by ID.
* Lets you remove page parts with CSS selectors.
* Adds a Markdown link to the head of each page.

= llms.txt discovery =

* MD Beacon serves `llms.txt` by default.
* The index lists Markdown file addresses, not ordinary HTML page addresses.
* The dashboard can rebuild `llms.txt` from the Markdown file registry.
* If the site already has an `llms.txt` file, MD Beacon moves that file aside and serves its own index.

= Admin dashboard =

* Dashboard shows progress, counts, and quick actions.
* Markdown Files lets you search, filter, preview, edit, copy, regenerate, and delete.
* Failed Files lists errors and lets you retry them.
* Settings holds every option on one screen.
* Activity shows a log of plugin events.
* Health checks storage, address rules, and the queue.

= Privacy and safety =

Drafts are never published as Markdown.
Private pages are never published as Markdown.
Password protected pages are never published as Markdown.
Excluded pages are skipped too.

The plugin does not change robots.txt.
It does not change your sitemaps.
It does not change your page content.

MD Beacon does not promise rankings, indexing, citations, or AI visibility.

== Installation ==

1. Upload the `md-beacon` folder to `/wp-content/plugins/`.
2. Activate MD Beacon from the Plugins screen.
3. Open MD Beacon in your admin menu.
4. Click Generate missing files.
5. Use pretty permalinks so the Markdown addresses work.

If Markdown Relay is installed, deactivate it before you activate MD Beacon.
MD Beacon then keeps the existing Markdown files, settings, exclusions, queue, history, and public Markdown addresses.

For best results, set up a real server cron for `wp-cron.php`.

== Frequently Asked Questions ==

= Does this change what visitors see? =

No. Visitors always see your normal HTML pages.
Markdown lives only on its own addresses.

= Do I need DNS changes or bot approval? =

No. Nothing extra is needed.

= Can I edit a Markdown file? =

Yes. Open Markdown Files and click Edit.
Your changes stay until you rebuild that file.

= Does the plugin use an outside AI service? =

No. All conversion happens on your server.

= What happens when a page becomes private? =

Its Markdown file stops being served.
The stored file is removed or held back.

= Will this improve my rankings? =

The plugin makes Markdown copies of public pages and lists those files in llms.txt.
It cannot promise rankings, indexing, citations, or visibility in any AI service.

= Where are the files stored? =

Files are saved in your uploads folder.
They are not stored inside the plugin folder.

= What happens to an existing Markdown Relay install? =

Activate MD Beacon after Markdown Relay is deactivated.
The plugin moves the existing records, settings, and generated files to MD Beacon.
Public Markdown addresses stay the same.

== Screenshots ==

1. Dashboard with progress, counts, and quick actions.
2. Markdown Files list with filters and row actions.
3. Markdown editor with a live preview.
4. Settings screen with simple switches.
5. Health screen with system checks.

== Changelog ==

= 1.2.2 =
* The plugin is now MD Beacon.
* Existing Markdown Relay files, settings, exclusions, queue records, and public Markdown addresses are kept during migration.
* Saved Markdown is checked for unsafe HTML and unsafe link addresses.
* The dashboard describes file management, manual edits, live progress, and llms.txt discovery.

= 1.2.1 =
* llms.txt lists every generated Markdown URL for pages, posts, and other supported public content.
* llms-full.txt is no longer generated or served.
* Unmodified Sample Page and Hello world content stay out of Markdown discovery unless you include them.

= 1.2.0 =
* Markdown files use one page title and cleaner sections.
* Repeated headings, review text, and duplicate links are removed when they are the same content.
* llms.txt updates when Markdown files are generated, edited, or removed.
* The dashboard progress bar updates without reloading the page.
* Existing files stay in place after upgrade until you refresh them.

= 1.1.1 =
* Serve page Markdown URLs even when another plugin handles other .md addresses.

= 1.1.0 =
* Previous release under the earlier plugin name.
* New dashboard design for every tab.
* Copy buttons for all public addresses.
* Pause and resume now update without a reload.
* Health screen shows a clear summary.
* Status names are easier to read.
* Stored files now use a private random folder name.
* llms.txt rechecks page privacy before using a cached copy.
* Fixed early loading of translations.
* Fixed the page render request header.

= 1.0.5 =
* Cached database reads for faster screens.
* Improved page content rendering.

= 1.0.4 =
* Improved dashboard text and menu styling.
* Fixed Plugin Check findings.

= 1.0.3 =
* Clearer help text about AI tools.
* Better date display on the Health screen.

= 1.0.2 =
* Updated colors and schedule display.

= 1.0.1 =
* Added the Markdown editor.
* Refreshed the admin dashboard.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.2.2 =
MD Beacon replaces the previous plugin name. Existing Markdown files and public Markdown addresses are kept.

= 1.2.1 =
llms.txt lists Markdown file URLs. llms-full.txt is no longer used.

= 1.2.0 =
Generated files can be refreshed with the new Markdown layout. Custom edits are kept.

= 1.1.1 =
Page Markdown links open even when another Markdown plugin is active.

= 1.1.0 =
Dashboard refresh and safer file storage.
