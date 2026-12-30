# Vending Machine

A model of a vending machine and the state it maintains during operation: it takes coins,
dispenses items, makes change from a finite coin bank, and can be restocked by an operator.

The implementation favours a **framework-free rich domain** behind a **hexagonal**
architecture, driven by an interactive CLI REPL. The full reasoning — architecture, the
change-making algorithm, trade-offs, and rejected alternatives — is in
[`DESIGN.md`](DESIGN.md).

## Requirements

- **Docker** and **Docker Compose** (the only requirement — PHP, the SQLite extension and
  Composer all live inside the image).

Running natively instead is possible with PHP 8.3+ and Composer (plus the `pdo_sqlite`
extension if you want the SQLite persistence option), by invoking the same commands the
`Makefile` wraps.

## Getting started

```bash
make repl      # start the interactive vending machine
```

Any target builds the image and installs the Composer dependencies automatically on first
run, so a fresh clone can go straight to `make repl`, `make test`, or `make check`.
`make build` is available to do the image build and dependency install up front if you prefer.

By default the machine lives in memory and resets when the process stops. To persist state
across restarts, point it at a SQLite file (the same ports back both stores, so nothing else
changes):

```bash
docker compose run --rm app php bin/vending --db=/app/data/vending.sqlite
# or: VENDING_DB=/app/data/vending.sqlite
```

Other targets:

```bash
make test      # run the test suite (unit / integration / e2e)
make coverage  # run the suite with a text coverage report (pcov)
make stan      # static analysis (PHPStan, max level)
make cs        # fix code style (PHP-CS-Fixer, PSR-12)
make check     # style + static analysis + tests
make help      # list all targets
```

The same three gates (`cs-check`, `stan`, `test`) run on every push and pull request via
GitHub Actions (`.github/workflows/ci.yml`).

## Using the machine

Each line is one or more actions, separated by commas. Input is case-insensitive.

In an interactive terminal the machine greets you with the command list and current
catalogue, then prints a `> ` prompt and confirms every action — including coin inserts —
and shows the running balance while money is held:

```
> 1
  inserted 1.00
  balance: 1.00
> GET-WATER
  vended: WATER
  change: 0.25, 0.10
```

When input is piped (not a terminal) the output stays bare, so the specification's
examples run verbatim:

```bash
echo "1, 0.25, 0.25, GET-SODA" | make repl      # -> SODA
```

### Commands

| Input | Meaning |
| --- | --- |
| `0.05` `0.10` `0.25` `1` | insert a coin |
| `GET-WATER` `GET-JUICE` `GET-SODA` | select a product |
| `RETURN-COIN` | return the coins inserted so far |
| `SERVICE coins:… items:…` | operator: set the coin bank and/or item counts |
| `help` / `?` | list commands and the current catalogue |
| `status` | show the inserted balance, item stock and available change (coin bank) |
| `quit` / `exit` | leave |

You can also leave with `Ctrl+D` (end of input) or `Ctrl+C`. The Compose service runs an
init process so `Ctrl+C` reaches PHP; nothing is lost either way, since the machine persists
its state after every action.

### Products (default catalogue)

| Selector | Product | Price |
| --- | --- | --- |
| `GET-WATER` | Water | 0.65 |
| `GET-JUICE` | Juice | 1.00 |
| `GET-SODA` | Soda | 1.50 |

### Servicing

`SERVICE` sets absolute values; omitted entries are left unchanged, so you can set only the
coins, only the items, or both:

```
SERVICE coins:0.25=20,0.10=20,0.05=20,1=10 items:WATER=5,JUICE=5,SODA=5
SERVICE items:WATER=10          # restock water only; coins untouched
```

An unknown product or coin, or a bad count, rejects the whole command without changing
anything. Servicing is only allowed when the machine is idle: if a customer has coins
inserted, the command is refused until those coins are returned or spent.

### Examples (from the specification)

```
1, 0.25, 0.25, GET-SODA   ->  SODA
0.10, 0.10, RETURN-COIN   ->  0.10, 0.10
1, GET-WATER              ->  WATER, 0.25, 0.10
```

## Assumptions

- **The 1.00 coin is never returned as change.** The specification lists the machine's
  payout denominations as 0.05 / 0.10 / 0.25. `RETURN-COIN` still gives back a 1.00 you
  inserted (it returns the exact coins held in escrow), but the machine never *dispenses* a
  1.00 as change. See [`DESIGN.md`](DESIGN.md) §5.
- **Exact change is required.** If the machine cannot make the exact change for a purchase,
  the sale is refused up front; no money is taken and nothing is vended.
- Money is handled in integer cents throughout; coin values are shown in their decimal form.

## Project layout

```
src/
  Domain/            business rules: Money, Coin, CoinBundle, Escrow, Product, the
                     VendingMachine aggregate, the change-making strategy, outputs
    Persistence/     the repository ports and the Unit of Work interface
  Application/        one use case per action (InsertCoin, ReturnCoins, SelectProduct,
                     ServiceMachine), each returning an ActionResult, plus read queries
  Infrastructure/
    Persistence/     repository adapters: in-memory and SQLite, behind the same ports
    Console/         the interactive REPL (Symfony Console)
tests/
  Unit/              domain and rendering, tested without a database
  Integration/       adapters, use cases and the REPL against a real in-memory/SQLite store
  E2e/               the REPL driven end to end through the Symfony command
```

## License

Released under the [MIT License](LICENSE).
