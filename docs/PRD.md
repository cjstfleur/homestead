# Homestead — Product Requirements Document

**Version:** 1.0 · **Status:** Proposed for implementation · **Working name:** Homestead

## 1. Product overview

Homestead is an open-source-oriented, self-hostable home management application that helps homeowners plan improvements, compare contractor quotes, track expenses, maintain property assets and preserve a long-term maintenance history. The initial user is the homeowner building the application for real renovation projects. The application must be useful before all modules are complete.

### Goals
- Centralize property records, repairs, renovation projects and contractor estimates.
- Compare quotes on scope, exclusions, estimated total cost and terms, not price alone.
- Track recurring maintenance, last completion and next due dates without losing history.
- Provide QR labels for physical assets that link to mobile-friendly records.
- Keep deployment, operation and development simple; no required paid external services.

### Non-goals
No contractor marketplace, payment processing, AI quote extraction, native mobile apps, drag-and-drop boards, floor-plan editor, accounting system, real-time collaboration or Home Assistant/MCP integrations in the initial release. No custom design system. Managed hosting and public distribution are future decisions.

## 2. Technical and design constraints

- Inspect and preserve the existing starter codebase, authentication, conventions, dependency versions and test tooling. Do not re-scaffold or upgrade dependencies without approval.
- Intended stack: Laravel, Inertia, Vue, TypeScript where already configured, Tailwind and Shadcn-Vue. Use the existing database configuration; support SQLite/PostgreSQL where practical. Do not introduce Redis, a separate frontend or additional services without demonstrated need.
- Deploy via Docker/Coolify with persistent database and file storage. Document environment variables, migrations, scheduler, backup and restore procedures.
- Use stock Shadcn-Vue components and existing theme tokens. Monochrome black/white/neutral styling, light and dark modes if supported by the starter. Lucide icons. No bespoke UI primitives, custom charts, gradients or decorative illustrations. Feature-specific composition of existing components is allowed. Prefer standard tables, cards, tabs, sheets, dialogs, forms, badges, sidebar and Sonner.
- Vendor the official Shadcn-Vue Tabs when implementing project detail and the official Table when implementing quote comparison. Use the existing `components.json` New York style, neutral base color and UI path. Any dependency change requires separate approval.
- Responsive desktop and mobile layouts; accessible labels, keyboard navigation, focus management, empty/loading/error states and clear validation. Status must be understandable without color.
- All prices use integer minor units and an explicit currency (default USD). Dates use property-local calendar dates where time of day is irrelevant; timestamps are stored consistently in UTC. No floating-point currency calculations.

## 3. Users and permissions

The initial user is a homeowner managing one or more properties. Public registration is closed by default in a personal deployment. The operator provisions the first account with an interactive Artisan command.

- Any user can create a property. Property creation and the creator’s owner membership take effect in one transaction.
- Owners and members can manage property records. Only owners can manage property settings and membership, including promoting an existing member to owner.
- Every property, including an archived property, must retain at least one owner. Block removal, demotion or account deletion if it would leave any property without an owner. When another owner remains, deleting an account removes that user’s membership and preserves the property and its records.
- Enforce membership on every request through server-side policies and scoped queries. Once a member is removed, their next request to read or write a property record or download an attachment must be denied, even from an already-open page or a direct URL.

Invitations and advanced roles may be deferred. QR codes do not bypass authentication. No contractor portal in MVP.

## 4. Information architecture

Property switcher; Workspace: Overview, Tasks, Projects, Maintenance; Property: Rooms, Assets, Contractors, Expenses, Documents; Settings. Only expose implemented modules. Quotes live inside projects, with a global quotes view optional later. Use breadcrumb navigation and consistent create/edit sheets or dedicated pages for complex forms. Tables support search, filters, sorting and pagination. Mobile tables may scroll horizontally or use stock card compositions.

## 5. Release plan and requirements

### P0 — First usable release: renovation planning and quotes

**P0.1 Properties and rooms**
- Create/edit/archive properties with name, optional address, timezone and currency. Switch active property and persist preference.
- Default new properties to USD. New quotes inherit the property currency and store the currency explicitly on each revision. Changing the property default affects only new records.
- Create/edit/archive rooms or areas (including exterior and whole-property work). Room association is optional for projects/tasks.
- Prevent cross-property associations and preserve historical references when archiving.
- Acceptance: two properties can have independent records; switching never leaks data; archived rooms remain visible on historical records.

**P0.2 Projects**
- Create projects with title, description/scope, property, optional room, priority, target budget, target start/end dates and notes.
- Statuses: Planning, Gathering quotes, Approved, Scheduled, In progress, Completed, On hold, Cancelled. Allow deliberate manual transitions; no forced contractor requirement for DIY projects.
- Detail tabs: Overview, Tasks, Quotes, Documents; Expenses when implemented. Display task progress as completed tasks / total non-cancelled tasks; no tasks means no calculated progress.
- Show target budget, quote count, commitments per currency and actual spend when available. For each work package, count only the quoted total of its currently accepted revision. Quote acceptance never records a payment.
- Acceptance: a homeowner can create a bathroom project, add scope and tasks, request quotes and complete or archive the project without losing its records.

**P0.3 Tasks**
- One-off tasks may belong to a project or stand alone; optional room, description, due date, assignee and priority (low/medium/high).
- Statuses: To do, In progress, Completed, Cancelled. Store completion timestamp; reopening clears current completion timestamp and records the change if activity logging is available.
- List filters: status, project, room, priority and due date. Project task lists reuse the same underlying records.
- Acceptance: completing a task updates project progress; standalone tasks do not require a project; overdue is derived from due date and open status.

**P0.4 Contractors**
- Property-scoped directory: business name, contact person, phone, email, website, trade, notes, optional personal rating, license/insurance details and verification dates.
- Attach license/insurance documents; verification is a homeowner-entered record, not an automated certification.
- Show related quotes and projects. Archive rather than delete contractors with history.
- Acceptance: reuse one contractor across multiple projects within a property without duplicating contact details.

**P0.5 Quotes**
- Create a quote request before a price is received. Fields: project, contractor, title, status, request/received/expiration dates, quoted amount (nullable until received), currency, estimated duration/start, deposit terms, payment terms, warranty, scope, exclusions, notes and attachments.
- Statuses: Requested, Received, Negotiating, Accepted, Declined, Expired, Withdrawn. Expiration warning derived from validity date; do not silently invalidate accepted quotes.
- A quote without a recorded price has no version. Requested applies only to unpriced quotes; Received and Negotiating require a priced version; Declined, Expired and Withdrawn apply to either. Received and Negotiating quotes warn when expired or within 7 days of their validity date, using the property-local date.
- Support optional itemized lines (description, quantity, unit cost, line amount). Explicit quoted total is authoritative; warn when line totals differ rather than silently overwrite it. Quantities allow up to 3 decimal places. An entered line amount wins; a blank one is quantity × unit cost, calculated without floating point and rounded half up to the currency's minor unit. Lines belong to their version, so a revision records its own lines and earlier lines stay unchanged.
- Preserve revisions as immutable snapshots or separate linked version records; show latest version by default and retain original documents. An accepted version is locked; subsequent changes require a new revision and explicit acceptance.
- A revision appends the next version number to a priced quote and becomes current; earlier versions stay unchanged and open from the quote's version history. A revision starts from the current version, is refused if another version was recorded meanwhile, and cannot be received before the version it revises. Revising does not change the quote status.
- When accepting a priced revision, the homeowner selects an existing work package in the project or names a new one. Distinct packages can each have one current commitment.
- Selecting a package with a current commitment identifies an overlap. Show the current contractor, revision and amount. Require explicit confirmation to replace it with a competing bid or a revised quote. Cancellation keeps the existing commitment. Preserve every acceptance and its timestamp, including after replacement. Repeating an acceptance must not duplicate it or its commitment. Other packages and quotes are unaffected.
- Acceptance: record a verbal estimate without PDF, upload a detailed estimate, revise it, compare versions and accept a specific version with timestamp; historical versions remain accessible.

**P0.6 Quote comparison**
- Select two or more priced quote versions from the same project and currency; compare side by side using stock Table. Requested/unpriced quotes are not eligible.
- Standard rows: quoted amount, duration, availability, warranty, deposit, payment terms, materials, permits, disposal and scope/exclusions. Support project-specific criteria with text or Included/Excluded/Unknown/Not applicable values. Unknown must never be treated as included.
- Allow homeowner-entered estimated additional costs for exclusions, with descriptions. Display quoted amount and adjusted estimate separately. Adjusted estimate = quoted total + entered additional costs; unknown costs remain visibly unresolved. Do not present incomplete estimates as definitive rankings.
- Highlight lowest quoted price and lowest known adjusted estimate neutrally; no automatic contractor recommendation. Show original documents and notes from comparison.
- Acceptance fixture: A $8,450 + $500 permit = $8,950; B $10,200 inclusive = $10,200; C $8,300 + $400 disposal + $500 permit = $9,200. A is lowest adjusted estimate; C is lowest quoted price. Toggling adjustments changes display without changing source quotes. Mixed currencies cannot be compared without explicit conversion (conversion out of scope).

**P0.7 Attachments**
- Upload PDFs, images and approved document formats to projects, quotes and contractors. Store original name, MIME type, size, uploader and storage key. Support download, preview where browser supports it and removal with confirmation.
- Private storage; authorized download routes; validate file types and configurable size limits; random storage keys; never execute uploaded content. Preserve quote revision attachments.
- Approved formats: PDF, JPG/JPEG, PNG, WebP, HEIC, TXT, CSV, DOCX and XLSX, with a configurable 20 MB default maximum (`ATTACHMENTS_MAX_KILOBYTES`). PHP upload limits must be at least as large. Browser preview is limited to PDF, JPEG, PNG and WebP; other formats download.
- Acceptance: unauthorized users cannot access a file even with its URL; files survive deployment and restore; invalid uploads produce clear errors.

**P0.8 Minimal overview and deployment**
- Show open tasks, active projects, outstanding quote requests and recent quotes; link to filtered lists. No custom dashboard charts.
- Provide installation instructions and backup/restore runbook. Deploy and enter real renovation data before expanding scope.

### P1 — Complete core home management

**P1.1 Expenses**
- Record actual payments with date, amount, currency, category, optional project/contractor/asset, receipt and notes. Support refunds as explicit entries. Separate accepted quote commitments from paid expenses; do not automatically convert quotes to expenses.
- Project budget versus actual and property spending summaries. Do not sum different currencies.
- Acceptance: $10,000 budget and $3,250 paid produces $6,750 remaining; accepting a quote does not change actual spend.

**P1.2 Assets and QR labels**
- Track appliances and property systems: name, category, room, manufacturer, model, serial number, purchase/installation dates, warranty expiration, cost, status, manuals, photos and notes. Optional fields support incomplete records.
- Stable opaque UUID for each asset. Generate a real printable QR code for a canonical configured application URL `/a/{uuid}`; provide printable label with name and identifier. QR remains stable after rename or room move. Use an established QR library rather than custom encoding.
- Scan using ordinary phone camera; route through login if required, then return to the asset detail. Mobile detail prioritizes log maintenance, manuals, last/next service and history. No public access by default. Document that the phone must be able to reach the configured hostname (LAN, VPN or secured public deployment). Domain changes may require reprinting labels.
- Retire/replace assets without losing records; replacement is a new asset with new QR identifier.
- Acceptance: printed QR scans correctly, survives rename, denies unauthorized access, and resolves to the correct asset after authentication.

**P1.3 Maintenance engine**
- Maintenance schedules can target a property, room or asset. Fields: title, instructions, recurrence interval/unit, recurrence mode, initial due date, optional estimated cost, active/paused state and notes.
- Support completion-based recurrence (next due = actual completion date + interval) and calendar-based recurrence (next scheduled occurrence after completion, anchored to original schedule). Support days/weeks/months/years; clamp month-end dates consistently. Preserve calendar anchor across short months. Define leap-year behavior in tests.
- Completion creates an append-only service event with performed date, logged timestamp, actor, optional contractor, cost, notes and attachments. Store the due occurrence satisfied. Last completed is derived from service history; next due is recalculated transactionally. Corrections must be auditable, not silent destructive edits.
- Prevent accidental duplicate submissions with idempotency or transaction/unique occurrence safeguards. Historical backfill must not incorrectly advance current schedules. Paused schedules retain history and do not generate due alerts.
- Due states: overdue, due today, upcoming, scheduled, paused. Default upcoming window 30 days (configurable later). No fabricated last completion date for never-serviced assets.
- Acceptance: completion-based three-month service completed Dec 10 is next due Mar 10; calendar-based annual Nov 1 service completed Nov 20 is next due Nov 1 of following year; month-end and leap-year tests pass; multiple completions preserve history; duplicate submission creates one event.

**P1.4 Expanded overview**
- Add upcoming/overdue maintenance, active projects, expenses and asset warranty expirations. Provide maintenance Schedule and History views with filters. Asset detail shows associated maintenance and service history.

### P2 — Convenience

In-app reminders and optional email via configured SMTP; scheduler-driven, deduplicated delivery; calendar view and optional authenticated ICS feed; maintenance templates; quote follow-up reminders; contractor reuse across properties if needed; change orders and payment milestones; bulk QR label printing. Prioritize from real usage.

### P3 — Integrations and distribution

REST API, scoped MCP access, Home Assistant integration, import/export tooling beyond backups, managed hosting evaluation and public release readiness. No external AI provider dependency required.

## 6. Conceptual data model

Names are proposed; adapt to starter conventions. Use foreign keys, indexes, explicit ownership and appropriate uniqueness constraints.

| Entity | Key relationships / fields |
|---|---|
| users | Existing authentication identity |
| properties | Name, timezone, default currency, archived_at. Owners are identified by property membership. |
| property_user | Property, user, role; unique pair |
| rooms | Property, name, archived_at |
| projects | Property, optional room, status, budget, scope, dates |
| tasks | Property, optional project/room/assignee, status, priority, due/completed dates |
| contractors | Property, contact/trade/verification fields, archived_at |
| quotes | Project, contractor, status, request date, current revision reference |
| work packages | Project, homeowner-selected name, at most one currently accepted quote version |
| quote acceptances | Work package, specific quote version, acceptance timestamp. Retain prior acceptances after replacement. |
| quote_versions | Quote, version number, amount, currency, terms, scope, dates, accepted_at |
| quote_items | Quote version, description, quantity, unit price, amount |
| comparison_criteria | Project, label, type, display order |
| comparison_values | Criterion, quote version, value; unique pair |
| quote_adjustments | Quote version, description, estimated additional amount |
| attachments | Property, attachable type/id, storage metadata, uploader |
| expenses | Property, optional project/asset/contractor, amount, currency, date |
| assets | Property, optional room, UUID, appliance/system metadata, lifecycle status |
| maintenance_schedules | Property, optional room/asset, recurrence rule, anchor, next due, status |
| maintenance_events | Schedule, occurrence, performed date, actor, cost, notes |

Use polymorphic attachments only with an explicit allowed type map and property authorization. Enforce that related entities share property scope. Prefer archive/restrict deletion for records with historical dependencies. Avoid speculative generic entity frameworks. Add indexes for property/status/due-date filters and unique version/UUID constraints. Activity/audit records may be added where needed for revisions, acceptance and maintenance corrections.

## 7. Security and operational requirements

- Server-side authorization for every read/write, including direct IDs, exports, comparison selection and downloads. Test cross-property access and membership changes.
- CSRF protection, server-side validation, safe mass assignment, escaped user content, rate limits on authentication and upload endpoints. No secrets in source control or logs.
- Private attachments and database backups; HTTPS for public access. Configure secure sessions and deployment secrets. Avoid exposing serial numbers or home addresses publicly.
- Persistent volumes, health check, production error handling and migration strategy. Document backup of both database and files, and verify restoration on a clean instance before relying on real records.
- Use pagination and eager loading; avoid N+1 queries. No unnecessary background infrastructure; scheduler jobs must be safe to rerun.

## 8. Testing and definition of done

Each Orbit task must include scoped acceptance criteria and relevant automated tests using the starter's existing framework. Cover happy paths, validation, authorization and boundary cases. Feature tests should exercise real persistence and policy enforcement. UI checks should cover desktop/mobile, keyboard access, light/dark theme where available and empty/error states.

A feature is done when migrations, implementation, validation, authorization, tests and necessary documentation are complete; lint/type checks and relevant tests pass; no unrelated changes or new dependencies are introduced without justification. Report any untested behavior, blockers and deviations. Never claim a test was run if it was not.

## 9. Suggested Orbit implementation sequence

1. Audit starter and document existing conventions; confirm property scoping, deployment and test baseline.
2. Implement property membership, property switcher and room CRUD.
3. Implement project and task CRUD, status/progress and filtered lists.
4. Implement contractor directory and private attachments.
5. Implement quote requests, quote versions, itemization and acceptance workflow.
6. Implement comparison criteria, adjustments and side-by-side comparison; test fixture calculations.
7. Implement minimal overview, deploy P0 and verify backup/restore; enter real projects.
8. Implement expenses and budget summaries.
9. Implement asset inventory, stable QR routes and printable labels.
10. Implement recurrence engine, service events and mobile maintenance logging.
11. Expand overview and maintenance history; validate P1 with real property data.

Use small independently reviewable tasks. Each task should state dependencies, in-scope/out-of-scope work, acceptance criteria and tests. Agents must read this PRD and repository instructions before implementation, preserve existing conventions, and flag conflicting requirements instead of inventing new product scope. Do not build future modules preemptively. Update this PRD when product decisions change.

## 10. Release acceptance and success measures

P0 is ready when a homeowner can create a property and project, record tasks, request/receive/revise quotes, attach originals, compare at least three estimates, accept a quote and retrieve all records after backup restoration. P1 is ready when the homeowner can additionally track actual costs, register assets, scan QR labels, log service and reliably see last/next maintenance dates and history.

Measure practical usefulness through real projects entered, quotes compared, maintenance events logged and reduction in scattered documents. No analytics or telemetry service required.

## 11. Decisions to confirm

- Homestead is a working name; trademark/domain availability has not been checked.
- Public open-source license is undecided. Independently implement functionality; do not copy HouseCairn code or assets without reviewing applicable licensing obligations.
- Exact framework versions, database, authentication and deployment configuration depend on the existing starter, which has not been inspected.
- The P0 ownership, currency, quote acceptance and stock component decisions are approved in §§2–3 and P0.1–P0.6. [Decision record in issue #2](https://github.com/cjstfleur/homestead/issues/2)
- The proposed 30-day upcoming maintenance window remains a P1 decision.
- P0 intentionally prioritizes immediate renovation/quote needs; recurring maintenance and QR assets are core P1 requirements, not abandoned features.
