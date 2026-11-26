---
status: accepted
---

# Live card dragging goes peer-to-peer via Reverb whispers; only the drop is persisted

While a card or cluster is being dragged, its intermediate positions (and participants' cursors) are broadcast to other participants as Laravel Reverb client events ("whispers") that never reach PHP or the database; only the final drop is sent as an HTTP request, validated and persisted by Laravel, which then broadcasts the authoritative `CardSaved` event. We chose this because sending every pointer move through Laravel would add request latency and database load to something that must feel smooth (like Miro), while the backend still stays the single source of truth for where things actually are.

## Considered Options

- **Every move through the server (HTTP or server-handled socket messages)**: simplest mental model, but noticeably laggy drags and many pointless writes.
- **A CRDT / sync engine (Yjs, Liveblocks) on a Node server**: smoothest and handles conflicts generically, but pulls the core of the app out of Laravel and into a second runtime or a SaaS, which the team did not want.

## Consequences

- Whispered positions are untrusted and ephemeral: a client must never treat them as state, and a newly joined participant only sees positions from the database plus later `CardSaved` events.
- Conflicting drags of a card are prevented by a server-side drag lock on the card (claimed on pick-up, released on drop, expiring after 30 s if the holder disconnects), not by reconciling whispers.
- Clusters are dragged without a lock: two people moving the same cluster at once is rare, and the last drop simply wins.
- Phase rules (e.g. layout frozen from Voting onward) are enforced on the drop request; the client merely hides the affordance.
