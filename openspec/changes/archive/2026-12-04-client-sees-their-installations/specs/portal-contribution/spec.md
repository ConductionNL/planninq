## ADDED Requirements

### Requirement: A client sees what was installed at their address (REQ-PC-013)

The `client`/`customer` manifest MUST carry a collection of the
installations whose `client` equals the account's client claim, projecting
only name, address, status, installed on, in use from, warranty in years and
note, and its overview MUST list them as rows with their status in words and
a sub line: while planned or being installed the address, when it goes into
use and the warranty; once in use the address, when it was placed and the note.

#### Scenario: Wilma on the day of the commissioning

- GIVEN Wilma Brands signed in on the installer's portal, her heat pump being installed and in use from today, her solar panels in use since June 2024
- WHEN she opens `/mijn`
- THEN "Je installaties" lists "Warmtepomp Thermoflux 8 kW, buffervat 200 l" as "In aanbouw" with "Dijkweg 14 · in bedrijf vanaf" today "· garantie 5 jaar"
- AND "Zonnepanelen, 12 stuks 430 Wp" as "In gebruik" with "Dijkweg 14 · geplaatst" in June 2024 "· opbrengst dit jaar 4.620 kWh"

#### Scenario: another client's installation stays out

- GIVEN Garage Van Rijn's planned roof panels
- WHEN Wilma opens `/mijn`
- THEN they are not listed
