# Design & Architectural Decisions

Why the vending machine is built the way it is — the decisions, their rationale, the
alternatives rejected, and the extension points left open. The feature set is deliberately
small; the point is to show how it grows and is maintained by a team.

## 1. Architecture — hexagonal / ports & adapters

```
transport (CLI REPL)  ->  application (use cases)  ->  domain  ->  repository ports
                                                                        |
                                                        adapters: in-memory, SQLite
```

- **Domain** — framework-free; holds every business rule.
- **Application** — one use case per action (`InsertCoin`, `ReturnCoins`, `SelectProduct`,
  `ServiceMachine`) plus read queries (`DescribeMachine`). Each action use case is a thin
  orchestrator (load → call the domain → save) with no business rules, returning an
  `ActionResult`; the cross-entity ones (`SelectProduct`, `ServiceMachine`) run in a Unit of
  Work, the single-entity ones (`InsertCoin`, `ReturnCoins`) use one granular repository. Read
  queries only read.
- **Infrastructure** — repository adapters (in-memory default/tests, SQLite for durability)
  behind domain-owned ports.
- **Transport** — a single Symfony Console REPL; a thin adapter. HTTP could be added over the
  same use cases without touching the core.

**TTY-aware transport.** On a terminal it is interactive (a `>` prompt, a confirmation per
action, the running balance); piped it stays bare — just the spec's response tokens, so the
examples run verbatim. Both share one dispatch path; interactivity is presentation only and
never reaches the application or domain.

**Rich domain, not an anemic service.** Rules live on the entities and the aggregate
(`VendingMachine::selectProduct()`, `Money` arithmetic, `BoundedChangeStrategy`); the service
only orchestrates. The problem is almost all rules, the hard part (change-making) becomes a
pure mock-free unit, and the invariants sit in one place that cannot be bypassed.

## 2. Aggregate & transaction boundary

One **`VendingMachine` aggregate** (the consistency boundary): `ItemInventory` (slots →
`Product` + count), `CoinBundle` (the change bank, an immutable coin → count multiset) and
`Escrow` (the customer's inserted coins). A sale must atomically check stock, check funds,
absorb the escrow and make change — one invariant set, one boundary. The aggregate is a
*domain* construct, independent of how many rows or repositories back it.

**Dumb repositories + a Unit of Work.** Repositories only map data (interfaces beside the
entities). Reads and single-entity actions use granular repositories directly; cross-entity
operations assemble the aggregate and persist it in a **Unit of Work** (a real transaction for
SQLite; snapshot-and-restore for in-memory). The aggregate gives *logical* atomicity (all
guards pass before any mutation); the Unit of Work gives *persistence* atomicity.

## 3. Business-rule modelling

- **Money is integer cents**, never a float — all arithmetic on `Money`.
- **`Coin` is an enum** (0.05/0.10/0.25/1.00): the acceptor is fixed hardware, so a closed set
  is honest. **`Product` is configurable data** (id, name, selector, price): the catalogue is
  operational. That enum-vs-entity asymmetry is deliberate; price lives on the product.
- Expected outcomes are **values, not exceptions** (§6).

**Change-making.** Greedy is optimal only with unlimited coins; the bank is finite, where
greedy can miss change that exists (0.30 from `{0.25:1, 0.10:3}` — greedy dead-ends, `0.10×3`
works). So change sits behind a **`ChangeStrategy`** interface, implemented as **bounded-supply
dynamic programming**: it respects coin counts and returns the **fewest coins**
(deterministically), or "impossible". Inserted coins are absorbed into the bank first, then
change is drawn from the combined pool. Dispensed denominations are **{0.05, 0.10, 0.25}** only
(§5). When exact change is impossible the sale is **refused up front** — no money taken,
nothing vended.

## 4. State lifecycle

All state — items, bank **and** escrow — is persisted, so the machine survives a restart. The
process is **stateless**: each action loads → mutates → saves. This mirrors running the same
use cases behind an HTTP service and keeps them trivial to test.

## 5. Return-coin & the "missing 1.00"

The spec's *return responses* list `0.05, 0.10, 0.25` — no 1.00, though it is accepted. Two
mechanisms, kept separate:

- **Change** is paid from the bank in small coins only; a 1.00 is **never dispensed as change**.
- **`RETURN-COIN`** hands back the **exact coins in escrow** (a 1.00 included), always succeeds,
  no change-making — matching the spec example `0.10, 0.10, RETURN-COIN → 0.10, 0.10`.

So `Escrow` stores the **actual coins** (a multiset), not just a total: return gives exact
coins back and a sale absorbs exact coins into the bank.

## 6. Errors: values, not exceptions

- **Expected outcomes** (out of stock, insufficient funds, exact change unavailable, unknown
  selector) are **values** — `Refused(reason)`; the domain never throws for these. A vend
  returns a list of outputs (the item plus each change coin).
- **Bad input** (an unknown coin, a malformed command) is rejected at the **transport**
  (`Coin::fromString` returns `null`); the domain only ever receives valid values and stays
  total.
- The application returns an **`ActionResult`**: business outcomes ride inside a *successful*
  result (`Refused` is still "ok"); a genuine infrastructure failure is caught at the use-case
  boundary (`PersistenceException`) and becomes a *failed* result, so no exception crosses into
  the transport.
- A `throw` is the analogue of a panic — reserved for impossible states. Value objects use
  static factories (a PHP constructor cannot return) and throw `InvalidArgumentException` on
  invalid construction, reachable only as a bug since the transport validates first. The REPL
  keeps a top-level catch so a stray panic degrades to an error line instead of crashing.

## 7. SERVICE

`ServiceMachine` **sets** (not increments) the coin bank and item counts; it does not touch
prices or the catalogue (seeded in the composition root, `MachineFactory`). Updates are
**sparse** — named entries are set, omitted ones left unchanged (an empty SERVICE is a no-op).
The **aggregate** owns validity: `VendingMachine::service()` checks the whole command against
the accepted coins and the catalogue and returns a structured `ServiceReport`; an unknown
product/coin or a negative count rejects it **atomically** (nothing applied). Servicing
requires the machine to be **idle** — if coins are in escrow it is refused (`MachineNotIdle`),
nothing changed and the escrow intact, so an operator never restocks mid-transaction.

## Rejected alternatives

- **Event sourcing / CQRS** — over-engineering; no audit or reconciliation need.
- **Splitting the coin bank into its own aggregate** — no concurrency pressure to justify it.
- **An anemic service holding the vend rule** — the transaction-script shape the brief warns
  against; the rule belongs in the domain.
- **Greedy change-making** — incorrect under finite supply.
- **Returning change-equivalent value instead of the exact escrow** — can withhold a
  customer's own money and contradicts the spec example.

## Extension points (noted, not built)

`ChangePreservingStrategy` (keep small coins for later); SERVICE increments, price/catalogue
management, operator authentication / a service mode; a fleet of machines (`VendingMachineId`
is already present); an HTTP transport alongside the CLI; decoupling the selector from the
product (same product in several slots, re-pointable buttons).
