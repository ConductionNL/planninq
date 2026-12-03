## ADDED Requirements

### Requirement: The client's portal pages read in the reader's language

The words of the `client` and `customer` manifest that a visitor reads (page and block labels, the
page group and the status value names) MUST be catalogue keys translated through planninq's own
IL10N for the language of the request, which portaliq sets to the portal's language. A Dutch portal
MUST read them in Dutch and an English one in English. Identifiers, field names and tones MUST NOT
be translated.

#### Scenario: Wilma Brands reads Mijn Zuidwaard in English
- GIVEN a portal with locales nl and en
- WHEN the client's overview is read with `?lang=en`
- THEN the blocks read "Your appointments", "My project" and "Everything about your project", and an active project reads "Under way"

#### Scenario: The same overview in Dutch
- GIVEN the same portal
- WHEN the overview is read in Dutch
- THEN the blocks read "Je afspraken", "Mijn project" and "Alles over je project", and an active project reads "Loopt"
