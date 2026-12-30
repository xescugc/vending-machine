# Design & Architectural Decisions

Why it is built this way — decisions, rationale, rejected alternatives, open extension points.
The feature set is deliberately small; the point is showing how it grows and is maintained by
a team.

## 1. Architecture — hexagonal / ports & adapters

```
transport (CLI REPL)  ->  application (use cases)  ->  domain  ->  repository ports
                                                                        |
                                                        adapters: in-memory, SQLite
```

- **Domain** — framework-free; all business rules.
- **Application** — one use case per action (`InsertCoin`, `ReturnCoins`, `SelectProduct`,
  `ServiceMachine`) plus read queries (`DescribeMachine`). Thin orchestrators (load → domain →
  save), no rules, returning `ActionResult`; cross-entity ones run in a Unit of Work,
  single-entity ones use one granular repository.
- **Infrastructure** — repository adapters (in-memory default/tests, SQLite for durability)
  behind domain-owned ports.
- **Transport** — one Symfony Console REPL, a thin adapter; HTTP could be added over the same
  use cases without touching the core. It is **TTY-aware**: interactive on a terminal (prompt,
  per-action confirmation, running balance), bare when piped so the spec examples run verbatim
  — one dispatch path, interactivity is presentation only.

**Rich domain, not an anemic service.** Rules live on the entities and the aggregate (vend,
`Money` arithmetic, `BoundedChangeStrategy`); the service only orchestrates. The problem is
almost all rules, the hard part (change-making) is a pure mock-free unit, and invariants sit in
one unbypassable place.

## 2. Aggregate & transaction boundary

One **`VendingMachine` aggregate**: `ItemInventory` (selector → `Product` + count), `CoinBundle`
(the change bank, an immutable coin → count multiset), `Escrow` (inserted coins). A sale
atomically checks stock + funds, absorbs the escrow and makes change — one invariant set, one
boundary; it is a *domain* construct, independent of rows/repositories.

**Dumb repositories + Unit of Work.** Repositories only map data (ports beside the entities).
Reads and single-entity actions use granular repositories directly; cross-entity operations
assemble the aggregate and persist it in a **Unit of Work** (a SQL transaction for SQLite,
snapshot-and-restore in-memory). Aggregate = *logical* atomicity (all guards before any
mutation); Unit of Work = *persistence* atomicity.

## 3. Business-rule modelling

- **Money = integer cents**, never a float.
- **`Coin` = enum** (0.05/0.10/0.25/1.00): fixed hardware, a closed set is honest. **`Product`
  = configurable data** (id, name, selector, price): an operational catalogue. The
  enum-vs-entity asymmetry is deliberate; price lives on the product.
- **Change-making** behind a **`ChangeStrategy`**: **bounded-supply DP** — fewest coins,
  deterministic, or "impossible". Greedy is rejected (it misses change under finite supply:
  0.30 from `{0.25:1, 0.10:3}` dead-ends, `0.10×3` works). Inserted coins are absorbed into the
  bank first, change drawn from the pool; dispensed denominations are **{0.05, 0.10, 0.25}**
  only (§5). Impossible change ⇒ the sale is **refused up front**, no money taken.

## 4. State lifecycle

Items, bank **and** escrow are all persisted (survives restart). The process is **stateless** —
each action loads → mutates → saves — mirroring an HTTP service and keeping the use cases
trivial to test.

## 5. Return-coin & the "missing 1.00"

The spec's return responses are `0.05, 0.10, 0.25` — no 1.00, though it is accepted. So
**change** pays from the bank in small coins only (a 1.00 is never dispensed), while
**`RETURN-COIN`** hands back the **exact coins in escrow** (a 1.00 included) and always
succeeds — matching `0.10, 0.10, RETURN-COIN → 0.10, 0.10`. Hence `Escrow` stores the actual
coins (a multiset), not just a total.

## 6. Errors: values, not exceptions

- Expected outcomes (out of stock, insufficient funds, exact-change-unavailable, unknown
  selector) are **values** — `Refused(reason)`; a vend returns a list of outputs (item + change
  coins).
- Bad input is rejected at the **transport** (`Coin::fromString` → `null`); the domain only
  ever sees valid values and stays total.
- The application returns an **`ActionResult`**: a `Refused` rides inside a *successful* result;
  an infrastructure failure is caught at the use-case boundary (`PersistenceException`) as a
  *failed* result — no exception reaches the transport.
- A `throw` is the panic analogue (impossible states only): value objects use static factories
  and throw `InvalidArgumentException` on invalid construction, reachable only as a bug. The
  REPL's top-level catch degrades a stray panic to an error line instead of crashing.

## 7. SERVICE

**Sets** (not increments) the coin bank and item counts; no price/catalogue changes (the
catalogue is seeded in `MachineFactory`). **Sparse** — named entries are set, omitted ones left
unchanged (empty = no-op). The aggregate owns validity: `VendingMachine::service()` returns a
structured `ServiceReport`, and an unknown product/coin or a negative count rejects the whole
command **atomically**. It requires an **idle** machine — coins in escrow ⇒ refused
(`MachineNotIdle`), nothing changed, escrow intact.

## Rejected alternatives

- **Event sourcing / CQRS** — over-engineering; no audit need.
- **Coin bank as its own aggregate** — no concurrency pressure.
- **Anemic service holding the vend rule** — the transaction-script shape the brief warns against.
- **Greedy change-making** — wrong under finite supply.
- **Returning change-equivalent value, not the exact escrow** — can withhold a customer's own
  money and contradicts the spec.

## Extension points (noted, not built)

`ChangePreservingStrategy`; SERVICE increments, price/catalogue management, operator
auth/service mode; a machine fleet (`VendingMachineId` already present); an HTTP transport;
selector decoupled from product.
