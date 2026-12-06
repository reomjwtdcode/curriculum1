# Usable after OLOI and CHED approval (short design)

Date: December 6, 2026. Approved in conversation the same day.

## Intent
The user's rule (Dec 6): "a curricula can be used once it is approved by OLOI and by CHED". CAIS treats a curriculum
as usable when its `curriculum_versions.status` is `1` (Oct 12 rule: the newest usable one per program is the current
one). Until now no code ever set `1`, so nothing approved could be used or pulled as current.

## Goals
- The moment OLOI records **"Approved by OLOI, and Approved by CHED"** (status `approved`), the curriculum's
  `curriculum_versions` row gets `status = 1`, in the same database transaction as the approval.
- **Earlier approved versions stay usable** (user, Dec 6: "they must remain usable for the students already on it").
  Approving a new version does not touch any other version's status.
- Both kinds of record follow the rule: proposals (written into CAIS at final approval) and older publications
  (already in CAIS; approval only stamped `approved_date` before).
- The curricula already approved in the local database are switched on once.

## Non-goals
- "Approved by OLOI, waiting for CHED" stays not usable (no change).
- Reset to Draft and Delete already set `status = 0`; unchanged.
- CAIS still chooses the current curriculum per program, not per major. Programs whose majors share one course ID
  (BSBA, BSEd, BTLEd, Biology, Mathematics) need a separate change.
- The BOR Resolution No. is not a condition. An older note (docs/curriculum-module.md, "activation requires BOTH OLOI
  approval AND complete BOR/CHED requirements") predates the CHED approval stage; the user's Dec 6 rule supersedes it.

## Approaches
1. **Set the status in `ApprovalService::transition()` when the next status is approved** (picked). It is the one
   place both final-approval paths meet, it already runs in a transaction and already updates `tbl_curriculum`.
2. Set it inside `Publisher::publish()`. Rejected: older publications never go through `publish()` on approval, and
   `publish()` is documented and tested as writing an inactive curriculum (it is also the idempotent retry path).
3. Work it out when reading (status `approved` = usable). Rejected: CAIS reads the `status` column itself.

## Design
- `ApprovalService::transition()`: on `approved`, after the proposal is published (`publish()` returns the CAIS
  curriculum ID) or after the older publication's `approved_date` is stamped, run
  `CurriculumVersion::where('curriculum_id', $id)->update(['status' => 1])`. Replace the comment "Approval does not set
  the effective/active status. That policy is unconfirmed." with the rule.
- Tests (written first): final approval of a proposal sets 1; approval of an older publication sets 1; OLOI approval
  waiting for CHED leaves 0; approving V2 leaves V1 at 1; reset to Draft returns 0. Two existing assertions in
  `CurriculumPublicationTest` that expect 0 after final approval change to 1. `Publisher::publish()` itself still
  writes 0 (its test stays).
- One-off local script (not a migration): set `status = 1` for every not-removed publication whose status is
  `approved`. The test server has no curricula, so nothing to switch on there.
- Docs: MD/28 (approval stages), MD/Codebase_Explained.md ("Active"), docs/curriculum-module.md (dated note
  superseding the "approval does not activate" lines), docs/curriculum-erd.md if it states approval leaves 0.

## Left to the builder
Exact test names and where the status line sits in the transaction.
