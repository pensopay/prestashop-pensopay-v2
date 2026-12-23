# Pensopay for PrestaShop

A PrestaShop payment module that lets merchants accept online payments through [Pensopay](https://pensopay.com). Under development.

## Requirements

- PrestaShop 8.1.0 or later
- PHP 8.1 or later
- A Pensopay account and API key

On PHP below 8.1 the module refuses to install. If it is already installed, the module list shows a warning and it can still be uninstalled.

## Installation

1. Copy the module into `modules/pensopay` in your PrestaShop installation.
2. Install it from **Modules > Module Manager** in the back office.
3. Enter your Pensopay API key in the module configuration.

## Orders

The order is created when pensopay authorizes the payment, not when the customer goes to the payment window. A cancelled, failed or abandoned payment leaves no order, and the customer keeps their cart, vouchers included.

- **Who creates the order:** usually the `payment.authorized` callback. If the customer is back on the shop before the callback has arrived, the return page asks pensopay about the payment and creates the order itself. A lock on the cart makes sure only one of them does, and a cart never gets more than one order.
- **Order reference:** each payment attempt gets a random 9-character ID, such as `XKBKNABJK`. It is sent to pensopay as the `order_id` and becomes the order's reference.
- **Order state:** "Payment authorized". If the payment doesn't match the cart, the order is created in "Payment review needed", with the reason as a private message on the order. A mismatch is a different amount, currency or test mode, or a cart that changed in another tab while the customer was paying.
- **A second payment for the same cart,** for example from a second payment window, gets no order. The module cancels it at pensopay and adds a private note on the existing order.
- **Paying again for the same cart:** if the cart's previous payment is still open and the amount, currency, payment method and test mode are unchanged, the customer goes back to that payment instead of a new one. Otherwise the previous payment is cancelled and a new one is created.
- **Emails:** PrestaShop sends the order confirmation, and Mail Alerts (`ps_emailalerts`) the new-order alert, when the order is created, as with any other payment module. The module's own order states send no emails.

### After the order is created

Captures, refunds and cancellations update the order, also when they are made in the pensopay app instead of the shop. The amounts are saved in `pensopay_transaction`, in minor units.

| Callback | Order |
|---|---|
| `payment.captured` | Moves from "Payment authorized" to "Payment accepted". A partial capture also gets a private note, such as "pensopay: 50.00 DKK of 100.00 DKK captured." |
| `payment.refunded`, full refund | Moves to "Refunded", also when the order is processing in progress, shipped or delivered |
| `payment.refunded`, partial refund | Keeps its state and gets a private note with the amount, such as "pensopay: 25.00 DKK refunded (total refunded 40.00 DKK)." |
| `payment.canceled` | Moves from "Payment authorized" to "Canceled", which puts the stock back |

- **Orders only move forward.** A shipped or delivered order is never moved back by a capture or cancel. It gets a private note instead. So does an order in "Payment review needed" or in a state the merchant set by hand: the module never moves those.
- **Backorders:** with backorder states on, an order for an out-of-stock product starts "On backorder" instead of "Payment authorized". A cancel or full refund moves it like an authorized order. A capture only adds a note, so it stays a backorder until the merchant restocks.
- **Split carts:** when PrestaShop splits a cart into several orders, for example because its products need different carriers, one payment pays for all of them. Every callback updates each of those orders, and a note carries the amounts of the whole payment.
- **Callbacks out of order:** a callback that is older than what the shop already has, for example a capture that arrives after the refund, changes nothing. Amounts saved on the transaction never go down.
- **At the same time as order creation:** the same lock on the cart makes a capture, refund or cancel wait until the order is created, and two callbacks for one payment never change the order at the same time.
- **Emails:** the order moves through PrestaShop's normal state change, so "Payment accepted", "Refunded" and "Canceled" send their usual emails if they are set to.

## Callbacks

Pensopay tells the shop what happened to a payment by sending a callback to `index.php?fc=module&module=pensopay&controller=callback`. The module sends this URL with each payment, so there is nothing to set up in the pensopay app.

Each callback is signed with the account's private key, which the module stores in `PENSOPAY_PRIVATE_KEY`. The module checks the signature before it reads anything in the callback. Until the key is set, every callback is rejected, and the log says the key is missing.

| Response | When | Pensopay retries |
|---|---|---|
| 200 | The callback was processed, or safely ignored: an unknown type or event, a body the module can't read, or a repeat of a callback already processed | No |
| 401 | The signature is missing or wrong | Yes |
| 405 | The request is not a POST | Yes |
| 500 | A temporary error, such as the database being unavailable | Yes, every hour, up to 12 times |

Pensopay can send the same callback more than once. Each handled callback is recorded in `pensopay_callback_event`, keyed by a hash of its body, so a repeat is answered with 200 and changes nothing. A callback that failed is processed again when pensopay retries it. If the shop stopped while processing a callback, for example because PHP timed out, a retry processes it again once 5 minutes have passed.

Rejected callbacks, unreadable bodies and temporary errors are logged in `var/logs/pensopay-YYYY-MM-DD.log`, without the callback body, which holds the customer's address. Callbacks with no handler, such as `payment.authorize_failed` for a declined card, are routine, so they are logged only when the log level is debug.

The callback works while the shop is in maintenance mode. It renders no theme, sets no cookies and never redirects.

Each payment event is handled by its own class in `src/Service/Callback/`. The `payment.authorized` handler creates the order (see [Orders](#orders)). The `payment.captured` handler also creates it if it doesn't exist yet, in case the authorized callback never got through. The `payment.captured`, `payment.refunded` and `payment.canceled` handlers update the transaction and the order (see [After the order is created](#after-the-order-is-created)). Subscription callbacks (`recurring` and `mandate`) can be supported later by registering their handlers in `ClientFactory::createCallbackProcessor()`.

## Development

### Quick start

```bash
composer install     # the module needs vendor/autoload.php, also inside the shop
make up V=81         # start a PrestaShop 8.1 shop with the module mounted
```

The first start downloads the image and installs the shop, which takes a few minutes. Then open http://localhost:8081/admin-dev (`demo@prestashop.com` / `prestashop_demo`, local use only) and install the module from **Modules > Module Manager**. Code changes show up right away.

### Commands

| Command | What it does |
|---|---|
| `composer lint` / `lint:fix` | Check / fix code style (PHP-CS-Fixer, PrestaShop rules) |
| `composer test` | Unit tests (PHPUnit) |
| `composer test:ps` | Unit tests inside the PrestaShop 8.1 Docker image, against core's Symfony 4.4. Another version: `PS_VERSION=<image tag> composer test:ps` |
| `PENSOPAY_TEST_API_KEY=… vendor/bin/phpunit --testsuite Integration` | Calls the real pensopay API with a test key. CI runs it when the `PENSOPAY_TEST_API_KEY` secret is set |
| `composer stan` | PHPStan inside the PrestaShop 8.1 Docker image, so it sees core classes. Another version: `PS_VERSION=<image tag> composer stan` |
| `make up` / `down` / `logs` / `shell` | Start, stop, follow logs of, or open a shell in a shop |
| `make reset` | Delete a shop and its database, for a clean install on the next start |
| `make smoke` | Install the module, run the order flow, uninstall, and check the database, as CI does |
| `make order-flow` | Run the order and callback race cases in a shop with the module installed |
| `make ide-source` | Copy PrestaShop core source into `.prestashop/` for editor autocompletion |

All `make` targets take `V=81`, `82`, `90` or `92` (default `81`). Run `make` on its own to list them.

### Supported versions

| PrestaShop | Local shop | Local PHP | Tested in CI on PHP |
|---|---|---|---|
| 8.1 | http://localhost:8081 | 8.1 | 8.1 (and 7.4 for the version guard) |
| 8.2 | http://localhost:8082 | 8.1 | 8.1 |
| 9.0 | http://localhost:8090 | 8.4 | 8.1, 8.4 |
| 9.2 | http://localhost:8092 | 8.4 | 8.1, 8.4, 8.5 |

The back office is at `/admin-dev` on each shop. The exact image tags are pinned in [docker-compose.yml](docker-compose.yml) and [ci.yml](.github/workflows/ci.yml). To run a local shop on another PHP version, override its tag, for example `PS92_TAG=9.2.1-6.1-classic-8.5-apache make up V=92`. Run `make reset` first, because the shop's files live in a volume created from the previous image.

### Code conventions

- **[pensopay.php](pensopay.php) and [upgrade/](upgrade/) scripts must parse on PHP 7.2.** PrestaShop 8.x runs on PHP 7.2+ and includes these files before the module's PHP version check can run, so a parse error breaks the back office. Avoid typed properties, arrow functions, `??=`, union types, `mixed`, enums, `readonly`, `match`, `?->`, named arguments, constructor promotion and attributes. Put modern code in `src/`, which loads only on PHP 8.1+. Upgrade scripts must check the PHP version before touching `src/` and return `false` if it is too old. CI checks both with `php -l` on PHP 7.2.
- **Every PHP file in `src/`** has the direct-access guard right after its `namespace` line: `if (!defined('_PS_VERSION_')) { exit; }`. [tests/bootstrap.php](tests/bootstrap.php) defines `_PS_VERSION_` for unit tests.
- **Every folder** except `vendor/` and `tests/` needs an `index.php` that blocks directory listing. Copy the root `index.php` into new folders.
- **The HTTP client comes from PrestaShop core** (Symfony HttpClient 4.4 on PS 8.x, 6.4 on 9.x). `symfony/http-client` is dev-only, for tests, so the zip never ships a clashing copy. Code against `HttpClientInterface` and use only what contracts 1.1 (PS 8.x) has.

### Smoke test

`make smoke V=81` starts the shop, installs and uninstalls the module, and checks each step in the database. It also sends callbacks to the installed module, including one in maintenance mode, checks the response codes, and runs the [order-flow test](#order-flow-test). It refuses to run if the module is already installed, so it never touches a module you have set up. On a new local shop, PrestaShop's installer has already installed the module from the mounted folder, so uninstall it once first.

To test without touching your local shop, use a separate Compose project. It uses the same port, so stop your local shop for that version first:

```bash
PS92_TAG=9.2.1-6.1-classic-8.5-apache COMPOSE_PROJECT_NAME=pensopay-smoke make smoke V=92
COMPOSE_PROJECT_NAME=pensopay-smoke docker compose --profile ps92 down -v   # clean up afterwards
```

To also test the PHP version guard, as CI does on PrestaShop 8.1: `LEGACY_PHP_TAG=8.1.7-7.4-apache make smoke V=81`.

### Order-flow test

[order-flow-test.sh](.github/scripts/order-flow-test.sh) checks that a cart gets exactly one order, whatever order the callbacks, the return page and the cancel page arrive in. It covers a first authorization, replayed callbacks, a second payment for the same cart, captured before authorized, capture, refund and cancel made in the pensopay app, a cancelled payment followed by a retry, and the cancel page losing the race against an authorization. The smoke test runs it after the first install; `make order-flow V=81` runs it on its own against a shop with the module installed.

- **Real shop, real callbacks.** [tests/Shop/harness.php](tests/Shop/harness.php) runs inside the shop container and seeds carts and payment attempts. Callbacks are signed HTTP requests to the real endpoint. The return and cancel page logic (`LatePaymentResolver`, `CancelHandler`) and the second-payment cancel run through the harness against a mocked pensopay API, because the API client only accepts https.
- **Races run in parallel, provably.** The harness holds the cart's lock while the contenders start, and the test passes only once all of them are waiting for that lock at the same moment.
- **Nothing reaches pensopay.** The test removes the API key for the run, enables debug logging, and puts the settings back afterwards. It creates customers, carts and orders, so run it on a shop you don't mind filling with test data.

Reconciliation of authorized payments without an order (ENG-3811) isn't built yet; its race with a late callback will be tested with it.

### Editor autocompletion

PrestaShop core classes aren't a Composer package, so editors can't find them. `make ide-source` copies the core source from the 8.1 image into `.prestashop/` (ignored by git) and writes `.prestashop/aliases.php`, which declares the runtime class names such as `PaymentModule`. Add the folder to your editor's include path:

- **VS Code (PHP Tools by DEVSENSE):** `"php.workspace.includePath": ".prestashop"` in `.vscode/settings.json`
- **VS Code (Intelephense):** `"intelephense.environment.includePaths": [".prestashop"]`
- **PhpStorm:** **Settings > PHP > Include Path**, add `.prestashop`

### CI

[ci.yml](.github/workflows/ci.yml) runs on every pull request and on pushes to `main` and `staging`:

1. **Checks** (about a minute): lint, unit tests, and the PHP 7.2 syntax check.
2. **One smoke job per PrestaShop/PHP combination** in the table above, using a `vendor/` without dev dependencies, like a release. Each job also runs the order-flow test. The PHP 8.1 job of each PrestaShop version also runs PHPStan. The PrestaShop 8.1 job also switches the shop to PHP 7.4 and checks that the version guard works.

Branch protection requires only the **CI result** check, which passes when every job passes. Actions are pinned to commit SHAs and updated weekly by Dependabot. The comments in `ci.yml` explain the details.

### Releases

The release version is `$this->version` in [pensopay.php](pensopay.php). Build the zip with:

```bash
make build             # or: bin/build.sh
```

This writes `build/pensopay-<version>.zip` with a top-level `pensopay/` folder. Bump the version only for an actual release: rebuilding while testing is fine. If the zip already exists, the script asks before overwriting it (`make build FORCE=1` or `bin/build.sh --force` skips the question; without a terminal it fails instead). `make build VERSION=2.0.0` checks that `pensopay.php` has that version, and a git tag on HEAD (`v2.0.0` or `2.0.0`) must match it too. It copies only the runtime files tracked by git, installs production dependencies with `composer install --no-dev --optimize-autoloader` in the build folder (your own `vendor/` is left alone), removes dot files, and adds `index.php` and an `.htaccess` to `vendor/`.

The build fails if:

- a version given on the command line, or a git tag on HEAD, does not match `pensopay.php`,
- a folder has no `index.php`,
- a PHP, JS, CSS or template file outside `vendor/` has no license header,
- a new top-level file or folder is not listed in `RUNTIME_PATHS` or `DEV_PATHS` in [bin/build.sh](bin/build.sh). Add it to one of the two lists to choose whether it goes in the zip.

## License

Licensed under the [Academic Free License 3.0](LICENSE).
