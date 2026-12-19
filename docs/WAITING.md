
## Confirmation after changed funding terms

For profile-reserved tables, a released seat retains a separate
`confirmation_until` deadline set from the new configuration's
`reservationSeconds`. Reapplying terms preserves an earlier confirmation deadline.
The deadline survives checkpoint restoration and connection changes. A successful
new hold clears it. Expiry uses an inclusive boundary, just like hold expiry;
an earlier disconnect still wins. Practice and score-only seats do not acquire
this financial confirmation deadline.
