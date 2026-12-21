=== Konrado AI ===
Contributors: konradoai
Tags: chatbot, ai, customer support, live chat, chat
Requires at least: 5.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add your Konrado AI support agent to every page of your WordPress site. No code to paste.

== Description ==

Konrado AI answers your customers' questions around the clock, using your knowledge base, your policies and your integrations. This plugin puts the Konrado chat on your WordPress site.

* One setting: paste your Chat ID and save.
* The chat looks and behaves the way you configured it in the Konrado dashboard - colors, greeting, languages and position are managed there, not in WordPress.
* Logged-in customers are recognized. The switch "Recognize logged-in customers" is on by default. A logged-in customer's WordPress user ID, name and e-mail go to Konrado, so the agent knows who it is talking to. Switch it off to keep every visitor anonymous.
* WooCommerce shops connected to Konrado need no secret. The agent can look up a logged-in customer's own orders. Other sites paste a signing secret from the Konrado dashboard.

The chat is a service of Konrado.ai and needs a Konrado account. What it sends to Konrado, and when, is under External services below.

== Installation ==

1. In WordPress, go to Plugins > Add New Plugin and search for "Konrado AI". Click Install Now, then Activate.
2. If you do not have a Konrado account yet, create one at https://app.konrado.ai/sign-up.
3. In the Konrado dashboard, open your agent, then Live chat > Install, and choose WordPress. Copy your Chat ID (it starts with wgt_).
4. In WordPress, go to Settings > Konrado AI, paste the Chat ID and click Save changes.
5. Open your site. The chat button appears in the bottom corner.

You can also download the plugin as a .zip file from the same Install page in the Konrado dashboard. Upload it under Plugins > Add New Plugin > Upload Plugin, click Install Now, then Activate. Then follow steps 3 to 5.

To turn the chat on or off, or to change how it looks, use the Konrado dashboard. You never need to edit your theme.

== Frequently Asked Questions ==

= Where do I find my Chat ID? =

In the Konrado dashboard: open your agent, then Live chat > Install, and choose WordPress.

= Can the chat recognize my logged-in users? =

Yes. The switch "Recognize logged-in customers" under Settings > Konrado AI is on by default. The agent then knows who is writing: their name, e-mail and WordPress user ID, so it does not have to ask for them. On a WooCommerce shop connected to Konrado, it can also answer about the customer's own orders without asking for an order number. Visitors who are not logged in always chat anonymously.

Why a signature is needed: the chat is on a public page, and anyone could type another person's name or e-mail into it. So the plugin signs the customer's details on your server while the page is built. Konrado checks the signature, so it knows the details really come from your site. Without a valid signature, the visitor simply chats anonymously, and nothing breaks.

Who needs the signing secret:

* A WooCommerce shop connected to Konrado needs nothing else. The plugin signs with the key your shop gave Konrado when you connected it, and also sends the username.
* Any other site needs it. In the Konrado dashboard (https://app.konrado.ai/dashboard), generate a secret key under Identity verification on the Install page. In WordPress, paste it into the Signing secret field under Settings > Konrado AI. Treat the secret like a password.

To keep every visitor anonymous, switch it off and save. Then nobody is recognized.

More in the docs: https://docs.konrado.ai/integrations/wordpress#recognize-logged-in-customers

= My WordPress users are also clients in my help desk (WHMCS etc.). Can the agent see their account? =

Not by default. Konrado treats the customer id in the token as a help-desk client id, and a WordPress user id is a different number, so the plugin sends it as `wp:<user id>` and the agent only learns the name and e-mail. If you store each user's help-desk client id, return it from the `konrado_ai_customer_id` filter:

`add_filter('konrado_ai_customer_id', function ($id, $user) { return get_user_meta($user->ID, 'whmcs_client_id', true) ?: ''; }, 10, 2);`

Returning an empty string sends no identity for that user.

= I use a page cache. Anything to watch out for? =

Identity tokens are valid for five minutes and can be used once, so pages served to logged-in users must not be cached. Most caching plugins already skip logged-in users by default. Anonymous visitors are not affected.

= The chat does not appear. =

Check that the Chat ID is saved under Settings > Konrado AI, that the channel is turned on in the Konrado dashboard, and - if you restricted the chat to allowed domains - that your site's domain is on the list.

== External services ==

This plugin connects your site to Konrado.ai, an AI customer support service by KonradoAI, Inc. The chat runs in your visitors' browsers and talks to Konrado at https://app.konrado.ai. The plugin's own code on your server never contacts Konrado.

Until you save a Chat ID, the plugin adds nothing to your pages and nothing is sent.

Once you save a Chat ID, every page of your site loads the chat script from https://app.konrado.ai. The visitor's browser then asks Konrado for your chat, with your Chat ID and your site's address. If the chat is switched on in your Konrado dashboard, the chat window loads from Konrado, and the browser also sends:

* the address and title of the page (without anything after a "?" or "#"),
* the site the visitor came from (its domain only),
* the pages they opened before in the same visit, and how long they stayed on each,
* a random visitor ID. The chat keeps it in the visitor's browser, in a cookie and in local storage, both named kc_visitor. The cookie lasts one year after the visitor's last visit. The copy in local storage stays until the visitor clears it.

The chat keeps a few more small entries in the visitor's browser storage. Their names all start with kc_.

Like any web request, these requests also carry the visitor's IP address and browser details.

When a visitor writes in the chat, Konrado receives their messages, any files they attach, and what they type into the chat's forms, such as their name, e-mail or phone number. It also gets the address and title of the page they are on. If "Read the page the visitor is on" is on for your chat in the Konrado dashboard (it is on by default), the chat also sends the text of that page, with e-mail addresses and card numbers hidden.

Logged-in users: the switch "Recognize logged-in customers" under Settings > Konrado AI is on by default. While it is on, and once the site can sign (a signing secret is saved, or the shop is a WooCommerce shop connected to Konrado), the plugin adds a signed token to every page a logged-in user opens. The chat sends this token to Konrado when it starts. The token holds the user's WordPress user ID, name and e-mail. On a WooCommerce shop connected to Konrado, it also holds their username. A developer can replace the user ID with a help desk client ID through the konrado_ai_customer_id filter. The signing key itself never leaves your server. Visitors who are not logged in get no token, so the plugin never tells Konrado who they are. To stop sending this, switch "Recognize logged-in customers" off under Settings > Konrado AI and click Save changes.

Konrado.ai is provided by KonradoAI, Inc.

* Terms of service: https://konrado.ai/terms-of-service
* Privacy policy: https://konrado.ai/privacy-policy

== Changelog ==

= 1.0.5 =
* The readme and the settings page now say in plain words what the chat sends to Konrado, and when.
* The chat script is added to your pages the standard WordPress way. The chat works as before.
* Tested up to WordPress 7.2.

= 1.0.4 =
* Logged-in WooCommerce customers are recognized with the shop's Konrado connection. No secret to paste.
* New installs start with "Recognize logged-in customers" on. Sites that already saved their settings keep them.
* A clearer settings page: it shows whether logged-in customers are recognized on this site and what, if anything, is left to do.

= 1.0.3 =
* Fix: with "Recognize customers who are logged in to WordPress" on, the agent could tell a logged-in visitor they had no unpaid invoices, and a ticket they asked for could fail to open. The agent now knows such a visitor by name and e-mail only, and tickets open under that name and e-mail. Sites that return a help-desk client id from the `konrado_ai_customer_id` filter work as before.

= 1.0.2 =
* The setting is now called Chat ID, the name the Konrado dashboard uses. Your saved ID keeps working, nothing to change.

= 1.0.1 =
* Fix: the chat did not appear on sites where a speed plugin (LiteSpeed Cache, Autoptimize, Cloudflare Rocket Loader) combines JavaScript files. The chat script now asks these plugins to leave it alone. If your site uses a page cache, purge it after updating.

= 1.0.0 =
* First release.
