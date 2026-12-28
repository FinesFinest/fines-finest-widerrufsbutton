=== Fines Finest Widerrufsbutton ===
Contributors: finesfinest
Tags: withdrawal, widerruf, germany, consumer law, form
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Withdrawal button "Vertrag widerrufen" for German websites: two-step form, instant confirmation email, footer link, entries and status.

== Description ==

German law (§ 356a BGB) requires online shops and service providers to offer a withdrawal function that lets consumers withdraw a contract in two steps. This plugin adds it to a WordPress site.

* Built-in two-step form (block and shortcode `[fines_finest_widerrufsbutton]`). Works with and without JavaScript.
* Optional: use an existing Fluent Forms form instead.
* Instant confirmation email with date and time (German time), copy to your mailbox.
* Optional list of your offers: visitors choose the contract from a list or write their own text. The settings show a finished link for each offer that selects it in the form.
* Link "Vertrag widerrufen" in the footer of every page, visible as soon as everything is set up. You can also place it in the footer yourself as a block, with the shortcode `[fines_finest_widerrufslink]` or as a menu item. The automatic link then steps back.
* Entries list with spam filter and CSV export, export and erase tools for personal data requests.
* Protection against misuse without captcha: hidden trap field, minimum time and limits per connection, address and in total.
* Status page: page published, form active, email sending, footer link (also checked on the homepage as visitors get it), last withdrawal, open entries.
* Interfaces for add-ons: actions and filters for new withdrawals, offers, status lines and reply templates. An error in an add-on never stops a withdrawal.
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

Settings are removed. Entries stay in the database as proof of withdrawals, unless you tick "Delete entries when the plugin is deleted" in the settings. With the tick, menu items with the address `#ffwb-widerruf` go as well.

= What happens when I deactivate the plugin? =

Nothing is deleted. The form and the automatic link disappear from the website. If you added the link to a menu yourself, that menu item stays and leads nowhere while the plugin is off. Remove it under Appearance, Menus.

= The footer link does not show up. What can I do? =

Open the Status tab. It says whether the link is on your homepage the way visitors get it. Often an old copy in the cache is the reason. If your theme has no place for the automatic link, use the block "Withdrawal link", the shortcode `[fines_finest_widerrufslink]` or the menu item under Appearance, Menus.

== Changelog ==

= 1.1.1 =
* Fixed: the footer link now sits on the same line as the links next to it. The large tap area of the bold style stays.
* Fixed: in footer menus the link no longer sticks to the legal notice link without a space.
* Fixed: the Status tab no longer shows "To do" in front of the form when only the page is missing, or in front of "The link is switched on" when the link is missing on the homepage. The line that names the problem keeps "To do".
* Fixed: with Fluent Forms the Status tab also finds the block "Withdrawal button" on the page.

= 1.1.0 =
* New: list of offers in the settings. The field "Vertrag" becomes a selection with "Anderes oder ich weiß es nicht" for free text, in the built-in form (also without JavaScript) and in Fluent Forms. Links with `?vertrag=` preselect an offer, unknown values are ignored. The settings show a finished link for each offer.
* New: footer link as a block, shortcode `[fines_finest_widerrufslink]` and menu item. With JavaScript exactly one link is visible in the footer, links in the text, header and main menu stay untouched.
* New: when the connection breaks while sending, the form says that it is unclear whether the withdrawal arrived, and what to do.
* Changed: names may have up to eight words, a contract or name needs at least one readable character.
* New: the status page checks whether the link is on the homepage the way visitors get it.
* New: earlier versions of the WPCode snippet are recognized. The plugin stays quiet until the snippet is off and names the settings that are still missing.
* New: interfaces for add-ons (`ffwb_geladen`, `ffwb_angebote`, `ffwb_status_pruefungen`, `ffwb_eintrag_detail`, `ffwb_eintrag_geloescht`). Errors in add-ons are caught and shown in the status, withdrawals are still stored and confirmed.

= 1.0.0 =
* First release: built-in two-step form with and without JavaScript, optional Fluent Forms, confirmation email, footer link, entries with CSV export, privacy tools, status page, setup button, takeover from the WPCode snippet, updates via GitHub.
* Legal texts and review: text blocks with versions and SHA-256 checksums, status per block, review package export without personal data, manual review result, interface for law firm services (filter `ffwb_pruefstellen`) with consent before any transfer.
* Hardening after the internal review: CSV export safe against formula injection, delete buttons for entries and all spam entries, spam deleted automatically after 30 days, update packages accepted only from this plugin's GitHub releases, flood protection without storing, atomic rate limit counters, duplicate submissions ignored for 15 minutes, consent bound to the law firm's name and addresses, filter `ffwb_client_ip` for trusted proxies.
* Reliability: own form takes over when Fluent Forms is off or its form is missing, page found again after a slug change, international email addresses, form falls back to admin-post.php when the REST API is blocked, cached pages older than 24 hours no longer count as spam.
* Usability: page creation only after the settings are complete, warnings for outdated page text and low colour contrast, expert settings grouped, clearer help texts, copy buttons, "Sending …" state, translated page status.
