# "No version yet" choice in the Versions filter (short design)

Date: 2026-12-02. Approved by the developer in chat the same day.

## Why
Since cleanup step 2c (Nov 16) every new save is a draft proposal with no version number until OLOI approves it.
The catalog shows these as "On approval" in the Version column. There is no way to list only them.

## Goal
A choice in the catalog's **Versions** dropdown that lists only the curricula whose Version column says "On approval".

Non-goals: no new approval status; the Status dropdown is unchanged; the default Versions choice stays
"Latest per effective year".

## Approaches
1. **A choice in the Versions dropdown** (picked by the developer). "On approval" is about the version, not the status,
   and a proposal can be Draft, For Approval, For Revision or Waiting for CHED.
2. A pseudo-status in the Status dropdown. Rejected: it could not be combined with a real status, because that
   dropdown takes one choice.
3. A separate checkbox. Rejected: a fourth filter control for something the Versions dropdown already covers.

## Design
- Value `proposals`, label **"No version yet (on approval)"**.
- Matches curricula with `is_proposal` true, whatever their status. Combines with the Status filter.
- Applies on the Curricula and Subjects tabs (they share the dropdown).
- Shown only to users who see the non-Approved statuses in the Status dropdown (`curricula.view-all`,
  `curricula.view-assigned` or `curricula.revise-approved`). Others never see proposals.
- Footer note under the curricula table: "Curricula without a version yet; each gets one when OLOI approves it."

## Builder's calls
- Subject lines get `is_proposal` in `CatalogExplorer::decorateSubjects()`, like `is_active`.
- `CatalogQueryValidator` accepts `proposals`. A user without the permissions who types it into the URL just sees
  an empty list, because `AccessScope` already hides proposals from them.
