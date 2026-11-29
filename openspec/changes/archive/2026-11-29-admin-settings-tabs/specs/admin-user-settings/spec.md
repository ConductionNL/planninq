## ADDED Requirements

### Requirement: The admin page is drawn in tabs [MVP]
The admin settings page MUST be one `CnAdminSettingsShell` in the board look with the tab strip board PlBeheer
draws: Algemeen, Labels, Herinneringen, Werkdagen and Codeforges, drawn as underline tabs, with only the open
tab's panel mounted. The open tab MUST be the URL fragment (`#<id>`), so a link opens it, a reload keeps it and
a change of the fragment opens the tab it names.

#### Scenario: The page opens on Algemeen
- GIVEN a Nextcloud admin opens Administration → Planninq without naming a tab
- THEN the Algemeen tab MUST be open, starting with the default project configuration and project creation
- AND the version card MUST follow Algemeen's sections

#### Scenario: The head follows the open tab
- GIVEN a Nextcloud admin on the admin page
- THEN the title MUST name the open tab ("Planninq administration: labels")
- AND the line under it MUST be the path Administration settings / Planninq / the open tab, followed by
  "visible to administrators · Planninq <version>"
- AND the head MUST carry a Documentation button to the administrators' documentation
- AND the sections MUST be drawn in one column

#### Scenario: The open tab draws without waiting for the settings read
- GIVEN a Nextcloud admin opens the admin page
- THEN the page MUST carry the settings `GET /api/settings` answers in its initial state, and the open tab MUST
  draw from it without reading them
- AND when the page carries none, the page MUST read them before it draws the tab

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
