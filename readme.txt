=== FDJ WordPress Abilities for MCP ===
Contributors: fearlessdigital
Tags: mcp, ai, claude, abilities, rest-api
Requires at least: 6.9
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.12.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect a WordPress site to Claude over the Model Context Protocol. Upload, activate, generate a credential, done.

== Description ==

Registers WordPress Abilities so the MCP Adapter's default server can expose page and post operations to an AI client, and bundles everything else a site needs to actually connect:

* Page/post/media abilities (list, search, read, revisions, replace, update, create, restore), each bounded by normal WordPress capability checks, plus a Fusion Builder (Avada) group and a Gravity Forms group that only appear on a site actually running that theme or plugin
* A Basic auth compatibility shim for hosts that do not populate PHP_AUTH_USER
* One-click setup that generates an Application Password and returns a paste-ready connection command
* A health panel covering every known failure mode in the connection chain
* An audit log of every ability invocation
* A downloadable Claude Desktop extension (.mcpb) for one-click setup

The plugin never stores an Application Password. It generates one, shows it once, and forgets it.

Write abilities ship disabled. A freshly activated site can read and nothing else until someone decides otherwise.

== Installation ==

1. Ensure the MCP Adapter plugin is active. On Pressable, enable it under Tools > WordPress MCP.
2. Upload the zip under Plugins > Add New > Upload Plugin, then activate.
3. Go to Tools > Claude MCP and confirm the health panel is green.
4. Enable the abilities that site should expose.
5. Click Generate Application Password and paste the resulting command into your terminal.

== Frequently Asked Questions ==

= Does this store my Application Password? =

No. The password is a client credential. WordPress validates it per request through core, so a stored copy would be a liability with no benefit. It is displayed exactly once and never written to the database.

= Why can Claude not see my abilities? =

On WordPress 6.9 and 7.0 an ability must set `meta.show_in_rest` and `meta.mcp.public` explicitly. The `meta.public` shorthand does not exist in those versions, so abilities using it register successfully but stay invisible. This plugin always sets the specific keys.

= Application Password logins return rest_not_logged_in. =

Check the Basic auth row in the health panel. Some hosts pass the Authorization header but never populate PHP_AUTH_USER, which is the only thing core reads. The bundled shim handles that case.

== Changelog ==

= 1.12.0 =
* New: fdj/avada-elements. Lists Avada Builder elements with their on/off state and enables or disables them by tag. Unknown tags are refused, and disabling an element still used in content is refused unless allow_in_use is set. Found on a site where the Checklist and Code Block elements were off and pages printed raw shortcodes.
* New: fdj/avada-element-schema. The attribute names an element really accepts, with types, defaults, choices, responsive variants and hover states, read from Avada's own element map. Avada ignores a misspelled attribute without any error.
* New: fdj/avada-options. Reads Global Options with Avada's default when a key was never saved, writes several paths in one save (two saves in one request revert each other), and searches the options schema by label so a UI setting maps to its key without a manual save.
* All three validate names against Avada's live registries, read every write back and report verified, then reset Avada caches.
* Changed: fusion_builder_settings added to the option allowlist.

= 1.11.0 =
* New: fdj/update-post-fields. Changes a post's title, slug, status or excerpt without touching its content. Renaming a page or fixing its slug used to mean sending the whole body back through fdj/update-post-content, tens of kilobytes on an Avada page, just to change one line; slugs could not be changed at all. Found renaming a front page still titled after the Avada demo it came from.
* New: fdj/list-redirects, fdj/create-redirect and fdj/delete-redirect, active only on sites running the free Redirection plugin. A slug change or a merge of duplicate posts is only safe with a redirect from the old address, and that was the one step of an SEO cleanup still done by hand. Plain URL-to-URL redirects only: no regex, the homepage can never be a source, a source equal to its target is refused, and a source that already has a redirect is refused rather than duplicated. Redirection stores redirects in the database, so they work on hosts that ignore .htaccess, and every one stays visible and editable under Tools > Redirection.
* Fix: fdj/delete-post reported "WordPress declined to delete that post" for a delete that had worked, when another plugin's pre_trash_post hook changed the return value. It now checks whether the post is actually in the trash (or gone, with force) and reports that.
* Existing installs: the new abilities are off until enabled under Tools > Claude MCP.

= 1.10.0 =
* New: gravityforms/update-notification. Changes one notification's Send To, From Email, From Name, Reply To, CC, BCC, subject, or on/off state, with dry_run. Until now notifications were readable but every fix to them (a form still mailing {admin_email}, a missing From address) had to be done by hand in wp-admin, one form at a time. Addresses are checked before saving, because Gravity Forms saves a malformed address without complaint and the email then never arrives. Setting "to" makes the notification a plain email notification, replacing routing or send-to-field. It cannot edit the message body, conditional logic or routing rules, and cannot create, delete or resend a notification. Permission is gravityforms_edit_forms, falling back to manage_options.
* Existing installs: off until enabled under Tools > Claude MCP.

= 1.9.0 =
* New: fdj/get-listing, fdj/update-listing, fdj/list-listing-fields, fdj/add-listing-field-option and fdj/geocode-address, active only on sites running GeoDirectory. A listing keeps almost nothing in post meta - the address, coordinates, package and every custom field live in GeoDirectory's own table - so until now a listing read through this plugin looked like a title and a description with the visible address nowhere, and nothing could write one at all.
* fdj/update-listing reads every value back after writing and reports what is actually stored. This is not belt and braces: GeoDirectory rebuilds a listing's row for itself at the end of the request that created the post, so fields written during that request are replaced by defaults and the plugin then re-geocodes from the remains. On a real batch that turned a Sarasota address into one in Chico, California while the page kept its title and content, which reads as success. Create the post in one call and set its fields in the next.
* Field names are validated against the listing table's own columns, so a custom field added in GeoDirectory's settings is writable immediately and a typo is refused instead of accepted and silently ignored.
* fdj/add-listing-field-option adds to a select or multiselect field's option list without reordering or removing what is there. Option lists are newline-separated while a listing's chosen values are comma-separated, and a value that is not on the list fails silently, which is a hard thing to debug from the front end.
* fdj/geocode-address uses the site's own Google Maps key, so the key stays on the server. Prefer it to parsing addresses: it also reports partial matches, and it will not turn "Ln" into "Lane" behind your back if you keep the street line as written and take only city, region, postcode and coordinates from it.
* Existing installs: all five are off until enabled under Tools > Claude MCP.

= 1.8.0 =
* New: fdj/create-user, fdj/list-users, fdj/send-password-reset and fdj/set-post-author, plus an optional "author" on fdj/create-post. A directory build could create the listing but not the person who owns it, so every import stopped at the one step that had to be done by hand in wp-admin: make the account, make them the listing's author, get them a login. Built for a teacher directory where each new listing needs its own subscriber account.
* No ability in this plugin takes or returns a password. A new account gets a long random one generated internally and never disclosed; with notify left on, WordPress emails the person its own set-a-password link, which is also why no separate "welcome" email is needed. fdj/send-password-reset triggers the same standard email for an account that already exists.
* Roles are an allowlist: subscriber, contributor, author. Editor and administrator cannot be assigned, existing users' roles cannot be changed, no ability deletes a user or edits an existing account's email address, and fdj/create-user is idempotent by email so re-running an import returns the account it made last time instead of a duplicate.
* Existing installs: all four are off until enabled under Tools > Claude MCP.

= 1.7.0 =
* New: gravityforms/update-entry. Sets field values on one entry (for example an admin-only Status field from "New" to "Fixed"), adds a note, and/or moves the entry between active and spam, with dry_run. Until now every Gravity Forms ability was read-only, so an agent working through a queue of submissions could read each one but had no way to mark it done: the next run saw the same entries as new, and nobody reading the entries in wp-admin could tell what had been handled. Built for a weekly corrections agent on a 2,300-article archive, where readers report problems through a form. Field keys are checked against the form, so a mistyped ID is refused instead of writing a value nothing reads. It cannot delete or trash an entry, resend notifications, or submit. Permission is gravityforms_edit_entries, falling back to manage_options like the read abilities.
* Existing installs: the new ability is off until enabled under Tools > Claude MCP.

= 1.6.0 =
* New: fdj/update-media. Sets caption, alt text, title or description on up to 200 attachments per call, with dry_run. Nothing could write these before: a caption lives in the attachment's post_excerpt, which no ability reached, and alt text in _wp_attachment_image_alt. Galleries and lightboxes, Avada's included, read the caption from the attachment rather than the page, so a gallery built with every shortcode correct still showed no captions. Found on a 2,300-article archive import that needed 131 gallery captions set. One bad item is reported and skipped instead of failing the batch. Each attachment is checked with edit_post, not just upload_files.
* Existing installs: the new ability is off until enabled under Tools > Claude MCP.

= 1.5.0 =
* New: fdj/list-post-types. Lists every registered post type with its exact name, whether it is public, the taxonomies on it and its post counts. Added because pointing an ability at a post type name that does not exist returned an empty list identical to a real type holding nothing, and that false negative was read as proof the thing was absent. On an Avada build it is what tells you the real name of the type holding Layouts instead of guessing at it.
* New: fdj/get-post-terms. The read half of fdj/set-post-terms, which until now wrote terms with nothing able to read them back. Returns term_id and slug, not just names, because a theme matches on the slug while a human types the name, and when those disagree nothing renders while the names look perfectly correct.
* New: fdj/list-terms. Lists the terms in a taxonomy with slug, parent and count. hide_empty defaults to false, since a term created during a build is legitimately empty until content is assigned to it and hiding it makes a term that exists look like one that does not.
* Fixed: fdj/list-posts answered a query for an unregistered post type with an empty array, which is byte-identical to a real post type with no posts. It now refuses the guess and names the ability that lists the types that do exist. This one cost a real debugging session: an empty result was taken as proof that no Avada Layout existed, when it only meant the post type was not what had been assumed.

= 1.4.2 =
* Fixed: fdj/update-post-meta and fdj/set-post-terms were enabled but never registered, so they were invisible to Claude while the settings screen showed them ticked. Both were given category "content" in 1.4.0; every other ability in this plugin uses "site", and nothing registers a "content" category, so the Abilities API refused them. The health panel caught it ("24 of 26 enabled abilities exposed"), which is exactly what that check is for. Both now use "site" like everything else.

= 1.4.1 =
* Fixed: fdj/avada-reset-caches fatalled on Avada 7.16. Fusion_Dynamic_CSS::reset_all_caches() is an instance method, and method_exists() is true for those too, so the static call threw and aborted the ability after the first reset had already run - the worst outcome, since a half-finished reset can purge the compiled CSS and never regenerate it. Each reset is now attempted independently, its shape checked by reflection (static vs instance, public, constructor arity) and wrapped so one failure cannot take the others with it. The dynamic-CSS timestamp bump, which always works, now runs regardless.
* Fixed: fdj/set-core-setting saved permalink_structure but left every post 404ing on its new URL. $wp_rewrite is constructed from the OLD structure earlier in the request, so flushing alone regenerated exactly the rules it already had. The new structure is now handed to the rewrite object before flushing. Confirmed against a real site, where the same call had to be run twice to take effect.

= 1.4.0 =
* New: fdj/set-option-value. fdj/replace-in-option can only rewrite a string that is already stored, which is no use on a fresh site where Avada's fusion_options holds a single key and every global setting has to be created rather than found. Sets a value at a path, creating missing keys, with the same safe-prefix allowlist, an expect_current concurrency guard, and dry_run.
* New: fdj/set-core-setting. A hardcoded allowlist of core settings (site title, tagline, static front page and posts page, permalinks, timezone, date/time formats, posts per page, search engine visibility, site icon) that sit outside the theme/widget option prefixes. Setting a static front page had no route through this plugin at all. Deliberately a fixed list rather than a prefix rule, since these live in the same table as every credential a plugin has ever stashed in wp_options.
* New: fdj/update-post-meta and fdj/set-post-terms. Page builders keep per-page settings in meta rather than post_content, and type their reusable parts with a private taxonomy, so a page can render wrong while every shortcode in it is already correct. Core's own bookkeeping keys (_wp_*, transients, edit locks) are refused; _wp_page_template and _wp_attachment_image_alt are allowed back in because they are legitimately a builder's business.
* New: fdj/manage-menu. Creates a menu, sets its items from a flat list with a "parent" field for dropdowns, and assigns it to a theme location. Menus are terms with ordered posts hanging off them, so nothing else in this plugin could reach them: a correctly built header still rendered with no navigation. Every item is validated before anything is written, so a bad item at position five cannot leave the menu half rebuilt. An unregistered location slug is refused rather than silently ignored.
* New: fdj/upload-media-data. fdj/upload-media can only sideload a publicly reachable URL, which does not help at the start of a build, where the approved photography is on the builder's machine or inside a design file and has never been published anywhere.
* New: fdj/get-theme-info. Active theme and parent, registered nav menu locations with whatever menu is currently assigned, registered sidebars, and the detected builder. Menu location slugs and sidebar IDs are theme-specific, and guessing one wastes a write.
* New: fdj/avada-reset-caches, active only on Avada. Avada compiles Theme Options and shortcode style attributes into cached CSS server-side, and a plain post/option write does not trigger the regeneration that saving in wp-admin does. The symptom is a style change that saves correctly and reports success while the live page keeps rendering the old value, which reads as a failed write and sends you looking for a bug that is not there. Probes each of Avada's cache resets and reports which were actually available rather than assuming.

= 1.3.2 =
* New: fdj/get-post-meta. WooCommerce's own native abilities (woocommerce/products-query, product-update) expose only a fixed catalog field set with no custom-fields escape hatch (confirmed: additionalProperties is false on both their input and output schemas), so there was no way to see something a plugin bolted on as product meta, e.g. a "Gravity Forms Product Add-Ons for WooCommerce"-style link between a product and a form. Not restricted to a safe-prefix allowlist the way fdj/get-option is, since post meta is essentially never where a real secret lives; gated on the same can_edit_post check as everything else that touches one specific post.

= 1.3.1 =
* Fixed: every gravityforms/* ability returned "Permission denied" for an administrator on a site where Gravity Forms' own granular capability system (gravityforms_view_entries, gravityforms_edit_forms) was never seeded onto any role, which is the case on plenty of real, long-running installs, PWDCNC included. Both permission checks now fall back to manage_options, the same bar this plugin already trusts for comparably sensitive abilities, so an administrator is never locked out just because GF's own capability setup was never run.

= 1.3.0 =
* New: Gravity Forms abilities (gravityforms/list-forms, get-form, list-entries, get-entry, list-feeds, list-addons), active only on sites that run Gravity Forms and invisible everywhere else. gravityforms/get-form's notifications and confirmations sections are the fast path to diagnosing a form that emails the wrong people or redirects somewhere unexpected after submit. gravityforms/list-feeds surfaces every add-on feed on a form (e.g. a WooCommerce order feed) regardless of which add-on created it. Entry field values in list-entries and get-entry are labeled using the form's own field labels instead of raw numeric field IDs. All six are read-only; there is deliberately no notification-resend ability.
* Settings, the health panel, and the audit log now all read from the combined ability list across every provider this plugin ships, not just the original page/post set.
* New: theme/plugin detection. An ability can carry a "requires" tag (avada, gravityforms); a tag that is not currently active hides that ability from the settings screen entirely and skips registering it, instead of showing a checkbox that could never do anything. The two existing Fusion Builder abilities are now tagged this way too, so they no longer appear on a site that isn't running Avada. A saved toggle for a currently-hidden ability is preserved, not lost, so switching a theme back on restores it.
* New: Select all, plus a per-group select all/none, on the abilities screen.
* New: fdj/list-media and fdj/get-media. fdj/upload-media was write-only with no way to check whether an image already exists, or resolve a filename to an attachment_id, without guessing. fdj/get-media also returns every registered image size with its own URL and dimensions.

= 1.2.2.3 =
* New: Fusion Builder (Avada) abilities. fdj/list-fusion-builder-elements parses a page's post_content into a flat list of elements, noting which style attributes are literal overrides versus inherited from the site's global theme (var(--awb-...) tokens). fdj/update-fusion-element sets or removes attributes on one located element, refusing to remove tags that can nest inside themselves (container/row/column). fdj/upload-media sideloads a URL into the media library. fdj/delete-post trashes a post/page, or deletes permanently with force.
* New: fdj/list-options and fdj/get-option, restricted to theme and widget configuration (widget_*, sidebars_widgets, fusion_options, theme_mods_*, avada_*) so credentials and API keys are out of scope by design, not filtered after the fact. fdj/replace-in-option does a targeted find/replace inside one field of an option, with dry_run to preview.
* Fixed: "Connect as", on both the Application Password screen and the Claude Desktop extension builder, listed every user with edit_posts — on membership or course sites that can be most of the subscriber base. Both now list administrators only, and always include the current user so the default selection can't silently land on someone else.

= 1.2.2 =
* Fixed: the bundled connector now rebuilds its session automatically when WordPress reports "Session not found: Invalid or expired session", instead of staying broken until the client is restarted.
* This has two causes, both outside the connector's control. Sessions expire after 24 hours of inactivity, so any client left running overnight wakes up holding a session the server has dropped. And Claude Desktop, Cowork and Code each run their own copy of the connector, which can initialize simultaneously; the MCP Adapter's session store uses update_user_meta with a previous-value guard, and WordPress ignores that guard when the stored value is empty, so concurrent first connections overwrite each other and the losing copy holds a session that was never saved.
* Existing installs must download and reinstall the connector to pick this up. Updating the plugin alone does not update an already-installed .mcpb.

= 1.2.1 =
* Fixed a false negative in the health panel's Basic auth check. rest_authentication_errors is a global gate: once any authentication error is set, every REST route returns 401 regardless of its own permission callback. Because the probe deliberately sends a throwaway credential, sites where core answered "invalid_username" made the probe unable to read its own result, so it reported a failure while actually proving success.
* The probe route now clears that error for itself only, gated on the same single-use token.
* A core rejection naming the username is now correctly read as positive evidence, since WordPress could only produce it by reading PHP_AUTH_USER.
* An unreadable result now reports "Inconclusive" with a suggested manual check, rather than asserting something is broken.

= 1.2.0 =
* New: Download connector (.mcpb). Generates a Claude Desktop extension for this site, with the endpoint URL and username already filled in, so installing is double-click plus paste one password. No JSON config editing.
* The bundle ships a zero-dependency Node bridge (about 5KB) rather than vendoring an npm package, so the extension is around 3KB total, installs offline, and has no dependency tree to keep patched.
* The Application Password is deliberately not baked into the bundle. Claude Desktop prompts for it at install and stores it in the OS keychain.

= 1.1.0 =
* New: fdj/replace-in-post. Targeted find and replace inside one post, with dry_run to preview and expect_count as a safety guard. Far cheaper and far safer than rewriting whole content.
* New: fdj/search-content. Literal string search across the whole site with per-post occurrence counts.
* New: fdj/list-revisions and fdj/restore-revision. Undo for any edit made through these abilities.
* fdj/get-post gains a "search" parameter that returns only matching regions with context, instead of the entire body.
* All writes accept expected_modified, a concurrency guard that refuses the write if the post changed since it was read.
* fdj/create-post now returns edit_url. Write abilities now return modified.
* Note for existing installs: new abilities are off until enabled under Tools > Claude MCP, since your saved toggles are preserved on update.

= 1.0.2 =
* Docs: corrected an overstated claim that Application Password auth "usually" fails on nginx/PHP-FPM hosts. Many populate PHP_AUTH_USER natively; the health panel reports which case a site is in.
* Docs: added a warning that a valid username with a wrong password also returns rest_not_logged_in, so that symptom cannot be used to diagnose auth plumbing.

= 1.0.1 =
* Health panel no longer reports "working natively" when another mu-plugin is supplying PHP_AUTH_USER. It now detects duplicates and names them.
* Added Git Updater support.

= 1.0.0 =
* Self-contained release: auth shim, admin setup screen with credential generation, health panel, audit log, per-ability toggles.
* Write abilities now default to off.

= 0.2.0 =
* Fixed ability visibility by setting show_in_rest and mcp.public explicitly.

= 0.1.0 =
* Initial four abilities.
