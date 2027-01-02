# KramKit Checkout Insights

> [Guide](https://kramkit.com/extensions/checkout/#KramKit_CheckoutInsights) · [Installation](https://github.com/kramkit/module-checkout-insights/blob/v0.1.0/README.md#install-with-composer) · [Check compatibility](https://kramkit.com/tools/compatibility/) · [Request a free assessment](https://kramkit.com/assessment/)

## 0.2.0-rc.1 · Staging release

Compare checkout layouts with paid order outcomes and wallet activity. Upgrade the database and refresh scheduled jobs before reviewing the experiment results.

Test on a staging copy before production use. Run the normal Magento upgrade, rebuild generated classes and static assets, and clear the affected caches.

An optional add-on for KramKit Checkout 0.4.x, 0.5.x, 0.6.x or the 1.x line starting with 1.0.0-rc.1. Compare the configured checkout layout with an alternate on a store view. A new qualifying quote in the Magento checkout session has a 50% chance of receiving either layout. Reloads and form updates keep the assignment for that quote while the experiment configuration is stable.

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
5. Review the counts, rates and revenue for the last 30 UTC display dates. Wait for at least 100 eligible displays per layout before comparing paid purchase rates. Treat this as a volume guideline and allow time for recent checkout cohorts to progress. Adopt a layout by pausing the experiment and saving the chosen layout manually.

Disabling **Run layout experiment** restores the configured layout for new requests and pauses collection. Previously attributed purchases can still appear as Magento confirms payment. The saved comparison remains visible in Admin until its results age out. The dashboard displays the experiment identified by the saved code and layout pair. Reusing the same code and pair reuses their unexpired totals.

Enable **Show report methodology** to add an explanation of cohort dates, event counts and rate uncertainty below the comparison. This setting controls the report display only.

## What the rates measure

- **Checkout displays** count the first successful server render of the add-on checkout form per quote in the checkout session.
- **Reviews shown** count the first successful server render of the review step for a displayed quote. Automatic review preparation can affect this rate.
- **Direct order submissions** count successful direct placement calls. One is recorded per displayed quote in the checkout session. Payment capture can occur separately.
- **Hosted payment handoffs** count successful calls returning a hosted continuation. This includes a prepared Express redirect or native wallet page on Checkout 0.6.4-rc.11 and later. A customer can leave before opening the wallet. A handoff can occur before or after Magento creates an order. A quote can have both submission types if a shopper switches methods following a handoff.
- **Checkout displays eligible for paid measurement** count displays recorded after this feature was installed. Earlier displays and submissions retain their original metrics.
- **Paid purchases** count one conversion per eligible quote when Magento records full payment of a positive-value order. The denominator is the layout’s eligible displays. The paid amount comes from paid invoices, or from the order’s paid total if it has no invoices. Unpaid orders, authorizations, zero-total orders, canceled orders and orders in payment review are excluded. Magento records an offline payment when its invoice is marked paid.
- **Gross paid revenue** sums Magento’s recorded paid amounts, including partial payments, in each order currency. The recorded amounts include taxes and delivery, and credit memo refunds do not reduce the gross figures. A payment with a missing currency can count toward conversion if fully paid and is omitted from the currency subtotals.

Review and submission rates use all recorded displays per layout. Milestones and payments accrue to the date of the first display, even across midnight. Payment attribution starts when KramKit Checkout successfully submits the order or prepares a hosted handoff. Later orders from that same quote and store can contribute, including after the shopper returns from the hosted flow. An order needs the same native quote ID and payment recorded in Magento to appear. The report reads Magento’s live state, so callbacks and later invoices can update it without a browser return. Payment provider settlement, refunds and payments recorded exclusively outside Magento have their own records.

A displayed form is a server-side observation and browser visibility can differ. After 100 eligible displays in each group, the report flags a higher paid purchase rate if the two individual 95% Wilson intervals do not overlap. This is a descriptive indicator. Repeated looks, session loss, recent unfinished checkouts and changes in traffic can distort results. No storefront setting changes automatically.

## Data handling

The module adds no storefront scripts, cookies or network telemetry. Checkout sessions hold up to 16 recent assignments. Reporting storage contains cohort counts and one payment attribution per store and quote, with the internal quote ID, experiment and layout identifiers, UTC cohort date and the UTC start time of submission or handoff. Quote IDs are internal references that can be linked to Magento sales records by authorized administrators. The module stores no shopper details, payment credentials or revenue copies. Use an experiment code that contains no personal information. Daily cron removes both cohort counts and attribution after 90 UTC cohort dates. Session eviction, loss or replacement can count a returning display again, and collection failures can undercount events. Checkout and payment continue if collection fails.
