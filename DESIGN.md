# Design & Architectural Decisions

This document records the design decisions behind the vending machine, the reasoning
for each, the alternatives considered, and the extension points left open. The feature
set is intentionally small; the goal is to show how the system is built so that it can
grow and be maintained by a team.

## 1. Architecture

A **hexagonal / ports-and-adapters** layout:

```
transport (CLI REPL)  ->  application (use cases)  ->  domain  ->  repositories (ports)
                                                                      |
                                                       adapters: in-memory, SQLite
```

- **Domain** is framework-free and holds all the business rules.
- **Application** exposes one use case per action (`InsertCoin`, `ReturnCoins`,
  `SelectProduct`, `ServiceMachine`), plus read queries (`DescribeMachine`). Each action use
  case is a thin orchestrator — load → call the domain → save — holding **no business rules**
  and returning an `ActionResult`; the cross-entity ones (`SelectProduct`, `ServiceMachine`)
  run inside a Unit of Work, the single-entity ones (`InsertCoin`, `ReturnCoins`) use a
  granular repository directly. The read queries only read (returning domain values).
- **Infrastructure** provides repository adapters (in-memory for the default/tests,
  SQLite for durable persistence) behind domain-owned interfaces.
- **Transport** is a single REPL (Symfony Console). It is a thin adapter;
  HTTP could be added later over the same use cases without touching the core.

The transport is **TTY-aware**. When attached to a terminal it is interactive: a `> `
prompt, a confirmation after every action (including coin inserts, which produce no domain
output), and the running balance while money is held. When input is piped (not a terminal)
it stays bare — no banner, no prompt, just the spec's response tokens — so the
specification's examples run verbatim and remain the contract the E2e test pins. The two
renderings share one dispatch path; interactivity is a presentation concern that never
reaches the application or domain layers (the balance shown is a read via `DescribeMachine`).

### Rich domain, not an anemic service

Business rules live **on the entities and the aggregate** (e.g. `VendingMachine::selectProduct()`,
the `Money` arithmetic, the `BoundedChangeStrategy`), not in the service layer. The service
only orchestrates. This is deliberate: the problem is almost entirely rules (very little
CRUD), the hardest logic (change-making) becomes a pure, mock-free unit, and it keeps the
invariants in one place where they cannot be bypassed.

## 2. The aggregate & the transaction boundary

There is a single **`VendingMachine` aggregate** (the consistency boundary), composed of:

- `ItemInventory` — slots keyed by selector, each holding a `Product` and a count.
- `CoinBundle` — the change bank (an immutable coin → count multiset).
- `Escrow` — the coins the current customer has inserted.

A sale (`SelectProduct`) must atomically check stock, check the inserted amount, absorb
the escrow, and compute + dispense change — these share one invariant set, so they are one
boundary. The aggregate is a **domain** construct: it is independent of how many database
rows or repositories back it.

### Repositories are dumb; the Unit of Work provides atomicity

Repositories only map data; they contain no domain logic, and their interfaces live beside
the entities. Reads and single-entity actions use granular repositories directly. The
operations that need cross-entity consistency (`SelectProduct`, `ServiceMachine`) assemble
the aggregate and persist it inside a **Unit of Work** (a real transaction for SQLite; a
working-copy-and-atomic-swap for in-memory). The aggregate gives *logical* atomicity
(all guards pass before any mutation); the Unit of Work gives *persistence* atomicity.

## 3. Modelling the business rules

- **Money is integer cents** — never a float. All arithmetic is on `Money`.
- **`Coin` is an enum** (0.05, 0.10, 0.25, 1.00): the coin acceptor is fixed hardware, so a
  closed set is honest.
- **`Product` is configurable data** (id, name, selector, price): the catalogue is
  operational and changes without hardware changes. This asymmetry (enum vs. entity) is
  deliberate. Price lives on the product; there is no per-slot pricing.
- Expected outcomes are **return values, not exceptions** (see §6).

### Change-making (the core algorithm)

Greedy coin selection is optimal only with **unlimited** supply. The machine's bank is
**finite**, and under finite supply greedy can fail to find change that exists
(e.g. 0.30 from `{0.25:1, 0.10:3}` — greedy dead-ends on the quarter; `0.10×3` works).

Change-making therefore sits behind a **`ChangeStrategy`** interface, implemented with a
**bounded-supply dynamic-programming** algorithm that respects coin counts and returns the
**fewest coins** (deterministically), or "impossible" when no exact combination exists.

- The coins the customer inserts are **absorbed into the bank first**, then change is made
  from the combined pool — this matches real coin mechanisms and is strictly more capable.
- The denominations the machine *dispenses* are **{0.05, 0.10, 0.25}** only (see §5).
- When exact change is impossible, the sale is **refused up front**: no money is taken and
  nothing is vended.

A future `ChangePreservingStrategy` (keep small coins for later customers) can be dropped
in through the same interface.

## 4. State lifecycle

All state — item counts, the coin bank, **and** the escrow — is persisted, so the machine
survives a restart. The process is **stateless**: each action loads, mutates, and saves.
This mirrors how the same use cases would run behind an HTTP service and keeps them trivial
to test.

## 5. Return-coin, and the "missing 1.00"

The specification lists the machine's *return responses* as `0.05, 0.10, 0.25` — **1.00 is
absent**, even though it is an accepted coin. This is resolved by separating two mechanisms:

- **Paying from the bank (change)** uses small coins only; a 1.00 is **never dispensed as
  change**.
- **`RETURN-COIN` hands back the exact coins in escrow** — including a 1.00 if one was
  inserted. This always succeeds and needs no change-making. (It matches the spec example
  `0.10, 0.10, RETURN-COIN -> 0.10, 0.10`, which returns the same coins.)

Consequently, `Escrow` stores the **actual coins inserted** (a multiset), not just a total,
because return gives back exact coins and a sale absorbs exact coins into the bank.

## 6. Errors: values, not exceptions

Following an explicit, uniform error model:

- **Expected business outcomes** (out of stock, insufficient funds, exact change
  unavailable, unknown selector) are **output values** — `Refused(reason)`. The domain never
  throws for these.
- A vend returns a **list of outputs** (the item plus each change coin), which is itself the
  reason a result value beats a throw.
- **Bad input** (an unknown coin, a malformed command) is rejected at the **transport**; the
  domain only ever receives valid values and stays total.
- A `throw` is reserved for genuinely impossible states (the analogue of a panic). Value
  objects use **static factory methods** (a PHP constructor cannot return a value) and
  `throw` `InvalidArgumentException` on invalid construction — reachable only as a bug, since
  inputs are already validated at the transport before they get there. The one factory that
  parses genuinely external text, `Coin::fromString`, instead **returns `null`**, so malformed
  input is rejected at the transport rather than reaching the domain.
- The application returns an **`ActionResult`**: business outcomes ride inside a *successful*
  result as `Output` values (a `Refused` is still "ok"), while a genuine infrastructure
  failure is caught at the use-case boundary as a `PersistenceException` and turned into a
  *failed* result. So no exception ever crosses into the transport, which only ever renders a
  result.
- The transport keeps a **top-level catch** as a last-resort net. Because the use cases
  already convert every expected failure to a value, any throw that reaches it is an
  impossible state (a panic); it degrades that to an error line so the REPL survives instead
  of crashing the process.

## 7. SERVICE

`ServiceMachine` is a privileged use case that **sets** (not increments) the coin bank and
item counts. It does **not** change prices or the catalogue (not requested; the catalogue is
defined in the composition root — `MachineFactory` — and seeded at first start, with
externalising it to a config file left as an extension point). Updates are **sparse**:
entries you name are set to the given value, entries you omit are left unchanged (so an empty
SERVICE is a no-op, and you can set only coins or only items).

The **aggregate** owns the validity rules: `VendingMachine::service()` checks the whole
command against the accepted coins and the catalogue and returns a structured `ServiceReport`
(accepted, or rejected with a reason + offender) — it never throws for bad operator input, so
it is safe to call from any transport. An unknown product/coin or a negative count rejects the
whole command atomically — nothing is applied, so a half-applied restock is never persisted.
The use case only orchestrates and renders the report's reason into a message.

Servicing requires the machine to be **idle**: if a customer has coins in escrow the command
is rejected (`MachineNotIdle`) with nothing changed and the escrow left intact, so an
operator never restocks in the middle of a customer's transaction. The customer returns
(`RETURN-COIN`) or spends their coins first, then servicing proceeds.

## Rejected alternatives

- **Event sourcing / CQRS read models** — over-engineering for this scope; no audit or
  reconciliation requirement justifies the machinery.
- **Splitting the coin bank into its own aggregate** — no concurrency pressure to justify it.
- **An anemic service holding the vend rule** — this is the transaction-script shape the
  brief warns against; the rule belongs in the domain.
- **Greedy change-making** — incorrect under finite supply.
- **Returning change-equivalent value instead of the exact escrow** — can fail to return a
  customer's own money and contradicts the spec example.

## Extension points (noted, not built)

- A `ChangePreservingStrategy`.
- SERVICE increments, price/catalogue management, and operator authentication / a service mode.
- A fleet of machines (the aggregate already carries a `VendingMachineId`).
- An HTTP transport alongside the CLI.
- Decoupling the selector from the product (same product in several slots, re-pointable
  buttons).
