=== Konrado AI ===
Contributors: konradoai
Tags: chatbot, ai, customer support, live chat, chat
Requires at least: 5.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add your Konrado AI support agent to every page of your WordPress site. No code to paste.

== Description ==

Konrado AI answers your customers' questions around the clock, using your knowledge base, your policies and your integrations. This plugin puts the Konrado chat on your WordPress site.

* One setting: paste your Chat ID and save.
* The chat looks and behaves the way you configured it in the Konrado dashboard - colors, greeting, languages and position are managed there, not in WordPress.
* Logged-in customers are recognized. The box "Recognize customers who are logged in to WordPress" is on by default. A logged-in customer's name and e-mail go to Konrado, so the agent knows who it is talking to. Untick the box to keep every visitor anonymous.
* WooCommerce shops connected to Konrado need no secret. The agent can look up a logged-in customer's own orders. Other sites paste a signing secret from the Konrado dashboard.

This plugin loads the chat from Konrado's servers (app.konrado.ai). The chat processes the messages your visitors send. See the [Konrado.ai privacy policy](https://konrado.ai/privacy-policy/) and [terms of service](https://konrado.ai/terms-of-service/).

== Installation ==

1. In WordPress, go to Plugins > Add New Plugin > Upload Plugin, choose the konrado-ai-wordpress.zip file you downloaded from the Konrado dashboard, then click Install Now and Activate.
2. In the Konrado dashboard, open your agent's website chat channel, go to Install and choose WordPress. Copy your Chat ID (it starts with wgt_).
3. In WordPress, go to Settings > Konrado AI, paste the Chat ID and click Save Changes.
4. Open your site. The chat button appears in the bottom corner.

To turn the chat on or off, or to change how it looks, use the Konrado dashboard. You never need to edit your theme.

== Frequently Asked Questions ==

= Where do I find my Chat ID? =

In the Konrado dashboard: open your agent, go to the website chat channel, then Install, and choose WordPress.

= Can the chat recognize my logged-in users? =

Yes. The box "Recognize customers who are logged in to WordPress" under Settings > Konrado AI is on by default. The agent then knows who is writing: their name, e-mail and WordPress user ID, so it does not have to ask for them. On a WooCommerce shop connected to Konrado, it can also answer about the customer's own orders without asking for an order number. Visitors who are not logged in always chat anonymously.

Why a signature is needed: the chat is on a public page, and anyone could type another person's name or e-mail into it. So the plugin signs the customer's details on your server while the page is built. Konrado checks the signature, so it knows the details really come from your site. Without a valid signature, the visitor simply chats anonymously, and nothing breaks.

Who needs the signing secret:

* A WooCommerce shop connected to Konrado needs nothing else. The plugin signs with the key your shop gave Konrado when you connected it, and also sends the username.
* Any other site needs it. In the Konrado dashboard (https://app.konrado.ai/dashboard), generate a secret key under Identity verification on the Install page. In WordPress, paste it into the Signing secret field under Settings > Konrado AI. Treat the secret like a password.

To keep every visitor anonymous, untick the box and save. Then nobody is recognized.

More in the docs: https://docs.konrado.ai/integrations/wordpress#recognize-logged-in-customers

= My WordPress users are also clients in my help desk (WHMCS etc.). Can the agent see their account? =

Not by default. Konrado treats the customer id in the token as a help-desk client id, and a WordPress user id is a different number, so the plugin sends it as `wp:<user id>` and the agent only learns the name and e-mail. If you store each user's help-desk client id, return it from the `konrado_ai_customer_id` filter:

`add_filter('konrado_ai_customer_id', function ($id, $user) { return get_user_meta($user->ID, 'whmcs_client_id', true) ?: ''; }, 10, 2);`

Returning an empty string sends no identity for that user.

= I use a page cache. Anything to watch out for? =

Identity tokens are valid for five minutes and can be used once, so pages served to logged-in users must not be cached. Most caching plugins already skip logged-in users by default. Anonymous visitors are not affected.

= The chat does not appear. =

Check that the Chat ID is saved under Settings > Konrado AI, that the channel is turned on in the Konrado dashboard, and - if you restricted the chat to allowed domains - that your site's domain is on the list.

== Changelog ==

= 1.0.4 =
* Logged-in WooCommerce customers are recognized with the shop's Konrado connection. No secret to paste.
* New installs start with "Recognize customers who are logged in to WordPress" ticked. Sites that already saved their settings keep them.
* The settings page explains what recognizing logged-in customers gives, why it needs a signature and which sites need the signing secret, with a link to the docs.

= 1.0.3 =
* Fix: with "Recognize customers who are logged in to WordPress" on, the agent could tell a logged-in visitor they had no unpaid invoices, and a ticket they asked for could fail to open. The agent now knows such a visitor by name and e-mail only, and tickets open under that name and e-mail. Sites that return a help-desk client id from the `konrado_ai_customer_id` filter work as before.

= 1.0.2 =
* The setting is now called Chat ID, the name the Konrado dashboard uses. Your saved ID keeps working, nothing to change.

= 1.0.1 =
* Fix: the chat did not appear on sites where a speed plugin (LiteSpeed Cache, Autoptimize, Cloudflare Rocket Loader) combines JavaScript files. The chat script now asks these plugins to leave it alone. If your site uses a page cache, purge it after updating.

= 1.0.0 =
* First release.
