# History and shuffle measurements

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

## Hindu comparison

The real PHP strategies used all three specified seeds, 25000 attempts per series and independent continuing cut streams. The selected candidate improved both pooled absolute errors for every deck size. It is not proven uniform; protected tables still require uniform shuffle.

| Cards | Same-suit: current / candidate / uniform reference | Adjacent pairs: current / candidate / reference |
| --- | --- | --- |
| 32 | 0.318000 / 0.225053 / 0.225806 | 5.392947 / 1.101880 / 0.968750 |
| 36 | 0.346080 / 0.228587 / 0.228571 | 6.033533 / 1.115333 / 0.972222 |
| 52 | 0.459587 / 0.243373 / 0.235294 | 8.512600 / 1.233907 / 0.980769 |

Reproduce with `php scripts/benchmark-shuffles.php`. For history, run `php scripts/benchmark-history.php` once, then pass its private directory to the same command to measure the saved samples. Keep that directory private; it contains cards and RNG keys.
