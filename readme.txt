=== Kiss Kiss Search ===
Contributors: slavavasenin
Tags: search, chat, woocommerce, product search
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A search box with an optional chat. Visitors describe what they want in their own words and get your own products or posts back.

== Description ==

Kiss Kiss Search puts a search box with a sparkle button on your site. The button opens a full-screen chat. A visitor writes what they want, such as "a warm jacket for hiking under 100", and gets your own content back:

* on a WooCommerce shop, product cards with image and price;
* on any other site, posts and pages with their excerpts.

You choose which content types and which categories, tags and attributes the chat may use.

= Who reads the messages =

* **Nobody** (the default): the chat runs a plain keyword search on your site. Nothing leaves the site.
* **Your own API key**: any OpenAI-compatible API you choose, at the address you enter (a commercial provider, or a model on your own server). The visitor's message and the names of the ticked categories and tags are sent to that provider, under its terms.
* **The Kiss Kiss service**: connect the site under Site connection on the Search screen (or in another Kiss Kiss plugin: one connection serves them all). The same data is sent to the service at vasenin.com.

The model only turns the message into a search: the results always come from your own database, so it cannot show something you do not have.

= The site index =

Turn it on to search by meaning, on your search results page and in the chat. Visitors find "something warm for my head" among your beanies, and a search typed in one language finds products described in another, with no synonym lists to keep.

The index lives on the Kiss Kiss service and needs the site's connection to it (Site connection, on the Search screen). In the background, in batches of 32, the plugin sends the title, the categories, tags and visible attributes, the start of the text (up to 600 characters, without sentences many items share) and the language of every published item you search. Changes, trashed items and deleted items follow with the next background run. A search sends only the visitor's words and language; the answer is a list of ids, and your site loads those items itself, with its own prices, stock and visibility. If the service does not answer within 3 seconds, your site's own search runs as before.

Turning the index off, the Delete button and uninstalling the plugin delete the index from the service. Uninstalling a plugin whose index never sent anything makes no request. A site's index holds up to 20,000 items.

= The Kiss Kiss licence =

On the free plan, the Kiss Kiss service answers 100 chat messages a calendar month; after that the chat runs the keyword search until the next month. A Kiss Kiss licence, sold at vasenin.com/shop, raises a connected site's chat to 500 messages a month for its term. It is one payment, not a subscription, and one licence covers every Kiss Kiss plugin on the site, each with its own allowance. Buy it with Get a licence under Site connection on the Search screen; a licence bought at vasenin.com/shop instead links to your site in your licence cabinet there. The plugin itself works the same with or without it, and your own API key or the keyword search need no licence.

== Installation ==

1. Install and activate the plugin.
2. Open Search in the admin menu, choose who reads the messages and what is searched.
3. The box replaces your theme's search forms, or put it anywhere with the `[kiss_kiss_search]` shortcode.

== Frequently Asked Questions ==

= Where are the settings? =

Under Search in the admin menu.

= Does it need WooCommerce? =

No. On a WooCommerce shop the chat answers with product cards; on any other site, with posts and pages.

= Does anything leave my site? =

Not with the default settings: the chat runs a plain keyword search on your own database. Only when you choose a model, or turn on the site index, is anything sent, and only what is listed under External services below.

= What if the service or my model does not answer? =

Your site's own search answers instead: the search results page after 3 seconds, the chat with a keyword search.

= Can it match my theme's colours? =

Yes. Under Look on the Search screen, choose light, dark or the visitor's device's colours, and pick an accent colour for the chat button and the visitor's messages. A theme can also set it with CSS: `:root { --kks-brand: #123456; }`.

= Can I place the box somewhere else? =

Yes, with the `[kiss_kiss_search]` shortcode, in a page, a post or a widget.

== Screenshots ==

1. The search box with its sparkle button, in place of the theme's search.
2. The chat: a visitor's words, and the products it found in the shop.
3. The settings, under Search in the admin menu.

== External services ==

This plugin can connect to two kinds of external service. Neither is used with the default settings.

**The Kiss Kiss service** at api.vasenin.com, used only once you connect the site under Site connection on the Search screen (or in any Kiss Kiss plugin), after you agree to the terms shown there, and choose it on the Search screen:

* For each chat message, when you choose the Kiss Kiss service as the model: the visitor's message, the last six turns of the conversation and the names of the categories and tags you ticked. The service keeps them only in memory, for at most an hour, to answer the same message again.
* While the site index is on, in the background: the title, the categories, tags and visible attributes, the start of the text (up to 600 characters) and the language of every published item you search, and later the ids of items changed, trashed or deleted. They are kept as search vectors until you turn the index off, press Delete or uninstall the plugin.
* For each search while the site index is on: the visitor's words and language.

Every request carries the site's own key and address. Nothing about your customers or orders is sent.

The Get a licence, Extend the licence and Your licence links under Site connection open vasenin.com/shop in a new tab, only when you click them. Get a licence and Extend the licence carry the site's id at the service, the plugin's name and the address of the Search screen to come back to.

Terms of Use: https://vasenin.com/shop/terms/
Privacy Policy: https://vasenin.com/shop/privacy/

**Your own model provider**, used only when you choose "your own API key" and enter its address and key: for each chat message, the visitor's message, the last six turns and the names of the categories and tags you ticked, sent to the address you entered. That provider's own terms and privacy policy apply.

== Credits ==

The settings screen uses the fonts Onest, Unbounded and JetBrains Mono, shipped with the plugin in assets/fonts/ under the SIL Open Font License, Version 1.1 (assets/fonts/OFL.txt). The plugin loads no font from another site.

== Changelog ==

= 1.1.0 =
* The search box and the chat use the Kiss Kiss design system, as the settings screen does: its colours, type and corners, in light, dark or the visitor's device's colours. With no accent picked, they take the Kiss Kiss pink of each palette; a picked accent still wins, with readable text on it.
* One Kiss Kiss licence covers every Kiss Kiss plugin on a site: with it, the Kiss Kiss service answers 500 chat messages a month instead of 100.
* Site connection shows the site's plan, with Get a licence; with a licence, its end, Extend the licence and Your licence.
* When the site's code supplies the Kiss Kiss service's key, Site connection shows Connected, as the rest of the screen does, instead of Not connected with a Connect button.

= 1.0.0 =
* Connect the site to the Kiss Kiss service from the Search screen itself, also without WooCommerce: a Site connection card shows the status, the chat's messages this month and the site index. One connection serves every Kiss Kiss plugin on the site.
* The search bar's style is part of the page's head, so a bar is never drawn unstyled, wherever it appears.
* Uninstalling makes no request to the service unless the site index was used.

= 0.2.0 =
* The site index: search by meaning and across languages, on the search results page and in the chat, kept in step in the background; your own search takes over when the service does not answer.
* The search box is styled from the first moment a page shows, with no flash of an unstyled box.
* The settings are under Search in the admin menu, in the same look as Kiss Kiss Related Products.
* Look: a light or dark search box and chat, or the visitor's device's, and an accent colour of your choice.

= 0.1.0 =
* First version: the search box, the chat, product and article results, your own key or the Kiss Kiss service.
