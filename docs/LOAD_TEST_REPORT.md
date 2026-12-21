# Backend and MariaDB load test — 2026-12-18

## Environment and isolation

The pressure test used loopback-only Apache 2.4.58 / PHP 8.2.12 and an independent MariaDB 10.4.32 data directory, dedicated schema and account. The development database was never seeded or reset. The machine reported 16 logical CPUs (Intel Core i7-13700H) and about 15.7 GiB RAM, with approximately 4 GiB free before the run. The database used a 128 MiB InnoDB buffer pool and Apache had 120 worker threads. Session and cache drivers were database-backed. The load generator created distinct synthetic session cookies and client IPs via a header trusted solely in the disposable loopback virtual host. There were 500 synthetic products, 1,500 variants and no live WhatsApp delivery.

## Follow-up after catalog and lock fixes — 2026-12-18

A guarded loopback Apache wrapper and independent MariaDB schema `bw_loadtest_c3d84a28` were used. The wrapper requires `APP_ENV=loadtest`, database name prefix `bw_loadtest_`, host `127.0.0.1`, port `33317`, and an isolated-mode environment flag. The benchmark origin is restricted to `http://127.0.0.1:33318`. The disposable server was stopped after the run.

The first follow-up attempt used a missing application key and produced 500 responses; it was excluded from the valid result. The valid rerun used an ephemeral test key and no external delivery. It ran the existing browse mix for 10-second target stages with 220 ms pauses. The valid result is retained as `docs/load-test-evidence/results-followup.json`.

| Concurrent users | Attempts | HTTP 200 | Transport errors | P50 | P95 | Catalog queries/request | Search queries/request |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 5 | 5 | 0 | 2,181.82 ms | 2,478.26 ms | 8 | 3 |
| 5 | 20 | 20 | 0 | 2,376.67 ms | 4,283.46 ms | 8 | 3 |
| 10 | 30 | 30 | 0 | 3,870.06 ms | 4,463.90 ms | 8 | 3 |
| 20 | 40 | 40 | 0 | 6,064.14 ms | 8,704.29 ms | 8 | 3 |
| 40 | 40 | 20 | 20 | 11,926.90 ms | 12,286.63 ms | 8 | 3 |
| 64 | 64 | 0 | 64 | 12,543.79 ms | 13,537.73 ms | — | — |
| 96 | 96 | 0 | 96 | 12,858.56 ms | 14,170.06 ms | — | — |

The valid rerun did not reproduce `AH00428` or exit code `3221225477`. Apache logged `AH00326: Server ran out of threads to serve requests` at the higher stages. This is a local thread-capacity/connection-saturation observation, not proof of a native PHP worker crash. The harness continued past the first saturated stage, so 40–96 user stages are not safe capacity claims. The 1–20 user stages were all HTTP 200; the 20-user stage was the last complete stage.

The old retained browse evidence had a median catalog query count of 28 and search query count of 24–26. The valid follow-up measured catalog 8 and search 3. The catalog reduction is the confirmed `Product::availabilityState()` N+1 fix: the method now uses loaded `activeVariants` when present instead of querying the separate `variants` relation. Search query count fell because the current request path uses the existing eager-loaded relations and the same selected-language search behavior; no search meaning or manual translation was changed.

The follow-up did not collect reliable database global counters or CPU/RAM traces because the metrics request became unavailable after thread exhaustion. It therefore does not establish a sustainable user limit or Hostinger sizing.

## Checkout and mixed-load rerun after lock-order correction — 2026-12-18

A second guarded MariaDB/Apache rerun used the isolated schema `bw_loadtest_mixed_c3d84a28`, 500 synthetic products, 1,500 variants, database-backed sessions/cache, and external delivery disabled. The wrapper verified schema name, loopback host and port before serving requests. The benchmark origin was restricted to `http://127.0.0.1:33318`.

The first checkout rerun exposed a real deadlock: the region lock was moved to the end of the transaction, after foreign-key checks had already acquired shared region locks. MariaDB reported `1213 Deadlock found when trying to get lock` at the final `delivery_regions` `FOR UPDATE`. The code was corrected to acquire the region lock immediately before `Order::create`, then refresh the locked region after insert so an in-transaction fee change is detected and rolled back. MariaDB concurrency tests passed 9 tests/30 assertions after this correction.

### Checkout after correction

| Concurrent users | 201 submissions | Submit P50 | Submit P95 | Quote P95 | Successful requests/s |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 3/3 | 408.04 ms | 3,283.28 ms | 2,792.05 ms | 0.8 |
| 4 | 12/12 | 850.68 ms | 1,000.39 ms | 644.24 ms | 6.4 |
| 8 | 24/24 | 3,173.84 ms | 3,804.40 ms | 2,998.03 ms | 3.0 |
| 16 | 48/48 | 6,184.03 ms | 7,191.73 ms | 5,441.14 ms | 3.2 |
| 32 | 86/88 submit attempts | 10,824.11 ms | 11,815.44 ms | 12,170.87 ms | 3.2 |
| 64 | 0/64 setup attempts | — | — | — | 0 |

The 32-user stage had two client transport errors; the database later showed that two server-side orders committed after client timeout, so client transport errors are not proof that the server did not commit. The 64-user stage failed during checkout-page setup with 64 transport errors and was stopped. No 500 response or deadlock was recorded in the corrected checkout run.

The checkout evidence had 202 persisted orders after the checkout and mixed runs, 202 distinct order numbers, 202 order items, 202 idempotency rows, 202 receipt-outbox rows and zero orders without items. The minimum variant stock remained 5,000. The database counters for the checkout run increased by 202 row-lock waits and 114,357 ms aggregate lock wait time. `Max_used_connections` reached 35. These are local observations, not a Hostinger capacity promise.

### 30-second mixed stages after correction

| Concurrent users | Attempts | Successful | 429 | 419/app errors | Transport errors | P50 | P95 | P99 |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 12 | 12 | 0 | 0 | 0 | 2,307.37 ms | 3,030.37 ms | 3,030.37 ms |
| 5 | 82 | 82 | 0 | 0 | 0 | 1,551.99 ms | 2,963.02 ms | 3,667.92 ms |
| 10 | 104 | 104 | 0 | 0 | 0 | 2,797.20 ms | 3,376.77 ms | 3,441.47 ms |
| 20 | 103 | 103 | 0 | 0 | 0 | 6,453.81 ms | 8,072.81 ms | 8,887.55 ms |
| 40 | 120 | 24 | 0 | 3 | 93 | 12,034.33 ms | 12,356.33 ms | 12,384.67 ms |

The 1–20 user mixed stages were complete HTTP 200/201 stages. The 40-user stage exceeded the 5% stop threshold and was stopped. It produced 93 transport errors and 3 CSRF 419 responses; no 429 rate-limit response occurred. The 40-user stage was not a usable capacity measurement.

The mixed counters increased by 7 row-lock waits, 2,059 ms aggregate lock wait time and 7,362 SQL questions. Buffer-pool physical reads did not increase. `Max_used_connections` remained 35. The mixed run did not produce a reliable CPU/RAM trace; the Apache child process reached about 1.7 GiB working set and 153 threads during the local run, but this is a process snapshot, not a sustained utilization trace.

### MariaDB search plan

The existing `products.name_en` B-tree index was present. A leading-wildcard `LIKE '%Mixed%'` used the index for a full 500-row scan (`Using where; Using index`). The current full search shape, including `whereHas('activeVariants')`, used a full `products` scan of 500 rows and materialized 1,500 variant rows. Because changing to prefix matching or full-text matching would alter search semantics, no index or search query change was made. This remains a recommendation, not a proven optimization.

The valid post-fix evidence is retained as `results-checkout-fixed.json`, `results-mixed-fixed.json`, and `mariadb-search-explain.txt`.

The initial write load ran three sequential rounds per concurrent visitor. Each round fetched the current cart quote and then submitted a real CSRF- and idempotency-protected retail checkout. All users used one delivery region and distinct variants within each burst. The setup checkout page is excluded from the throughput duration. Request latency is measured from the client through receipt of the body. P95 is the latency below which 95% of measured requests completed. This was a short local stress test, not a sustained host-capacity or production environment benchmark.

## Checkout results (first run, OPcache enabled)

| Concurrent checkout users | Successful submissions (201) | Submit P95 | Quote P95 | Orders/s (quote + submit rounds) |
| ---: | ---: | ---: | ---: | ---: |
| 1 | 3 | 432 ms | 284 ms | 1.8 |
| 4 | 12 | 409 ms | 250 ms | 7.6 |
| 8 | 24 | 526 ms | 389 ms | 9.5 |
| 16 | 48 | 440 ms | 358 ms | 22.6 |
| 32 | 96 | 665 ms | 661 ms | 28.1 |
| 64 | 192 | 1,571 ms | 1,091 ms | 26.8 |

All 375 checkout submissions returned 201. A direct database check verified 375 unique order numbers, 375 order items and 375 notification-outbox entries. The minimum variant stock was still 5,000 because submission does not deduct stock until staff confirmation. No duplicate submission was observed. Each submit executed a median of 37 SQL statements, and a cart quote executed 15.

MariaDB global status counters increased by 383 row-lock waits and 52,116 ms of aggregated lock wait time during checkout phases. The physical buffer-pool reads did not rise, suggesting warmed data rather than disk reads dominated this short test. The database peaked at 54 simultaneous used connections. Checkout throughput flattened at 32–64 concurrent users, while P95 more than doubled. `OrderService::persistOrder` obtains an exclusive lock on the delivery-region row; the test concentrated on the same region, making this a plausible contention hotspot alongside transaction and session writes. The test does not identify each individual row waited upon.

## Browsing and other limitations

The initial browse stage issued 11 requests at one virtual user, with 10 HTTP 200 responses and one transport failure. The harness incorrectly stopped escalation after that single failure. Repeats exposed a native Apache/PHP worker crash, not a usable browsing capacity measurement. Apache logged `AH00428: Parent: child process ... exited with status 3221225477 -- Restarting` (Windows access violation). The OPcache-enabled run also logged `VirtualProtect() failed [87] The parameter is incorrect`. Disabling the OPcache extension entirely, disabling HTTP keep-alive and setting `AcceptFilter http none` did not remove the crashes. The precise native faulting module/root cause remains unresolved; these observations do not prove application code is fault-free.

The completed repeat (`results4.json`, 10-second target stages) returned 12/13 successful responses at one user and 55/75 at five users, then no successful responses at 10, 20, 40, 64 or 96 users. The final diagnostic without OPcache (`results6.json`) returned 6/6 at one user, 27/31 at five, and 10/45 at ten, before subsequent stages lost connectivity. It was intentionally stopped after repeated worker crashes; it is incomplete. The preceding keep-alive-disabled attempt (`results5.json`) was also stopped. Transport failures are not successful throughput, even though the harness field `requestsPerSec` counts all attempts. No safe browsing concurrency or whole-system user capacity can be claimed from these runs.

The earlier catalog inefficiency was confirmed and fixed. `Product::availabilityState()` now consumes the already eager-loaded `activeVariants` relation. Leading-wildcard search remains unchanged; no proven index or search-semantic change was made.

No production requests, sustained multi-hour soak test, wholesale/coupon load matrix, media-heavy browsing, reporting/backup load or Hostinger plan benchmarking was performed. Existing per-IP rate limits must also be considered when testing customers behind shared IPs.

## Handover and evidence

- The 32-user checkout burst achieved the highest measured throughput, about 28 orders/s; 64 users succeeded but had higher latency. These short, warm, same-region bursts establish observations, not a sustainable limit or a Hostinger sizing promise. Synthetic users had no realistic human think time during checkout; browse loops paused 220 ms between requests.
- Retained sanitized JSON and native crash excerpts are in `docs/load-test-evidence/`. `results.json` contains the completed checkout run and database counters; `results4.json` the completed failed browse sweep; `results5.json` and `results6.json` are interrupted diagnostic sweeps. Secrets and response bodies were excluded from the retained evidence.
- `results-followup.json` contains the valid post-fix browse sweep. `results-checkout-fixed.json` and `results-mixed-fixed.json` contain the corrected checkout/mixed reruns. `tests/load-test/bench.mjs` is the loopback-only reusable browser harness, and `tests/load-test/guarded-server.php` requires an isolated-mode flag, `loadtest` environment, loopback host, port 33317, and a `bw_loadtest_` database name.
- Disposable scripts, fixtures, server configuration and database remain under `C:/Users/Awad/AppData/Local/Temp/bw-perf-6c56c0b982a34e77a974cb2989811afe`. They are local diagnostic artifacts, not deployment assets. The runner command was `node <temp>/bench.mjs http://127.0.0.1:<temporary-port> <temp>/fixtures.json <temp>/results.json`; subsequent runs used `bench4.mjs`, `bench5.mjs`, and `bench6.mjs` with corresponding result names. They require the guarded temporary wrapper and isolated MariaDB; do not point them at the normal application or production.
- Direct SQL after the corrected checkout/mixed run verified 202 orders, 202 distinct order numbers, 202 items, 202 idempotency rows, 202 outbox records, zero orders without items and minimum stock 5,000. Full PHPUnit and Pint were rerun after the final lock-order fix. npm build was not required because no frontend/build file changed.
- Before using these numbers for hosting decisions, resolve/reproduce the native crash in an isolated environment matching the intended production PHP/web-server configuration, then repeat browsing and mixed read/write load with longer steady stages, resource sampling and a defined acceptable latency/error threshold. The shared delivery-region lock was profiled and its ordering corrected; the catalog N+1 was fixed and the leading-wildcard search plan was inspected. CPU/RAM saturation was not established: hardware and selected peak working sets were observed, not a continuous utilization trace.
