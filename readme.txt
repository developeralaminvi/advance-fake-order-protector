=== Sarkar IT Fake Order Protector ===
Contributors: sarkarit
Tags: woocommerce, fraud prevention, phone validation, blocklist, checkout
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.11.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Phone validation, local blocklists, duplicate order checks and optional checkout recovery for WooCommerce stores in Bangladesh.

== Description ==

Sarkar IT Fake Order Protector helps merchants review and reduce unwanted orders on the WooCommerce classic checkout and Checkout Block.

* Validate Bangladeshi phone formats and normalize Bengali digits and country prefixes.
* Optionally reject repetitive or sequential number patterns. This heuristic does not verify ownership and can reject real numbers. It is disabled by default for new installations.
* Manage local phone and IP blocklists, including CSV import and export.
* Prevent repeat orders containing the same product within a configurable interval, using phone or IP matches. Shared IP addresses can affect different customers; staff should review disputed blocks.
* Offer WhatsApp support links when customers click them.
* Optionally save incomplete checkout details automatically as soon as a valid phone number is present in the checkout form. Capture is disabled by default.
* Track follow-up calls on incomplete orders with the Pending, Called, Confirmed, Cancelled and Recovered statuses.
* View optional delivery history from configured courier providers after enabling external requests.
* Display product and security information in WooCommerce order screens with HPOS support.
* Optionally receive low-stock emails and daily dismissible admin reminders, with a paginated inventory list and product edit links. Stock Alerts are off by default and only include published products or variations managing their own stock.

Results do not prove that a customer is fraudulent or guarantee fraud prevention. Review results before making decisions.

Developed by [Sarkar IT](https://www.sarkarit.com/).
Source: https://github.com/developeralaminvi/advance-fake-order-protector
Scripts, styles and Unicode icons are included locally. No build step is required.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin ZIP using Plugins > Add New > Upload Plugin and activate it.
3. Use WooCommerce 8.9 or newer with either the classic [woocommerce_checkout] shortcode or the WooCommerce Checkout Block.
4. Open Sarkar IT Protection > Settings and configure the relevant tabs.
5. Before enabling checkout recovery, update your privacy policy and choose a retention period. Capture is automatic and shows no checkbox to the customer; follow the privacy laws that apply to your customers.
6. Before enabling courier checks, review the service terms and privacy policies, obtain credentials and explicitly enable external requests in Courier API Settings.
7. For optional inventory reminders, open Sarkar IT Protection > Stock Alerts (also linked from Settings), enable the switch and save. The default threshold is 20 units or fewer; the recipient defaults to the WordPress administration email.

== Stock Alerts ==

Stock Alerts are disabled by default. Turning the switch off disables the inventory list, notices and email checks. This feature does not enable Manage stock, change quantities or replace WooCommerce's built-in stock notifications.

Only published products and variations with their own Manage stock enabled and a numeric quantity at or below the configured threshold are included. Zero and negative quantities are included. Variations inheriting parent stock are not listed twice; the stock-managing parent appears instead. Draft, private and trashed products, and variations of unpublished parents, are excluded. Variation edit links open the parent product; use the displayed variation name, SKU or ID to locate its inventory settings.

Stock changes queue a background check, and a daily WP-Cron event checks existing low stock. A combined email is sent at most once per site calendar day, while qualifying stock remains low. Emails include up to 100 products with quantities and edit links; the paginated admin list includes all matches. Further stock drops or newly low products after that day's digest appear immediately in the admin list and in the next day's email. No email is sent when no products qualify. A failed wp_mail attempt does not mark the day as sent. Actual delivery requires a working WordPress mail setup; WP-Cron checks run when the site receives traffic or its configured system cron runs.

The admin notice lists up to five products with their current quantities, edit links and a link to the full list. Dismissing it hides it for that user for the rest of the site calendar day; it returns on the next day if stock is still low. Restocked products disappear on the next page load. Alerts use the store's existing WordPress mail service; they do not contact Sarkar IT or courier APIs. WooCommerce may independently send its own stock emails if its built-in notifications are enabled.

== External services ==

Phone validation, local phone/IP blocklists and repeat-order protection do not require an external service or courier account. Courier lookups are optional. The plugin does not send customer information to Sarkar IT.

All courier requests are disabled by default. To use them, a merchant must obtain their own provider credentials, review the policies below, update the store's customer privacy notice and explicitly enable "Enable external courier requests" in Courier API Settings. Provider subscriptions, fees, permitted uses and rate limits apply separately.

Only logged-in staff with the manage_woocommerce capability and a valid administrative nonce can use the plugin's courier lookup. Opening a courier report requests data from ALL configured providers, not only the displayed/default provider. The plugin reuses locally cached results until expired; clicking refresh bypasses the cache. Orders-table summaries read the local cache without making external requests. Checkout submission, activation, scheduled cleanup and incomplete checkout capture do not initiate courier requests.

"Check Saved Credentials" is a local field-presence check only. It does not contact any provider, test a phone number, authenticate a key or confirm that live API access works. An authorized order lookup is required to verify live access.

The courier API payloads described below do not include the customer's name, email, address, cart, payment details or browser IP. As with any server connection, the provider receives the store server's IP address and normal HTTP connection metadata. Providers handle the data they receive under their own policies. Disabling the setting stops future courier requests; it does not erase information already received by a provider.

= BDCourier (BD Courier) =

Service and purpose: BDCourier provides customer delivery/return history for merchants verifying a genuine newly received e-commerce order.
Website: https://bdcourier.com/
API destination: POST https://api.bdcourier.com/courier-check
Data sent: the customer's normalized billing phone number in the JSON phone field, plus the merchant's own API key in an Authorization: Bearer header.
When sent: after the merchant enables external requests and saves the BDCourier key, when authorized staff open/refresh a courier report and a fresh result is required. No customer number is sent by the local credentials check.
Terms of Service: https://bdcourier.com/terms-of-service
Privacy Policy: https://bdcourier.com/privacy
Use only for new orders awaiting verification, as permitted by BDCourier. Do not use for random number tests, old customer-database screening, marketing, lead generation, recovery-lead screening or bulk/background scans. Each merchant must register directly and use their own API key; this plugin does not provide a shared key, proxy, resale or white-label data service.

= Steadfast Courier =

Service and purpose: Steadfast Courier provides delivery and return history to help the merchant review an order before shipping.
Website: https://steadfast.com.bd/
API destination: GET https://portal.packzy.com/api/v1/fraud_check/score/{phone}
Data sent: the customer's normalized billing phone number in the URL path, plus the merchant's Api-Key and Secret-Key in request headers.
When sent: after the merchant enables external requests and saves both Steadfast credentials, when authorized staff open/refresh a courier report and a fresh result is required. No customer number is sent by the local credentials check.
Terms and Conditions: https://steadfast.com.bd/terms-and-condition
Privacy Policy: https://steadfast.com.bd/privacy

= Pathao Courier =

Service and purpose: Pathao Courier authenticates the merchant and returns customer delivery ratings/success-rate information.
Website: https://pathao.com/courier/
API destinations: authentication uses POST /aladdin/api/v1/issue-token on the selected host https://api-hermes.pathao.com (production) or https://courier-api-sandbox.pathao.com (sandbox). Production customer ratings use POST https://merchant.pathao.com/api/v1/user/success. No customer-rating request is sent in sandbox mode.
Data sent for authentication: merchant client ID, client secret and username/password, or client ID, client secret and refresh token. These authenticate the merchant; they are not customer account credentials. Access/refresh tokens are stored in the site's options to reuse/renew the connection.
Data sent for a rating lookup: the customer's normalized billing phone number in the JSON phone field and the merchant's access token in an Authorization: Bearer header.
When sent: after external requests are enabled and Pathao is configured, when authorized staff open/refresh a courier report and a fresh result is required. Authentication/refresh runs only when that lookup needs a usable token. The local credentials check does not authenticate or contact Pathao.
Merchant Terms of Service: https://pathao.com/terms-of-service-merchant/
Privacy Policy: https://pathao.com/privacy/
Live customer history requires production merchant/API access. Sandbox credentials do not provide production customer history. Pathao may supply only a customer rating. The plugin does not estimate parcel counts or delivery percentages from categorical ratings; unavailable values are shown as unavailable.

= WhatsApp (click-to-chat links only) =

Service and purpose: WhatsApp opens a conversation with the store's support number or a customer's number when a person chooses a WhatsApp recovery action or checkout support link. This plugin does not use the WhatsApp messaging API and does not automatically send messages.
Destination: https://wa.me/{phone}?text={message}
Data sent: the destination phone number and URL-encoded prefilled message. Staff order/recovery links include the customer's name and, for an order link, the order number in that message; configurable checkout support messages contain the text chosen by the merchant. The visitor's browser/device contacts WhatsApp and supplies its normal connection information after a click. The person can edit the draft and chooses whether to send it.
When sent: only after a customer or staff member clicks a WhatsApp link. Merely viewing checkout/settings does not load WhatsApp resources.
Terms of Service: https://www.whatsapp.com/legal/terms-of-service
Privacy Policy: https://www.whatsapp.com/legal/privacy-policy

== Privacy and data retention ==

Local blocklists retain phone or IP, reason, administrative username and timestamps until manually removed. Separate order protection history stores order ID, phone, IP, product IDs, total and creation time, and is deleted after two days. Optional incomplete checkout records store name, phone, email, address, city, IP, cart contents, total, status and timestamps. They are saved only when the merchant enables capture (off by default), automatically once a valid phone number is present in the checkout form and before an order is placed. No customer checkbox is shown, so merchants must disclose this in their privacy policy. Leads are retained for the configured 1-365 days (default 30), including converted and recovered records. Courier cache records expire after the configured 1-168 hours (default 24).

Cleanup runs daily through WordPress cron, so removal depends on cron running. Deactivation preserves records and stops cleanup. Uninstall preserves merchant records; remove records through the plugin before uninstalling if no longer needed. WordPress personal data export and erase tools include recovery records matching an email address. Phone/IP-only security records require manual review and removal because an email cannot establish ownership. Adapt the suggested WordPress Privacy Settings text to your actual practices and enabled services.

== Screenshots ==

1. General settings: WhatsApp support, local blocklists and optional checkout recovery.
2. Bangladeshi phone validation settings with configurable checkout messages and optional pattern checks.
3. Repeat order protection settings with a configurable time window and customer support messages.
4. Optional courier configuration with external-request opt-in, service disclosures and local saved-credentials checks.
5. Customer-facing invalid phone notice at checkout, shown here with Bengali text.
6. Customer-facing repeat order notice at checkout, shown here with Bengali text.

7. Daily low-stock admin reminder with current quantities, product edit links and a dismiss-for-today option.
8. Stock Alerts settings with an on/off switch, configurable quantity threshold and notification email.

== Frequently Asked Questions ==

= Does this support Checkout Blocks? =
Yes. Phone validation, IP/phone blocklists and duplicate checks run through the Store API before payment. Block checkout uses the same local recovery dashboard. The protection also runs when browser JavaScript is bypassed. Third-party checkout blocks that bypass the WooCommerce Store API require their own integration.

= Are courier services required? =
No. Phone validation, blocklists and repeat order checks work locally. Courier providers may require separate paid accounts.

= Why is the Pathao delivery percentage unavailable? =
Pathao may return a customer rating, such as New Customer, without parcel counts or a delivery percentage. The plugin displays the supplied rating and leaves unavailable numbers blank; it never converts a rating into an estimated percentage. Production merchant/API access is required. Ask Pathao Merchant Support whether your account has access to an official endpoint for delivery percentages or total, delivered and returned parcel counts.

= Does it contact customers automatically? =
No. Staff can click Call and WhatsApp links in the recovery dashboard.

= How are proxy IPs handled? =
The default is server REMOTE_ADDR. Configure a trusted proxy on your server or use the afop_client_ip filter with trusted proxy validation. Never trust arbitrary forwarded headers.

== Changelog ==

= 1.11.0 =
* Add Called, Confirmed and Cancelled statuses to Incomplete Orders, with a status dropdown, filters and counts.
* Remove the customer consent checkbox from classic and block checkout. When capture is enabled, checkout details are saved automatically once a valid phone number is present.
* Update the saved lead when the name, email or address is filled after the phone number.
* Keep the Called status while the customer continues checkout, and convert Called and Confirmed leads when an order is placed.
* Limit capture requests per session, with a wider limit for shared mobile IP addresses.
* Update the suggested privacy policy text and capture disclosures.

= 1.10.3 =
* Fix Pathao customer reports to use the production merchant rating endpoint.
* Show provider customer ratings without inventing parcel counts or delivery percentages.
* Reject application-level errors, retry an expired token once, and discard obsolete Pathao cached reports.
* Keep sandbox requests separate and document the merchant API destination.

= 1.10.2 =
* Hide both Incomplete Orders admin menus and skip the lead-count query when real-time incomplete capture is disabled.
* Restore the menus automatically when capture is enabled; existing recovery records are preserved.

= 1.10.1 =
* Fix the Steadfast Score API endpoint and delivery ratio/count mapping.
* Preserve parcel volume ranges and unavailable counts, and show request failures without a safe-customer label.
* Refresh outdated Steadfast cache entries automatically.

= 1.10.0 =
* Refresh the plugin backend with Sarkar IT colors, modern settings tabs, accessible switches, responsive forms and clearer inventory notifications.
* Add optional Stock Alerts with an off-by-default switch, configurable threshold and email recipient.
* Add a paginated low-stock products/variations menu with current quantities, SKU and edit links.
* Add daily per-user dismissible admin notices and a guarded daily email digest.
* Use background stock-change checks and WP-Cron; include only products managing their own stock.

= 1.9.4 =
* Prefix the main plugin class with AFOP_ and update its singleton references.

= 1.9.3 =
* Clarify all external destinations, transmitted data, lookup triggers and provider terms/privacy links.
* Add the same courier disclosures beside the administrator opt-in setting.
* Remove FraudBD integration, credentials inputs and network requests.
* Replace live phone-number connection tests with a local saved-credentials check.
* Require both Steadfast credentials and reject unsupported provider identifiers.


= 1.9.2 =
* Point Plugin URI to the live Sarkar IT plugin information page.

= 1.9.1 =
* Use the plugin-specific source page as Plugin URI, separate from the Sarkar IT author website.

= 1.9.0 =
* Add server-side Store API protections for Checkout Blocks, including express order submissions.
* Add an optional native recovery consent checkbox and block data-store integration.
* Log and convert block orders; prevent an order retry from matching its own history.
* Ignore failed/cancelled/refunded orders for duplicate checks.
* Require WooCommerce 8.9 or newer for native additional checkout fields.

= 1.8.1 =
* Cache blocklist checks within each request and invalidate after changes.
* Allow blocklist management when enforcement is disabled.
* Validate write results instead of reporting failed changes as successful.
* Bound checkout recovery field lengths to avoid database truncation.
* Verify operation on a local MySQL site with HPOS enabled.

= 1.8.0 =
* Standardize Sarkar IT branding and GPL metadata.
* Preserve settings on other tabs when saving.
* Include local icons in place of external CSS.
* Add customer recovery consent and merchant external service opt-in.
* Bind recovery records to server sessions and limit capture requests.
* Add cleanup, privacy policy suggestions and recovery export/erase.
* Secure default IP handling, CSV cells and blocklist values.
* Escape dynamic display text and constrain Pathao hosts.
* Load modules only when WooCommerce is active and remove unsupported Blocks claims.

== Upgrade Notice ==

= 1.11.0 =
Incomplete capture no longer asks customers for consent at checkout. If you use it, update your privacy policy or turn capture off before upgrading.

= 1.10.3 =
Fixes Pathao customer ratings. Production API access is required; percentages and parcel counts appear only when supplied by Pathao.

= 1.10.2 =
Incomplete Orders menus now follow the real-time incomplete capture setting.

= 1.10.1 =
Fixes Steadfast delivery reports for the current Score API. Merchant settings are preserved.

= 1.10.0 =
Stock Alerts are optional and disabled on upgrade. Enable them under Sarkar IT Protection > Stock Alerts. Existing checkout protection, recovery and courier settings are preserved.

= 1.9.3 =
FraudBD is no longer supported. If it was your default provider, select a supported provider and save settings. The credentials check now runs locally without sending a test phone. Review the expanded external-service disclosures before enabling courier lookups.


= 1.9.1 =
Plugin metadata correction for WordPress.org submission. Checkout protection behavior is unchanged.

= 1.9.0 =
Checkout Blocks are now supported alongside classic checkout. Use WooCommerce 8.9 or newer. Existing privacy settings are preserved.

= 1.8.1 =
The initial upgrade from older releases to 1.8.0 resets incomplete capture and external requests to disabled. Upgrading from 1.8.0 to 1.8.1 preserves settings. Review your privacy policy and enable them again if needed. Use the classic checkout.
