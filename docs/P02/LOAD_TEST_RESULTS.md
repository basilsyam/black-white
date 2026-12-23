# Black & White — P02 Load & Concurrency Test Results

**Isolation Guarantee**: All load and concurrency tests executed strictly against a temporary loopback `MariaDB 10.4.32` daemon on `127.0.0.1:33317` (dedicated `scratch/mariadb_33317` data directory, schemas `black_white_concurrency` and `bw_loadtest_p02`) and a temporary loopback `Apache 2.4.58` server (`127.0.0.1:18088`). The real `black_white` MariaDB schema on port `3306` was never touched, and both disposable servers were stopped after verification.

---

## 1. Multi-Process MariaDB Locking & Transaction Concurrency (`ConcurrencyIntegrationTest.php`)

Executed with `C:\xampp\php\php.exe vendor/bin/phpunit tests/Integration/ConcurrencyIntegrationTest.php` (`BW_CONCURRENCY_PORT=33317`):

- **Result**: **PASSED — `10 tests, 37 assertions` in `03:19.800` (`exit 0`)**.
- **Covered Races** (genuine separate PHP CLI child processes racing on real InnoDB transactions / `SELECT ... FOR UPDATE`):
  1. Concurrent orders competing for the final coupon usage (`max_uses`).
  2. Concurrent order confirmations competing for limited variant `stock_quantity`.
  3. Confirm vs. cancel concurrent race on the same order.
  4. Duplicate stock restoration protection on order workflow transitions.
  5. Repeated order submission / duplicate `order_idempotency` handling.
  6. Concurrent employee edits & stale optimistic `version` rejection (`ConflictHttpException`).
  7. Concurrent duplicate payment & refund review/completion transactions.
  8. Simultaneous offer publication & allocation uniqueness (`offer_alloc_active_unique`).
  9. Delivery-region row lock ordering & trigger-verified mid-transaction delivery-fee change rollback (`OrderService::persistOrder`).
- **Migration Compatibility Defect Discovered & Fixed Before Suite Passed**:
  - On initial run, `2026_12_24_000002_create_order_return_inquiries.php` failed on MariaDB 10.4 (`explicit_defaults_for_timestamp=OFF`) with `SQLSTATE[42000]: 1067 Invalid default value for 'recorded_at'`. Added `->useCurrent()` to `reported_at` and `recorded_at`, resolving MariaDB migration compatibility across all 28 migrations.

---

## 2. Controlled HTTP Concurrency & Idempotency Tests (`127.0.0.1:18088` -> `bw_loadtest_p02`)

Synthetic dataset: `200` published products, `400` variants (`5,000` stock each), `1` active offer, `1` active coupon (`P02LOAD`), `CACHE_STORE=database`, `SESSION_DRIVER=database`, `WHATSAPP_ENABLED=false`, Apache `ThreadsPerChild 64` (Windows `mpm_winnt` + `php8apache2_4.dll`, `APP_DEBUG=false`, no OPcache in XAMPP default module config).

### 2.1 Concurrent Checkout Replay (`POST /checkout` with Identical `idempotency_key`)
- **Test**: `5` simultaneous `POST /checkout` requests sharing one session, valid `quote_fingerprint`, and identical `idempotency_key` (`p02-idem-596b237d-edc6-42b0-9783-29a11c262d5e`).
- **Observed Result**:
  - All **5/5** requests returned **HTTP `201`** with the **same** `order_number` (`BW-20261223-NKRJBI`).
  - Direct MariaDB SQL check (`SELECT COUNT(*) FROM orders`) confirmed **exactly `1` order persisted** (0 duplicates).

### 2.2 Concurrent Catalog Browsing & Search Mix
Paths rotated across workers (`80 ms` think pause): `/`, `/catalog`, `/catalog?type=perfume&sort=price_asc`, `/search/autocomplete?q=Maria`, `/catalog/products/1`.

- **Initial Run Diagnostic Finding (`APP_KEY` not pre-set via Apache `SetEnv`)**:
  - At `concurrency=5`, `1` of `25` requests returned **HTTP `500`** (`MissingAppKeyException` in `laravel.log`). Under Windows ZTS multi-threaded `mod_php` (`php8apache2_4.dll`), simultaneous per-request `Dotenv` calls to `putenv()`/`getenv()` inside one process can race unless `APP_KEY` is pre-populated in environment/config cache.
- **Controlled Rerun (with `APP_KEY` injected via `SetEnv` in `httpd_p02.conf`)**:

| Concurrency | Duration | Requests | HTTP 200 | Errors / 5xx | Transport Errors | P50 Latency | P95 Latency | Throughput |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `1` | `7.53 s` | `6` | `6` | `0` | `0` | `773.49 ms` | `2039.26 ms` | `0.80 req/s` |
| `5` | `6.95 s` | `21` | `21` | `0` | `0` | `1395.72 ms` | `2089.87 ms` | `3.02 req/s` |
| `10` | `7.44 s` | `29` | `29` | `0` | `0` | `2246.45 ms` | `3537.76 ms` | `3.90 req/s` |
| `20` | `9.25 s` | `36` | `36` | `0` | `0` | `4144.35 ms` | `7651.86 ms` | `3.89 req/s` |

### 2.3 Concurrent Cart Quote Calculations (`POST /cart/quote`)
Each virtual user maintained its own session cookie & CSRF token and calculated a 2-line quote with coupon `P02LOAD`.

| Concurrency | Duration | Requests | HTTP 200 | HTTP 429 (Throttle) | Errors / 5xx | P50 Latency | P95 Latency | Throughput |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `1` | `5.44 s` | `6` | `6` | `0` | `0` | `806.80 ms` | `1004.54 ms` | `1.10 req/s` |
| `5` | `5.59 s` | `30` | `30` | `0` | `0` | `807.78 ms` | `1001.47 ms` | `5.37 req/s` |
| `10` | `5.25 s` | `30` | `23` | `7` | `0` | `1540.05 ms` | `2053.83 ms` | `5.72 req/s` |

*Note*: At `10` concurrent loopback users from `127.0.0.1`, `throttle:public-cart` enforced per-IP rate limiting cleanly (`7` HTTP `429` responses, `0` server `5xx`). Server-side MariaDB counters across the `127.0.0.1:33317` daemon run recorded `Max_used_connections = 19`, `Questions = 23,007`, and `Innodb_row_lock_waits = 76` across the concurrency/load runs.

---

## 3. Scope Boundaries & Non-Production Disclaimer

- These tests ran on a local Windows laptop (non-OPcache XAMPP `mod_php` ZTS Apache) for short conservative bursts (`5–9 s` per HTTP stage).
- They validate **locking safety, idempotency, rate-limiter correctness, and zero `500` regressions up to `20` concurrent readers**; they do **not** establish maximum production capacity or Hostinger SLA throughput (see `HOSTING_REQUIREMENTS.md`).
