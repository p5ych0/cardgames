# Table, history and shuffle measurements

## Local table list, 19 December 2026

`php scripts/benchmark-tables.php` measures five complete public listings of
waiting Trainer tables in the synchronous file store. Each listing checks
the count and order of the IDs. The same script ran on revision `6cdd579`
and the revised store under PHP 8.5.11 in Docker Compose.

| Tables | Document loads per list, before / after | Before median (range), ms | Final median (range), ms |
| --- | --- | --- | --- |
| 100 | 101 / 1 | 199.18 (146.26-206.82) | 13.26 (12.43-13.62) |
| 1000 | 1001 / 1 | 21751.09 (14042.89-27508.79) | 124.74 (118.46-131.47) |

Two earlier five-sample runs of the single-read implementation measured
medians of 23.40 and 11.82 ms at 100 tables, and 166.15 and 161.03 ms at
1000 tables. The final run includes the restriction to committed scans.

The old traversal read the ID list and then reloaded the full file for each
ID. `FileTableStore::tables()` decodes each table from the same catalogue
snapshot. The file lock ends before projection. These timings include local
deserialisation and projection on a shared machine. The load counts follow
from the traversal and describe logical document reads, independent of the
filesystem cache. HTTP, PostgreSQL and games in progress have different costs.

For an active table, a separate probe alternated seven pairs of PHP processes
using `TableScenario::start()` with the default two-player practice Holdem
setup and the memory store. Each process warmed up the participant view and
then called `TableService::view($table->id, $scenario->alice)->toArray()` 100
times before the first move. Every projection matched the participant's initial
view and the checkpoint remained unchanged. Reusing the round in that view
and checking next-round consent only for a proposed `next` action cut median
CPU time per batch from 603.83 to 485.86 ms. Median elapsed time went from
723.13 to 599.59 ms. A repeat after strengthening account validation measured
475.47 to 363.53 ms of CPU time and 482.51 to 366.24 ms of elapsed time.
These batches include restoration and serialisation. The spread across runs
reflects changing load on the shared machine.

## Paired PHP shuffle measurements, 19 December 2026

The [paired results](shuffle-benchmark-paired.json) use the actual PHP
strategies. Each of 675,000 permutations was measured immediately after
shuffling and then again after a cut of 4 through N-4 cards from a separate
stream. Seeds 20261218, 20261220 and 20261222 contributed 25,000 trials each
per size and strategy. The cut stream uses the next integer seed in each case.
All 27 cut series reproduced the exact counts in the
[earlier measurements](shuffle-benchmark.json).

The JSON keeps its historical labels. `hindu-current` denotes the older 7
passes with packets of 1-7. `hindu-candidate` denotes today's `hindu` strategy
with 35 passes and packets of 1-12. In each column the third measurement
comes from the actual `uniform` strategy. The same-suit rate compares the
first and third cards dealt from the end of a suit-ordered pack. Adjacency
counts pairs that retain their original order and remain neighbours.

| Cards | Stage | Same-suit rate, old / current / uniform | Mean adjacent pairs, old / current / uniform |
| --- | --- | --- | --- |
| 32 | uncut | 0.494107 / 0.224227 / 0.228160 | 5.560013 / 1.105320 / 0.967253 |
| 32 | cut | 0.318000 / 0.225053 / 0.225187 | 5.392947 / 1.101880 / 0.967907 |
| 36 | uncut | 0.559613 / 0.231640 / 0.228827 | 6.198627 / 1.120547 / 0.968227 |
| 36 | cut | 0.346080 / 0.228587 / 0.228360 | 6.033533 / 1.115333 / 0.972133 |
| 52 | uncut | 0.794253 / 0.253107 / 0.238613 | 8.676067 / 1.242027 / 0.976827 |
| 52 | cut | 0.459587 / 0.243373 / 0.234080 | 8.512600 / 1.233907 / 0.975880 |

The current parameters reduced both absolute errors against the theoretical
uniform values at all three sizes, with and without the cut. With 52 cards
even the cut pack retained 1.234 adjacent pairs on average, above the
uniform expectation of 51/52. Keep `hindu` limited to friendly play.
Competitive and profile-reserved tables require server-side `uniform`.

## Earlier stages A/B

These before/after measurements were collected at stages A/B. Later typed setup
and table extensions are covered by the final regression gate, but these timing
and byte-size samples are not presented as fresh post-H measurements.

PHP 8.5.11, CardDeck dev-main from the existing Composer lock, isolated Docker Compose container. No private checkpoints or sample files are included.

The long-match workload used 200 real Sochi all-pass hands, pool 500 and flat progression. Each boundary was persisted; hands 1, 50, 180, 182, 199 and 200 were reloaded. An independent score calculation and terminal-action checks passed. The final compact checkpoint occupied 255171 bytes.

The final exact scores were p1 = -50/3, p2 = -380/3, p3 = 430/3. With maximum-length player IDs the logical checkpoint occupied 917958 bytes and round-tripped successfully. Larger valid states use bounded private segments.

The latency workload repeats the final command of hands 1, 50 and 200 twenty times. Nine recipients are three participants and six spectators. Restore always validates full history. Lock-held timing starts after successful flock and ends immediately before release. No Composer or subprocess work occurs per move.

| Hand | Operation | Before p50/p95, ms | Session memo p50/p95, ms |
| --- | --- | --- | --- |
| 1 | restore_ms | 0.747 / 0.939 | 1.397 / 1.481 |
| 1 | act_ms | 2.319 / 3.659 | 4.519 / 4.865 |
| 1 | view_1_ms | 0.567 / 0.714 | 1.074 / 1.226 |
| 1 | view_9_ms | 5.118 / 5.650 | 9.827 / 10.534 |
| 1 | lock_held_1_ms | 4.712 / 5.924 | 8.478 / 9.359 |
| 1 | lock_held_9_ms | 9.230 / 9.801 | 14.099 / 14.695 |
| 50 | restore_ms | 12.115 / 14.117 | 15.580 / 18.091 |
| 50 | act_ms | 46.995 / 50.627 | 21.933 / 36.685 |
| 50 | view_1_ms | 11.812 / 14.293 | 2.177 / 3.319 |
| 50 | view_9_ms | 105.714 / 113.810 | 19.152 / 22.721 |
| 50 | lock_held_1_ms | 84.469 / 89.650 | 56.507 / 74.326 |
| 50 | lock_held_9_ms | 185.845 / 193.956 | 72.581 / 77.600 |
| 200 | restore_ms | 48.221 / 95.274 | 63.044 / 128.166 |
| 200 | act_ms | 194.024 / 292.887 | 88.843 / 171.957 |
| 200 | view_1_ms | 49.887 / 107.829 | 8.101 / 11.106 |
| 200 | view_9_ms | 455.913 / 743.183 | 69.669 / 116.371 |
| 200 | lock_held_1_ms | 371.549 / 623.610 | 235.894 / 395.099 |
| 200 | lock_held_9_ms | 767.907 / 1319.482 | 306.471 / 567.945 |

Peak benchmark memory: before 27262976 bytes; session memo 27262976 bytes. Timings are observations on this machine, not latency guarantees.

### Historical Hindu comparison with a cut

The real PHP strategies used all three specified seeds, 25000 attempts per series and independent continuing cut streams. The selected candidate improved both pooled absolute errors for every deck size. It is not proven uniform; protected tables still require uniform shuffle.

| Cards | Same suit, old / current / uniform reference | Adjacent pairs, old / current / reference |
| --- | --- | --- |
| 32 | 0.318000 / 0.225053 / 0.225806 | 5.392947 / 1.101880 / 0.968750 |
| 36 | 0.346080 / 0.228587 / 0.228571 | 6.033533 / 1.115333 / 0.972222 |
| 52 | 0.459587 / 0.243373 / 0.235294 | 8.512600 / 1.233907 / 0.980769 |

Reproduce with `php scripts/benchmark-shuffles.php`. For history, run `php scripts/benchmark-history.php` once, then pass its private directory to the same command to measure the saved samples. Keep that directory private; it contains cards and RNG keys.
