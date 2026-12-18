# F14 — Market Price Trends

Owner: Md. Abdullah Al Jarif (`jarifff`) · Issue: [#86](https://github.com/imoooooooon/KrishiBondhu/issues/86) ·
Sprint 4 · SRS row: R14 / F14 in [srs.md](../srs.md).

> **Living document.** Records the decisions for F14. Update it in the same PR as any change to F14 behaviour.

## 1. What F14 does

Anyone (signed in or not) chooses one farm product, one market, wholesale or retail, and a period, and sees how the
price changed there: a summary, a chart and a table of the prices contributors saved (F11), one per day.

| Slice | What | Status |
| --- | --- | --- |
| 1 | The page, the filters, the summary and the daily price table | Built |
| 2 | The chart; links from the prices board and the comparison | Built |
| 3 | Documentation | Built |

Route: `GET /market-prices/trends` (`market-prices.trends`), public. No route added or removed.

Not F14: forecasts (the page shows the past only), comparing markets (F13), recording prices (F11).

## 2. Decisions (agreed with Jarif, 2026-12-18)

| # | Decision | Why |
| --- | --- | --- |
| D1 | All **34 F11 products**, each in its own unit (kg, litre, dozen). The SRS says "crop". | Same products as F11 and F13. |
| D2 | One product at **one market** and **one price type** at a time. Wholesale is the default. Retail and wholesale are never mixed. | Mixing them would show changes that never happened. |
| D3 | Periods: the last **7, 30 (default) or 90 days, or 1 year** (365 days), counting today in Bangladesh. No custom dates. | Enough to answer the question, with nothing to mistype. |
| D4 | Only **actual** prices count: no estimates, no withdrawn entries. | An estimate is not a price anyone saw. |
| D5 | **A day has one price**, by F11's rule: the latest session (evening, afternoon, morning), then the highest id. The table also shows the day's lowest and highest when more than one price was recorded. | Same meaning of "latest" as F11 and F13, without hiding how much a price moved in a day. |
| D6 | **Days without a price are never filled in.** The table leaves them out, and the chart's axis covers the whole period, so they show as empty space. | A guessed price would look like a real one. |
| D7 | The chart's line joins two prices when at most **7 days** between them have no price; otherwise it **breaks**, and the page says so. | Over a longer gap, nobody knows how the price moved. |
| D8 | Summary: the latest price, the change from the first to the latest day with a price (৳ and %), the lowest and highest with their dates, and the average. **Each day counts once** in the average. | A day with three entries should not weigh more than a day with one. |
| D9 | The **highest** point is gold and the **lowest** is blue, both bigger than the others and with their price written beside them. | Requested by Jarif. Not red and green: a high price is good for a seller and bad for a buyer. |
| D10 | The chart is an **SVG drawn on the server**, without JavaScript or a package, and shows the same prices as the table. | Works on any phone; nothing to approve or update. |

## 3. Rules

### 3.1 Filters (`PriceTrendsRequest`)

All GET query parameters, so a trend can be refreshed or shared.

| Parameter | Rule |
| --- | --- |
| `item` | One of the F11 product codes. |
| `market` | An existing market id. |
| `type` | `wholesale` (default) or `retail`. |
| `days` | `7`, `30` (default), `90` or `365`. |

Without both a product and a market the page only shows the form. A wrong value sends the visitor back to the empty
page with the error shown.

### 3.2 The trend (`MarketPriceService::trend()`)

- One query, however many days there are: MySQL window functions number each day's entries and find its lowest and
  highest. When the period is empty, a second query finds the latest older price, so the page can name its date and
  offer the 1-year view.
- The change is null when only one day has a price; the page then says there is no change to show yet.
- When several days share the lowest or highest price, the most recent one is named.
- The percent has 1 decimal and the average 2, rounded half up, with brick/math and never floats.
- Contributor names and notes are never shown.

Example: ৳20 on day 1, ৳31 on day 11 and ৳25 on day 21 give a change of **+৳5.00 (+25.0%)**, lowest ৳20, highest ৳31
and average **৳25.33**.

### 3.3 The chart (`PriceTrendChart::build()`)

- It only places the prices `trend()` returned. Positions are drawing geometry (floats); every price written on the
  chart is the saved decimal.
- Across, positions are percentages, so the drawing fits any width while the text keeps its size.
- The scale uses round prices and covers at least a tenth of the highest price. It usually does not start at 0, and
  the page says so.
- Pointing at or tapping a day shows its date and price (CSS only). For periods over 30 days, only the highest, the
  lowest, the latest and the unconnected days have a dot.
- With fewer than two days there is no chart. Screen readers get one labelled image and the table.

## 4. Database

No change. F14 reads `market_prices` and `markets`.

## 5. Code map

| Part | File |
| --- | --- |
| Route | `routes/modules/market-prices.php` (`market-prices.trends`) |
| Controller | `app/Http/Controllers/PriceTrendController.php` |
| Request | `app/Http/Requests/MarketPrices/PriceTrendsRequest.php` |
| Rules | `MarketPriceService::trend()`, `trendSummary()` and the `TREND_*` constants |
| Chart | `app/Services/PriceTrendChart.php`, `resources/views/market-prices/_trend-chart.blade.php` |
| View | `resources/views/market-prices/trends.blade.php`; links in `index.blade.php` and `compare.blade.php` |
| Styles | `public/css/markets.css` (`.trend-*`) |
| Tests | `tests/Feature/MarketPrices/PriceTrendsTest.php` (19) and `PriceTrendChartTest.php` (9) |

## 6. Limits

- A trend is only as complete as the prices contributors record. The page shows how many days have one.
- The day's price is the last one recorded, so a day with only a morning price is compared with another day's
  evening price.
- On a phone, the days of a 1-year chart are too narrow to tap one by one; the table lists them all.
- Past prices do not predict the next one, and the page says so.

## 7. Implementation record

- **Slice 1** (2026-12-18, commit `f8f0e12`, branch `jarif/f14-market-price-trends`): the page, filters, summary
  and table, after Jarif approved the plan. Jarif checked it locally with 60 days of test prices and had the
  "2 prices recorded" line under the day's range removed. AI assistance is recorded in [ai-usage.md](../ai-usage.md).
- **Slice 2** (2026-12-18, commit `811e963`): the chart and the links. Jarif asked for two colours for the highest and
  lowest points (D9).
- **Slice 3** (2026-12-18): this spec, [srs.md](../srs.md), [IA.md](../IA.md), the F11, F12 and F13 specs and
  [ai-usage.md](../ai-usage.md).
