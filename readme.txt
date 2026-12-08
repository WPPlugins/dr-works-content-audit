=== Dr. Works Content Audit ===
Contributors: chrisestradaworks
Tags: content audit, orphan pages, orphan content, stale content, internal links
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

New Year content audit: find orphan pages, stale posts and thin content, then clean up your site before 2027 from one clear report.

== Description ==

**A New Year content audit for your website.** The end of the year is the best time for a year-end website cleanup. Before 2027 starts, find the pages nobody links to, the posts that have gone out of date and the pages that say too little, then fix them or set them aside from one clear report. Start the new year with a site that is tidy, current and easy to find your way around.

Every site collects forgotten content. A landing page nobody links to. A post that has not been touched in years. A page that never said much. Visitors and search engines struggle to find them, and they are easy to miss yourself.

Dr. Works Content Audit scans your published content and puts three kinds of issue in one report:

* **Orphans.** Posts and pages that no other post, page, menu or widget links to.
* **Stale content.** Items that have not been updated for a number of months you choose.
* **Thin content.** Items with fewer words than the limit you choose.

From the report you can sort, search, filter by content type, open the editor, view the page, or mark an item as ignored so it stops appearing.

= A year-end cleanup in four steps =

1. Press "Scan my content".
2. Open the Orphans, Stale and Thin views to see what needs attention.
3. Update, link to or remove each item, or mark it as ignored when it is meant to stay as it is.
4. Scan again and watch the list get shorter.

= How it works =

The plugin reads the content already saved in your database. It looks at links inside posts and pages, classic menus, block navigation, widgets, templates and reusable blocks, and it counts a post as linked when any of them points to it. The home page, the posts page and the privacy policy page are skipped on purpose. Page builder links are included when the builder stores them in the post content, and Elementor data is read too.

Scanning runs in small batches from the report screen, so it works on shared hosting. You can also run it from the command line.

= Features =

* Orphan, stale and thin content in one report
* Works with posts, pages and any public custom post type
* Counts menu, widget, navigation, template and reusable block links, so linked pages are not flagged by mistake
* Sort, search, filter and bulk ignore
* Settings for stale age and thin word limit
* WP-CLI commands: `wp drworks scan` and `wp drworks report`
* Light on resources: small batches, two indexed tables and no front-end code
* No ads, no upgrade banners, no dashboard widgets
* Translation ready
* Removes its own tables and settings when you delete it

= Privacy =

This plugin does not send any data to other sites. It does not track visitors or administrators, set cookies or load files from other servers. All results stay in your own database.

= Command line =

Run a scan:

`wp drworks scan`

Print the report as a table, CSV or JSON:

`wp drworks report --view=orphan --format=csv`

Views are `attention`, `orphan`, `stale`, `thin`, `ignored` and `all`.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen in WordPress.
2. Activate the plugin.
3. Go to Tools > Dr. Works and press "Scan my content".

== Frequently Asked Questions ==

= What is a content audit? =

A content audit is a review of the pages and posts on your site to decide what to keep, update, link to or remove. This plugin does the finding for you: it lists orphan pages, stale posts and thin content in one report.

= When should I run a content audit? =

A year-end cleanup before the new year is a good habit, and it works at any time. Run a scan, work through the list, then scan again after you have made your changes.

= Does the plugin change my content? =

No. It only reads your content and stores its own results in two extra database tables. The only change it makes to a post is an "ignored" flag, and only when you press Ignore.

= Why is a page listed as an orphan when I can reach it from my site? =

The plugin finds links in saved content, menus, widgets, templates and reusable blocks. A link that a theme or plugin adds while the page is being displayed, such as a link in a custom template file, cannot be seen. Mark those pages as ignored.

= Does an orphan page hurt my search ranking? =

Pages with no internal links are harder for visitors and crawlers to find. Linking to them from related content is a common way to help. Whether to do that is your decision. Some pages, such as thank-you pages, are meant to be orphans, so use Ignore for those.

= Which pages are never reported? =

The front page, the posts page and the privacy policy page. Developers can change the list with the `drworks_exempt_post_ids` filter.

= Does it slow my site down? =

No front-end code is added. Scanning runs only when you press the button or run the command, in small batches.

= Can other roles use it? =

By default only administrators can. Developers can change this with the `drworks_capability` filter.

= What happens when I delete the plugin? =

Both database tables, the settings and the ignore flags are removed.

= Is there a Pro version? =

Not yet. The plugin on WordPress.org is complete and free. A paid add-on may come later as a separate product.

== Screenshots ==

1. The report, with counts for orphan, stale and thin content and a sortable list you can edit or ignore from.
2. Settings for which content to scan, how old counts as stale, and how short counts as thin.
3. The Stale view, listing posts and pages that have not been updated within the months you choose.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
