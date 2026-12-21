=== Fines Finest Widerrufsbutton ===
Contributors: finesfinest
Tags: withdrawal, widerruf, germany, consumer law, form
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Withdrawal button "Vertrag widerrufen" for German websites: two-step form, instant confirmation email, footer link, entries and status.

== Description ==

German law (§ 356a BGB) requires online shops and service providers to offer a withdrawal function that lets consumers withdraw a contract in two steps. This plugin adds it to a WordPress site.

* Built-in two-step form (block and shortcode `[fines_finest_widerrufsbutton]`). Works with and without JavaScript.
* Optional: use an existing Fluent Forms form instead.
* Instant confirmation email with date and time (German time), copy to your mailbox.
* Link "Vertrag widerrufen" in the footer of every page, visible as soon as everything is set up.
* Entries list with spam filter and CSV export, export and erase tools for personal data requests.
* Protection against misuse without captcha: hidden trap field, minimum time and limits per connection, address and in total.
* Status page: page published, form active, email sending, footer link, last withdrawal, open entries.
* A one-click setup creates the page as a draft.
* Legal texts and review: every text block with version and checksum, review package for your law firm (HTML for printing, JSON), result entered by hand, clear notice when a checked text changes. Optional public review note below the form.

All texts for visitors are in German (informal "du" or formal "Sie", "ich" or "wir"). The plugin gives no legal advice: texts for legal pages are drafting aids that you approve yourself.

If the earlier WPCode snippet "Widerrufsbutton" is still running, the plugin stays quiet, copies the snippet settings once and asks you to switch the snippet off.

Updates come from the public GitHub repository https://github.com/FinesFinest/fines-finest-widerrufsbutton and appear in the WordPress backend like any other update.

== Installation ==

1. Upload the ZIP under Plugins, Add New, Upload Plugin, then activate it.
2. Open "Withdrawal button" in the admin menu and fill in the settings.
3. On the Setup tab click "Create page", check the page and publish it.
4. Exclude the page from page caching and from delaying JavaScript.

== Frequently Asked Questions ==

= Does the plugin store IP addresses? =

No. IP addresses are only used in a hashed form for the limits against misuse and expire after one day at the latest.

= Does the plugin send my texts to a law firm? =

No, not by itself. Today you download the review package and pass it on yourself. A law firm can only be connected through an extra add-on, and only after you agree to the transfer in the backend. The package contains no data of people who withdrew.

= What happens when the plugin is deleted? =

Settings are removed. Entries stay in the database as proof of withdrawals, unless you tick "Delete entries when the plugin is deleted" in the settings.

== Changelog ==

= 1.0.0 =
* First release: built-in two-step form with and without JavaScript, optional Fluent Forms, confirmation email, footer link, entries with CSV export, privacy tools, status page, setup button, takeover from the WPCode snippet, updates via GitHub.
* Legal texts and review: text blocks with versions and SHA-256 checksums, status per block, review package export without personal data, manual review result, interface for law firm services (filter `ffwb_pruefstellen`) with consent before any transfer.
* Hardening after the internal review: CSV export safe against formula injection, delete buttons for entries and all spam entries, spam deleted automatically after 30 days, update packages accepted only from this plugin's GitHub releases, flood protection without storing, atomic rate limit counters, duplicate submissions ignored for 15 minutes, consent bound to the law firm's name and addresses, filter `ffwb_client_ip` for trusted proxies.
* Reliability: own form takes over when Fluent Forms is off or its form is missing, page found again after a slug change, international email addresses, form falls back to admin-post.php when the REST API is blocked, cached pages older than 24 hours no longer count as spam.
* Usability: page creation only after the settings are complete, warnings for outdated page text and low colour contrast, expert settings grouped, clearer help texts, copy buttons, "Sending …" state, translated page status.
