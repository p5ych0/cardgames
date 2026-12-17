# Card game families and host requirements

Research checked on 2026-12-17. This is a representative survey of 18 games and
rulesets selected to expose different mechanics, not a claim to catalogue every
card game or every regional variant. A named game is not a unique specification:
the edition, variant and optional rules must be part of a model's identity.

Publisher and federation rules are preferred below. Pagat supplies detailed
traditional rules where there is no single worldwide governing authority. The
last column is an architectural conclusion for this project, not a claim that
CardGames currently implements the mechanic.

## Evidence matrix

| Ruleset and source | Players and cards in the surveyed version | Distinguishing requirement for a game model |
| --- | --- | --- |
| [Duplicate bridge, WBF Laws 1, 4, 7, 45 and 77](https://www.worldbridge.org/wp-content/uploads/2017/03/2017LawsofDuplicateBridge-withhighlights.pdf) | Four players, two partnerships, 52 cards. | Auction and play are distinct phases. Declarer directs dummy's plays; the actor need not be the owner of the hand. Board scoring and competition scoring are different layers. |
| [French Tarot, FFT](https://www.fftarot.fr/assets/documents/ReglementFFT_DonnesLibres.pdf) | Three, four or five players; 78 cards. | Deal size and the dog depend on player count. Contracts change treatment of the dog. The five-player game can use a called partner. Fractional card values and contract-dependent scoring need exact arithmetic. |
| [Schnapsen, Pagat](https://www.pagat.com/marriage/schnaps.html) | Two players; 20 cards. | Closing the stock changes drawing and follow-suit obligations while play continues. A declaration can end a hand. Closing a stock is not a generic pause or a session end. |
| [Classic partnership Canasta, Pagat](https://www.pagat.com/rummy/canasta.html) | Four players; two standard packs and four jokers, 108 cards. Other variants have different setups. | Duplicate physical copies, wildcards, partnership melds, a frozen discard pile, minimum opening meld values and conditional permission to go out. |
| [Podkidnoy Durak, Pagat](https://www.pagat.com/beating/podkidnoy_durak.html) | Commonly two to six players; a 36-card pack. | Attack, defence and additional attackers replace a simple alternating turn. Replenishment order matters. Players can leave play while the game continues; the result can identify a loser rather than a single winner. |
| [Dou Dizhu, Pagat](https://www.pagat.com/climbing/doudizhu.html) | The three-player version uses 54 cards; the four-player variant uses two packs and four jokers. | Bidding assigns an asymmetric landlord role and temporary opposing team. Hands have different sizes. Combination comparison, passes and multipliers depend on the variant. |
| [Scopa, Pagat](https://www.pagat.com/fishing/scopa.html) | The surveyed individual/partnership forms use two or four players and 40 cards. | A player can capture a chosen set of table cards; hands are replenished in batches. Scoring combines several categories. A min/max interval alone cannot express a selected configuration allowing only two or four players. |
| [Koi-Koi, Nintendo's Mario Hanafuda rules](https://assets.nintendo.eu/image/upload/NAL/Documents/Hanafuda_Manual_MarioCards_UKV.pdf) | Two players; 48 flower cards. This booklet describes a twelve-game match. | Matching uses months and scoring sets instead of conventional suit/rank ordering. After a scoring set, a player may end the hand or risk continuing. Hand completion and match completion differ. |
| [UNO, Mattel instruction sheet 42001](https://service.mattel.com/instruction_sheets/42001.pdf) | Two to ten players; proprietary coloured/action cards. Use this edition's inventory and rules, not an assumed universal UNO deck. | Reverse, skip, draw penalties and colour choices alter control flow. Round scoring is separate from the match target. Edition-specific rules must not become host defaults. |
| [Tournament poker procedures, Poker TDA 2026](https://www.pokertda.com/view-poker-tda-rules/) | Table size and deck construction belong to the selected poker variant. TDA procedures alone do not define that variant. | Betting eligibility, all-ins, separate side pots, split awards, elimination and table changes require model state beyond hands and a scalar score. |
| [Klondike, Bicycle](https://bicyclecards.com/how-to-play/klondike/) | One player; a standard 52-card pack. | Tableau columns, foundations, face-up/face-down positions and moving sequences are essential. A host must not require an opponent or treat every zone as an unordered hand. |
| [Dominion, Rio Grande second-edition rules](https://www.riograndegames.com/wp-content/uploads/2016/09/Dominion2nd.pdf) | Base play is for two to four; each player has a deck and shares a configured supply. | Gain, trash, discard and reshuffle change deck membership throughout play. End conditions are checked at a specified turn boundary. The supply and all player decks belong to one coherent game state. |
| [Hanabi, R&R Games](https://www.rnrgames.com/Content/RRGames/images/ProductRules/hanabiRules.PDF) | Two to five players; cooperative play with coloured/numbered cards. | Players see other players' hands but not their own. Clues are constrained actions with a shared resource. A final-turn countdown and a shared result defeat the assumption that every viewer sees their own cards and competes individually. |
| [Tichu, Fata Morgana](https://fatamorgana.ch/media/pages/fatamorgana/tichu/english-rules/ee9126a1b5-1703236359/tichu_e.pdf) | Four players in partnerships; 56 cards including four special cards. | Bombs permit actions outside normal turn order. The published FAQ distinguishes interrupt priority from a reaction-speed contest. Simultaneous passing, declarations and partnership finishes need explicit phase rules. |
| [Bohnanza, Rio Grande](https://www.riograndegames.com/wp-content/uploads/2013/02/Bohnanza-Rules.pdf) | The booklet's base rules are for three to five players; separate variants cover other counts and card compositions. | Hand order is binding. Negotiated trades and donations involve other players during a turn. The host must not automatically sort cards or model every transfer as an immediate unilateral action. |
| [Sushi Go!, Gamewright](https://gamewright.com/pdfs/Rules/SushiGoTM-RULES.pdf) | Two to five players; 108 custom cards, with initial hand size dependent on player count. | Choices remain private until all players have committed; then cards are revealed and hands passed. Round scoring and end-of-match scoring have different timing. |
| [Spit / Speed, Pagat](https://www.pagat.com/patience/spit.html) | Two players using standard cards. | Players act concurrently without alternating turns. Faithful reaction-speed play needs a suitable input/timing adapter; a sequential line-based CLI is insufficient. |
| [Magic: The Gathering, Comprehensive Rules, 2026-11-06](https://media.wizards.com/2026/downloads/MagicCompRules%2020261106.pdf) | Format-dependent participants and constructed card sets. | Priority, a stack, triggered/replacement effects, tokens and owner/controller distinctions need a programmable rule model. Under rule 400.7 a zone change normally creates a new rules object: stable physical-card identity cannot also be its rules-object identity. |

The WBF publishes amendments separately from its base laws; consult the
[official laws page](https://www.worldbridge.org/regulations/2017-laws-of-duplicate-bridge/)
when selecting an actual bridge ruleset. Likewise, source links establish the
surveyed versions, not automatic compatibility with later editions.

## Consequences for the architecture

1. **Rules must be executable model behaviour.** A descriptor is useful for
   discovering player limits, setup choices and capabilities. It cannot replace
   legality checks, conditional dealing, effect resolution or scoring. A single
   configuration containing deck size, cards per player and a win threshold is
   not a universal game model.
2. **Player count is a constraint, not the whole seating model.** Express the
   minimum, maximum, exact allowed counts where needed, team requirements,
   participant roles and dependencies between options and deck capacity.
3. **There is no universal next-player formula.** A model must identify who may
   act now, including several eligible actors, pending responses, interrupts and
   private simultaneous choices. The host routes a command; it does not rotate
   seats or decide when a turn has ended.
4. **Cards need locations and perspectives.** A stock, hand, open table,
   captured pile, shared market or ordered tableau can have different visibility,
   ownership and order rules. Rendering must be a projection for a particular
   viewer, not a generic printout of a player's own hand.
5. **A match is larger than a deal.** An action, trick, bout, hand, round and
   match may each have a different completion condition. Domain pause/resume,
   forfeiture, a blocked position and closing the terminal are separate events.
6. **Scores are structured results.** Preserve components, penalties, teams,
   exact values, ties and tie-breaks. Do not infer the winner by taking the largest
   number. Some games produce a shared outcome, several award winners or only a
   loser; tournament aggregation may live outside a single game model.
7. **A save must capture the whole rules state.** Include every deck, catalog
   identity, phase, commitments, pending effect, counter and deadline, plus the
   ruleset version. Future shuffles need an explicit random-state or recorded-
   outcome policy; remembering the initial stock order is not enough for replay.
8. **Transport capability is separate from rule expressiveness.** A model can
   describe a simultaneous or real-time game while the current CLI still cannot
   host it faithfully. Unsupported capability must remain explicit.

These requirements and the implementation gaps are tracked in
[the game model contract](GAME-MODEL-CONTRACT.md). This survey does not implement
the listed games, and the presence of CardDeck primitives does not imply that
their game rules are already supported.
