# System Planning & Flow

## Foundation / General Principles

- Make it as simple as possible.
- Know the problem first before writing any code.
- For substantial features, document conditions, sequence, and approach before coding. Small fixes need a concise approach and affected documentation updates, not a separate planning document.
- User-friendly — design for the least technical user (idiot proof).

## Planning Reminders

- List all possible considerations and factors before starting (incidents, edge cases, tools, roles).
- Define who can do what before building any feature.
- Identify what needs to be logged, notified, and validated upfront.
- Sketch the system flow: login → dashboard → action → audit log → notification.

## New Feature Planning Template

Before building any feature, answer these:

1. Who can access this feature? (roles)
2. What are the conditions to use it? (prerequisites)
3. What does it create/update/delete in the DB?
4. What needs to be validated?
5. What needs to be logged?
6. Who gets notified?
7. What happens on failure?
8. What does the user see on success?

---

## Feature Planning Options (Use When Required)

- Index — default landing page
- Search
- Filter / Sort
- Pagination
- Auto-refresh (AJAX / Livewire / polling)
- Session checks — always verify who is logged in
- Logged-in user identifier visible in UI
- Notifications (in-app + email)
- Appropriate action feedback; use the decision table in `05-frontend-ui-guidelines.md`.
- Confirm destructive or consequential actions; see `19-Form_Submission_Standards.md`.
- Bulk import / upload to avoid manual data entry

---

## Backend Logs & Audit Records

- Do not log every response, UI click, successful read, or ordinary validation failure. Choose logging independently of whether the user sees a toast or alert.
- **Diagnostic logs** explain operational problems. Report unexpected exceptions and failed dependencies once, using the framework exception handler or the responsible catch boundary. Use `error` for failed operations, `warning` for recoverable degradation or suspicious conditions, `info` for meaningful operational milestones, and `debug` for targeted diagnostics.
- **Audit records** track accountable events: login/logout, failed authentication, and meaningful create/update/delete/archive or approval/permission changes. Record actor (if known), action, target, time, outcome, and safe request context using the existing audit mechanism. Do not create success audit entries for rolled-back changes; distinguish failed attempts from completed actions.
- Routine validation, expected missing records, and ordinary authorization denials generally need no diagnostic error entry. Security-relevant attempts may require security/audit records; aggregate or rate-limit repetitive events where appropriate.
- Include useful safe context such as operation, record ID, and correlation ID. Never dump full requests, secrets, tokens, or sensitive personal data; follow `06-security-guide.md`.
- A diagnostic entry and an audit record may both be justified because they answer different questions. Avoid duplicate exception reports across controllers, services, and framework handlers.
- Background jobs and APIs need appropriate status/results and logging, not UI toasts. Alert operators only for actionable operational conditions through the configured monitoring policy; do not send an alert for every log entry.

---

## Standard Web App Flow

```
User visits site
  └── Public pages (no auth required)
  └── Protected pages → redirect to login if not authenticated

Login
  └── Validate credentials
  └── Check account status (active / pending / disabled / rejected)
  └── Start session
  └── Redirect to dashboard
  └── Audit log: login recorded

Dashboard
  └── Show summary / stats relevant to user role
  └── Show notifications

CRUD Action (Create / Update / Delete / Archive)
  └── User fills form
  └── Confirmation when required → user confirms
  └── Client-side validation (immediate feedback)
  └── Server-side validation (always)
  └── DB transaction begins
      └── Perform DB operation(s)
      └── Commit on success / Rollback on failure
  └── Audit log recorded
  └── Notification sent (if applicable)
  └── Email sent (if applicable)
  └── Appropriate feedback shown (toast, inline errors, or persistent alert)
  └── UI updated (redirect or refresh)

Logout
  └── Confirmation modal
  └── Session destroyed
  └── Audit log: logout recorded
  └── Redirect to login
```

---

## Multi-Stage Approval Workflow Pattern

Use this shape for any feature where a record must pass through sequential reviewers before final approval (e.g. submission → peer review → supervisor review → final sign-off):

```
Record submitted
  └── Status: pending_review (stage 1)
  └── Assigned reviewer(s) for stage 1 notified

Each stage
  └── Reviewer views record + any prior stage recommendations
  └── Reviewer records: decision (approve / reject / request changes), timestamp, optional notes
  └── Audit log recorded
  └── On approve → advance to next stage, notify next reviewer(s)
  └── On reject / request changes → return to submitter, notify submitter, status reset accordingly
  └── On final stage approve → status: approved, notify submitter

Design notes
  └── Store each stage's decision as its own row (reviewer, role, timestamp, recommendation) — never overwrite a prior stage's decision
  └── Track current stage explicitly on the record (don't infer it from decision rows alone)
  └── Checklist-style review criteria, if any, are their own table keyed to the review stage
```

---

## Role-Based Access Flow

```
Request comes in
  └── Auth middleware → is user logged in?
      └── No → redirect to login
      └── Yes → role middleware → does user have required role?
          └── No → 403 Forbidden
          └── Yes → authorize record/action scope → proceed if allowed
```

---

## File Upload Flow

```
User selects file
  └── Client-side: check type and size before upload
  └── Server-side validation:
      └── Allowed MIME types
      └── Max file size
      └── Malicious content check
  └── Rename file (uuid or timestamp prefix)
  └── Store in correct storage directory
  └── Save path to database
  └── Return success + file URL
```

---

## Notification Flow

```
Action occurs (e.g., task assigned, status updated)
  └── Event fired
  └── Listener handles event
      └── Create in-app notification record
      └── Send email notification (queued)
  └── User sees notification badge
  └── User clicks → redirected to relevant page
```

---

## Standard API Request Flow

```
Client sends request
  └── Auth check (Sanctum / session)
  └── Request validation (Form Request)
  └── Controller calls Service
      └── Service performs business logic
      └── DB transaction if multi-table
  └── Return standard JSON response:
      {
        "success": true/false,
        "message": "...",
        "data": {...} or null,
        "errors": {...} or null
      }
```

(Full JSON response spec in `07-api-standards.md`.)
