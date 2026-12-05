# A client follows their project by reference and postcode

## Why

Board zuidwaard/PtStart: "Je afspraak of storing volgen zonder in te loggen". A client with the
job number from the quote and their postcode sees where the work stands and when the engineer
comes, without signing in. Portaliq asks the app through `lookupByReference` (portaliq change
a-visitor-follows-a-job-by-reference-and-postcode); planninq holds the projects.

## What changes

- Project property `clientReference`: the number the client knows the work by (schema 0.19.0,
  register 0.43.0).
- `PortalContributionProvider::lookupByReference($portal, $reference, $postcode, $locale)`
  answers through `ProjectReferenceLookup`: exactly one project with that `clientReference` whose
  client (pipelinq `client.address`) holds that postcode. The answer: title, the reference, the
  phase under way, the next open appointment from today with the engineer's first name, and the
  steps. No amounts, no surnames, no internal fields. Anything else answers null.
- The provider takes an optional container; `new PortalContributionProvider()` stays plain data.
- Example set `zuidwaard`: Wilma Brands' heat pump carries `clientReference` ZI-2026-0917.
