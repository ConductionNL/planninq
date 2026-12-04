## ADDED Requirements

### Requirement: A client sees who comes on the next visit (REQ-PC-014)

The `client`/`customer` manifest MUST carry a collection of the client's visits
that projects the person responsible and the people who come along only as
`render: user` columns, so the portal answers their names and never their user
ids. The project page MUST show the next visit still to come (status open or in
progress, earliest start first) with the initials of the person responsible,
the sentence "{name} is coming, with {names}" in the reader's language and the
note the planner wrote for the client; without a coming visit the block MUST
leave the page.

#### Scenario: Wilma on the day of the commissioning

- GIVEN Wilma Brands' survey and both mounting days done, and the commissioning today open, assigned to Kees Rozendaal with Niek van Doorn and Youssef Haddaoui, its client note "eerste monteur warmtepompen, F-gassen gecertificeerd · hij belt een half uur voor hij er is"
- WHEN she opens her project page in Dutch
- THEN "Wie er komt" shows "KR", "Kees Rozendaal komt, met Niek van Doorn en Youssef Haddaoui" and that note
- AND no user id of the three reaches her browser

#### Scenario: in English

- WHEN the page is in English
- THEN the block reads "Who is coming" and "Kees Rozendaal is coming, with Niek van Doorn and Youssef Haddaoui"
