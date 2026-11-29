## ADDED Requirements

### Requirement: The admin page is drawn in tabs [MVP]
The admin settings page MUST be one `CnAdminSettingsShell` in the board look with the tab strip board PlBeheer
draws: Algemeen, Labels, Herinneringen, Werkdagen and Codeforges, drawn as underline tabs, with only the open
tab's panel mounted. The open tab MUST be the URL fragment (`#<id>`), so a link opens it, a reload keeps it and
a change of the fragment opens the tab it names.

#### Scenario: The page opens on Algemeen
- GIVEN a Nextcloud admin opens Administration → Planninq without naming a tab
- THEN the Algemeen tab MUST be open
- AND the version card MUST be its first card, followed by the default project configuration and project creation

#### Scenario: A link opens the Labels tab
- GIVEN a Nextcloud admin opens the admin page with the Labels tab named in the address
- THEN the Labels tab MUST be open and show Label management
- AND the tab MUST carry the number of labels
- AND the sections of the other tabs MUST NOT be mounted

#### Scenario: Each moved section has its own tab
- GIVEN the admin page
- THEN the due-date reminder section MUST be on Herinneringen, the working calendar on Werkdagen and the code
  forges on Codeforges
- AND every other section MUST stay on Algemeen
