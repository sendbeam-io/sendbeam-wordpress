# Changelog

## 1.8.8

- The plugin now speaks 39 languages, up from English only: every screen, the block in the editor, the sign-up and sign-in steps, and the words visitors see around a form. Right-to-left languages are laid out right to left.
- A form you delete or pause in SendBeam disappears from your site straight away, with no empty box left behind. A paused form comes back when you publish it again.
- Far fewer requests to SendBeam: visitors' pages check the list of forms once an hour instead of every five minutes, with one request instead of two. The plugin's own screens still show changes at once.
- Overview: the subscriber and list figures are shown for sites connected only to show forms, and a figure that cannot be shown says why.
- Quick actions: no PHP warning on a Contact Form 7 form that already has SendBeam settings.
- Forms inside posts: saving your rules no longer says a pop-up was saved, and the forms list shows when a rule already places a form in posts.
- Deleting the plugin now also removes its saved copies of your forms, lists and plan figures, and each person's screen settings.

## 1.8.7

- Connecting to SendBeam now starts only when you press Connect: before, opening the plugin's screens on a site not yet connected already told SendBeam the site's address and the administrator's email address. The readme's list of what is sent to SendBeam now also covers the product catalogue and the items in an order.

## 1.8.6

- SendBeam screens no longer wait on SendBeam: they show the last figures at once and refresh them after the page has loaded, and the Overview and list counts are fetched in parallel. An Overview that took up to nine seconds now opens in about one.
- Quick actions, next to the Overview: pick what you want to do (collect sign-ups, show a pop-up, add a contact form, add sign-ups from Contact Form 7, WPForms or Fluent Forms, connect your shop, send your site's email, or bring in subscribers from another plugin), answer a few questions with the best answer already picked, check what will happen, and it is set up. A contact form can send itself a test message, and another plugin's form can be given an unticked newsletter box.
- The header no longer moves down on Forms, Audience and Site email: Screen Options is in the header on those screens.
- Create your SendBeam account, or sign in, without leaving WordPress. The Connect window is still there for passkeys and single sign-on.
- A new permission you can tick when connecting: create forms, lists and pop-ups from WordPress. It can only create, never change or delete what you already have.
- Create a sign-up form, a contact form or a sign-up page from the plugin's own screens.
- Once your sending domain is verified, the site's email is sent from it automatically.
- A pop-up whose form is no longer in your workspace is not shown, and the Pop-ups screen says so; Setup no longer ticks it as live.
- The contact form setting says when there is no contact form, rather than that there are no forms.
- The Connect request lasts an hour, not 15 minutes, and a failed connection stays on screen instead of closing.
- WooCommerce: each order now tells SendBeam which products were bought, so an automation can start when someone buys a particular product or something from a category.
- WooCommerce: your product catalogue syncs to SendBeam, with a Sync products now button and a progress bar that follows the sync as it runs.
- Tested with WordPress 7.2.

## 1.8.5

- Refunds and cancellations: a refund recorded in WooCommerce is netted off the order in SendBeam's revenue figures and the customer's lifetime value, and a cancelled order drops out of them. Only for orders the plugin reported.

## 1.8.4

- WooCommerce orders carry `order_id` and `placed_at`, so SendBeam stores each order once, attributes it to the email that led to it, and counts it in revenue. Orders reported by earlier versions cannot be attributed retroactively.

## 1.8.3

- Connect SendBeam: one button connects the site and hands it a key with exactly the permissions you tick, and can add your sending domain at the same time. Pasting a key by hand still works.
- SendBeam has its own menu, with a page for each section: Overview, Forms, Pop-ups, Audience, Site email, E-commerce, Settings and Help. Old Settings → SendBeam links redirect.
- A four-step setup guide on first activation: connect, verify your sending domain, switch on site email, place a form. Every step can be skipped; hosts can turn the guide off with the `sendbeam_setup_wizard` filter.
- Sending domain: DNS records in a Type, Host and Value table, a copy field for every value and a live or not-found mark on each record, automatic setup where the registrar supports it, and an hourly recheck for a day that switches site email on once the domain verifies.
- Forms, lists and the email log are standard WordPress list tables with search, Screen Options and bulk delete.
- The email log is now a database table: search, filters, sorting, retention of 7, 30 or 90 days or for ever, daily pruning and a 20,000-entry cap. Existing entries migrate on the first page load.
- The test email reports the From address, the signing domain and whether your sending domain is in use, with the result shown in the page and copyable detail when it fails.
- Three checks in Tools → Site Health: the key works, the sending domain is verified, and site email is not going out from an unverified domain.
- A Help page with the documentation, shortcodes, permissions and a system-status block that copies for a support email.
- WooCommerce: the opt-in box and the order event work on the block checkout as well as the classic one; Order placed fires once, when the order is paid; pop-ups never open on the cart, checkout or account pages.
- The SendBeam Form block shows a card naming the form in the editor, with a Preview link, in place of a live preview that could not load.
- Admin design: sentence-case labels, the admin colour scheme's own buttons, switches for on/off settings, core-style notices, and a Pop-ups screen that matches the other pages.
- Phone: the DNS records, the email log, the workspace figures and the test email all fit a 393px screen.
- Fixed: Disconnect did not disconnect; a red box flashed on the Overview on every refresh; the Overview and the test email could disagree about which address the site sends as; the DNS records were hidden when a second domain was connected; the connected card offered to connect an already-connected site; the sending-domain step opened the SendBeam app instead of the plugin's own screen.
- Disconnecting revokes a key made by Connect in SendBeam, and leaves a pasted key alone, since another site may be using it.

## 1.8.2

- Pop-ups come in four styles — split with image, editorial, bold colour and slide-in — with an image, an eyebrow, a button label and an optional subscriber count, set per pop-up.

## 1.8.1

- Corrected the privacy policy and terms links in `readme.txt`. They pointed at
  `/privacy` and `/terms`, which no longer exist; the pages are at
  `/legal/privacy` and `/legal/terms`.

## 1.8.0

- **E-commerce events (WooCommerce).** A new tab feeds SendBeam's three native e-commerce automation triggers: Order placed (from WooCommerce's own order-processed hook — reliable, and keeps a running `lifetime_value` total on the contact), Product viewed (only for a known contact: logged in, or an email already given this visit — never anonymous tracking) and Cart abandoned. Each is its own switch, off by default.
- **Cart abandoned is a real, working best-effort heuristic**, built on wp-cron the same way `includes/bridges.php` already queues form-plugin subscriptions: adding to cart timestamps the shopper's session, a one-off cron event checks after a configurable window (default 60 minutes) whether an order followed, and fires once if not — and only for a cart where an email became known at some point. WooCommerce has no native "abandoned cart" event, which is why dedicated cart-recovery plugins exist as a category; this is documented plainly as a heuristic, not a guarantee, on the settings screen and in the README.
- Deliberately a new function for Order placed rather than a change to the existing checkout opt-in hook in `includes/sync.php` — one is a marketing-consent tick box, the other a store event that needs no consent, and tangling them would make both harder to reason about.
- `uninstall.php` removes the new options, un-schedules the new cron hooks, and sweeps the per-session cart-tracking transients.

## 1.7.0

- **Form plugins.** Submissions from Contact Form 7, Elementor Pro, WPForms, Gravity Forms and Fluent Forms can now create or update a SendBeam contact, join a list and carry a tag. Each uses that plugin's own extension point: a SendBeam tab in the Contact Form 7 editor, a SendBeam action after submit in Elementor Pro's Form widget, a SendBeam panel in the WPForms builder's settings, a Gravity Forms feed add-on with field mapping and conditional logic, and — because Fluent Forms has nowhere for another plugin to add settings — a per-form section on the Audience tab.
- **Consent is explicit.** A form sends someone only when they ticked the consent field the site owner named, or when the owner marked the form as a signup form. Nothing is ever pre-ticked, and every form is off until it is switched on.
- **The form is never slowed down.** The subscription is queued as a single cron event and runs after the visitor's form has finished, so a slow or failed request cannot delay the form's own email or entry. Every attempt is logged under Recent subscriptions, with the form plugin as its source.
- **Tags by name.** A connected form can add a tag; the tag is created the first time it is used.
- Each bridge loads only when its form plugin is active. Uninstall now also removes the Contact Form 7 tab settings and any subscription still queued.

## 1.6.3

- **"Visit plugin site" goes to the documentation.** The `Plugin URI` header pointed at the marketing integrations page, whose three setup steps are written for someone wiring a static site — create the forms, put the IDs in your environment, paste the snippets and deploy. Two of those three mean nothing on WordPress. Anyone clicking that link from the Plugins screen has already installed the plugin, so it now opens sendbeam.io/docs/wordpress.
- **The block's asset version was stuck at 1.6.1.** `block.json` and `index.asset.php` carry the version WordPress uses to bust the editor's script cache, and the 1.6.2 bump missed both, so an updated site could keep serving the old block script. `tests/smoke.php` now fails if the five places a version lives ever disagree again.

## 1.6.2

- Housekeeping before submission to the WordPress Plugin Directory. The plugin now passes the full WordPress Coding Standards and the Plugin Check tool with nothing reported: every function is documented, the four `wp_mail_*` filters it re-fires are annotated as core's own rather than unprefixed hooks of ours, and one parameter named after a reserved word was renamed. `phpcs.xml.dist` records the one deliberate exception — `blocks/form/index.asset.php` keeps the filename WordPress itself looks for.
- The distributed zip no longer carries the repository's development files: the composer and npm manifests, the coding-standards ruleset and the code of conduct.
- Verified on a clean WordPress 7.1 install: activation, all six tabs, the block, the three shortcodes and uninstall, with `WP_DEBUG` on and nothing written to the log. Uninstall removed all fourteen options and the user meta it had created.

## 1.6.1

- **Hardening:** the script that listens for messages from an embedded form now ignores anything not sent by the origin serving that form. It previously matched on the message contents alone, and a form ID is public — so another frame on the page could have resized an embed, or fired the `sendbeam:submitted` event that sites wire to analytics goals, producing conversions that never happened.

## 1.6.0

- **A Docs tab.** The shortcodes with copy buttons, what each API key permission is for, the two developer hooks, and links through to the full documentation at sendbeam.io/docs/wordpress — which now exists.
- README rewritten against the shipped plugin. It still told people to paste form IDs, described a single sitewide pop-up, and claimed the key needs only `transactional:send`; none of those had been true for four releases.

## 1.5.2

- **Uninstall now removes everything.** It deleted two options and had been left behind by five more, four transients and a user-meta key — including, on multisite, on every site in the network. The API key lives in one of those options, so this is also what revokes the site's copy of it.
- **The comment opt-in sits above the Post Comment button on every theme.** That placement had been implemented in one site's theme; it belongs in the plugin.
- Readme: the external-service disclosure now describes all four ways the plugin talks to SendBeam, including the settings-screen calls and the opt-in sync that were added since it was written, and the permissions FAQ lists what each feature actually needs rather than claiming only `transactional:send`.

## 1.5.1

- **Fixed: a pop-up set to stay hidden reappeared on every visit.** Scroll-depth and exit-intent pop-ups were opened by clicking a hidden element, and that route deliberately ignores "do not show this again" — it is the route a visitor takes when they press a button they chose to press. Both are now real triggers in the loader, behind the same check as the delay trigger.
- **Fixed: subscriber and list numbers were wrong.** The plugin asked for a list's members with a `list_id` filter the contacts endpoint does not have, so every list reported the workspace's entire contact count, and the Overview total was that figure multiplied by the number of lists. Members now come from each list's own endpoint, and Subscribers is asked for directly — someone on three lists is one subscriber, not three.

## 1.5.0

- **Each pop-up carries its own headline and line of copy.** A pop-up arrives over whatever someone was reading with no page around it to explain itself; previously it showed either nothing or the internal form name and workspace name.
- Pop-ups size themselves to the form inside them, and the close button no longer sits on top of the first field.
- The pop-up loader URL now carries a fingerprint of the appearance settings, so a colour change reaches returning visitors immediately instead of waiting out the four-hour browser cache on `popup.js`.

## 1.4.0

- **Forms take your site's colours.** New Appearance panel on the Forms tab: button, text, field and border colours, corner radius, text size and typeface. The values are sent to the hosted form, which validates every one of them before use — a colour must be hex, numbers are clamped, and the typeface is *named* from a list rather than supplied as a stack.
- The same appearance is carried into **pop-ups**, which build their own iframe and so previously opened in SendBeam's default blue whatever the site looked like.
- **Embedded forms now size themselves.** The form reports its measured height and the plugin matches the iframe to it, instead of leaving a scrollbar or a band of empty space under the button.
- "Hide the form name and subtitle inside the embed" is on by default, since the page around a form almost always has its own heading. The SendBeam byline stays.

## 1.3.0

- **Pop-ups became a list, not a setting.** Add as many as you like; each has its own form, targeting (every page / home / single posts / pages / address contains…) and frequency. The first enabled rule that matches a page wins and nothing else is printed, so two modals can never fight over the same visitor.
- **Two new triggers: scroll depth and exit intent.** Built on the hosted loader's manual mode — a hidden opener plus a few lines of script — rather than by inventing attributes it would ignore. Exit intent binds only where a real pointer exists, so it does not misfire on phones.
- **Audience sync.** An opt-in tick box on account registration, comment forms and WooCommerce checkout, adding people to any number of lists. Three things it will not do: subscribe anyone who has not ticked the box, pre-tick the box, or bulk-import existing users who never agreed to anything.
- A returning customer who ticks the box still lands on the list: the API answers 409 with no ID for an address already on file, so the contact is looked up by exact address instead of failing.
- Recent subscriptions are logged, so a failure is visible rather than silent.
- Upgrades fold the old single pop-up into rule one, so nothing stops working on update.

## 1.2.0

- **The admin is SendBeam's own design now** — warm paper, ink rules, mono labels and the vermilion/cobalt/moss accents from the product, instead of a default WordPress settings page. Fonts are the system stack, not a remote webfont, so nothing is fetched from a third party inside wp-admin.
- **Five tabs** — Overview, Forms, Audience, Pop-ups, Site email — replacing one long scroll. Each tab saves only its own fields.
- **Forms library.** Every form in the workspace, with its kind, a ready-made shortcode and a one-click copy, plus a preview link. Any form can be placed as many times as you like, on as many pages as you like.
- **Audience tab.** Your lists with live subscriber counts and whether each is double opt-in.
- **The block editor picks forms by name too**, through a new read-only `sendbeam/v1/forms` route available to anyone who can edit posts — the API key never leaves the server.
- Overview shows forms, lists and total subscribers at a glance.
- The settings page now walks you through setup instead of presenting every field at once. A three-step checklist at the top shows what is done and what is next, and links to the section that does it.
- **Form pickers instead of pasted IDs.** When the saved key can read forms, the signup, contact and pop-up fields become dropdowns of your own forms, filtered by kind. A workspace with exactly one matching form has it preselected. Keys that cannot read forms, or an unreachable API, fall back to the original ID field, so nothing that worked before stops working.
- **Connect is its own first section**, ahead of Forms; the API key used to sit inside Site email, which implied it was only for email.
- The connection state is shown and distinguishes the three cases that need different fixes: key rejected, key valid but missing the Forms (read) permission, and API unreachable. "Check again" re-tests without saving.
- Pop-up and site-email detail fields are hidden while those features are off.
- One dismissible notice after activation, which removes itself once connected. No redirect on activation.

## 1.1.0

- Site email: `pre_wp_mail` relays every `wp_mail()` message to `POST /api/v1/transactional` (HTML or plain text, cc/bcc, reply-to, X-* headers, From overrides). Settings → SendBeam → Site email: switch, API key (or `SENDBEAM_API_KEY` in wp-config.php), From name/address, fallback to the server mailer, "Send a test email", last 20 results. Attachments stay with the server mailer.

## 1.0.0

First release.

- `SendBeam Form` block (dynamic, previews in the editor, no build step).
- `[sendbeam_form id height title]`, `[sendbeam_contact height]`, `[sendbeam_popup_button label class]`.
- Pop-up: form, where (off / everywhere / posts / pages / home), trigger (delay or floating button), delay, hide-after-close, button label.
- `sendbeam:submitted` DOM event relayed from the hosted form.
- `sendbeam_app_url` filter for self-hosted installs.
