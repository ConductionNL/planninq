# task-from-the-client-portal Specification

## Purpose
A client of the company reports a fault or a request in the client portal, and it lands as a task the planners and technicians of the right project see.

## Requirements

### Requirement: A task may name its installation and keep photos as files

A task MAY name the installation it is about in `installation`, a reference to an installation of this register, and MAY keep up to five photos in `photos`, stored as files of the task. The task schema MUST grant its create to the app portaliq, so a client signed in to the portal can send a fault report as a task without a Nextcloud account; such a create MUST pass the project member check as any create without a user does, and the project's members MUST be stamped on it.

#### Scenario: Wilma reports a fault on her solar panels
- **GIVEN** the Mijn Zuidwaard form "Storing melden", bound to planninq's task in the project Storingen en service
- **WHEN** Wilma Brands chooses her solar panels and adds a photo of the display
- **THEN** a task in that project names her solar panels as its installation
- **AND** the photo is a file of the task
- **AND** the planners and technicians of the project see it
