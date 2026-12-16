# NAB Member Portal — Developer Guide

How the plugin is put together, the rules every file follows, and exactly where each upcoming tool will plug in. Read this before you add or change anything.

## Requirements

- WordPress 6.0+, PHP 7.4+
- **Advanced Custom Fields (ACF)** must be active. Without it, 8 of the 16 portal pages fail with a fatal error (`get_field()` is undefined).
- Non-admin members are sent to `/dashboard/` after login. A page with that slug must exist; otherwise WordPress redirects `/dashboard/` back to `/wp-admin/` and the member gets stuck in a redirect loop.

## Load-time safety check

Before loading anything, `nab-member-portal.php` checks that no other copy of the plugin, and no theme, snippet or plugin, already defines one of our functions. That clash causes PHP's fatal "Cannot redeclare" error, which WordPress reports only as "triggered a fatal error"; if it happens while the portal is active, it takes the whole site down.

- **During activation:** activation is cancelled, and a page names the clashing function and the file/line it's in.
- **While active:** the portal switches itself off, the rest of the site keeps working, and admins see a notice explaining why.

Our function names are scanned once per release and cached in the `nab_function_index` option. Rules that keep the check working:
- Keep **named functions out of `nab-member-portal.php`**: put them in `inc/` (activation callbacks live in `inc/lifecycle.php`).
- Every PHP file in `inc/` is scanned automatically.

## Folder map

| Path | What lives there |
|---|---|
| `nab-member-portal.php` | Bootstrap: constants, `require`s, activation/deactivation, small admin tweaks. Bump **both** the header `Version` and `NAB_VERSION` on every release. A version change triggers the LiteSpeed purge-all automatically. |
| `inc/tools.php` | **Tool registry.** Every page template (`nab_portal_tools()`) and every sidebar/search entry (`nab_portal_nav_sections()`). |
| `inc/ui.php` | **Shared look (v1.15.0).** One colour palette as CSS tokens (`--nab-bg`, `--nab-surface`, `--nab-line`, `--nab-text`, `--nab-brand`, status colours, radius, shadow, font) printed on every portal page, plus the shared top bar, search box, page header (`.nab-page-head`), card (`.nab-panel`) and buttons (`.nab-ui-btn`). Page templates take their colours from these tokens; change a colour here once. v1.16.0 adds the logo's orange as the accent, the Plus Jakarta Sans font (`assets/fonts/`, OFL licence), and one style for every input, select, button and card, with a short entrance animation. v1.17.0: premium icon tiles (white-to-tint face, hairline ring), icons draw themselves in on load and again when their card is hovered (every icon shape carries `pathLength="1"`, see `nab_portal_icon_drawable()`), buttons lift on hover and their arrows slide, and lower cards fade up as they scroll into view. All motion is off for prefers-reduced-motion. The left sidebar keeps its own styles in `nab_portal_head_css()`. UI text has no emoji and no em dashes; use `nab_portal_icon()` for icons. |
| `inc/icons.php` | The only icon set (Lucide, ISC licence). `nab_portal_icon( 'name', $size )`. No emoji in the UI. **v1.13.0:** `nab_portal_icon_tile( 'name', 'tone', $size )` draws the icon white on a gradient tile (tones in `nab_portal_tile_tones()`; JS `window.nabTile()`), and `nab_portal_nabby_mark( $size )` draws Nabby, the NAB mascot used as the AI Assistant's face (the face from the official mascot artwork, `assets/img/nabby.png`; an admin can upload a different picture in the ACF field "Nabby mascot image"). Each sidebar item, spending category and account type has an `icon` and a `tone`. |
| `inc/helpers.php` | Shared layout (`nab_head_open`, `nab_render_sidebar`, shared CSS/JS), nav links, roadmap, templates. |
| `inc/template-loader.php` | Maps page templates to files. Driven by the registry, so you don't need to edit it. |
| `inc/ajax-handlers.php` | Loads `nabPortal` (ajax URL + nonce) on every registered tool, plus the AJAX for the existing tools. |
| `inc/dashboard-data.php` | Dashboard chart data + AJAX, and `nab_get_member_since()`. |
| `inc/memberpress*.php` | Membership pause/cancel/resume, welcome emails, signup fields. (`nab_mp_active()` is always `false` — MemberPress is not used.) |
| `inc/member-access.php` | **Member access (v1.19.0).** Closes the portal for cancelled members automatically. A cancelled member keeps access until `nab_access_ends` (user meta, `Y-m-d`, the last day they can use the portal; site time zone). The next day `wp_authenticate_user` refuses the login, and any open session is logged out on its next page load or AJAX call (`init`, AJAX gets a 403). Admins (`manage_options`) are never blocked. The portal's Cancel button (`nab_mp_cancel`) sets the date to the next billing day (`nab_access_next_billing_day()`, Friday; filter `nab_billing_weekday`) and the emails name that date. **Users → Member Access** (capability `edit_users`, filter `nab_member_access_capability`): search a member and cancel them with a last day (or close access now), change a date, reactivate, see who's ending in 14 days and who closed in the last 30, and give members cancelled before v1.19 (status `cancelled`, no date) their end date in one go (suggested: the billing day after `nab_cancel_date`). Until then those members keep the old behaviour, and a notice on the WP dashboard and Users screen counts them. Weekly email every Monday 9:00 (cron `nab_access_weekly_report`, recipients in option `nab_access_report_to`, default billing@) lists access ending this week, closed last week, and members without a date; it's skipped when empty. The Users list has a "Portal access" column and row link. **v1.21.0 list upload:** for members who cancelled by email or phone, the team uploads a CSV (Full name, Email, optional Last day; headers are found by name, commas/semicolons/tabs, Excel BOM and Windows-1252 handled, max 5,000 rows / 2 MB). Rows are matched by email only (`nab_access_import_parse()` → `nab_access_import_plan()`), shown as a preview (ready / already cancelled / skipped with the reason; skipped rows can be downloaded as CSV), kept for an hour in a transient tied to the admin, and cancelled only after confirming (`admin_post_nab_access_import_apply`, which re-checks each account). Rows without a date use the choice made on upload (close now, or a date). Both list forms send the ticked rows as one packed field so long lists aren't cut by PHP's `max_input_vars`. Other meta: `nab_cancel_source` (portal/team), `nab_cancel_by`. |
| `inc/ai-assistant.php` | NAB AI Assistant (v1.12.0): the `nab_ai_chat` AJAX, the member context sent to OpenAI (score, utilization, budget, bills; totals only), the six suggested questions (`nab_portal_ai_prompts()`), an hourly limit per member (filter `nab_portal_ai_hourly_limit`, default 60), and the chat widget printed bottom-right on every portal page except the chatbot page (turn off with the `nab_portal_ai_widget_enabled` filter or the ACF "AI Features Enabled" switch). Front end: `assets/js/nab-ai.js`, shared with `page-nab-chatbot.php`. The NAB knowledge base itself stays in `nab_get_ai_knowledge_base()` in `inc/helpers.php`. |
| `inc/notifications.php` | Admin and automatic member notifications (`nab_add_auto_notification()`). |
| `inc/disputes.php` | **Dispute Letter Builder (v1.14.0).** Six letter types (`nab_dispute_types()`), the two bureaus and their online dispute links (`nab_dispute_bureaus()`, editable in ACF on the Dispute Center page), the letter wording (`nab_dispute_letter_blocks()`, the single source for both the page preview and the PDF), a small built-in PDF writer (no library), the 30-day "any reply?" bell reminder, and the AJAX. Letters live in `nab_dispute_letters`. NAB never sends a letter: the member downloads it and submits it on the bureau's website. **v1.18.0 (Matthew's review):** several accounts per letter (name, last 4 digits, what the report shows, why it's wrong, what should be corrected), one bureau per letter shown with its logo (ACF `dc_equifax_logo` / `dc_transunion_logo`), a missing-info check before download, a sending checklist, statuses Draft → Ready to send → Sent → Response received → Resolved / Not resolved with dates, notes, and private uploads (proof and bureau responses) stored in `uploads/nab-dispute-files/<user id>/`, which is closed to the web and served only to the owner. Letters from v1.14 are converted on read (`nab_dispute_normalize()`). Front end: `templates/dispute-center-template.php` + `assets/js/nab-disputes.js`. |
| `templates/page-nab-card-rewards.php` | **Card Rewards Checker (v1.24.0).** CardCoach-style tool, separate from the Card Matcher (which is unchanged). The member adds the credit cards they have (names only), searches a store and enters an amount; the page shows which of their cards earns the most there, how it was worked out, every card ranked, and up to 3 "Cards that would earn more here". Data in `inc/card-rewards.php`: `nab_rewards_cards()` (15 cards: earn rate by category, by store group such as Loblaw, Shoppers or Sobeys, member-chosen categories for Tangerine, limits shown as notes, the issuer page each rate came from), `nab_rewards_merchants()` (122 stores with category, group, and networks taken: Costco is Mastercard only), `nab_rewards_checked_date()` (when the rates were checked on the issuers' sites; shown on the page). All filterable. Rates come from the issuers' own websites, never from CardCoach (its terms forbid copying its data). The member's cards are user meta `nab_reward_cards` (JSON, cleaned by `nab_rewards_clean()`), saved by AJAX `nab_rewards_save`; up to 5 "card not on the list" with a flat cash back %. Maths in `assets/js/nab-card-rewards.js`. Affiliate links (Fintel Connect, later): give a card `apply_url` through the `nab_rewards_cards` filter; it then shows an Apply button marked "Paid link" and a disclosure, and the ranking stays by rewards only. Sidebar key `card-rewards` under Loan Tools, after Card Matcher. Needs a page using the "NAB Card Rewards Checker" template. Re-check the rates every few months and update the date. **v1.25.0 (Matthew's review of the rates):** the member's cards show as a wallet of real-looking cards (CardCoach-style: issuer, card name, chip, contactless mark, network; colours in each card's `art`), each with a one-line summary of its best rates ("4% groceries, gas · 1% base"), and an "Add another card" tile that opens the Add a card dialog. Tangerine's chosen categories fold behind a Change link. Points cards always show as an estimate ("~$5.00 in points") with the card's `value_note` (how the point value was worked out), because points are not guaranteed cash back. Rates are re-checked every 3 months (`nab_rewards_next_check_date()`, shown on the page) and whenever a bank announces a change. Dashboard Quick Access has a Card Rewards Checker card. BMO and Rogers are still out: Matthew wants them once their rates are confirmed (Rogers Red World Elite depends on having a Rogers, Fido, Shaw or Comwave service and has spending limits). Their sites could not be read from the dev environment (Rogers needs www.rogers-assets.com, BMO refused the connection). **v1.26.0 (Matthew's feedback):** bigger text for card details and reward maths; clearer comparison: each card in "All your cards here" has a bar against the best one, and each card in "Cards that would earn more here" shows Your card vs This card bars with the difference per purchase and per year at that monthly spend (`compareBox()`), plus a one-line summary on top (`#crLead`). 6 more cards from the issuers' sites (checked Dec 2, 2026): Tangerine Money-Back World Mastercard, Scotia Momentum Visa, Scotiabank American Express, Scotiabank Scene+ Visa, RBC ION Visa, RBC ION+ Visa (21 cards). New store groups `homehardware` and `cineplex` (Scene+). |
| `templates/page-nab-loan-calculator.php` | **Loan Calculator (v1.20.0).** See roadmap item 6. Script `assets/js/nab-loan-calc.js`; sidebar key `loan-calc` under Loan Tools. |
| Sign up emails (v1.21.1) | Accounts made by the sign up site through `nab/v1/create-member` get `nab_welcome_sent` set, so the portal doesn't send its own welcome email (the sign up site's `nab-brevo-integration.php` emails the login details). The admin "Password Changed" notice is off (`after_password_reset`). Each sign up now sends 3 emails: Gravity Forms "Your Next Steps" (signed agreement) and the sign up site's "Your Portal Access" to the member, and Gravity Forms' admin notification. |
| `inc/acf-fields.php` | ACF field groups (settings live on the Dashboard page). |
| `templates/` | One file per portal page. |
| `assets/js/` | `nab-dashboard.js` (tabs, quiz, search, score checker), `nab-dashboard-charts.js` (charts + entry sheets), `vendor/` (Chart.js 4.5.1, MIT, bundled — no CDN). |

## Rules for every file

1. **Prefix everything `nab_`.** Options, user meta keys, AJAX actions, CSS classes (`nab-` / `nd-` on the dashboard). **New PHP functions use the longer `nab_portal_` or a tool-specific prefix** (e.g. `nab_budget_…`), never short generic names like `nab_icon`. The NAB site has its own custom code, and v1.9.1 failed to activate there because short names clashed with it.
2. **AJAX lives in `inc/`, never in templates.** Every handler must:
   - check a nonce (`check_ajax_referer( 'nab_portal_nonce', 'nonce' )`);
   - read `get_current_user_id()` and never accept a user ID from the request;
   - sanitize input (`sanitize_text_field`, `(int)`, range checks);
   - reply with `wp_send_json_success()` / `wp_send_json_error( [ 'message' => '…' ] )`.
3. **Escape all output.** In PHP use `esc_html` / `esc_attr` / `esc_url`. In JS, put user text in with `textContent` (or the `esc()` helper), never `innerHTML`.
4. **Member data goes in user meta**, as JSON for lists (see `nab_dash_json_meta()`). Keep existing meta keys stable — other tools read them (`nab_credit_score`, `nab_card_N_*`, `nab_ef_*`, `nab_points`…).
5. **Icons:** use `nab_portal_icon()`. To add an icon, copy the inner markup of `lucide-static/icons/<name>.svg` into `nab_portal_icon_paths()`.
6. **Dates shown to members:** use `wp_date()` in PHP (site timezone). The join date always comes from `nab_get_member_since()`.
7. **Credentials** go in `wp-config.php` constants or ACF settings, never in code (the existing `NAB_LC_*` pattern).
8. **Release:** run `php -l` on changed files, test on a staging site, then bump the version.

## Adding a new tool (checklist)

Example: a "Loan Calculator" page.

1. **Template file** `templates/page-nab-loan-calculator.php`. Copy the structure of an existing simple tool (e.g. `page-nab-emergency-fund.php`): `nab_head_open()` → page CSS → `nab_open_body( 'loan-calc' )` → content → `nab_portal_footer_js()` → `wp_footer()`.
2. **Register the page** in `nab_portal_tools()`:
   ```php
   'nab-loan-calculator' => [ 'name' => 'NAB Loan Calculator', 'file' => 'page-nab-loan-calculator.php' ],
   ```
   That one line makes it selectable as a page template, routes it, loads `nabPortal` (no "Session error"), and excludes it from page cache.
3. **Add it to the sidebar and search** in `nab_portal_nav_sections()`:
   ```php
   [ 'key' => 'loan-calc', 'label' => 'Loan Calculator', 'icon' => 'circle-dollar-sign',
     'template' => 'nab-loan-calculator', 'desc' => 'Estimate payments and interest', 'keywords' => 'loan calculator payment interest' ],
   ```
   `template` links the item to the page that uses that template, so no new ACF link field is needed. `key` must match the value passed to `nab_open_body()` so the item highlights.
4. **Data + AJAX** (only if the tool saves anything): create `inc/loan-calculator.php` following the rules above, then `require_once` it in `nab-member-portal.php`.
5. **Optional:** show it on the dashboard (a card in `page-nab-dashboard.php`, data added to `nab_dash_get_chart_data()`), or add a Roadmap step (`nab_get_roadmap_steps()`).
6. **Test:** create a page with the template; open it as a normal member (not an admin) on desktop and on a phone; save something, reload, and confirm it's still there.

## Roadmap — where each planned tool plugs in

This is the full list the client has asked for, in the order it will be built, with the agreed estimates. Working through it in order comes to about 8–9 weeks. It can take longer if the team adds changes or new requirements along the way. When an item ships, mark it **Done in vX.Y.Z** and list its files.

**Phase 1 — Landing page & dashboard**

| # | Item | Estimate | Plan / status |
|---|---|---|---|
| 1 | Landing page (design finalised) — coding/implementation | 2–3 days | `templates/page-nab-home.php`. Design is finalised; check the current template against it before building. |
| 2 | Visual dashboard with charts and manual entry forms (reference: monarch.com) | 5–7 days | **Done in v1.9.0** (design refreshed in v1.9.1). `templates/page-nab-dashboard.php`, `inc/dashboard-data.php`, `assets/js/nab-dashboard*.js`. |

**Phase 2 — New member tools**

| # | Tool | Estimate | Plan / status |
|---|---|---|---|
| 3 | Monthly Budget Planner | 4–5 days | **Done in v1.10.0.** `templates/page-nab-budget.php`, `inc/budget.php`, `assets/js/nab-budget.js`. Budget in `nab_budget`; actual spending is the dashboard's `nab_cashflow`, saved through `nab_dash_cashflow_save`, so both pages always agree. Needs a page using the "NAB Monthly Budget Planner" template. |
| 4 | Payment Calendar | 3–4 days | **Done in v1.11.0.** `templates/page-nab-payments.php`, `inc/payments.php`, `assets/js/nab-payments.js`. Bills in `nab_bills` (name, amount, frequency, first due date, category, autopay); paid dates in `nab_bill_paid`. Due-date rules live in both `nab_cal_bill_dates()` (PHP) and `nabPayDates()` (JS), so change them together. Bell reminders for unpaid bills due within 3 days or overdue (`nab_cal_send_reminders()`, once a day per member). #13 and #16 can reuse `nab_cal_bill_dates()`. Needs a page using the "NAB Payment Calendar" template. |
| 5 | Net Worth Calculator | 2–3 days | **Done in v1.13.0.** `templates/page-nab-networth.php`, `assets/js/nab-networth.js`. No new data: it uses the dashboard's `nab_accounts` and `nab_networth_history` through the same AJAX actions (`nab_dash_account_save` / `_delete`), so the page and the dashboard card always agree. Needs a page using the "NAB Net Worth Calculator" template. |
| 6 | Loan Calculator | 2–3 days | **Done in v1.20.0.** `templates/page-nab-loan-calculator.php`, `assets/js/nab-loan-calc.js`. All maths in the browser, nothing saved. Presets (car, personal, debt consolidation, mortgage), amount slider, rate, length in years + months, monthly / twice a month / every 2 weeks / accelerated every 2 weeks / weekly, optional down payment and extra payment. Shows the payment, total interest, total paid, payoff date, a balance chart (with a "without extra payments" line), a year-by-year table, and tips worked out from the member's numbers (extra payment, 2% lower rate from a better credit score, accelerated bi-weekly). Mortgages compound twice a year (Canadian rule); other loans use rate / payments per year. The member's dashboard loans (`nab_accounts` of type loan, mortgage, other debt) are offered as a starting amount. Links to the Auto Loan Matcher and LFP when those pages exist. Needs a page using the "NAB Loan Calculator" template. |
| — | Dispute Letter Builder (added at the client's request) | — | **Done in v1.14.0.** Replaces the Gravity Forms submission and the admin-set status tracker (which never showed: its admin values didn't match the page). The member picks the error type and bureau, fills in a short form, previews the letter, downloads the PDF and submits it on the Equifax or TransUnion website themselves. They mark it as submitted / answered under My Letters; a bell reminder comes 30 days after submitting if there's no reply. |
| — | Card Rewards Checker (Matthew's CardCoach review, "second option") | — | **Done in v1.24.0.** `templates/page-nab-card-rewards.php`, `inc/card-rewards.php`, `assets/js/nab-card-rewards.js`. See the folder map. Not done yet (later ideas from the review): purchase history, receipt scanning, nearby stores, tracking spending limits, loyalty programs. BMO and Rogers cards are not in the list yet (their sites could not be read). |
| 7 | Collection Assistance support page | 2 days | **Done in v1.22.0.** `templates/page-nab-collections.php`, `inc/collections.php`, `assets/js/nab-collections.js`; sidebar key `collections` under Services. The member describes the collection (agency, original creditor, amount, reference, how they're contacted, whether it's theirs, what help they want, how to reach them) and confirms NAB isn't a law firm or debt settlement company. (v1.28.0: Freshdesk is gone. The request now opens a ticket in the NAB Staff Portal, topic Collection Assistance, and the page shows that ticket's status; if the staff portal plugin is off, admin@ gets it by email. The rest of this entry describes v1.22.) Each request is saved in `nab_collection_requests` and opened a Freshdesk ticket "[Collection Assistance] agency ($amount)" (tags nab-portal, collection-assistance, priority Medium); if Freshdesk can't be reached, admin@ gets it by email. The page lists the member's requests with the Freshdesk status, shows "Know your rights" and "Before you pay" (general, not legal advice), and links to the Dispute Center ("not mine") and Budget Planner. Max 5 requests an hour. v1.22.1: the ticket uses the same fields as the Support Center ticket (no empty "phone" field, which Freshdesk rejects); a failed ticket is logged to the PHP error log with Freshdesk's reply. Freshdesk settings now live in one helper, `nab_freshdesk_config()` (inc/ajax-handlers.php). Needs a page using the "NAB Collection Assistance" template. |

**Phase 3 — Portal structure & gamification**

| # | Item | Estimate | Plan / status |
|---|---|---|---|
| 8 | Sidebar restructuring into the new category layout | 3–4 days | **Done in v1.23.0.** `nab_portal_nav_sections()` groups: Main, Credit Tools, Loan Tools (Loan Calculator, LFP, Auto Loan, Card Matcher), Money Management (Budget, Payments, Net Worth, Emergency Fund), Learning Hub (Learning Center, Blog, DIY Guide), Member Support (Chatbot, Support, Book Specialist, Collection Assistance, PAD), My Progress (Roadmap; badges come with item 10). The sidebar's look is unchanged. |
| 9 | Progressive feature unlock for the new tools | 3–4 days | **Done in v1.23.0.** `inc/unlock.php` + `templates/tool-locked.php`. The money tools open one at a time: Budget Planner (open), Payment Calendar (after a budget is saved, or 1 lesson), Net Worth (after the first bill, or 2 lessons), Loan Calculator (after the first account, or 3 lessons); rules in `nab_unlock_steps()`. A tool is open if the member already has data in it, and once open it never locks again (`nab_unlock_state`). Locked items show a small lock in the sidebar; their pages show the locked screen with the next step, a link to it, the lessons option and the 4-step plan (`template_include`, priority 30). When a tool opens, the member gets a bell notification. Admins never see locks. Switch: ACF "Unlock tools step by step" (Global Site Settings, `nab_progressive_unlock`, default on) or the `nab_progressive_unlock` filter. |
| 10 | Badges, XP and levels system | 5–6 days | **Partly exists:** `nab_points`, `nab_level`, `nab_streak` (updated in `nab_complete_module`). Move that into `inc/gamification.php` with one `nab_award_xp( $uid, $action )`, and call it from the existing saves (score logged, month added, module done). |

**Phase 4 — Additional tools**

| # | Tool | Estimate | Plan / status |
|---|---|---|---|
| 11 | Debt Snowball vs Avalanche Calculator | 3 days | Reuse the debts in `nab_accounts`; add interest rate and minimum payment fields to the account form. |
| 12 | RRSP/TFSA Contribution Tracker | 3 days | New tool. `nab_contributions` per year; can link to `investment` accounts. |
| 13 | Credit Card Grace Period Reminder | 2 days | Statement/due dates on `credit_card` accounts. A daily cron sends reminders through `nab_add_auto_notification()` (and SMS once #16 exists). Note: `nab_mp_daily_check` is already scheduled daily but nothing is attached to it yet, so the reminder handler can hook onto it. |
| 14 | Credit Bureau Comparison Explainer | 2 days | Content page (Equifax vs TransUnion). No data. |

**Phase 5 — API integrations**

| # | Item | Estimate | Plan / status |
|---|---|---|---|
| 15 | Statistics Canada Cost of Living Benchmark | 3 days | `inc/integrations/statcan.php`. Fetch on the server, cache in a transient (daily), then compare with the member's `nab_cashflow` categories. |
| 16 | SMS Reminders via Twilio | 3–4 days | `inc/integrations/twilio.php`. Credentials as `NAB_TWILIO_*` constants in `wp-config.php`; opt-in and phone number stored per member (`nab_sms_optin`, existing `nab_phone`). Used by #4 and #13. |

**Phase 6 — Branding & polish**

| # | Item | Estimate | Plan / status |
|---|---|---|---|
| 17 | Updated colour palette across the portal to match the landing page | 2–3 days | **Done in v1.15.0.** `inc/ui.php` holds the palette and shared styles; every portal page uses its tokens. Icon tiles are flat (no gradients), page banners became a plain page header, emoji were replaced with Lucide icons, and the dashboard search box was rebuilt (press / to search). Once the landing page palette is final, adjust the tokens in `inc/ui.php`. |

## Support Center tickets (v1.28.0)

Freshdesk is removed (client's decision). The Support Center (`templates/page-nab-support.php`) and Collection Assistance open tickets in the NAB Staff Portal plugin through `inc/support.php` (AJAX `nab_support_submit`, `nab_support_tickets`, `nab_support_ticket`, `nab_support_reply`; nonce `nab_support_action`). Members see their tickets, the team's replies and can answer; `?ticket=1001` opens one ticket (the emails link there). The team's side is documented in `nab-staff-portal/DEVELOPER.md`. If the staff portal plugin is switched off, new requests are emailed to admin@nabsolutions.ca. The Freshdesk ACF tab, `nab_freshdesk_config()` and the Freshdesk API key that was written in the code are gone; old Freshdesk tickets stay in the Freshdesk account.

v1.29.0 (with Staff Portal v2.1.0): members can attach files (proof of charges, redacted bank statements, screenshots) on a new ticket and on replies: "Attach files" under the message, up to 5 files, 10 MB each, sent as `files[]`. The staff portal checks and stores them (`nab-staff-portal/inc/ticket-files.php`); the thread shows photos as thumbnails and other files as links. Members also get an email and a bell notification when their ticket is resolved or closed. New icon `paperclip`.

v1.28.0 is v1.26.2 (Card Rewards Checker, smaller zip, no 30-day notice line) plus these tickets. v1.24.0 to v1.27.0 were built on two branches at once; 1.24.0 was used twice (Card Rewards Checker, and the first build of this ticket system) and 1.27.0 was another ticket build that was never installed. Only use 1.28.0 or later.

## Plugin size (v1.26.2)

The zip was 12.7 MB, almost all of it the 7 Learning Center thumbnails (1.5 to 2 MB PNGs each), which is over many hosts' upload limit and stopped the install. They are now 1200 px wide JPGs (`assets/img/modules/module-N.jpg`, about 130 KB each) and the zip is about 2 MB. Keep new images small (JPG or WebP, under about 200 KB).

## Cancellation notice (v1.26.1)

Matthew (Dec 2026): no 30-day written notice in the portal or the main website's sign up form. The PAD Agreement page's summary box no longer says "Cancellation requires 30 days written notice". The membership agreement and PAD agreement text (`nab_get_membership_agreement_html()` in `inc/helpers.php`) stay as signed, on his instruction. Portal cancel keeps giving access until the next billing day (Friday). The sign up form text lives in Gravity Forms on nabsolutions.ca (forms 3 and 12), not in this repo.

## Known issues (not yet fixed — need a decision)

- Cancelling does not stop the payment itself: billing (PAD) is handled outside the portal, so the team still stops the weekly debit as before. The portal only controls access.

- The REST endpoint secret (`nab_portal_secret_2024`) is written in `inc/ajax-handlers.php`. Move it to a `wp-config.php` constant, and update the caller at the same time.
- `nab_rest_create_member` stores the new member's password in plain text (`nab_temp_password`).
- If MemberPress is ever installed, members get two welcome emails (`memberpress-account.php` and `memberpress-setup.php`).
- Large templates (dashboard, simulator, loan) still carry their own inline CSS/JS. Split them into `assets/` gradually as each tool is touched.
