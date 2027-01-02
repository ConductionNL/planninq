<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// AppHost canonical route table (ADR-040): dashboard#page + #catchAll, the
// settings#index/create/load API, the per-user preferences#* endpoints, and the
// observability metrics#index / health#index routes are all provided by
// \OCA\OpenRegister\AppHost\Routes::standard(). Planninq's domain routes are
// appended as $extra (inserted before the SPA catch-all so they keep priority).
// Every unversioned API route is also served under /api/v1/; see ApiPathAliases.
return \OCA\Planninq\Middleware\Support\ApiPathAliases::withVersionedAliases(\OCA\OpenRegister\AppHost\Routes::standard([
    // The OpenAPI document of planninq's own API, public, served under /api/v1/ too.
    ['name' => 'openApi#show', 'url' => '/api/openapi.json', 'verb' => 'GET'],
    // The read-only board an access link opens, for people without an account (projects-public-share task 2.1).
    ['name' => 'publicBoard#show', 'url' => '/public/{anchor}', 'verb' => 'GET', 'requirements' => ['anchor' => '[A-Za-z0-9]+']],
    // Per-user notification settings — planninq-specific, NOT in the canonical set.
    // First-time setup wizard (ADR-042) - the standard CnSetupWizard contract.
    ['name' => 'setup#status',    'url' => '/api/setup/status',            'verb' => 'GET'],
    ['name' => 'setup#runAction', 'url' => '/api/setup/action/{actionId}', 'verb' => 'POST', 'requirements' => ['actionId' => '[a-z0-9\\-]+']],
    ['name' => 'setup#saveConfig', 'url' => '/api/setup/config',           'verb' => 'POST'],
    ['name' => 'settings#updateUser', 'url' => '/api/settings/user', 'verb' => 'POST'],
    // tasks-create-by-email task 1.2: the admin's "Test connection" for the intake mailbox.
    ['name' => 'mailIntake#test', 'url' => '/api/settings/mail-intake/test', 'verb' => 'POST'],
    // Task 2.1 of retention-on-planninq-records: the selection-list category per schema.
    ['name' => 'retentionSettings#index', 'url' => '/api/settings/retention', 'verb' => 'GET'],
    ['name' => 'retentionSettings#update', 'url' => '/api/settings/retention', 'verb' => 'PUT'],
    // Task 2.1 of openproject-portfoliq-link: what the link offers the current person.
    ['name' => 'openProject#status', 'url' => '/api/openproject/status', 'verb' => 'GET'],
    ['name' => 'openProject#portfolios', 'url' => '/api/openproject/portfolios', 'verb' => 'GET'],
    ['name' => 'openProject#link', 'url' => '/api/portfolios/{id}/openproject-link', 'verb' => 'POST'],
    ['name' => 'openProject#unlink', 'url' => '/api/portfolios/{id}/openproject-link', 'verb' => 'DELETE'],

    // Project creation policy check — enforces allow_project_creation server-side.
    ['name' => 'project#checkCreatePolicy', 'url' => '/api/projects/check-create-policy', 'verb' => 'GET'],
    // Project create proxy — C1: enforces policy then calls OR ObjectService server-side.
    ['name' => 'project#keyAvailable', 'url' => '/api/projects/key-available', 'verb' => 'GET'],
    ['name' => 'project#create', 'url' => '/api/projects', 'verb' => 'POST'],
    // Leave-project proxy — C3: allows non-owner members to remove themselves (_rbac: false).
    ['name' => 'project#leaveProject', 'url' => '/api/projects/{projectId}/leave', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],
    // Multi-object actions done on the server, each one write path instead of a browser run of requests.
    ['name' => 'projectAction#deleteProject', 'url' => '/api/projects/{projectId}', 'verb' => 'DELETE', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'projectAction#shipRelease', 'url' => '/api/releases/{releaseId}/ship', 'verb' => 'POST', 'requirements' => ['releaseId' => '[^/]+']],
    ['name' => 'iteration#close', 'url' => '/api/iterations/{iterationId}/close', 'verb' => 'POST', 'requirements' => ['iterationId' => '[^/]+']],
    ['name' => 'projectAction#deleteTaskTree', 'url' => '/api/tasks/{taskId}', 'verb' => 'DELETE', 'requirements' => ['taskId' => '[^/]+']],
    ['name' => 'projectAction#movePhase', 'url' => '/api/projects/{projectId}/phases/move', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'projectAction#schedule', 'url' => '/api/projects/{projectId}/schedule', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'projectAction#addAction', 'url' => '/api/log-entries/{entryId}/actions', 'verb' => 'POST', 'requirements' => ['entryId' => '[^/]+']],
    ['name' => 'boardOrder#orderTasks', 'url' => '/api/projects/{projectId}/tasks/order', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'boardOrder#orderColumns', 'url' => '/api/projects/{projectId}/columns/order', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'boardOrder#removeColumn', 'url' => '/api/columns/{columnId}/remove', 'verb' => 'POST', 'requirements' => ['columnId' => '[^/]+']],
    ['name' => 'projectAction#duplicateTask', 'url' => '/api/tasks/{taskId}/duplicate', 'verb' => 'POST', 'requirements' => ['taskId' => '[^/]+']],

    // Label management (admin-only) — usage listing + cascade delete.
    // Admin posture enforced by NC SecurityMiddleware (no #[NoAdminRequired]
    // on the controller methods) plus an explicit isCurrentUserAdmin() check.
    ['name' => 'label#index', 'url' => '/api/labels', 'verb' => 'GET'],
    ['name' => 'label#destroy', 'url' => '/api/labels/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],

    // Dependency edge create — server-side cycle/self/duplicate/cross-project validation.
    ['name' => 'dependency#create', 'url' => '/api/dependencies', 'verb' => 'POST'],
    // Dependency edge delete — project-member guarded.
    ['name' => 'dependency#destroy', 'url' => '/api/dependencies/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],

    // Microsoft Project plan import: preview (writes nothing), then import. Owner or admin, checked per project.
    ['name' => 'projectImport#preview', 'url' => '/api/projects/{projectId}/import/msproject/preview', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'projectImport#import', 'url' => '/api/projects/{projectId}/import/msproject', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'boardImport#tools', 'url' => '/api/import/boards', 'verb' => 'GET'],
    ['name' => 'boardImport#import', 'url' => '/api/import/boards/{tool}', 'verb' => 'POST', 'requirements' => ['tool' => '[a-z0-9-]+']],
    // projects-templates-shared-workflow 1.2: copy a project, or start one from a template.
    ['name' => 'projectCopy#copy', 'url' => '/api/projects/{projectId}/copy', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],

    // Whole-project export to a zip in the requester's Files (project-data-export). Owner or manager, checked per project.
    ['name' => 'projectExport#create', 'url' => '/api/projects/{id}/export', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],

    // Case handover: copy a project's files and metadata to its linked case. Owner or admin, checked per project.
    ['name' => 'caseHandover#status', 'url' => '/api/projects/{projectId}/case-handover', 'verb' => 'GET', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'caseHandover#handOver', 'url' => '/api/projects/{projectId}/case-handover', 'verb' => 'POST', 'requirements' => ['projectId' => '[^/]+']],

    // Read-only per-project timeline (Gantt) — RBAC-scoped through OR ObjectService.
    ['name' => 'timeline#forProject', 'url' => '/api/projects/{projectId}/timeline', 'verb' => 'GET', 'requirements' => ['projectId' => '[^/]+']],
    // Several projects on one axis (portfolio timeline), same RBAC-scoped read per project.
    ['name' => 'timeline#forProjects', 'url' => '/api/timeline', 'verb' => 'GET'],
    // The capacity report in one response, for the declared Portfolio page (planninq#2063).
    ['name' => 'capacity#index', 'url' => '/api/capacity', 'verb' => 'GET'],
    // Cumulative flow and lead/cycle time, replayed from the audit trail (portfolio-flow-reports).
    ['name' => 'flow#forProject', 'url' => '/api/projects/{projectId}/flow', 'verb' => 'GET', 'requirements' => ['projectId' => '[^/]+']],
    ['name' => 'flow#forPortfolio', 'url' => '/api/portfolios/{portfolioId}/flow', 'verb' => 'GET', 'requirements' => ['portfolioId' => '[^/]+']],

    // School timetable (school-timetable-target, decision D10): signed-in users
    // read a cohort's, group's or teacher's sessions; admins upsert a batch by hand.
    ['name' => 'timetable#sessions', 'url' => '/api/timetable/sessions', 'verb' => 'GET'],
    ['name' => 'timetable#upsert', 'url' => '/api/timetable/sessions/upsert', 'verb' => 'POST'],
    // Admins publish a source's draft lessons in a window (timetable-draft-review).
    ['name' => 'timetable#publish', 'url' => '/api/timetable/sessions/publish', 'verb' => 'POST'],
    // Admins upload the activities and rooms sheets for the timetable generator (timetabling-generator 2.2).
    ['name' => 'timetableInput#upload', 'url' => '/api/timetable/input/upload', 'verb' => 'POST'],
    // Admins start a generator run for a timetable scenario (timetabling-generator 5.2).
    ['name' => 'timetableScenario#generate', 'url' => '/api/timetable/scenarios/{id}/generate', 'verb' => 'POST'],
    // Admins take the current timetable into an imported scenario (timetabling-generator 6.1).
    ['name' => 'timetableScenario#importCurrent', 'url' => '/api/timetable/scenarios/{id}/import', 'verb' => 'POST'],
    // Admins publish a scenario as draft lessons for its window (timetabling-generator 8.1).
    ['name' => 'timetableScenario#publishDrafts', 'url' => '/api/timetable/scenarios/{id}/publish-drafts', 'verb' => 'POST'],
]));
