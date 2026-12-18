# Individual Holdem contributions

Amounts below are whole chips. Every scripted command is applied to both a live
session and a restored copy. Their resulting checkpoints must agree, and the sum
of player wallets plus the pot must remain equal to the immutable initial total.

| Scenario | Initial stacks | Total before | Settled pots | Final stacks | Total after |
| --- | --- | ---: | --- | --- | ---: |
| Three unequal all-ins | 400 / 750 / 1000 | 2150 | 1200 main, 700 side, 250 uncalled refund | 1200 / 700 / 250 | 2150 |
| Short all-in call, later bet | 400 / 750 / 1000 | 2150 | 1200 main, 700 side; 250 never committed | 1200 / 700 / 250 | 2150 |
| Four unequal all-ins | 400 / 600 / 750 / 1000 | 2750 | 1600 main, 600 side, 300 side, 250 refund | 1600 / 600 / 300 / 250 | 2750 |
| Shared royal-flush board | 400 / 750 / 1000 | 2150 | 1200 shared, 700 shared, 250 refund | 400 / 750 / 1000 | 2150 |
| One remaining funded player | 400 / 750 / 1000 | 2150 | Main and side pots won by p3; own uncalled refund retained | 0 / 0 / 2150 | 2150 |
| Net winner has the smaller final stack | 400 / 1000 | 1400 | Fold award and uncalled return to p1 | 410 / 990 | 1400 |

Executable scenarios: `tests/Games/Holdem/IndividualStacksTest.php`, methods
`testThreeUnequalAllInsConserveMainSideAndUncalledPotsAcrossRotation`,
`testShortAllInCallAndLaterBetRetainAnUncommittedRemainder`,
`testFourInitialStacksProduceTwoSidePotsAndOneRefund`,
`testSharedBoardTieReturnsEachContributionAndSharesNetRank`,
`testZeroFinalStacksEndTheMatchAndStillAppearInSettlement` and
`testNetWinnerCanHaveFewerFinalChipsThanTheLoser`.

The first scenario advances to the next hand with p2 on the button. p3 remains
eligible with 250 despite the original 400 admission minimum. The zero-stack case
finishes early and includes both zero returns in settlement. A pending player cut
and a replacement controller are separately restored without changing allocation.

The PostgreSQL integration's `tests/IndividualBuyInTest.php` exercises the same
400/750/1000 admission through actual profiles, reservations and a secure uniform
shuffle. It checks 4300 half-chip units before and after settlement. Three profiles
funded with 1500 whole chips each still own 9000 half-chip units after settlement;
all play reserves are zero. Replaying settlement changes no persistence digest.

Negative cases reject 399, 1001, a missing choice, conflicting scalar/map values,
missing or additional participants, contributions below the big blind, overflow,
unsupported profiles, `continuous_table` and altered saved allocations. Failed
admission creates neither a seat nor a reserve. Public table seats show the chosen
contribution so consent is reviewable before starting.
