# csv-to-sql

Turn a **CSV file** into **safe, dialect-aware SQL INSERT statements**. Built in PHP 8.2 with zero runtime dependencies. Four dialects, four modes, type inference, and a prepared-statement escape hatch for production-grade loads.

```bash
$ csv-to-sql users.csv users --dialect mysql --batch 3
INSERT INTO `users` (`id`, `name`, `age`, `active`) VALUES (1, 'alice', 30, TRUE), (2, 'bob, jr', 25, FALSE), (3, 'carol''s', NULL, TRUE);
```

Notice `carol''s` — not `carol\'s`. That's the whole point: we use the SQL-standard `''` escape everywhere, so the output survives MySQL's `NO_BACKSLASH_ESCAPES` mode and works unchanged on Postgres, SQLite, and conformant standard SQL.

## Why

Every engineer writes this script at some point — bootstrapping a local database, importing a spreadsheet from a PM, migrating a small dataset. Usually it's a 20-line script with string interpolation, and usually it's wrong. `csv-to-sql` is the one you keep around.

- **Four dialects**: `mysql`, `postgres`, `sqlite`, `standard` — identifier quoting, `ON CONFLICT` vs `ON DUPLICATE KEY UPDATE` vs `INSERT OR IGNORE`, boolean literals.
- **Four modes**: plain `insert`, `insert-ignore`, `upsert`, and `prepared` (emits `?` placeholders + a JSON parameter file for PDO).
- **Type inference**: per column, from the first 100 rows. Integers, reals, booleans, text. Leading-zero strings (phone numbers, ZIPs) stay as text.
- **Batched output**: configurable multi-row `VALUES` tuples for fast ingest.
- **CREATE TABLE**: optional `--include-create` prepends a `CREATE TABLE IF NOT EXISTS` with inferred column types.
- **Zero Composer runtime deps**: pure stdlib SQL generation. PHPUnit is dev-only.

## Install

### Docker (recommended)

```bash
docker build -t csv-to-sql .
docker run --rm -v "$PWD:/work" csv-to-sql data.csv my_table --dialect postgres
```

### Native

```bash
git clone https://github.com/sen-ltd/csv-to-sql.git
cd csv-to-sql
./bin/csv-to-sql --help
```

No Composer install required for runtime. The bundled `Bootstrap.php` registers a PSR-4 autoloader on its own.

## Usage

```
csv-to-sql <file.csv> <table-name> [options]

  --dialect NAME         mysql (default) | postgres | sqlite | standard
  --mode NAME            insert (default) | insert-ignore | upsert | prepared
  --key COL[,COL]        conflict column(s) for upsert mode
  --batch N              rows per multi-row INSERT (default 100)
  --skip-rows N          skip N data rows after the header
  --null-value STR       CSV cell literal to treat as NULL (default "")
  --type-map LIST        override inferred types: col1:int,col2:bool,col3:text
  --no-type-inference    treat every column as text
  --include-create       prepend CREATE TABLE IF NOT EXISTS using inferred types
  --params-out FILE      (prepared mode) write parameter rows to FILE
```

### Examples

Plain insert, MySQL:

```bash
csv-to-sql users.csv users --dialect mysql --batch 500
```

Postgres upsert on a primary key:

```bash
csv-to-sql users.csv users --dialect postgres --mode upsert --key id
# → INSERT INTO "users" (...) VALUES (...) ON CONFLICT ("id") DO UPDATE SET ...
```

Prepared statements with a separate JSON params file (for PDO-based loaders):

```bash
csv-to-sql users.csv users --mode prepared --params-out params.json
# emits: INSERT INTO `users` (`id`, `name`) VALUES (?, ?);
# writes: params.json  →  [[1, "alice"], [2, "bob"]]
```

Bootstrap a SQLite schema from a CSV:

```bash
csv-to-sql users.csv users --dialect sqlite --include-create > users.sql
sqlite3 users.db < users.sql
```

Preserve ZIP codes and phone numbers as text (leading zeros matter):

```bash
csv-to-sql contacts.csv contacts --type-map zip:text,phone:text
```

## Exit codes

| Code | Meaning              |
|------|----------------------|
| 0    | success              |
| 1    | file error           |
| 2    | bad arguments        |

## Design notes

- **Every string literal uses `''` escaping.** Never `\'`. MySQL's `NO_BACKSLASH_ESCAPES` mode is a real thing and the backslash escape is a foot-gun.
- **NUL bytes are rejected.** They have no SQL literal on any mainstream engine.
- **Type inference is conservative.** Any column with one non-numeric value falls back to text. Any integer with a leading zero stays as text.
- **The prepared mode is the honest recommendation.** For production-grade loads, prefer the prepared path: it's impossible to break regardless of input.
- **Bulk inserts are batched, not streamed one-per-statement.** One multi-row `INSERT` with 500 tuples is roughly 100× faster than 500 single-row inserts on every engine we tested.

## What it doesn't do

- Schema migrations (it emits a bare `CREATE TABLE IF NOT EXISTS`, that's all).
- BLOB / binary data.
- Very wide tables efficiently (it builds each tuple in memory).
- VTIMEZONE, partitioning hints, or any engine-specific storage clauses.

If you need those, you want a full ETL tool, not a 600-line PHP CLI.

## License

MIT.

<!-- sen-publish:links -->
## Links

- 📝 dev.to: https://dev.to/sendotltd/writing-a-safe-sql-insert-generator-taught-me-why-orms-exist-ik4
<!-- /sen-publish:links -->
