# WordPress.org reviewer notes — 2.12.12

## Delivery requests and failed drafts

modules/delivery/profiles.php checks manage_woocommerce and the action nonce before processing a save. request_input() now allowlists request fields. sanitize_profile_input() bounds strings and nested rows and discards unknown fields/non-scalar input before validation or draft storage. clean() still applies business validation. Both delivery error and draft transient keys use the tosee_delivery_ prefix. Old short-lived td_* drafts are not read and expire naturally; persistent delivery settings and reservations are not renamed.

## Coin icon CSS

modules/loyalty/ui.php applies esc_url with http/https protocols at the CSS output construction, then percent-encodes double quotes, backslashes and angle brackets and removes CR/LF so the URL cannot terminate its quoted CSS string or style element.

## Native WooCommerce shortcode callbacks — clarification requested

The tosee_cart and tosee_checkout callbacks delegate to fixed built-in WooCommerce shortcodes; tosee_account delegates to WC_Shortcodes::my_account(). These functions return complete native forms, not raw user strings. WooCommerce templates escape individual dynamic values at their HTML/attribute/URL sinks. Our custom template output uses contextual escaping as well. A blanket esc_html() would display the form as text, and wp_kses_post() would remove form controls and nonces. The wrapper therefore preserves native WooCommerce HTML. This is documented in the wrapper code for manual review, rather than claiming that a blanket output filter makes the integration safe. Theme overrides and third-party callbacks retain responsibility for escaping their own output.

The custom checkout product-name wrapper now applies wp_kses_post to the image and product-name HTML fragments, where a post-content allowlist does not remove checkout controls.

## Notices

The login-plugin conflict notice is now restricted to Tosee's administration screen and administrators. No dashboard-wide upgrade advertisement has been added.

## Source and external services

Readable first-party source is shipped directly in assets/. No build step is needed. Leaflet's readable corresponding source and license are bundled. External service purposes, data and trigger conditions are documented in readme.txt. Kavenegar's Terms of Service are available in the Persian terms dialog on its public signup page; readme.txt links to the page and identifies the exact control that opens the dialog. The terms include a limited statement on account identity documents. A separate public Kavenegar privacy policy covering recipient and message data has not been verified. The linked Tosee Privacy Policy describes Tosee's own handling and the plugin data flows. OSM Foundation terms, privacy and tile policy URLs are documented.

## Authentication model

Administrative mutations require capabilities and nonces. Customer mutations use login/session/ownership checks and action nonces where applicable. OTP and public form flows use their dedicated challenge/proof, same-origin and rate-limit controls; the background SMS worker uses a short-lived one-use HMAC-authenticated ticket, not an administrator browser nonce. These controls must remain in place when integrating new endpoints.

Ownership verification is outside this code update. The plugin slug remains tosee-sms.

## Calendar and diagnostics

Calendar conversion uses WooCommerce view-context date properties. The display object overrides localized rendering; database values, edit-context reads and native timestamps stay Gregorian. Standalone WC_DateTime instances created by other plugins use native WooCommerce formatting. No global date_i18n filter or stack inspection is installed. The diagnostics recorder is inactive.

## November review follow-up

* Public reward estimates reject unpublished and password-protected products, including variations of protected parents, before using any price.
* Storefront origins must match the configured public URL exactly by scheme, host and effective port. Sibling and opaque origins are rejected.
* Administrative views and filters have action-specific nonces; access to lead data still requires a separate capability. Customer pagination remains scoped to the signed-in user's data. Nonce checks in AJAX handlers are independent of method, session and origin checks.
* Private invoice and label links require an order-specific nonce and a capability or order ownership. The existing expiring HMAC-signed SMS links are invoice-only and work without login. No order key is accepted as authorization by this document route.
* Loyalty drafts filter and sanitize every retained field. Delivery checkout limits input to existing package indexes and configured method identifiers with strict syntax and validates the selected slot, availability and price before making a reservation.
