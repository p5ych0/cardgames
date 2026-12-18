# Engineering rules

- Keep game state, decks, dealers, random streams, chip ledgers and dice owned by
  one session. Never retain mutable static properties, function-local static
  variables, globals or request/session objects in worker-wide services.
- Stateful operations belong to instance services with explicit dependencies.
  Stateless value calculations and named constructors may remain static.
  Do not introduce shallow cloning as a substitute for ownership boundaries.
- Register custom module factories for session-specific dependencies. Factories
  must return fresh modules with a stable definition. Shared module objects and
  clocks must be immutable; closures must not capture another session's state.
- Commands, projections and restoration must preserve transactional isolation.
  Failed commands must not commit cards, scores, randomness or revisions.
  Restoration must not consume randomness. Check concurrent and stale commands.
- At most 300 source lines per PHP file and 40 per function, method or closure,
  including tests. The method budget includes declaration and closing line.
  These are project policies, not limits imposed by PSR-12.
- Do not meet budgets by compressing statements onto one line or creating
  arbitrary numbered fragments. Use descriptive names and cohesive operations.
- Require strict types, explicit imports, typed parameters/properties/returns
  and strict comparisons. Resolve every rule violation; do not suppress checks
  or raise budgets to accommodate a change.
- Import every class through `use`, including PHP exceptions and attributes;
  do not use inline fully qualified class names. Mark scalar secret parameters
  with `SensitiveParameter` on contracts and implementations.
- Keep command adapters, application services, policies, persistence interfaces
  and serializers separate. Use typed values for money and lifecycle results.
  Reuse existing behavior before introducing another service.
- Multiple related writes share one transaction. Nested services never commit
  their caller's transaction. External provider I/O and notifications run only
  after the outer commit; durable work belongs in an outbox.
- Recheck `scripts/rules.php` after refactoring and formatting. Extend the
  checker mutation tests when changing an enforced rule.
- Add meaningful positive, negative, checkpoint and cross-session regressions
  for behavioral changes. Validate physical-card conservation, private views,
  exact intermediate/final scoring, dealer transitions and custom shufflers.
- Run the complete gate with `bash scripts/coverage.sh` through Docker Compose
  before publishing. Report actual tests, assertions and PCOV line coverage.
  PCOV is not branch coverage; do not imply an Octane deployment was tested
  unless that deployment was actually exercised.
- Keep public documentation in English and document supported rule conventions
  and remaining profile limits. Keep protocol/rules versions at 1 while this
  first, unreleased design is being completed; no migration layer is required.
- Preserve unrelated changes. Check the working tree before installing or
  publishing changes; never overwrite another contributor's work.
