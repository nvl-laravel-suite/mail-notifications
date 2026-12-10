# Upgrading NVL Mail Notifications

## Major 8

Major 8 targets PHP 8.4 and Laravel 13, removes the retired `nvl/ownership` integration, and retains the native managed delivery and tracking contracts introduced in 7.x. Upgrade required NVL peers together to `^8.0`.

## Current 7.x alpha: delivery engine and native contracts

Light requires PHP 8.4 and Laravel 13. Replace retired package Actions, transport DTOs, HTTP endpoints and generated frontend types with host-owned adapters around the native services documented in [README.md](README.md). Models remain ordinary Eloquent models; domain operations retain their documented policies, validation, locks and lifecycle guarantees. Pass explicit admitted actors and configure optional integrations deliberately.

Upgrade the selected family together. Preserve stored identities, migration ownership, source connections, queue state and operation recovery journals. Review and apply the relevant storage/adoption procedure before accepting writes; installing new code alone does not migrate existing data.

## Current schema and capability decision

| Situation | Required approach |
| --- | --- |
| Fresh embedded delivery install | Configure canonical storage and native Media/policies; choose one migration owner and apply the single initial alpha schema |
| Existing host tables or an older released tracker | Review schema/data adoption explicitly; the new initial migration rejects existing package tables and is not an automatic upgrader |
| Namespace-only source update on a compatible schema | Keep data, applied migrations and serialized jobs; update imports, Composer metadata/config caches and restart workers |
| Remote consuming application | Use `nvl/mail-notification-bridge`; do not install this engine or copy its database/provider credentials |

For a delivery-only host enable `managed.enabled`, disable ordinary `tracking.enabled` and the older `scheduling.enabled`, and keep the prepared `send_at` workflow. Runtime disabling does not uninstall schema or erase history. The current mail migration’s rollback drops mail tables and data; historical retained-table rollback advice below applies to the named old releases only. A Laravel batch rollback can also execute other packages’ migration downs.

Use [architecture](docs/architecture.md), [delivery](docs/delivery.md), [database](docs/database.md) and [operations](docs/operations.md) as the current setup/behavior source. The final [namespace section](#conventional-delivery-namespaces) records current aliases and stable Media uploader identities. Preserve the existing HTTP/native contracts and already accepted bodies/attachments when moving an application onto the package; the package installs no HTTP routes or template catalogue.

## Corrections after 7.0.2

No schema or data change is required. Review these where they touch host code:

- Remove `managed.authentication.requests_per_minute` from a published configuration, and stop assigning `rate_limit_per_minute` or `authentication_mode` on `ClientMailSettings`. Nothing enforced them; the columns remain unused. Models in strict mode reject the removed attributes on mass assignment.
- `failed_at` on a tracked notification now means a delivery failure (`bounced`, `rejected`, `failed`). Read `status` and `status_changed_at` for complaints and unsubscribes.
- A tracked notification keeps the most severe status reported for any recipient, so `delivered`, `opened` or `clicked` can still become `bounced`, and `unsubscribed` or `complained` can still become a more severe outcome.
- A scheduled-message factory that must fail permanently should throw from `validate()`. An exception from `make()` is retried until `max_attempts`.
- Persist provider receipts with the default `pending` status; reconciliation reads `pending`, `unmatched` and `failed` only.

## Corrections after 7.2.0

No schema change is required. With `app.timezone` set to `UTC` no data change is required either.

Every managed delivery table now stores its timestamps in UTC, matching the tracking and scheduling tables (`notifications`, `events`, `scheduled_messages`), which already did. Earlier releases wrote the delivery tables' timestamps in the application timezone, except `email_messages.send_at`, which was already written in UTC. With a non-UTC `app.timezone`, convert existing rows once before resuming delivery:

1. Pause delivery (`NVL_MAIL_NOTIFICATIONS_DELIVERY_ENABLED=false`) and stop the workers and scheduler.
2. Back up the delivery tables.
3. Convert every `timestamp` column of every delivery table (use the configured physical table names) from the old application timezone to UTC, leaving `email_messages.send_at` unchanged. For example, on PostgreSQL with `Europe/Sofia`: `UPDATE email_events SET occurred_at = (occurred_at AT TIME ZONE 'Europe/Sofia') AT TIME ZONE 'UTC', created_at = (created_at AT TIME ZONE 'Europe/Sofia') AT TIME ZONE 'UTC';`. On SQLite, recompute the values in PHP. Values written during a repeated DST fallback hour are ambiguous; review those rows by hand.
4. Deploy the new release, then resume delivery.

Raw SQL or reports that read the delivery tables must now treat their values as UTC. A zone-less string assigned to a delivery model's date attribute is now read as UTC rather than in the application timezone; pass a date object or an offset string.

The idempotency fingerprint normalizes `send_at` to its UTC instant. A retry that spans the upgrade with a string `send_at` under an already-used key may report a conflict; resubmit with a new key.

`ScheduleMailData` and the factory registry reject payload versions above 32767, which PostgreSQL could never store. History and scheduled-mail pagination rejects a page whose offset overflows a 64-bit integer.

## Historical upgrade notes

The following sections describe pre-Light releases and their old APIs, compatibility windows and commands. They remain useful for understanding existing installations, but are not Light setup instructions. The old Tenancy bridge, DTO/Action contracts, package HTTP and type generation are retired in Light.

## 6.0.1 consolidation patch

When Ownership is installed, this package requires version 6.0.1 or later. Ownership remains optional. Update the installed NVL dependency closure together so Composer can select compatible patches.

This patch introduces no schema migration or data conversion. Keep existing model subclasses, ownership declarations, adoption cursors and queued payloads. Existing source transactions, immutable owner checks and legacy exception contracts are retained. Deploy with the normal configuration-cache rebuild and worker restart; a completed adoption does not need to be repeated.

## Major 6 ownership rollout

Capture native owner context for scheduled delivery, tracking and worker execution; preserve producer identity and scoped host configuration.

Upgrade the selected NVL dependency closure together to `^6.0`. Ordinary unowned hosts retain the default unscoped declarations and need no ownership context. For isolation, use the installed Ownership README and UPGRADING guide, exact configured subclasses and reviewed adoption before accepting traffic. Disabling or removing Ownership is not rollback; Core retains durable denial guards. Keep existing tenant IDs and migration history. The explicit Tenancy bridge remains deprecated through major 6; its retirement is a separate reviewed migration no earlier than major 7.


## Consumer contracts, committed events and runtime policy (5.x)

Prefer focused public interfaces in constructor injection; native implementations remain container defaults and host prebindings win. Returned models are documented identity/data handles: use package contracts for reads/writes and capability-specific batch readers instead of direct package queries. Enable the shipped Core PHPStan include in your host; do not invoke the suite workbench static audit command in a consumer.

Events now carry immutable schemaVersion=1 and scalar/DTO snapshots. Replace model-bearing event fields with the IDs listed in [events](docs/events.md); load only through an authorized public reader when needed. Only six declared legacy `*Event` names are retained as PHP aliases for major 5, removal no earlier than major 6. Migrate exact imports/listeners/fakes to canonical names, replace suffix wildcard patterns explicitly, drain old queued payloads, rebuild event caches and restart workers. Framework Verified/PasswordReset remain native classes. Source-connection callbacks are process-local after-commit publication, not a durable outbox or exactly-once delivery.

Package failures have a marker and optional response metadata. Opt into Core's JSON renderer deliberately; preserve existing host handlers and request-locale selection. Missing required host adapters produce `binding_required`/500; genuine configured authorization denial retains native handling. See the README error table and required-bindings section where applicable.

Factories ship in runtime package mappings for host tests. Ordinary make may persist parents; withoutParents()->make creates detached fixtures. Supply persisted native owners/parents and active tenants explicitly, retain source revisions, and never treat a factory row as a real storage/provider/workflow effect. Core's optional installer publishes common config without enabling features; strict Doctor and explicit deployment cache/worker steps belong in the host release process. The PHP 8.4/Laravel 13 local Dagger release gate and fresh public Composer installation passed for 5.0.0. Additional compatibility legs need separate evidence; hosts must verify their own adoption.


## Tenant adoption

Install the mail ownership expansion and map notification and scheduled roots
explicitly; provider events derive from their notification. Drain old workers
before activation. Configure the bounded active-tenant worklist for scheduler,
recovery, anonymization, and retention commands. Provider IDs stay global.

## Canonical configuration namespace

Package webhook and MailerSend readiness reads only:

- `config('nvl-mail-notifications.webhooks.enabled')`;
- `config('nvl-mail-notifications.providers.mailersend.signing_secret')`;
- `config('nvl-mail-notifications.providers.mailersend.management.enabled')`.

Never place these values under the predecessor `mailnotifications.*` namespace.
A host may retain that older namespace for unrelated reminder settings, but it
does not configure this package and strict readiness will not inspect it.

## Upgrading to 1.0

Version 1.0 introduces the standalone provider-neutral package.

1. Install the package and run its migrations in an isolated environment.
2. Keep existing application Mailables, translations, and mail views in the
   host.
3. Implement the package tracking contract and concern only on messages that
   should be tracked.
4. Configure excluded mailers before enabling tracking in production.
5. Register stable notifiable aliases instead of persisting model class names.
6. Add provider adapters separately and verify signed webhook normalization.
7. Run `php artisan nvl:mail-notifications:doctor --strict --format=json`.
8. Move schema ownership only after the host confirms there is one migration
   owner.
9. Dispatch fail-closed tracked mail after the host transaction commits, or use
   an independent tracking connection.
10. Move custom `Mailer` contract decorators to the Symfony transport layer
    when they need tracking. Otherwise exclude that mailer or choose
    `fail_open`; `fail_closed` now rejects tracked delivery before a hidden
    transport is invoked.
11. Merge the new `retention` configuration into published configuration,
    preview candidates with `nvl:mail-notifications:prune --dry-run`, and let
    the host choose whether and when to schedule real pruning.
12. Install the current creator migrations, which already include queue
    identity, status invariants, `redacted_at`, and their exact indexes, before
    enabling tracking or anonymization.
13. Merge the disabled sensitive-storage and anonymization defaults into
    published configuration, then run the strict doctor.
14. Keep the current and previous sensitive-storage keys or protection profiles
    available for as long as protected history must remain readable.
15. Use PostgreSQL or SQLite for enforceable status allowlists. Keep the PostgreSQL
    session timezone UTC.

### Adopting provider submission lead time

`ScheduleMailData` accepts an optional named `availableAt` argument in addition
to `scheduledFor`. Existing calls remain unchanged: omitting it stores
`available_at` equal to `scheduled_for`. Both inputs are normalized to UTC, and
caller-supplied availability later than intended delivery is rejected.

Use `scheduledFor` only for the intended recipient delivery instant. Use an
earlier `availableAt` only when the registered host
`ScheduledMessageFactory` maps `ScheduledMessageData::$scheduledFor` to the
provider's real deferred-delivery `sendAt` or equivalent option. Provider
limits remain host-owned. For example, a legacy MailerSend integration that
submits at most three days early may pass `$scheduledFor->subDays(3)` as
`availableAt`, but the package does not assume or enforce that provider-specific
window.

`ScheduledMailScheduler::reschedule()` now accepts the same optional third
argument. Omitting it deliberately resets submission availability to the new
delivery instant. `replacePending()` replaces both timing values from the new
`ScheduleMailData`. Existing schemas need no new column: this contract gives
the existing `available_at` column its explicit initial-submission meaning,
while retry and recovery logic may still move it later for another attempt.

### Adopting database retention

Tracked-notification pruning is configured through
`retention.notifications`, `retention.batch_size`, and `retention.limit`.
Eligibility uses the lifecycle `status_changed_at` timestamp, falling back to
`created_at` only for legacy rows where it is null. Provider events owned by a
selected notification are removed in the same transaction.

Fresh package migrations include `(status, status_changed_at)` for the normal
notification retention path while retaining `(status, created_at)` for legacy
rows. Host-owned schemas must include equivalent indexes. Recreate any earlier
unpublished development snapshot from the current creators; the package doctor
reports either missing lookup.

Scheduled-message pruning is independent and defaults to disabled. Enable
`retention.scheduled_messages.enabled` only in hosts that installed the
scheduled-mail schema. When enabled, configure only `sent`, `failed`, and
`cancelled`; pending and processing rows cannot be pruned. Their age is based
on the matching terminal timestamp, with `updated_at` used only when that
legacy timestamp is null. Add status-prefixed indexes for `sent_at`,
`failed_at`, `cancelled_at`, and the `updated_at` fallback when the host owns an
existing scheduled-mail table.

The package never schedules pruning automatically. Validate a deployment and
preview its bounded candidates before adding the command to the host scheduler:

```bash
php artisan nvl:mail-notifications:doctor --strict --format=json
php artisan nvl:mail-notifications:prune --dry-run
```

### Alpha schema

This unreleased alpha has one initial schema migration, `2026_11_02_000000_nvl_mail_notifications_create_schema`. It creates tracking, scheduling and managed delivery tables together with Media links, nullable ownership columns, privacy markers, exact indexes and status invariants. There are no old compatibility or corrective migrations to replay.

Use fresh package tables. Configure the package connection and table mappings before migration. Set `migrations.enabled=false` only when a reviewed host-owned copy creates the complete schema. `managed.enabled` controls runtime behavior without changing schema shape. Rollback drops mail-owned tables and data; recreate only disposable alpha databases or follow an explicitly reviewed backup/restore procedure. Native Media schema and physical files belong to `nvl/media`.

PostgreSQL uses named status checks. SQLite uses paired INSERT/UPDATE triggers. Unsupported database enforcement is refused before schema mutation.

### Adopting sensitive storage and anonymization

Protected sensitive-array storage is disabled by default. A safe rollout is:

1. Install the complete current creator schema, or its host-owned exact
   equivalent, while protection remains disabled. Legacy plaintext arrays
   continue to read normally.
2. Configure a `SensitiveDataTransformer`; the packaged
   `LaravelEncrypterSensitiveDataTransformer` uses Laravel's current key and
   `APP_PREVIOUS_KEYS`.
3. Run the strict doctor so the transformer performs a protected in-memory
   round trip.
4. Enable `privacy.sensitive_storage.enabled`, rebuild configuration cache, and
   restart every web and queue worker together.

New values are protected after enablement. Version 2 envelopes base64-encode
arbitrary transformer bytes for JSON-safe storage; version 1 envelopes remain
readable. Legacy rows remain plaintext until they are deliberately rewritten
through package lifecycle or scheduler services; the package does not silently
bulk-rewrite history. Database JSON queries cannot inspect protected arrays.
Scalar subject, sender, primary-recipient, notifiable, lifecycle, and
provider-identity columns remain queryable and need database/disk encryption
when the host requires broader at-rest protection.

Do not disable the transformer, remove a previous key, or roll back to code
that does not understand the versioned envelope while protected rows remain.
Marked ciphertext that cannot be restored throws
`UnreadableSensitiveDataException`; it is never returned as plaintext. Restore
the compatible code, transformer, and keys or recover the rows from backup.

History anonymization is independent from encryption and deletion. Keep
`retention.anonymization.enabled` false until its ages, status allowlists,
batch size, and independent data-set limit are reviewed. Preview it explicitly:

```bash
php artisan nvl:mail-notifications:anonymize --dry-run
```

The command preserves row, correlation, queue, provider-message, and
provider-event identities while clearing identifying content and marking each
notification, provider event, or terminal scheduled message with
`redacted_at`. Schedule anonymization before pruning when the application
requires an anonymized intermediate retention window. Pruning does not require
or invoke it automatically.

Acceptance, local failure reconciliation, and exact provider-event retries do
not rehydrate anonymized metadata. Provider events arriving after their parent
notification was anonymized are stored without metadata and with their own
redaction marker, while immutable identity conflicts remain errors.

## Adopting a legacy tracker

Suite 1.0.2 adds a first-party, dry-run-first adoption boundary. Publish the
versioned manifest, replace every placeholder with reviewed source facts, and
record exact counts before changing schema:

```bash
php artisan vendor:publish --tag=nvl-mail-notifications-adoption
php artisan nvl:mail-notifications:adopt nvl-mail-notifications.adoption.json --stage
php artisan nvl:mail-notifications:adopt nvl-mail-notifications.adoption.json --stage --apply
php artisan migrate
php artisan nvl:mail-notifications:adopt nvl-mail-notifications.adoption.json
php artisan nvl:mail-notifications:adopt nvl-mail-notifications.adoption.json --apply
```

`--stage` is the pre-migration phase for incompatible tables occupying package
names. It validates every source/destination pair first, detaches only
manifest-declared host foreign keys, and renames the tables. After package
migrations create the canonical schema, omit `--stage` to validate and import.
Import refuses unknown statuses and notifiable types, unregistered scheduled
factory aliases or payload versions, invalid UUID identities, unreconciled host
references, count drift, target identity collisions, and enabled protected
storage. It creates normalized provider-event milestones, imports only
allowlisted metadata, never copies scheduler claims or locks, and restores
declared host foreign keys after exact reconciliation.

Set `drop_sources` only after the rollback window closes. An applied cutover is
forward-only: stop writers, inspect the report and database state, and continue
with an operator-reviewed forward migration instead of renaming tables back
while package delivery is enabled.

The package migration dated `2026_07_28` is a read-only preflight. Its earlier
timestamp deliberately sorts it before the first-release `2026_07_29` table
creator, so an incompatible configured legacy table stops the migration before
the package can create its companion table. Its rollback is a no-op because it
never owns schema.

The preflight validates portable column types, nullability, declared lengths,
the pending status default, exact privacy-marker definitions, primary and unique
identities, exact status allowlists, provider-event cascade ownership, and
named operational indexes. Matching column names alone are not sufficient.
Even a structurally compatible pre-existing pair is rejected when the exact
package creator migration is not recorded: future package schema evolution
requires one explicit owner and one authoritative migration history. Disable
package migrations and baseline host ownership intentionally, or select fresh
table names.

A fresh target with neither table remains a no-op so the following creator can
run. A notification-only schema is rejected even while the creator is pending:
the preflight cannot prove that the table came from an interrupted package
creation rather than a host-owned schema, and allowing the creator to continue
would create ambiguous single-writer ownership. An event-only schema is also
rejected. If the creator is already recorded but either owned table is missing,
restore the owned schema instead of expecting the recorded creator to run
again.

Choose one schema owner before installing in production:

1. Prefer fresh package-owned tables. Configure
   `NVL_MAIL_NOTIFICATIONS_DB_CONNECTION`, `NVL_MAIL_NOTIFICATIONS_TABLE`, and
   `NVL_MAIL_NOTIFICATIONS_EVENTS_TABLE` with unused names, run the package
   migrations, then import only the safe history described below.
2. If the host must own or adopt legacy tables, set
   `nvl-mail-notifications.migrations.enabled` to `false` and create a host-owned
   migration with the complete package schema, constraints, and indexes. Do not
   point the package at a similarly named legacy table and rely on
   `hasTable()` to adopt it.

For a legacy import, map fields deliberately:

- Map `driver` to `mailer`; keep the provider identity separate in `provider`
  and preserve `provider_message_id`.
- Generate a unique `correlation_id` for each historical attempt and map the
  legacy mail type or template name to a stable `message_category`.
- Map `pending` to `pending`, `sent` to `accepted`, `failed` to `failed`,
  `delivered` to `delivered`, `opened` to `opened`, `clicked` to `clicked`,
  `bounced` to `bounced`, `spam` to `complained`, and `unsubscribed` to
  `unsubscribed`.
- Map `sent_at` to `accepted_at`; preserve `delivered_at` and `failed_at`.
  Set `status_changed_at` and `provider_occurred_at` from the most authoritative
  legacy provider timestamp. Represent opened, clicked, bounced, complaint, and
  unsubscribe history as normalized event rows rather than inventing columns on
  the current-state table.
- Replace persisted fully qualified `notifiable_type` class names with registered,
  stable aliases before importing `notifiable_id`.

Never replay an accepted message to reconstruct history. Import database state
only. Exclude rendered HTML and text bodies, template variables, provider
responses, raw webhook payloads, exception traces, credentials, tokens, and
other sensitive delivery data. Keep only the minimum redacted metadata needed
for support and audit.

### Replacing a legacy MailNotifications module

This is a controlled application migration, not a namespace-only Composer
swap. The package replaces the module's portable write-side infrastructure and
provides privacy-bounded read Actions, while application delivery endpoints,
controllers, and presentation stay in the host or another application-owned
integration layer.

| Legacy module surface | Replacement |
| --- | --- |
| `TrackedMailable` and `TracksMailNotifications` | Package `TrackableMessage` plus `TracksMailDelivery` |
| `forNotifiable()` and `withTrackingMetadata()` | Same fluent intent; package values are one-delivery state and clear after every real send attempt |
| Legacy queued-Mailable `failed()` tracking | Built into `TracksMailDelivery`; a host `failed(?Throwable)` hook must call `recordMailTrackingFailure()` |
| `setLocale()` | Laravel's native Mailable `locale()`; notifiable fallback remains host policy |
| `getMailNotification()` | Use `ShowMailNotificationAction` with explicit read authorization; a sent Mailable does not retain an Eloquent tracking model |
| Module `MailTrackable` and `HandlesNotifications` | Package `MailTrackable` supplies only stable alias/identifier; use package read Actions for bounded delivery statistics and queries, while relations and timelines remain host-owned |
| `ProvidesMailerSendConfig` | Keep or relocate this transport/template contract in the host; the package does not own message content or the MailerSend sending driver |
| `MailNotificationStatusChanged` | `MailDeliveryStatusChanged` carries safe identifiers and enums; use an authorized package read Action when a host projection needs more data |
| `sent` / `spam` status | Map to package `accepted` / `complained`; package also distinguishes `delayed` and `rejected` |
| Register/deregister webhook commands | `nvl:mail-notifications:webhooks:sync` / `webhooks:remove`, with dry-run and explicit force/all safeguards |
| Reflection-based scheduled Mailable construction | Registered `ScheduledMessageFactory` alias plus payload version |
| Scheduled processing command | Package process and stale-claim recovery commands |
| Module status-check query/API | Use package list/show/statistics/suggestion read Actions behind a host `MailNotificationReadAuthorization`; keep controllers and exact provider-status endpoints host-owned when needed |
| Manual status updates or history deletion | Retire direct model mutation; use package lifecycle services and bounded anonymize/prune commands |
| Plain JSON payload/recipient history | Optional package sensitive-array transformer plus a separate bounded anonymization stage |
| Controllers, policies, permissions, translations, admin UI, and activity timeline | Keep host-owned; consume package privacy-bounded read DTOs, route every mutation through package services/contracts, and react to package events |

Every migrated tracked Mailable must implement `trackingContext()`. Preserve
stable categories rather than class names. Existing host models may keep their
module relationships temporarily, but new package writes must use registered
notifiable aliases and there must be only one tracking lifecycle writer.

Package events are deferred against the exact configured storage transaction,
not an unrelated open host connection. Event classes intentionally do not use
Laravel's generic cross-connection dispatch-after-commit marker; regular host
listeners observe committed package state, and a storage rollback emits no
package event. Listeners that opt into Laravel's own after-commit handling add
that separate host policy themselves.

Package Eloquent models are read/query projections for host integrations, not
arbitrary write APIs. Route tracking and webhook lifecycle changes through
`TrackingLifecycle` and `WebhookProcessor`, and scheduled-message changes
through `ScheduledMailScheduler` and the processing/recovery services. Retire
legacy controller or model code that directly updates status or deletes rows:
those writes bypass monotonic transitions, lifecycle timestamps, events,
queue/provider reconciliation, and the audit trail.

Install the complete creator schema before enabling migrated queue workers.
Hosts with package migrations disabled must include the nullable UUID
`queue_reference` column and exact
`mail_notifications_queue_created_index` on
`queue_reference, created_at` in their host-owned baseline. Do not reuse
`correlation_id`: every real send attempt keeps its own identity, while the
queue reference groups terminal callback reconciliation across Laravel's
serialized copies.

The compatibility preflight revalidates the exact creator migration record,
the currently configured notification/event table pair, their complete column
and invariant definitions, cascade ownership, and explicit package index names.
Keep table-name configuration stable. If the host owns differently named or
adopted tables, disable package migrations and reproduce the complete current
schema in application-owned forward migrations.

All package migration `down()` methods are forward-only no-ops. Framework
rollback therefore preserves notification, provider-event, scheduled-message,
queue-reference, status-invariant, and privacy-marker schema, but Laravel
removes their migration-history rows.
After an accidental rollback, restore those exact history records from a
deployment backup after schema verification, or disable package migrations and
take ownership through application forward migrations before the next deploy.
Do not treat rollback as package uninstallation.

Custom `TrackingLifecycle` replacements must implement `queuedFailure()`. The
operation must use the queue reference, no-op when a normal attempt is already
terminal or provider-accepted, never select an unrelated pending attempt by
ordering, and fence fallback creation with the queue reference as both row ID
and correlation ID.

When a scheduled message should create a tracking row, its host factory must
compose the scheduled data deliberately. A typical factory passes a context
like this into its opted-in Mailable:

```php
use Nvl\MailNotifications\ValueObjects\ScheduledMessageData;
use Nvl\MailNotifications\ValueObjects\TrackingContext;

/** @var ScheduledMessageData $message */
$context = new TrackingContext(
    category: 'receipt',
    notifiable: $message->notifiable,
    metadata: array_replace($message->metadata, [
        'scheduled_message_id' => $message->id,
        'scheduled_for' => $message->scheduledFor->toIso8601String(),
    ]),
);
```

The factory also owns Laravel `locale()` selection and, when `availableAt` is
earlier than `scheduledFor`, the provider driver's real deferred-delivery
`sendAt` option. The processor makes persisted TO/CC/BCC authoritative and
will replace recipients declared by the factory or Mailable.

Map legacy `scheduled_emails` rows explicitly:

- Map `template_type`, `template_id`, and safe `email_data` into a registered
  factory alias, positive payload version, and factory-validated payload. Never
  persist a Mailable class name or use reflection to restore one.
- Normalize `recipients` into package `ScheduledRecipients`.
- Map `schedulable_type` to a registered stable notifiable alias and
  `schedulable_id` to its string identifier; do not copy a PHP morph class.
- Keep `scheduled_for` as intended delivery. Set initial `available_at` to the
  same instant for ordinary local delivery, or to a provider-supported earlier
  submission instant when the factory applies the real provider `sendAt`.
- Pending maps to pending. Sent, failed, and cancelled rows may be imported as
  read-only terminal history with their matching timestamps. A processing row
  is ambiguous and must be drained or reconciled before import.
- Preserve attempts and the max-attempt ceiling only in a controlled host
  migration. Never copy `locked_until`, a legacy worker lock, or a package
  `claim_token`; imported pending work starts unclaimed.
- Do not copy raw `failure_reason` text. Omit it or map a bounded safe code.
- The legacy `mail_notification_id` is not a package scheduling foreign key.
  Preserve historical linkage in a host projection if needed; new tracked
  scheduled delivery links through safe `scheduled_message_id` metadata.

Use this cutover order:

1. Deploy package code, fresh package-owned tables, aliases, adapters, and
   factories with package tracking and scheduling still disabled.
2. Prove every legacy template/type through its registered factory, including
   locale, notifiable context, recipient authority, provider send time, and
   payload-version validation.
3. Quiesce legacy tracked sends and the legacy scheduled command. Drain active
   workers and reconcile every processing/expired-lock row against provider
   acceptance before copying data.
4. Import tracking history and only reconciled scheduled rows. Never replay an
   accepted/sent row, and never run both legacy and package schedulers.
5. Mount the host-owned package webhook controller, preview remote webhook
   drift, then switch the provider endpoint without leaving two lifecycle
   writers active.
6. Run the strict doctor, package integration tests, webhook-management dry
   runs, an isolated scheduled-processing smoke test, and row-count/status
   reconciliation before enabling new delivery.
7. Keep the legacy tables read-only through the rollback window. A rollback
   must disable package delivery before re-enabling the legacy writer.

Replace a legacy host MailerSend adapter with the optional built-in
`Nvl\MailNotifications\Adapters\MailerSend\MailerSendAdapter`, or keep a custom
adapter only when it implements the same provider-neutral contracts. The
built-in adapter has no MailerSend SDK dependency, remains unregistered by
default, verifies the exact raw body, extracts provider message identity, and
normalizes v2 activity payloads. It now maps `soft_bounced` to retryable
`delayed`; only hard or generic bounces are terminal `bounced`.

Webhook HTTP endpoints must accept only `POST` JSON requests, preserve the
exact raw body, and return `2xx` for authenticated acknowledgements. Published
configuration now includes allowed JSON content types, bounded MailerSend event
timestamp age/future skew, and a separate unmatched-event policy. The default
retries recent lookup misses for five minutes to recover tracking-row races,
then acknowledges older events from untracked Mailables on the same provider
domain.

Do not port legacy recipient-based webhook correlation. The package resolves a
verified event only by `correlation_id`, or by the exact provider and provider
message identifier when correlation is absent. More than one candidate is
acknowledged as `ambiguous_event` without mutation or retry and emits
`WebhookEventAmbiguous`; normal package uniqueness makes this a broken-schema
or custom-lifecycle alert. Repair the identity source instead of choosing a row
by recipient, subject, category, or timestamp.

Remote MailerSend webhook management is a separate opt-in. Register
`MailerSendRemoteWebhookManager` under `extensions.webhook_managers`, enable its
management configuration, and provide the API token, domain ID, unique name,
deployed HTTPS callback URL, supported activity events, version 2, timeout, and
pagination bounds. Preview and apply explicitly:

```bash
php artisan nvl:mail-notifications:webhooks:sync --provider=mailersend --dry-run
php artisan nvl:mail-notifications:webhooks:sync --provider=mailersend
```

Use `--force` only after reviewing configuration drift. Removal targets only
the unique configured name unless `--all` is explicitly supplied. The package
never calls the API at boot and never prints response bodies or signing
secrets. After creation, retrieve the generated per-webhook signing secret from
MailerSend, set `NVL_MAIL_NOTIFICATIONS_MAILERSEND_SIGNING_SECRET`, reload cached
configuration, and run the strict doctor. The fixed `webhook.test` secret is
only for URL validation.

Build any legacy admin screen from the package's authorized, privacy-bounded
read Actions instead of retaining a second write path. After the import, run:

```bash
php artisan nvl:mail-notifications:doctor --strict --format=json
```

Do not enable tracked delivery until every doctor error is resolved. Keep the
configured storage connection and table names stable through deployment and
forward schema evolution.

If provider acceptance succeeds but its tracking update fails, the emitted
`MailTrackingFailed` includes the resolved `ProviderMessageId` when available.
Queue an idempotent repair of that existing `TrackingAttempt`; never resend the
Mailable to repair local state.

## Shared Doctor integration

The loaded package provider now contributes its existing inspection checks to Core's `nvl:doctor --strict --format=json`. In family 7, register `Nvl\Support\Providers\DoctorServiceProvider` in the host first; it is not auto-discovered. The package command remains available. The shared gate fails errors and, in strict mode, warnings; no data upgrade is required for diagnostics.

## Optional Settings dependency

Settings moves from a runtime requirement to a suggestion. Set `scheduling.delivery_profile` for a deployment-wide configured mailer, or retain `delivery_profile_setting` with the Settings provider loaded for tenant selection. `integrations.settings` is nullable automatic activation; `false` disables and `true` requires Settings. Inject the `Contracts\DeliveryProfileResolver` contract; the provider binds `SettingsDeliveryProfileResolver` when Settings is active and `ConfiguredDeliveryProfileResolver` otherwise.

## Next major: isolated schema identities

This is a breaking schema identity change. Back up storage and migration history, pause writes/workers, install this code with automatic package migrations disabled, and select one owner for migrations (vendor or published).

The `nvl:schema:*` commands ship through the 6.x line only. Family 7 does not register them, so complete this step before upgrading to 7.

```sh
php artisan nvl:doctor --strict --format=json
php artisan nvl:schema:upgrade --package=mail-notifications --claim-legacy --migration-owner=vendor --dry-run --format=json
php artisan nvl:schema:upgrade --package=mail-notifications --claim-legacy --migration-owner=vendor --format=json
```

The command validates released columns and relational keys plus creating migration history, renames owned legacy tables to the effective `tables.*` targets and rewrites exact package migration identities while retaining batches and unrelated host records. It refuses foreign/incomplete shapes and conflicting targets. Explicit old table mappings retain those names; remove them when choosing new defaults. A second run is empty.

Declare each published path and canonical identity explicitly in `nvl-core.migrations.published`; retimestamped history also needs an exact `legacy` mapping. Use `--migration-owner=vendor` after manually archiving declared copies outside loaded paths, or `--migration-owner=published` after manually replacing executable copies with current migration code and disabling vendor loading. The plan verifies ownership and preserves batches; checksums do not automatically claim files. Modified host copies remain host-owned. No migration files or stored morph types are rewritten.

DDL transactions apply per connection. Inspect dry-run warnings for split storage. After a failure, inspect completed steps before resuming. Schema-qualified rename targets require an explicit host schema move first. Re-enable your selected migration owner, run `nvl:schema:preflight` with the same selected paths and connection, then migrate remaining package changes and rerun Doctor before resuming writes. See the suite upgrade guide for shared owner/locale inputs, Core option defaults and one-major deprecation rules.

## Tagged consumer PHP boundary

Use source `@api` workflows, extension contracts, and value types for application integration. Direct use of untagged implementations or `@internal` members is unsupported. This classification keeps existing concrete Action signatures and runtime behavior; it does not authorize package model persistence, ad hoc queries, relation traversal, or generic model serialization. Returned models are identity/result handles with only the explicitly declared in-memory read fields described in the README.

The implementation Actions `AdoptMailNotificationsAction` are explicitly internal. Run `nvl:mail-notifications:adopt` for reviewed legacy adoption; use the supported send and scheduling workflows for application delivery.

`MailNotificationReadData`, `MailNotificationSuggestion`, `MailNotificationEventReadData`, `ScheduledMailDetailData`, and `ScheduledMailListData` model factories, plus `ScheduledMailListData::primaryRecipient`, are internal projectors. Use the authorized administrative `ShowMailNotificationAction`/`ListMailNotificationsAction` and `ShowScheduledMailMessageAction`/`ListScheduledMailMessagesAction` workflows instead of reading recipients, events, or protected scheduling rows yourself.

## Application workflow contracts

The scheduler exposes exactly its four native methods through ScheduledMailSchedulerContract and retains its singleton identity. Existing tracking/sensitive-storage extension defaults now retain host bindings.

The supported workflow injection names are `GetMailNotificationStatisticsContract`, `GetScheduledMailStatisticsContract`, `ListMailNotificationsContract`, `ListMailNotificationsForNotifiableContract`, `ListScheduledMailMessagesContract`, `ShowMailNotificationContract`, `ShowMailNotificationByProviderMessageContract`, `ShowScheduledMailMessageContract`, `SuggestMailNotificationsContract`, `ScheduledMailSchedulerContract`.

Inject these contracts when application workflows need substitution. Native
concrete constructors and operation signatures remain available through major 5;
internal workflow chains are unchanged. Register host implementations before
package discovery or replace the contract before resolving a new host service.
See [operations and verification](README.md#operations-and-verification) for
the current verification guidance.


## Conventional delivery namespaces

Update `Nvl\MailNotifications\Managed\Models\Client` to `Nvl\MailNotifications\Models\Client`, `Managed\Services\ManagedDelivery` to `Services\ManagedDelivery`, and equivalent Enums/Contracts/Jobs/Support imports. Factories and seeders now use `Nvl\MailNotifications\Database` under the conventional `database/` directories. Implementations no longer live in `src/Managed`.

The original names remain Composer autoload aliases and resolve to the same container services. Existing models, enum values, serialized jobs, client/owner IDs, table names, configuration keys, Gate names and HTTP contracts are retained. No data migration is required for this namespace move. Restart long-lived workers after updating code and Composer metadata; do not modify serialized payloads or recreate applied tables. See [architecture](docs/architecture.md) and [operations](docs/operations.md).

The default `Client::getMorphClass()` retains its previous persisted uploader identity so existing native Media rows keep the same owner and authorization checks. Explicit host morph aliases remain authoritative. Namespace cleanup requires no uploader data rewrite.
