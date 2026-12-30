# board-list Specification

## Purpose
The board page switches between the board and a list of the same cards. Built by the archived change 2026-09-28-boards-list-toggle.

## Requirements

### Requirement: A member can see the board as a list

The system MUST let a project member switch the board page between the board and a list of the
same cards, MUST show in the list every card the board shows (after the label filter) with its
column, priority and due date, in lane order and then card order, and MUST keep the choice in the
page address. Tier: V1.

#### Scenario: Switch to the list

@e2e board-list::switch-to-the-list tests/e2e/board-list.spec.ts "the list shows the board's cards and survives a reload"; unit: tests/vitest/boardListScenarios.spec.js "board-list: switch to the list" (vitest)

- **GIVEN** project "Vergunningen" has two cards in To do and one in Done
- **WHEN** a member opens its board and chooses "List"
- **THEN** a list shows the three cards, the two To do cards first, each with its column
- **AND** after a reload the page still shows the list

#### Scenario: The list follows the label filter

@e2e board-list::the-list-follows-the-label-filter tests/e2e/board-list.spec.ts "the list follows the label filter"; unit: tests/vitest/boardListScenarios.spec.js "board-list: the list follows the label filter" (vitest)

- **GIVEN** one of the three cards carries the label "Urgent client"
- **WHEN** the member picks that label in the filter and chooses "List"
- **THEN** the list shows that one card
