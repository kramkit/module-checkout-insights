# KramKit Checkout Insights

> [Guide](https://kramkit.com/extensions/checkout/#KramKit_CheckoutInsights) · [Installation](https://github.com/kramkit/module-checkout-insights/blob/v0.1.0/README.md#install-with-composer) · [Check compatibility](https://kramkit.com/tools/compatibility/) · [Request a free assessment](https://kramkit.com/assessment/)

An optional add-on for KramKit Checkout 0.4.x, 0.5.x or 0.6.x. Compare the configured checkout layout with an alternate on a store view. A new qualifying quote in the Magento checkout session has a 50% chance of receiving either layout. Reloads and form updates keep the assignment for that quote while the experiment configuration is stable.

## Install with Composer

From the Magento project root, install the reviewed release with Composer.

```sh
composer require 'kramkit/module-checkout-insights:0.1.0'
```

## Enable a comparison

Install the add-on under `app/code/KramKit/CheckoutInsights` or install the `kramkit/module-checkout-insights` Composer package. With KramKit Checkout installed, enable the module and update the database.

```sh
bin/magento module:enable KramKit_CheckoutInsights
bin/magento setup:upgrade
bin/magento cache:clean
```

Follow your Magento deployment workflow for production DI compilation. Run Magento cron for daily data expiration.

1. Open **Stores → Configuration → Sales → KramKit Checkout** and select a store view.
2. Use **Optional customizations → Layout** to verify the control layout. In **Layout experiment**, select a different alternate layout.
3. Enter an experiment code and enable **Run layout experiment**. The module ships with collection off.
4. Save, then reopen the section to review the saved comparison. Keep the layouts and code fixed while collecting results. To start fresh, enter a new code. A quote already assigned in the current session returns to the configured layout if the experiment code or layouts change.
5. Review the counts and rates for the last 30 UTC display dates. Wait for at least 100 displays per layout before interpreting the rates. Treat this as a volume guideline and allow time for recent checkout cohorts to progress. Adopt a layout by pausing the experiment and saving the chosen layout manually.

Disabling **Run layout experiment** restores the configured layout for new requests and pauses counts. The saved comparison remains visible in Admin until its results age out. The dashboard displays the experiment identified by the saved code and layout pair. Reusing the same code and pair reuses their unexpired totals.

Enable **Show report methodology** to add an explanation of cohort dates, event counts and rate uncertainty below the comparison. This setting controls the report display only.

## What the rates measure

- **Checkout displays** count the first successful server render of the add-on checkout form per quote in the checkout session.
- **Reviews shown** count the first successful server render of the review step for a displayed quote. Automatic review preparation can affect this rate.
- **Direct order submissions** count successful direct placement calls. One is recorded per displayed quote in the checkout session. Payment capture can occur separately.
- **Hosted payment handoffs** count successful calls returning a hosted continuation. A handoff can occur before or after Magento creates an order. Payment confirmation and revenue are outside this report. A quote can have both outcome types if a shopper switches methods following a handoff, so keep these rates separate.

Rates divide each count by the corresponding layout’s displays. Milestones accrue to the date of the first display, even across midnight. Standard checkout, payment callbacks, and orders placed elsewhere are outside the comparison. A displayed form is a server-side observation and browser visibility can differ. For direct-only traffic with at least 100 displays in each group, the report flags a higher direct submission rate only if the two individual 95% Wilson intervals do not overlap. This is a descriptive indicator. Repeated looks, session loss, recent unfinished checkouts and changes in traffic can distort results. Check payment outcomes independently. No storefront setting changes automatically.

## Data handling

The module adds no storefront scripts, cookies, or network telemetry. Quote IDs, layout assignments, and deduplication markers use the existing Magento checkout session and its configured storage. The module’s reporting table contains the store ID, merchant-supplied experiment code, layout codes, UTC cohort date, and counts. Use an experiment code that contains no personal information. The daily cron retains 90 UTC cohort dates. The session holds up to 16 recent assignments. Eviction, session loss or replacement can count a returning quote again, and collection failures can undercount events. Checkout and payment continue if collection fails.
