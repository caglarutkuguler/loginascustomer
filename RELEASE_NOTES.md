# Login As Customer - One-Click Support Access — Release notes

_Only customer-relevant changes are listed. Internal refactoring, tests and housekeeping are omitted._

## 1.2.0

### New
- The session is limited in time. Until now only the connect link expired; once it was used, the storefront stayed signed in as the customer until someone signed out. The session now ends by itself after "Session length" (30 minutes by default, 5 to 240): the customer is signed out and the storefront shows nothing of the account any more
- Banner on the storefront. While you are connected as a customer, a bar at the bottom of every page says whose account you are looking at and when the session ends, with an "End session" button. A customer who signs in the ordinary way never sees it
- Session record on the configuration page: who connected as which customer, from when to when and how the session ended. No password, no address of the computer and nothing of what was looked at is kept; records older than 180 days are removed. The entries in Advanced Parameters > Logs stay as they were

## 1.1.2

### Fixed
- The "How it works" step no longer calls the button blue: the back-office theme decides the colour, and on PrestaShop 9 the button is black. Updated in all eight languages
- The module's own back-office blocks keep their frame on PrestaShop 9, which dropped the `.panel` styles the back office carried up to 8. The block on the customer and order pages, and the configuration page, no longer render without a border or padding

## 1.1.1

### Fixed
- With multistore, an employee can now only log in as customers of a shop they are allowed to manage. Before, an employee restricted to shop A could create a connect link for a customer of shop B. The customer's shop is now checked against the employee's shops (super administrators and employees with access to every shop are unaffected) when the link is created, and again when it is opened, so a link created before an employee lost access to that shop stops working. The page shows a notice instead of the button, and the refusal is written to the back-office log. Nothing changes with a single shop
