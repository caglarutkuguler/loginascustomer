# Changelog

All notable changes to this module are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.2.1

### Fixed

- **PHP 5.6 (PrestaShop 1.6).** The module could not be installed on PHP 5.6: the secret key and the connect links were created with a function that only exists from PHP 7, so the installation stopped with a fatal error. They now use OpenSSL there. Nothing changes on PHP 7 and later.

## 1.2.0

### Added

- **The session is limited in time.** Until now only the connect link expired; once it was
  used, the storefront stayed signed in as the customer until someone signed out. The session
  now ends by itself after "Session length" (30 minutes by default, 5 to 240): the customer is
  signed out and the storefront shows nothing of the account any more.
- **Banner on the storefront.** While you are connected as a customer, a bar at the bottom of
  every page says whose account you are looking at and when the session ends, with an
  "End session" button. A customer who signs in the ordinary way never sees it.
- **Session record** on the configuration page: who connected as which customer, from when
  to when and how the session ended. No password, no address of the computer and nothing of
  what was looked at is kept; records older than 180 days are removed. The entries in
  Advanced Parameters > Logs stay as they were.

### Notes

- One table is added (`loginascustomer_session`) and four hooks are registered
  (`displayHeader`, `displayBeforeBodyClosingTag`, `displayFooter`,
  `actionCustomerLogoutBefore`). Sessions opened before
  the update carry no time limit; sign out of them by hand.

## 1.1.2

### Fixed

- The "How it works" step no longer calls the button blue: the back-office theme decides
  the colour, and on PrestaShop 9 the button is black. Updated in all eight languages.
- The module's own back-office blocks keep their frame on PrestaShop 9, which dropped the
  `.panel` styles the back office carried up to 8. The block on the customer and order
  pages, and the configuration page, no longer render without a border or padding.

## 1.1.1
- **Portuguese is complete.** `pt.php` carried only 4 of the module's 46 strings, so
  a Portuguese back office showed the configuration page, the block on the customer
  and order pages and the settings form in English. All 42 missing strings were
  translated (pt-PT).

### Security

- **With multistore, an employee can now only log in as customers of a shop they are allowed to manage.** Before, an employee restricted to shop A could create a connect link for a customer of shop B. The customer's shop is now checked against the employee's shops (super administrators and employees with access to every shop are unaffected) when the link is created, and again when it is opened, so a link created before an employee lost access to that shop stops working. The page shows a notice instead of the button, and the refusal is written to the back-office log. Nothing changes with a single shop.

## 1.1.0

### Added

- **Multistore support.** With several shops, the connect link is now built for the shop the customer belongs to (its domain, SSL setting and default language) instead of the shop selected in the back office, and the token is bound to that shop, so a link opened on another shop's domain is refused.
- The configuration page shows a notice when you are in the All shops or shop group context.

### Fixed

- The signing secret is now stored once for the whole installation. Before, it was saved for the shop selected at the time, so a link created in one shop context could fail on another shop. An existing per-shop secret is promoted, not replaced.
- A link now logs in only a customer who may log in on the shop that opens it, by the same rule PrestaShop uses for customer logins (own shop, or the whole shop group when the group shares its customers). The link lifetime is read from the customer's shop.
- Links created before this update stop working once multistore is on (15 minutes by default); create a new one. Nothing changes with a single shop.

## 1.0.5

### Added

- The configuration page links to the free MEG Venture Updates module, which installs updates for this module in one click. The line is hidden once that module is installed.

## 1.0.4

### Security

- **Connect links are now single-use.** Each minted URL carries a `jti` that is
  recorded on first successful login; a replay of the same URL (Referer leak,
  shared screen recording, browser history) no longer impersonates the customer.
- **Module-scoped HMAC secret** (`LOGINASCUSTOMER_SECRET`) instead of relying
  only on `_COOKIE_KEY_` material (MEG-85 hybrid A path for this module).
- **Employee must still be active** when the link is redeemed; a deactivated
  staff account cannot keep using outstanding links.
- **SSL when available:** `getModuleLink(..., $ssl = PS_SSL_ENABLED)` so the
  bearer URL is not emitted over cleartext on SSL shops.
- **Default TTL** reduced from 60 to **15** minutes (configurable 5–1440).
- **Audit log includes `jti`** on success and on rejected replay, so merchants can
  correlate duplicate connect attempts in Advanced Parameters → Logs (disclosure
  audit sentence).
- **Missing `loginascustomer_used` table fails loud** in BO (error banner + status
  line + repair button) and refuses to mint connect links; FO redeem stays fail-closed.

### Changed

- Token shape is now `expiry.jti.signature`. Pre-1.0.3 two-part links stop
  working after upgrade; generate a fresh link from BO.

## 1.0.3

### Fixed

- **Other MEG Venture modules failed to upgrade while this one was
  installed** ("Could not perform action upgrade for module undefined"). The
  review-request helper was declared as `MegVentureReviewNudge`, a class name
  every MEG Venture module with the same feature also uses for its own copy,
  and this module loads its copy at the top of its main file. So whenever
  another module's install or upgrade script loaded its own copy in the same
  request, PHP stopped with "Cannot declare class". The class is now
  `LoginAsCustomerReviewNudge`; the file name and the translations are
  unchanged.

## 1.0.2

### Fixed

- **The back-office icons turned into empty boxes on PrestaShop 9.** The 10
  icons the module draws for itself came from FontAwesome 4, which the back
  office shipped up to PrestaShop 8. PrestaShop 9 replaced it with Material
  Symbols Outlined, and FontAwesome now reaches the page only through
  `themes/default/public/theme.css` — a leftover of the old theme rather than
  anything the new back office asks for.

  An icon-font class does not name a picture; it selects a private-use code
  point that means nothing without that exact font file. So the moment the
  font is not there the browser has nothing to fall back to and draws a
  placeholder box. That makes the failure abrupt rather than gradual, and it
  shows up first on a page load with a freshly cleared asset cache.

  The icons now come from the set the core loads for its own interface, where
  the icon name is the element’s text rather than a class. They are sized
  down from its 24px default and set back to inheriting the surrounding text
  colour, so they sit exactly where the FontAwesome ones did. Nothing in the
  interface moves or changes name.

  PrestaShop 1.5 and 1.6 are the other way round — they carry FontAwesome
  and no Material icons at all — and this module still supports them, so
  the templates now pick the set the running core actually has instead of
  assuming one.

## [1.0.1] - 2026-08-28

### Fixed
- **Order page crash on PrestaShop 8.1+ / 9** (`ClassNotFoundError` for
  `ActionsBarButton`). The order-toolbar button class was moved from
  `PrestaShopBundle\Controller\Admin\Sell\Order\ActionsBarButton` (1.7.7–8.0) to
  `PrestaShop\PrestaShop\Core\Action\ActionsBarButton` (8.1+/9); the module now
  detects whichever the running core ships and adds no toolbar button if neither
  exists.
- All back-office hooks now degrade gracefully (`catch (Throwable)`) so a module
  error can never white-screen a customer or order page.

## [1.0.0] - 2026-08-28

First MEG Venture release. Rebranded and re-secured from the open-source
"connect as customer" tool.

### Added
- **Log in as customer** button on the Customers page, on order pages, and in
  the order toolbar (PrestaShop 1.7.7+).
- Signed, time-limited, customer-bound connect token (HMAC-SHA256 keyed on the
  shop secret) — see *Changed/Security*.
- Configurable landing page, link lifetime, per-page button visibility and
  new-tab behaviour.
- Audit logging of every connection (employee → customer) to the back-office
  logs.
- Configure page with a how-it-works panel and live status/SSL checks.
- MEG Venture review-request line and "more free modules" promo strip on the
  configure page.
- Plain-PHP test suites for the token (`tests/TokenTest.php`) and the
  review-request line (`tests/ReviewNudgeTest.php`).
- Available in 8 languages: English, Spanish, French, German, Italian, Dutch,
  Polish and Turkish.

### Changed / Security
- **Replaced the fixed authorization token.** The original module authorised its
  storefront login controller with `Tools::encrypt('everpscustomerconnect/everlogin')`,
  a value that was constant for the whole life of the shop and was printed into
  every back-office order and customer page — meaning anyone who ever saw it
  could silently log in as *any* customer by changing the id in the URL. Tokens
  are now per-request, signed, customer-bound and short-lived.
- Login now uses PrestaShop's own `Context::updateCustomer()` on every supported
  version instead of hand-setting cookie fields, which fixes session handling on
  the customer-session cores (1.7.6.5+).

### Removed
- The outbound "check for updates" cURL call to an external upgrade server on
  every configure-page load.
- The third-party cross-promotion and the PayPal donation form.
- All previous-vendor branding, logo and license headers.
