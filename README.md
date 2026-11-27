# GF Event Reminders

Send a Gravity Forms notification to every registrant N days before one or more admin-defined event dates. Free, no add-ons, no external services, no Composer/npm dependencies.

Requires WordPress 6.0+, PHP 8.0+, Gravity Forms 2.7+.

## Install
1. Copy the `gf-event-reminders` folder to `wp-content/plugins/` (or zip it and upload via Plugins > Add New).
2. Activate. An hourly WP-Cron check is scheduled automatically.

## Use
1. **Forms > [your form] > Settings > Notifications** → add or edit a notification.
2. Set **Event** to **Scheduled reminder**. A **Reminder Schedule** section appears:
   - **Event dates** – add dates with the date pickers (Add / Remove). Each date shows exactly when its reminder will go out.
   - **Days before** – default 1 (0 = day of the event).
   - **Send time** – default 9:00 AM, site timezone (Settings > General).
3. Write the message as usual. Extra merge tags: `{event_reminder_date}`, `{event_reminder_days}`.
4. Conditional logic on the notification still applies.

**Forms > Settings > Event Reminders** shows upcoming reminders and has **Dry run** (lists form, notification, date, entry, recipient – sends nothing) and **Send due reminders now**.

Each entry's detail page has an **Event Reminders** box with every date and whether it was sent.

## How sending works
- Every hour, for each active form → each active "Scheduled reminder" notification → each date:
  `send_at = (date − days_before) at send time`. Due while `send_at ≤ now < end of event date`.
- Entries: `status = active` (no spam/trash), paged 100 at a time, created before the end of the event date.
- Entries with meta `gfer_sent_{notification_id}_{Y-m-d}` are skipped; after sending, that meta is set and a note "Reminder sent for &lt;date&gt;" is added.
- Late registrants (after `send_at`, before the event ends) are picked up on the next hourly run.
- A transient lock prevents overlapping runs; a time budget (50 s cron / 25 s manual, filter `gfer_time_limit`) stops a run cleanly and the remainder goes out next run.
- Entries that fail conditional logic are **not** marked sent, so if the entry is edited to match before the event, it gets the reminder.

## Design choices
**Event dates field: textarea + JS date-picker list.** The GF 2.5+ settings framework has no repeater field type, and a custom field class depends on internal GF classes that can change between releases. So the stored field is a standard GF `textarea` (one `Y-m-d` per line), and a small script (`assets/js/dates.js`, no jQuery) hides it and renders a list of native `<input type="date">` pickers with Add/Remove, writing back to the textarea. You get a repeatable picker UI, GF saves/validates it natively, and if JS fails the plain textarea still works.

**Sending one notification: `GFCommon::send_notifications( [ $id ], $form, $entry, true, 'gfer_scheduled' )`.** `GFAPI::send_notifications()` sends *every* notification attached to an event, so two reminder notifications on one form would each fire the other. `GFCommon::send_notifications()` takes an explicit list of notification IDs, so only the one being processed is sent, and with `$do_conditional_logic = true` GF evaluates its conditional logic (and still runs `gform_disable_notification` / `gform_notification`). We also call `GFCommon::evaluate_conditional_logic()` first so we know whether the entry qualifies before marking it sent, and so Dry run reports accurately. Async notification processing is turned off for the duration of each call so the merge-tag context is correct.

**Merge tags** are resolved in `gform_notification` (before GF's own merge tag pass). During a scheduled run they use the date being reminded; on a manual "Resend notifications" from an entry they use the notification's next upcoming date.

**Validation on save:** invalid dates, duplicates and an empty list block saving; dates already passed show a warning but save fine.

## Cron reliability
WP-Cron only runs when someone visits the site. Unless `DISABLE_WP_CRON` is `true`, a dismissible admin notice recommends a real server cron, e.g.:
```
*/5 * * * * wget -q -O - https://example.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1
```

## Tests
```
php tests/schedule-test.php
```
Covers date parsing, due-window math, DST, and UTC-vs-site-time entry cutoffs.

## Uninstall
Deactivating clears the cron event and lock. Entry meta/notes are kept as an audit trail.

## Releasing
Bump `Version:` and `GFER_VERSION` in `gf-event-reminders.php` (they must match), commit and push to `main`.

GitHub Actions then runs the tests, builds `gf-event-reminders.zip` and publishes a release tagged with the version (e.g. `1.0.2`). Pushes that don't change the version do nothing. You can also run it by hand from the Actions tab (Release → Run workflow).
