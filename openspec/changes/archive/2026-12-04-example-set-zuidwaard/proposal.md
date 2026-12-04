## Why

workspace-demo's `business` setup shows Zuidwaard Installatietechniek, a fictitious installer of heat pumps and solar panels in the Zuiddrecht region. Its field work, crews and maintenance rounds are planned in planninq. OpenRegister ships the cast (openregister#11603), pipelinq the customers (pipelinq#4546).

## What changes

- `lib/Settings/example-sets/zuidwaard.json`, 56 objects: four projects with the columns Te plannen, Ingepland, Bezig and Klaar. Warmtepompen Havenkwartier (24 heat pumps for Woonstichting De Waard, phases per block, a crew of a technician and an apprentice), Onderhoudsronde december, solar panels on Garage Van Rijn's roof and Storingen en service. 19 field jobs with checklists, labels, hours on the finished work and the view Planning buitendienst. The customer projects find their pipelinq client by customer number, so the fragment runs after pipelinq.
- `tests/Unit/Settings/ZuidwaardFieldWorkTest.php`.

## Impact

Data only, no code.
