# Portal words in the reader's language

## Why

Mijn Zuidwaard on `?lang=en` showed planninq's blocks in Dutch (Je afspraken, Mijn project, Loopt):
the client manifest held Dutch literals, while portaliq already asks a contributing app in the
portal's language (it forces that language for the provider call) and expects the app to translate
its own words with its IL10N. Noted by demo-portals, 3 Dec 2026.

## What changes

- The client manifest's words (page and block `label`s, the page `group`, the status `valueLabels`)
  are written in English, the catalogue's source language.
- `PortalManifestWords` translates every `label`, `group` and `valueLabels` entry of a manifest
  through planninq's IL10N; ids, fields and tones stay as they are.
- `PortalContributionProvider::clientContribution()` runs the client manifest through it with the
  translator of the current request (resolved per call). Without a container it stays English.
- 17 new catalogue keys, translated in every required locale; Dutch reads exactly as before.
- The contractor (`external-employee`) manifest is unchanged.
