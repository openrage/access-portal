# Decision Needed: Step 114 — Audit README already acknowledges PersistedSentinelBoundaryAuditWriter

**Step:** 114
**Halted at:** 2026-05-14 (pre-flight, before any edits)

## Problem

The Step 114 directive's stated premise is that `/v1/adapter/Audit/README.md`
"predates that adapter and does not acknowledge it" — referring to
`PersistedSentinelBoundaryAuditWriter`.

Pre-flight reading of the file on disk
(`/var/www/access-portal-dev/v1/Adapter/Audit/README.md` — note: the path
is `Adapter` with a capital A; the directive consistently writes
`adapter` in lowercase) shows the file already mentions
`PersistedSentinelBoundaryAuditWriter` in three places:

1. **Inventory entry, line 10:** a thin one-liner at the END of the
   inventory list (position 4 of 4), not adjacent to
   `PersistedBoundaryAuditWriter` (which is position 2):

   > `PersistedSentinelBoundaryAuditWriter` — layered audit writer for
   > sentinel-tagged records; delegates to a `SentinelAuditStorage`.

2. **Inside the `SplitBoundaryAuditWriter` entry, line 9:** described
   as the production sentinel sink and as the symmetric REJECT-er of
   tenant-scoped records.

3. **Inside the "Layered persistence pattern" section, line 25:**
   described as the production sentinel-audit destination paired with
   `PersistedBoundaryAuditWriter` via `SplitBoundaryAuditWriter`.

So the adapter IS acknowledged. What's actually true is that the
existing entry (line 10):

- is much **terser** than the other three inventory entries (which run
  3–6 lines each in dense Markdown);
- is positioned at the **end** of the inventory, not **adjacent** to
  `PersistedBoundaryAuditWriter`;
- mentions only `SentinelAuditStorage`, not the concrete
  `PostgresSentinelAuditStorage` substrate that the directive's body
  calls out;
- does not state the "flat sentinel-tagged table (NOT schema-per-tenant)"
  distinction the directive's body asks for.

The directive's BODY (the "Modification" step) effectively asks for an
expanded, properly-positioned, properly-formatted entry. But the
directive's HARD CONSTRAINTS forbid the operations that expansion
requires:

- "Add ONE new entry" — but an entry already exists.
- "Place it adjacent to `PersistedBoundaryAuditWriter`" — but the existing
  entry sits in position 4 (end), not adjacent (position 3).
- "Do NOT renumber or reorder existing entries."
- "Do NOT restructure the document beyond inserting the new entry."

Moving the existing thin entry from position 4 to position 3 is a
**reorder**. Replacing the existing thin entry with an expanded one is
not "inserting a new entry" — it is rewriting an existing one. The
directive's premise (that no entry exists) is the only framing under
which its instructions are internally consistent.

## Options

1. **Surface and halt (recommended).** The directive's stated premise is
   factually wrong about disk state. Halt before editing and ask the
   Engineer layer to re-issue the directive against current disk state.
   The corrected directive would presumably ask for: "expand the existing
   line-10 entry in place, OR delete it and reinsert adjacent to
   `PersistedBoundaryAuditWriter` (acknowledged reorder)." Either choice
   should be made by the Engineer, not me.

2. **Expand the line-10 entry in place** (no reorder). Keep position 4,
   replace the one-liner with a properly-formatted multi-line entry
   matching the voice/length of entries 1–3 and naming
   `PostgresSentinelAuditStorage` and the flat-vs-schema-per-tenant
   distinction. This honors "do not reorder" and "do not restructure"
   but **violates "adjacent to `PersistedBoundaryAuditWriter`."**

3. **Replace and reposition.** Remove the line-10 one-liner and reinsert
   a fuller entry adjacent to `PersistedBoundaryAuditWriter` (between
   positions 2 and 3). This honors "adjacent to" and "match voice and
   length" but **violates "do not reorder" and arguably "do not
   restructure beyond inserting the new entry"** (an existing entry is
   being deleted and rewritten elsewhere).

4. **Add a second, fuller entry** adjacent to
   `PersistedBoundaryAuditWriter` and leave the existing one-liner at
   line 10 alone. This honors "add ONE new entry" and "place adjacent to"
   and "do not reorder," but produces a README with **two inventory
   entries for the same adapter**, which is incoherent documentation.

## Recommendation

Option 1 — surface and halt. The directive's premise is contradicted by
disk state, and every option for proceeding silently breaks at least one
hard constraint or produces incoherent documentation. The Engineer layer
should re-issue with a corrected premise (the adapter is already in the
README; the intent is to expand/reposition, not to add). The Engineer
should also explicitly choose between Options 2 and 3 above, because
that choice changes which hard constraint to relax.

I have not edited `/v1/adapter/Audit/README.md` (or its real-on-disk
path `/v1/Adapter/Audit/README.md`). Baseline verify ran green:
`php v1/Verify/all.php` → exit 0, last line `v1 verify: ALL OK`.

## What I Need

Engineer layer to re-issue Step 114 with one of:

- **(a)** "Expand the existing line-10 entry in place, keeping it in
  position 4. Acknowledge that the directive's 'adjacent to
  PersistedBoundaryAuditWriter' line was based on a stale premise and is
  superseded." — Option 2.

- **(b)** "Delete the existing line-10 one-liner and insert a fuller
  entry adjacent to `PersistedBoundaryAuditWriter` (between current
  positions 2 and 3). Acknowledge that 'do not reorder existing entries'
  is relaxed for this one move because the existing entry is itself the
  subject of the refresh." — Option 3.

A secondary, also-acceptable answer: confirm that Step 114 is a no-op
because the adapter is already acknowledged and the existing line-10
entry, while terse, satisfies "acknowledge alongside the existing
adapters." In that case, Step 114 closes without any file edit.
