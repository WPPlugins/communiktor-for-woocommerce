=== Communiktor for WooCommerce ===
Contributors: communiktor
Tags: whatsapp, order notifications, abandoned cart, otp, mobile money
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WhatsApp messages for your WooCommerce store, sent from your own number with Communiktor.

== Description ==

Your customers already use WhatsApp. With this plugin, your store talks to them there:

* **Order messages**: a WhatsApp message at each order step you choose (paid, completed, cancelled...), with your own words.
* **Mobile money payment links**: add a payment link to a message, or send one from the order page. When the customer has paid, the order is marked as paid.
* **New-order alert**: a message to your phone for each new order, with the customer, the items and the total.
* **Abandoned carts**: when a customer types their number at checkout but does not order, they get one reminder with a link that puts their cart back.
* **WhatsApp number check**: before the order is placed, the customer receives a code on WhatsApp and types it at checkout. No more fake numbers. The codes can leave from the number of Communiktor, so you have nothing to connect.

Messages leave from your WhatsApp number connected to [Communiktor](https://communiktor.com), linked with the WhatsApp app or on the official WhatsApp API. On the official API, you choose an approved template for each message and say what goes in its variables.

You need a Communiktor account and an API key.

The plugin works with the classic checkout and the checkout block, and with WooCommerce's order tables (HPOS). It is in English and in French, and can be translated.

== Installation ==

1. Upload the plugin and activate it.
2. Go to WooCommerce > Settings > Communiktor.
3. Paste an API key from your Communiktor dashboard and save. Your numbers appear: choose the one that sends the messages.
4. Write your own WhatsApp number, save, and click "Send a test message".
5. Choose the messages to send.

== Frequently Asked Questions ==

= Which phone number is used? =

The billing phone of the order. A number written without its country code (such as 6 90 00 00 00) gets the code of the billing country.

= My number is on the official WhatsApp API =

Choose a template for each message: WhatsApp asks for one when the customer has not written to you in the last 24 hours. The settings show a field for each value the template takes.

= How do payment links work? =

They are paid with mobile money, straight to your own account, which you connect once in Communiktor. They are for stores in CFA francs of Central Africa (XAF).

= What does the number check cost? =

Each code is paid from your Communiktor message credit, at the price shown in your dashboard.

= How many codes can be sent? =

At most 10 an hour to one visitor and 60 an hour for the whole store, so nobody can spend your credit. Many customers of a mobile network can share one address: a developer can raise these numbers with the filters `communiktor_wc_codes_per_visitor` and `communiktor_wc_codes_per_hour`. If your store is behind a service such as Cloudflare and your server does not know the address of the visitors, give it with the filter `communiktor_wc_visitor_ip`.

= Can I use another API address? =

Only for development: write `define( 'COMMUNIKTOR_WC_API_URL', 'https://...' );` in `wp-config.php`. Your API key is sent to this address.

== External services ==

This plugin connects to the Communiktor API (https://api.communiktor.com), a service of Communiktor that sends the WhatsApp messages. Nothing is sent before you save an API key.

What is sent, and when:

* when you open the settings: your API key, to show your account, your numbers and your templates;
* when an order reaches a status you chose, or for a new-order alert: the phone number, and the text of the message with the values you put in it (such as the first name, the order number, the total or the items);
* when a cart is abandoned, if you turned the reminders on: the phone number and the text of the reminder;
* when a customer asks for a code at checkout, if you turned the number check on: their phone number, then the code they type;
* when a payment link is made: the phone number, the amount and the number of the order, and the address of your store that receives the confirmation.

Terms of service: https://communiktor.com/cgu
Privacy policy: https://communiktor.com/privacy-policy

== Screenshots ==

1. The settings: your API key, your credit and the number that sends the messages.
2. A message for each order step, in your own words.
3. The WhatsApp number check at checkout.
4. A mobile money payment link sent from the order page.

== Changelog ==

= 1.1.3 =
* Phone numbers of Ivory Coast, Benin, Congo and Italy written without their country code keep their first zero: messages to them could not arrive.

= 1.1.2 =
* The texts of the checkout page can be translated into any language.

= 1.1.1 =
* Security: limits on the codes and on the cart reminders, no link in the names of the messages, and an API key that the settings never show again.
* A payment that arrives for a cancelled order, or through an older link, is noted on the order and told to you.

= 1.1.0 =
* Choose your number from a menu; the settings check your API key and show your credit.
* Official WhatsApp API: an approved template for each message, with its values.
* Mobile money payment links in the messages and on the order page. Paid orders are updated by themselves.
* Codes can leave from the number of Communiktor, with nothing to connect.
* Send the message of a status again from the order page.
* Settings in French.

= 1.0.0 =
* Order messages, new-order alert, abandoned cart reminders and WhatsApp number check.
