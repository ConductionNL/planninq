## ADDED Requirements

### Requirement: A client may follow their project by its reference and their postcode

The provider MUST answer `lookupByReference` only for exactly one project whose `clientReference`
equals the reference and whose client's address holds the postcode. The answer MUST carry the
project title, the reference, where it stands (the phase under way, else the first one to come),
the next open appointment from today with the engineer's first name only, and the steps; it MUST
NOT carry amounts, surnames, addresses or internal fields. Every other case MUST answer null, and
a postcode that does not match MUST NOT read the project's phases or tasks.

#### Scenario: Wilma Brands on the day of the commissioning
- GIVEN project Warmtepomp Dijkweg 14 with `clientReference` ZI-2026-0917 for a client at 2999 DA
- WHEN the provider is asked for ZI-2026-0917 and 2999DA in Dutch
- THEN it answers Stand "Inbedrijfstelling en uitleg", Volgende afspraak "Vandaag: ..." and Monteur "Kees"

#### Scenario: Another postcode
- GIVEN the same project
- WHEN the provider is asked for ZI-2026-0917 and 2999DB
- THEN it answers null
