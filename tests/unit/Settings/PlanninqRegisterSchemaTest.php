<?php

/**
 * Unit tests for planninq_register.json schema definitions.
 *
 * Verifies that the register JSON contains the authorization blocks
 * and owner field required to prevent cross-tenant IDOR (issues #257 and #258)
 * and that the register explicitly disables public read/write (issue #259).
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Settings;

require_once __DIR__ . '/../Support/RegisterSchemaValidation.php';

use OCA\Planninq\Lifecycle\PhaseConcludingDocumentGuard;
use OCA\Planninq\Tests\Unit\Support\RegisterSchemaValidation;
use PHPUnit\Framework\TestCase;

/**
 * Tests for planninq_register.json schema authorization and security configuration.
 */
class PlanninqRegisterSchemaTest extends TestCase {
	use RegisterSchemaValidation;

	/**
	 * Decoded register JSON data.
	 *
	 * @var array<string,mixed>
	 */
	private array $register;

	/**
	 * Load and decode the register JSON before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$path = __DIR__ . '/../../../lib/Settings/planninq_register.json';
		self::assertFileExists(filename: $path, message: 'planninq_register.json must exist');

		$contents = (string)file_get_contents($path);
		$decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
		self::assertIsArray(actual: $decoded, message: 'planninq_register.json must be valid JSON');

		$this->register = $decoded;

	}//end setUp()

	/**
	 * A phase closes only through the transition that runs the concluding
	 * document guard, and the register asks for an OpenRegister that runs
	 * `requires` guards on update. The two ship together.
	 *
	 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function testPhaseLifecycleRequiresConcludingDocumentGuard(): void {
		$phase = $this->register['components']['schemas']['projectPhase'];
		$lifecycle = ($phase['x-openregister-lifecycle'] ?? null);
		self::assertIsArray($lifecycle, 'projectPhase declares x-openregister-lifecycle');
		self::assertSame('status', $lifecycle['field']);
		self::assertSame('open', $lifecycle['initial']);

		$moves = [];
		foreach ($lifecycle['transitions'] as $action => $transition) {
			foreach ($transition['from'] as $from) {
				$moves[$from.'->'.$transition['to']] = [$action, ($transition['requires'] ?? null)];
			}
		}

		ksort($moves);
		self::assertSame(
			[
				'cancelled->in_progress' => ['reopen', null],
				'completed->in_progress' => ['reopen', null],
				'in_progress->cancelled' => ['cancel', null],
				'in_progress->completed' => ['complete', PhaseConcludingDocumentGuard::class],
				'open->cancelled' => ['cancel', null],
				'open->completed' => ['complete', PhaseConcludingDocumentGuard::class],
				'open->in_progress' => ['start', null],
			],
			$moves
		);

		self::assertSame(['open', 'in_progress', 'completed', 'cancelled'], $phase['properties']['status']['enum']);
		self::assertSame('>=v1.1.7', $this->register['x-openregister']['openregister'], 'the constraint names the first OpenRegister that runs requires guards on update');

		$document = $phase['properties']['concludingDocument'];
		self::assertSame('string', $document['type']);
		self::assertTrue($document['nullable']);

		$base = ['title' => 'Initiatie', 'project' => '6f1d6c0e-1b2a-4c3d-8e9f-0a1b2c3d4e5f', 'status' => 'completed'];
		self::assertSame([], $this->registerSchemaErrors(slug: 'projectPhase', payload: $base + ['concludingDocument' => '4711']));
		self::assertSame([], $this->registerSchemaErrors(slug: 'projectPhase', payload: $base + ['concludingDocument' => null]));

	}//end testPhaseLifecycleRequiresConcludingDocumentGuard()

	/**
	 * A phase carries the declared `metadata` catch-all a task has, so a phase
	 * imported from Microsoft Project keeps its Project UID and the re-import
	 * can find it again. The schema version moves with it.
	 *
	 * @spec openspec/changes/integration-msproject-import/tasks.md#task-1.3
	 *
	 * @return void
	 */
	public function testPhaseHasMetadata(): void {
		$phase    = $this->register['components']['schemas']['projectPhase'];
		$metadata = ($phase['properties']['metadata'] ?? null);
		self::assertIsArray($metadata, 'projectPhase declares metadata');
		self::assertSame('object', $metadata['type']);
		self::assertSame([], $metadata['default']);
		self::assertTrue(version_compare($phase['version'], '0.5.0', '>='), 'projectPhase version moves past 0.4.0');

		$payload = [
			'title'    => 'Ruwbouw',
			'project'  => '6f1d6c0e-1b2a-4c3d-8e9f-0a1b2c3d4e5f',
			'metadata' => ['msProjectUid' => '1', 'msProjectFile' => 'Renovatie stadhuis.xml', 'msProjectSaveVersion' => '14'],
		];
		self::assertSame([], $this->registerSchemaErrors(slug: 'projectPhase', payload: $payload));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'projectPhase', payload: ['metadata' => 'uid 1'] + $payload));

	}//end testPhaseHasMetadata()

	/**
	 * A project records each handover to its case: when, by whom, to which
	 * case, and every file with its SHA-256, plus the files that failed.
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.2
	 *
	 * @return void
	 */
	public function testProjectRecordsCaseHandovers(): void {
		$project   = $this->register['components']['schemas']['project'];
		$handovers = ($project['properties']['caseHandovers'] ?? null);
		self::assertIsArray($handovers, 'project declares caseHandovers');
		self::assertSame('array', $handovers['type']);
		self::assertSame(['date', 'by', 'case', 'files', 'failures'], $handovers['items']['required']);

		$record = [
			'date'     => '2026-09-29T10:00:00+00:00',
			'by'       => 'olga',
			'case'     => '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d',
			'files'    => [['name' => 'plan.pdf', 'sha256' => hash('sha256', 'x'), 'size' => 1]],
			'failures' => [['name' => 'tekening.pdf', 'reason' => 'checksum']],
		];
		$base    = ['title' => 'Renovatie stadhuis', 'status' => 'active', 'owner' => 'olga'];
		self::assertSame([], $this->registerSchemaErrors(slug: 'project', payload: $base + ['caseHandovers' => [$record]]));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'project', payload: $base + ['caseHandovers' => [['by' => 'olga']]]));

	}//end testProjectRecordsCaseHandovers()

	/**
	 * The project carries the task counter; a task key and a project key validate.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.1
	 */
	public function testProjectCarriesTheTaskCounter(): void {
		$counter = ($this->register['components']['schemas']['project']['properties']['nextTaskNumber'] ?? null);
		self::assertIsArray($counter, 'project declares nextTaskNumber');
		self::assertSame('integer', $counter['type']);
		self::assertSame(1, $counter['minimum']);

		$base = ['title' => 'Vergunningen Centrum', 'status' => 'active', 'owner' => 'carol', 'key' => 'VERG'];
		self::assertSame([], $this->registerSchemaErrors(slug: 'project', payload: $base + ['nextTaskNumber' => 43]));
		self::assertSame([], $this->registerSchemaErrors(slug: 'project', payload: $base + ['nextTaskNumber' => null]));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'project', payload: $base + ['nextTaskNumber' => 0]));
		self::assertSame([], $this->registerSchemaErrors(slug: 'task', payload: ['title' => 'Check the zoning plan', 'status' => 'open', 'key' => 'VERG-42']));

	}//end testProjectCarriesTheTaskCounter()

	/**
	 * A project carries autoSchedule, off by default; only the owner or an admin may update the project.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-planning-timeline-editing/tasks.md#task-3.1
	 */
	public function testProjectAutoScheduleDefaultsOff(): void {
		$project = $this->register['components']['schemas']['project'];
		$flag    = ($project['properties']['autoSchedule'] ?? null);
		self::assertIsArray($flag, 'project declares autoSchedule');
		self::assertSame('boolean', $flag['type']);
		self::assertFalse($flag['default']);

		$base = ['title' => 'Vergunningen Centrum', 'status' => 'active', 'owner' => 'carol'];
		self::assertSame([], $this->registerSchemaErrors(slug: 'project', payload: $base + ['autoSchedule' => true]));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'project', payload: $base + ['autoSchedule' => 'yes']));
		self::assertSame(
			[
				['group' => 'authenticated', 'match' => ['owner' => '$userId']],
				['group' => 'authenticated', 'match' => ['ownerGroups' => ['$contains' => '$user.groups']]],
				['group' => 'authenticated', 'match' => ['managers' => ['$contains' => '$userId']]],
				['group' => 'authenticated', 'match' => ['managerGroups' => ['$contains' => '$user.groups']]],
				['group' => 'admin'],
			],
			$project['authorization']['update']
		);
	}//end testProjectAutoScheduleDefaultsOff()

	/**
	 * A task names one responsible person and may be shared with more.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tasks-assignment-priority-labels/tasks.md#task-1.1
	 */
	public function testTaskIsSharedWithAListOfPeople(): void {
		$shared = ($this->register['components']['schemas']['task']['properties']['sharedWith'] ?? null);
		self::assertIsArray($shared, 'task declares sharedWith');
		self::assertSame('array', $shared['type']);
		self::assertSame('string', $shared['items']['type']);

		$base = ['title' => 'Draft the permit letter', 'status' => 'open', 'assignedTo' => 'bram'];
		self::assertSame([], $this->registerSchemaErrors(slug: 'task', payload: $base + ['sharedWith' => ['anna', 'carla']]));
		self::assertSame([], $this->registerSchemaErrors(slug: 'task', payload: $base + ['sharedWith' => []]));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'task', payload: $base + ['sharedWith' => 'anna']), 'control: one string is not a list');
	}//end testTaskIsSharedWithAListOfPeople()

	/**
	 * People and free text on a task are read by signed-in users only, so an
	 * OpenRegister access link (whose holder is not signed in) never serves
	 * them. No update rule is added: members keep writing them.
	 *
	 * @spec openspec/changes/archive/2026-11-25-projects-public-share/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function testTaskPeopleAndFreeTextStayOutOfAccessLinks(): void {
		$properties = $this->register['components']['schemas']['task']['properties'];
		foreach (['assignedTo', 'reporter', 'watchers', 'contractorRef', 'description'] as $name) {
			self::assertSame(
				['read' => [['group' => 'authenticated']]],
				($properties[$name]['authorization'] ?? null),
				$name . ' is read by signed-in users only'
			);
		}

		foreach (['title', 'status', 'dueDate', 'labels', 'column', 'project'] as $name) {
			self::assertArrayNotHasKey('authorization', $properties[$name], $name . ' stays on the public board');
		}

		$task = ['title' => 'Draft the permit letter', 'status' => 'open', 'assignedTo' => 'bram', 'reporter' => 'anna', 'watchers' => ['carla'], 'description' => 'Ask the council'];
		self::assertSame([], $this->registerSchemaErrors(slug: 'task', payload: $task));
	}//end testTaskPeopleAndFreeTextStayOutOfAccessLinks()

	/**
	 * A column keeps its rules: each an action from the list and, for some actions, a value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-boards-column-automation/tasks.md#task-1.1
	 */
	public function testColumnAutomationShape(): void {
		$rules = ($this->register['components']['schemas']['column']['properties']['automation'] ?? null);
		self::assertIsArray($rules, 'column declares automation');
		self::assertSame('array', $rules['type']);
		self::assertSame(['action'], $rules['items']['required']);

		$base = ['title' => 'Review', 'project' => '5b0e8f3a-8d1c-4f7e-9a51-2f7c0b1d9e44', 'order' => 2];
		$good = [['action' => 'assignMover'], ['action' => 'setPriority', 'value' => 'high'], ['action' => 'addLabel', 'value' => '9f1c7d2e-3b4a-4c5d-8e6f-7a8b9c0d1e2f']];
		self::assertSame([], $this->registerSchemaErrors(slug: 'column', payload: $base + ['automation' => $good]));
		self::assertSame([], $this->registerSchemaErrors(slug: 'column', payload: $base + ['automation' => []]));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'column', payload: $base + ['automation' => [['value' => 'high']]]), 'control: a rule needs its action');
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'column', payload: $base + ['automation' => [['action' => 'closeTask']]]), 'control: an action outside the list');
	}//end testColumnAutomationShape()

	/**
	 * A task keeps a checklist of small steps: each item an id, a text and a done flag.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tasks-subtasks-checklist/tasks.md#task-1.1
	 */
	public function testTaskKeepsAChecklist(): void {
		$checklist = ($this->register['components']['schemas']['task']['properties']['checklist'] ?? null);
		self::assertIsArray($checklist, 'task declares checklist');
		self::assertSame('array', $checklist['type']);
		self::assertSame(['id', 'text', 'done'], $checklist['items']['required']);

		$base = ['title' => 'Prepare the council decision', 'status' => 'open'];
		$item = ['id' => 'c1', 'text' => 'Collect the advice', 'done' => false];
		self::assertSame([], $this->registerSchemaErrors(slug: 'task', payload: $base + ['checklist' => [$item, ['id' => 'c2', 'text' => 'Send it', 'done' => true]]]));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'task', payload: $base + ['checklist' => [['text' => 'No id']]]), 'control: an item needs its id and done flag');
	}//end testTaskKeepsAChecklist()

	/**
	 * The project status moves only through declared transitions; approve and
	 * reject belong to reviewers, archive and restore to whoever may update.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.1
	 */
	public function testProjectStatusMovesThroughDeclaredTransitions(): void {
		$project   = $this->register['components']['schemas']['project'];
		$lifecycle = ($project['x-openregister-lifecycle'] ?? null);
		self::assertIsArray($lifecycle, 'project declares x-openregister-lifecycle');
		self::assertSame('status', $lifecycle['field']);
		self::assertSame('active', $lifecycle['initial']);
		self::assertSame(['active', 'archived', 'completed', 'cancelled', 'requested', 'rejected'], $project['properties']['status']['enum']);

		$moves = [];
		foreach ($lifecycle['transitions'] as $action => $transition) {
			foreach ($transition['from'] as $from) {
				$moves[$from.'->'.$transition['to']] = [$action, ($transition['authorization'] ?? null)];
			}
		}

		ksort($moves);
		self::assertSame(
			[
				'active->archived' => ['archive', null],
				'active->cancelled' => ['cancel', null],
				'active->completed' => ['complete', null],
				'archived->active' => ['restore', null],
				'cancelled->active' => ['restore', null],
				'completed->active' => ['restore', null],
				'completed->archived' => ['archive', null],
				'requested->active' => ['approve', ['admin']],
				'requested->rejected' => ['reject', ['admin']],
			],
			$moves
		);

		foreach (['requestReason', 'reviewedBy', 'reviewedAt', 'reviewNote'] as $field) {
			self::assertArrayHasKey($field, $project['properties'], $field);
		}

		$base = ['title' => 'Portaal', 'owner' => 'rik', 'status' => 'requested', 'requestReason' => 'Residents ask for it', 'reviewedBy' => 'olga', 'reviewedAt' => '2026-09-29T10:00:00+00:00', 'reviewNote' => 'Fits in the existing portal project'];
		self::assertSame([], $this->registerSchemaErrors(slug: 'project', payload: $base));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'project', payload: ['status' => 'pending'] + $base));

	}//end testProjectStatusMovesThroughDeclaredTransitions()

	/**
	 * A reject asks for the reason, and the requester is told the outcome of approve and reject.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.5
	 */
	public function testProjectRequestsNotifyTheRequester(): void {
		$project = $this->register['components']['schemas']['project'];
		self::assertSame([['field' => 'reviewNote', 'required' => true]], $project['x-openregister-lifecycle']['transitions']['reject']['inputs']);

		$rules = ($project['x-openregister-notifications'] ?? []);
		foreach (['projectRequestApproved' => 'approve', 'projectRequestRejected' => 'reject'] as $key => $action) {
			self::assertArrayHasKey($key, $rules);
			self::assertSame(['type' => 'transition', 'action' => $action], $rules[$key]['trigger']);
			self::assertSame([['kind' => 'field', 'field' => 'owner']], $rules[$key]['recipients']);
			self::assertSame(['nc-notification'], $rules[$key]['channels']);
			self::assertArrayHasKey('en', $rules[$key]['subject']);
			self::assertArrayHasKey('nl', $rules[$key]['subject']);
		}

	}//end testProjectRequestsNotifyTheRequester()

	/**
	 * A fresh install creates the five default labels and nothing else (ADR-111 rule 3).
	 *
	 * The sample projects, columns, tasks and time entries moved to the example
	 * data the setup wizard loads on request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/platform-demo-data/tasks.md#task-1.2
	 */
	public function testInstallSeedsOnlyDefaultLabels(): void {
		$objects = $this->register['components']['objects'];
		self::assertSame(['label'], array_values(array_unique(array_map(static fn (array $o): string => $o['@self']['schema'], $objects))));
		self::assertSame(['Bug', 'Feature', 'Docs', 'Design', 'Infrastructure'], array_column($objects, 'title'));
		foreach ($objects as $label) {
			self::assertMatchesRegularExpression('/^#[0-9A-Fa-f]{6}$/', $label['color']);
		}

	}//end testInstallSeedsOnlyDefaultLabels()

	/**
	 * Register JSON must be valid JSON with the required top-level structure.
	 *
	 * @return void
	 */
	public function testRegisterJsonIsValidAndHasRequiredStructure(): void {
		self::assertArrayHasKey(key: 'components', array: $this->register);
		self::assertArrayHasKey(key: 'registers', array: $this->register['components']);
		self::assertArrayHasKey(key: 'schemas', array: $this->register['components']);
		self::assertArrayHasKey(key: 'planninq', array: $this->register['components']['registers']);

	}//end testRegisterJsonIsValidAndHasRequiredStructure()

	/**
	 * Register block must explicitly set publicRead and publicWrite to false.
	 *
	 * Fixes #259: the register must not silently rely on OR defaults.
	 * Any omission is treated as "accept the engine default", which may
	 * change across OR versions.  Explicit false is the only safe posture.
	 *
	 * @return void
	 */
	public function testRegisterBlockExplicitlyDisablesPublicAccess(): void {
		$planninq = $this->register['components']['registers']['planninq'];

		self::assertArrayHasKey(
			key: 'publicRead',
			array: $planninq,
			message: 'Register block must explicitly declare publicRead (issue #259)'
		);
		self::assertArrayHasKey(
			key: 'publicWrite',
			array: $planninq,
			message: 'Register block must explicitly declare publicWrite (issue #259)'
		);
		self::assertFalse(
			condition: $planninq['publicRead'],
			message: 'publicRead must be false — planninq is not a public register'
		);
		self::assertFalse(
			condition: $planninq['publicWrite'],
			message: 'publicWrite must be false — planninq is not a public register'
		);

	}//end testRegisterBlockExplicitlyDisablesPublicAccess()

	/**
	 * Project schema must contain an owner field for creator-based RBAC.
	 *
	 * Fixes #258: without an explicit owner field there is no way to
	 * enforce "only the creator can delete" at the OR authorization layer.
	 *
	 * @return void
	 */
	public function testProjectSchemaHasOwnerField(): void {
		$schema = $this->register['components']['schemas']['project'];

		self::assertArrayHasKey(
			key: 'properties',
			array: $schema,
			message: 'Project schema must have properties'
		);
		self::assertArrayHasKey(
			key: 'owner',
			array: $schema['properties'],
			message: 'Project schema must have an owner property (issue #258)'
		);
		self::assertSame(
			expected: 'string',
			actual: $schema['properties']['owner']['type'],
			message: 'owner property must be of type string'
		);

	}//end testProjectSchemaHasOwnerField()

	/**
	 * All schemas that carry user data must have authorization blocks.
	 *
	 * Fixes #257: without authorization blocks OR applies no row-level
	 * filter, allowing any authenticated user to read/write all objects.
	 *
	 * @return void
	 */
	public function testAllDataSchemasHaveAuthorizationBlocks(): void {
		$schemasRequiringAuth = ['project', 'task', 'column', 'plannedTimeEntry'];

		foreach ($schemasRequiringAuth as $schemaSlug) {
			self::assertArrayHasKey(
				key: $schemaSlug,
				array: $this->register['components']['schemas'],
				message: "Schema '{$schemaSlug}' must exist in register"
			);

			$schema = $this->register['components']['schemas'][$schemaSlug];

			self::assertArrayHasKey(
				key: 'authorization',
				array: $schema,
				message: "Schema '{$schemaSlug}' must have an authorization block (issue #257)"
			);

			$auth = $schema['authorization'];

			foreach (['read', 'create', 'update', 'delete'] as $action) {
				self::assertArrayHasKey(
					key: $action,
					array: $auth,
					message: "Schema '{$schemaSlug}' authorization must define '{$action}'"
				);
				self::assertNotEmpty(
					actual: $auth[$action],
					message: "Schema '{$schemaSlug}' authorization '{$action}' must not be empty"
				);
			}
		}//end foreach

	}//end testAllDataSchemasHaveAuthorizationBlocks()

	/**
	 * Project read authorization must include a members-based match rule.
	 *
	 * This is the core of the IDOR fix: a non-member must not be able to
	 * list projects they do not belong to.
	 *
	 * @return void
	 */
	public function testProjectAuthorizationEnforcesMembershipForRead(): void {
		$auth = $this->register['components']['schemas']['project']['authorization'];

		$hasMembersReadRule = false;
		foreach ($auth['read'] as $rule) {
			if (is_array($rule) === true && isset($rule['match']['members']) === true) {
				$hasMembersReadRule = true;
				break;
			}
		}

		self::assertTrue(
			condition: $hasMembersReadRule,
			message: 'Project read authorization must include a members-based row-filter rule (issue #257)'
		);

	}//end testProjectAuthorizationEnforcesMembershipForRead()

	/**
	 * Project update authorization must include an owner-based match rule.
	 *
	 * Security intent (wave-3 fix): only the project owner (or admin) may
	 * mutate project metadata. Non-owner members use the server-side
	 * leaveProject proxy (C3) for the sole member-write they are permitted.
	 *
	 * @return void
	 */
	public function testProjectUpdateAuthorizationEnforcesOwner(): void {
		$auth = $this->register['components']['schemas']['project']['authorization'];
		$updateRules = $auth['update'];

		$hasOwnerRule = false;
		foreach ($updateRules as $rule) {
			if (is_array($rule) === true && isset($rule['match']['owner']) === true) {
				$hasOwnerRule = true;
				break;
			}
		}

		self::assertTrue(
			condition: $hasOwnerRule,
			message: 'Project update authorization must restrict to the project owner (wave-3 C3 fix)'
		);

	}//end testProjectUpdateAuthorizationEnforcesOwner()

	/**
	 * Project delete authorization must include an owner-based match rule.
	 *
	 * Only the project creator (owner) or an admin may delete a project.
	 *
	 * @return void
	 */
	public function testProjectDeleteAuthorizationEnforcesOwner(): void {
		$auth = $this->register['components']['schemas']['project']['authorization'];
		$deleteRules = $auth['delete'];

		$hasOwnerRule = false;
		foreach ($deleteRules as $rule) {
			if (is_array($rule) === true && isset($rule['match']['owner']) === true) {
				$hasOwnerRule = true;
				break;
			}
		}

		self::assertTrue(
			condition: $hasOwnerRule,
			message: 'Project delete authorization must include an owner-based row-filter rule (issues #257 + #258)'
		);

	}//end testProjectDeleteAuthorizationEnforcesOwner()

	/**
	 * Time entry authorization must restrict update and delete to the logging user.
	 *
	 * @return void
	 */
	public function testTimeEntryAuthorizationRestrictsWriteToOwningUser(): void {
		$auth = $this->register['components']['schemas']['plannedTimeEntry']['authorization'];

		foreach (['update', 'delete'] as $action) {
			$hasUserRule = false;
			foreach ($auth[$action] as $rule) {
				if (is_array($rule) === true && isset($rule['match']['user']) === true) {
					$hasUserRule = true;
					break;
				}
			}

			self::assertTrue(
				condition: $hasUserRule,
				message: "timeEntry {$action} authorization must restrict to the logging user"
			);
		}

	}//end testTimeEntryAuthorizationRestrictsWriteToOwningUser()

	/**
	 * A time entry records its work type by name, optional, so entries made
	 * without work types still validate; the schema version moved with it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-2.2
	 */
	public function testTimeEntryCarriesWorkType(): void {
		$schema = $this->register['components']['schemas']['plannedTimeEntry'];

		self::assertSame(expected: 'string', actual: $schema['properties']['workType']['type']);
		self::assertSame(expected: 100, actual: $schema['properties']['workType']['maxLength']);
		self::assertNotContains(needle: 'workType', haystack: ($schema['required'] ?? []));
		self::assertSame(expected: '0.7.0', actual: $schema['version']);

	}//end testTimeEntryCarriesWorkType()

	/**
	 * A project dates its retention from closedAt, and refuses a date while it
	 * has none, so an active project never reaches a destruction list.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-retention-on-planninq-records/tasks.md#task-1.1
	 */
	public function testAProjectDatesItsRetentionFromItsClosure(): void {
		$project = $this->register['components']['schemas']['project'];

		self::assertSame(
			expected: ['type' => 'string', 'format' => 'date-time'],
			actual: array_intersect_key($project['properties']['closedAt'], ['type' => 1, 'format' => 1])
		);
		self::assertNotContains(needle: 'closedAt', haystack: ($project['required'] ?? []));
		self::assertSame(
			expected: ['enabled' => true, 'afleidingswijze' => 'ander_datumkenmerk', 'sourceDateProperty' => 'closedAt'],
			actual: $project['archive']
		);
		self::assertSame(expected: '0.20.0', actual: $project['version']);
	}//end testAProjectDatesItsRetentionFromItsClosure()

	/**
	 * A task and a time entry date their retention from their project's closure,
	 * through a property that points at a project.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-retention-on-planninq-records/tasks.md#task-1.1
	 */
	public function testTasksAndTimeEntriesDateTheirRetentionFromTheirProject(): void {
		foreach (['task', 'plannedTimeEntry'] as $slug) {
			$schema = $this->register['components']['schemas'][$slug];

			self::assertSame(
				expected: ['enabled' => true, 'afleidingswijze' => 'gerelateerde_zaak', 'sourceRelation' => 'project', 'sourceRelationProperty' => 'closedAt'],
				actual: $schema['archive'],
				message: $slug
			);
			self::assertSame(expected: 'project', actual: ($schema['properties']['project']['$ref'] ?? null), message: $slug.' points at a project');
		}

		self::assertSame(expected: '0.18.0', actual: $this->register['components']['schemas']['task']['version']);
	}//end testTasksAndTimeEntriesDateTheirRetentionFromTheirProject()

	/**
	 * Task 1.1: assignment notifications are two declared rules in the
	 * canonical dialect, one on create and one when `assignedTo` changes, both
	 * to the assignee in the Nextcloud bell, never dispatched by planninq.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-collaboration-notifications/tasks.md#task-1.1
	 */
	public function testAssignmentRulesUseCanonicalDialect(): void {
		$task  = $this->register['components']['schemas']['task'];
		$rules = $task['x-openregister-notifications'];
		// Assigning a task to yourself tells nobody (tasks spec): the actor is left out.
		$to    = [['kind' => 'field', 'field' => 'assignedTo', 'excludeActor' => true]];

		self::assertSame(['type' => 'created'], $rules['taskAssignedOnCreate']['trigger']);
		self::assertSame(['type' => 'updated', 'condition' => ['field' => 'assignedTo', 'operator' => 'changed']], $rules['taskAssigned']['trigger']);
		foreach (['taskAssignedOnCreate', 'taskAssigned'] as $key) {
			self::assertTrue($rules[$key]['enabled'], $key);
			self::assertSame(['nc-notification'], $rules[$key]['channels'], $key);
			self::assertSame($to, $rules[$key]['recipients'], $key);
			self::assertSame('Task "{{title}}" was assigned to you', $rules[$key]['subject']['en'], $key);
			self::assertSame('Taak "{{title}}" is aan jou toegewezen', $rules[$key]['subject']['nl'], $key);
		}

		self::assertSame(\OCA\Planninq\Service\NotificationSwitchService::ASSIGNED_RULES, ['taskAssignedOnCreate', 'taskAssigned']);
		self::assertTrue(version_compare($task['version'], '0.9.0', '>='), 'task schema version bumped');

		// The one exception: the project export job tells its requester that a
		// zip is ready or failed, which is no object event OpenRegister's rules
		// can declare (project-data-export, task 3.2).
		$own   = [dirname(__DIR__, 3).'/lib/BackgroundJob/ExportProjectJob.php'];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3).'/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (in_array($file->getPathname(), $own, true) === true) {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			self::assertStringNotContainsString('OCP\\Notification\\IManager', $source, $file->getPathname().' dispatches notifications itself');
			self::assertStringNotContainsString('INotificationManager', $source, $file->getPathname().' dispatches notifications through the manager');
			self::assertStringNotContainsString('->notify(', $source, $file->getPathname().' sends a notification itself');
		}

	}//end testAssignmentRulesUseCanonicalDialect()

	/**
	 * Task 2.1: each email rule mirrors its in-app twin's trigger and subject,
	 * sends by `email` only, and addresses the opt-in resolver, named by class.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-collaboration-notifications/tasks.md#task-2.1
	 */
	public function testEmailRulesMirrorInAppRules(): void {
		$rules = $this->register['components']['schemas']['task']['x-openregister-notifications'];
		$pairs = [
			'taskAssignedOnCreateEmail' => ['taskAssignedOnCreate', \OCA\Planninq\Notification\AssignmentEmailRecipientResolver::class, true],
			'taskAssignedEmail'         => ['taskAssigned', \OCA\Planninq\Notification\AssignmentEmailRecipientResolver::class, true],
			'taskDueSoonEmail'          => ['taskDueSoon', \OCA\Planninq\Notification\DueSoonEmailRecipientResolver::class, false],
		];
		foreach ($pairs as $mail => [$twin, $resolver, $excludesActor]) {
			self::assertSame($rules[$twin]['trigger'], $rules[$mail]['trigger'], $mail);
			self::assertSame($rules[$twin]['subject'], $rules[$mail]['subject'], $mail);
			self::assertSame(['email'], $rules[$mail]['channels'], $mail);
			$expected = ['kind' => 'expression', 'resolver' => $resolver];
			if ($excludesActor === true) {
				$expected['excludeActor'] = true;
			}

			self::assertSame([$expected], $rules[$mail]['recipients'], $mail);
			self::assertTrue(is_subclass_of($resolver, \OCA\OpenRegister\Notifications\Service\Notification\RecipientResolverInterface::class), $resolver);
		}

		foreach (['taskAssignedOnCreate', 'taskAssigned', 'taskDueSoon'] as $inApp) {
			self::assertSame(['nc-notification'], $rules[$inApp]['channels'], $inApp.' mails nobody itself');
		}

	}//end testEmailRulesMirrorInAppRules()

	/**
	 * The task schema MUST declare a canonical-dialect taskDueSoon rule.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#2
	 */
	public function testTaskSchemaHasDueSoonNotificationRule(): void {
		$task = $this->register['components']['schemas']['task'];

		self::assertArrayHasKey(
			key: 'x-openregister-notifications',
			array: $task,
			message: 'task schema must declare x-openregister-notifications'
		);

		$notifications = $task['x-openregister-notifications'];
		self::assertArrayHasKey(
			key: 'taskDueSoon',
			array: $notifications,
			message: 'task schema must declare the taskDueSoon rule'
		);

		$rule = $notifications['taskDueSoon'];

		// Trigger: scheduled, hourly, with a withinNext dueDate + notEquals status filter.
		self::assertSame(expected: 'scheduled', actual: $rule['trigger']['type']);
		self::assertSame(expected: 3600, actual: $rule['trigger']['intervalSec']);
		self::assertSame(
			expected: 'withinNext',
			actual: $rule['trigger']['filter']['dueDate']['operator'],
			message: 'taskDueSoon must use the withinNext date operator on dueDate'
		);
		self::assertSame(
			expected: 'notEquals',
			actual: $rule['trigger']['filter']['status']['operator']
		);
		self::assertSame(expected: 'done', actual: $rule['trigger']['filter']['status']['value']);

		// Enabled, canonical plural arrays, and field-recipient on the real
		// assignee field (assignedTo).
		self::assertTrue(condition: $rule['enabled']);
		self::assertSame(expected: ['nc-notification'], actual: $rule['channels']);
		self::assertIsArray(actual: $rule['recipients']);
		self::assertSame(expected: 'field', actual: $rule['recipients'][0]['kind']);
		self::assertSame(expected: 'assignedTo', actual: $rule['recipients'][0]['field']);

		// Bilingual subject with the {{title}} placeholder; English source key.
		self::assertArrayHasKey(key: 'en', array: $rule['subject']);
		self::assertArrayHasKey(key: 'nl', array: $rule['subject']);
		self::assertStringContainsString(needle: '{{title}}', haystack: $rule['subject']['en']);
		self::assertStringContainsString(needle: '{{title}}', haystack: $rule['subject']['nl']);

	}//end testTaskSchemaHasDueSoonNotificationRule()

	/**
	 * The recipient field MUST name a property that exists on the task schema.
	 *
	 * Guards against the spec's `assignee` typo: the real field is `assignedTo`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#2
	 */
	public function testDueSoonRecipientFieldExistsOnSchema(): void {
		$task = $this->register['components']['schemas']['task'];
		$rule = $task['x-openregister-notifications']['taskDueSoon'];
		$fieldName = $rule['recipients'][0]['field'];

		self::assertArrayHasKey(
			key: $fieldName,
			array: $task['properties'],
			message: "taskDueSoon recipient field '{$fieldName}' must exist on the task schema"
		);

	}//end testDueSoonRecipientFieldExistsOnSchema()

	/**
	 * The register MUST declare exactly the twenty-one expected schemas.
	 *
	 * Adds `projectPhase` to the previous exact set of six, when planninq took
	 * over the project work breakdown structure pipelinq had built, and
	 * `timetableSession` when planninq became the school timetable owner
	 * (school-timetable-target, decision D10), `projectLogEntry` and `risk`
	 * (projects-overview-logs-risks) and `projectStatusReport`
	 * (portfolio-status-overview) and `portfolio`
	 * (projects-grouping-hierarchy-fields) and `projectRelease`
	 * (backlog-releases-roadmap), `timetableWish` and `timetableScenario`
	 * (timetabling-generator), `boardFilter` (boards-filters), `boardView`
	 * (boards-cross-project-board), `taskReport` (portfolio-flow-reports), `installation`
	 * (client-sees-their-installations), `clientMoneyLine` (client-sees-money-and-subsidy), `iteration` (iterations). `example` must not be present.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-1.1
	 */
	public function testRegisterDeclaresExactlyTwentyThreeSchemas(): void {
		$expected = ['task', 'project', 'projectPhase', 'column', 'plannedTimeEntry', 'label', 'dependency', 'timetableSession', 'projectLogEntry', 'risk', 'projectStatusReport', 'projectPortfolio', 'financeLine', 'projectField', 'projectRelease', 'iteration', 'timetableWish', 'timetableScenario', 'boardFilter', 'boardView', 'forgeLink', 'taskReport', 'wikiPage', 'workflow', 'installation', 'clientMoneyLine'];

		$listed = $this->register['components']['registers']['planninq']['schemas'];
		sort($listed);
		$sortedExpected = $expected;
		sort($sortedExpected);
		self::assertSame(
			expected: $sortedExpected,
			actual: $listed,
			message: 'register schema list must be exactly the twenty-three expected schemas'
		);

		$defined = array_keys($this->register['components']['schemas']);
		sort($defined);
		self::assertSame(
			expected: $sortedExpected,
			actual: $defined,
			message: 'components.schemas must define exactly the twenty-three expected schemas'
		);

		self::assertArrayNotHasKey(
			key: 'example',
			array: $this->register['components']['schemas'],
			message: 'placeholder example schema must not be present'
		);

	}//end testRegisterDeclaresExactlyTwentyThreeSchemas()

	/**
	 * A workflow shares columns and an estimate scale; a project may follow one, and its columns keep `project` required.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	public function testAWorkflowSharesColumnsAndAnEstimateScale(): void {
		$workflow = $this->register['components']['schemas']['workflow'];
		self::assertSame(['title', 'columns'], $workflow['required']);
		self::assertSame(['key', 'title'], $workflow['properties']['columns']['items']['required']);
		self::assertSame(['active', 'done'], $workflow['properties']['columns']['items']['properties']['type']['enum']);
		self::assertSame(['none', 'hours', 'storyPoints', 'tshirt'], $workflow['properties']['estimateScale']['enum']);
		self::assertArrayHasKey('estimateValues', $workflow['properties']);
		// Numbers (story points, hours) or labels (S, M, L), as a oneOf: OpenRegister
		// refuses a type list such as ["number", "string"] and then imports no workflow schema.
		$items = $workflow['properties']['estimateValues']['items'];
		self::assertSame(expected: [['type' => 'number'], ['type' => 'string']], actual: $items['oneOf']);
		self::assertArrayNotHasKey(key: 'type', array: $items);
		self::assertSame(['admin'], $workflow['authorization']['update']);

		$project = $this->register['components']['schemas']['project'];
		self::assertSame('uuid', $project['properties']['workflow']['format']);
		self::assertNotContains('workflow', $project['required']);

		$column = $this->register['components']['schemas']['column'];
		self::assertArrayHasKey('workflowKey', $column['properties']);
		self::assertContains('project', $column['required'], 'a project on a workflow still owns its columns');
		self::assertTrue(version_compare($this->register['info']['version'], '0.39.0', '>='));
	}//end testAWorkflowSharesColumnsAndAnEstimateScale()

	/**
	 * A task on a workflow with the t-shirt scale stores its size in
	 * `estimateSize`, a short optional string, next to story points and hours.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-a-project-follows-a-workflows-estimate-scale
	 */
	public function testATaskStoresATShirtSize(): void {
		$task = $this->register['components']['schemas']['task'];
		self::assertSame(expected: 'string', actual: $task['properties']['estimateSize']['type']);
		self::assertTrue(condition: $task['properties']['estimateSize']['nullable']);
		self::assertSame(expected: 32, actual: $task['properties']['estimateSize']['maxLength']);
		self::assertNotContains(needle: 'estimateSize', haystack: ($task['required'] ?? []));
		$taskVersion     = $task['version'];
		$registerVersion = $this->register['info']['version'];
		self::assertTrue(condition: version_compare(version1: $taskVersion, version2: '0.14.0', operator: '>='), message: 'task schema version moves');
		self::assertTrue(condition: version_compare(version1: $registerVersion, version2: '0.41.0', operator: '>='), message: 'register version moves');
	}//end testATaskStoresATShirtSize()

	/**
	 * The dependency schema MUST require blocker + blocked as UUID strings.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/task-dependencies/specs/register-schemas/spec.md
	 */
	public function testDependencySchemaHasRequiredUuidFields(): void {
		self::assertArrayHasKey(
			key: 'dependency',
			array: $this->register['components']['schemas'],
			message: 'dependency schema must be declared'
		);

		$dependency = $this->register['components']['schemas']['dependency'];

		self::assertContains(
			needle: 'blocker',
			haystack: $dependency['required'],
			message: 'dependency must require blocker'
		);
		self::assertContains(
			needle: 'blocked',
			haystack: $dependency['required'],
			message: 'dependency must require blocked'
		);

		foreach (['blocker', 'blocked'] as $field) {
			self::assertSame(
				expected: 'string',
				actual: $dependency['properties'][$field]['type'],
				message: "{$field} must be a string"
			);
			self::assertSame(
				expected: 'uuid',
				actual: $dependency['properties'][$field]['format'],
				message: "{$field} must be format uuid"
			);
		}

	}//end testDependencySchemaHasRequiredUuidFields()

	/**
	 * The dependency schema MUST carry an authorization block for all actions.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/task-dependencies/specs/task-dependencies/spec.md
	 */
	public function testDependencySchemaHasAuthorizationBlock(): void {
		$dependency = $this->register['components']['schemas']['dependency'];

		self::assertArrayHasKey(
			key: 'authorization',
			array: $dependency,
			message: 'dependency schema must have an authorization block'
		);

		foreach (['read', 'create', 'update', 'delete'] as $action) {
			self::assertArrayHasKey(
				key: $action,
				array: $dependency['authorization'],
				message: "dependency authorization must define '{$action}'"
			);
			self::assertNotEmpty(
				actual: $dependency['authorization'][$action],
				message: "dependency authorization '{$action}' must not be empty"
			);
		}

	}//end testDependencySchemaHasAuthorizationBlock()

	/**
	 * The timetableSession schema MUST carry the upsert key and the lesson
	 * times as required fields, and a two-value status with a default.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-a-timetable-session-schema-carries-the-schools-own-ids-req-001
	 */
	public function testTimetableSessionSchemaDeclaresTheSessionShape(): void {
		$schemas = $this->register['components']['schemas'];
		self::assertArrayHasKey(key: 'timetableSession', array: $schemas);

		$session = $schemas['timetableSession'];
		self::assertSame(
			expected: ['externalRef', 'sourceSystem', 'subject', 'startsAt', 'endsAt'],
			actual: $session['required']
		);

		foreach (['title', 'groupReference', 'cohortId', 'teacherReference', 'teacherUserId', 'roomReference', 'roomLabel', 'importedAt'] as $optional) {
			self::assertArrayHasKey(key: $optional, array: $session['properties'], message: "timetableSession must declare {$optional}");
		}

		self::assertSame(expected: ['draft', 'scheduled', 'cancelled'], actual: $session['properties']['status']['enum']);
		self::assertSame(expected: 'scheduled', actual: $session['properties']['status']['default']);
		self::assertSame(expected: 'date-time', actual: $session['properties']['startsAt']['format']);
		self::assertSame(expected: 'date-time', actual: $session['properties']['endsAt']['format']);
		self::assertContains(needle: 'timetableSession', haystack: $this->register['components']['registers']['planninq']['schemas']);

	}//end testTimetableSessionSchemaDeclaresTheSessionShape()

	/**
	 * The timetable group, the named teacher and admins read a lesson; only
	 * admins write one directly (planninq#711).
	 *
	 * No rule may admit every signed-in user: that let a pupil list every
	 * group's lessons over the object API, round learniq's visibility rules.
	 * Imports reach the schema through planninq's own service, not through a
	 * user's write rights, and another app reads through the query event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-a-timetable-session-schema-carries-the-schools-own-ids-req-001
	 */
	public function testTimetableSessionIsReadByTheTimetableGroupTheTeacherAndAdmins(): void {
		$session = $this->register['components']['schemas']['timetableSession'];
		$auth = $session['authorization'];

		self::assertSame(
			expected: [
				['group' => 'planninq-timetable', 'match' => ['status' => ['$in' => ['scheduled', 'cancelled']]]],
				['group' => 'authenticated', 'match' => ['teacherUserId' => '$userId']],
				['group' => 'admin'],
			],
			actual: $auth['read'],
			message: 'timetableSession read is the timetable group (published lessons, timetable-draft-review), the teacher the lesson names, and admins'
		);

		foreach ($auth['read'] as $rule) {
			$unconditional = ($rule === 'authenticated') || (is_array($rule) === true && ($rule['group'] ?? null) === 'authenticated' && empty($rule['match']) === true);
			self::assertFalse(condition: $unconditional, message: 'no read rule may admit every signed-in user (planninq#711)');
		}

		foreach (['create', 'update', 'delete'] as $action) {
			self::assertSame(expected: ['admin'], actual: $auth[$action], message: "timetableSession {$action} must be admin-only");
		}

		self::assertTrue(version_compare($session['version'], '0.2.0', '>='), 'timetableSession version moves past 0.1.0 with the new read rule');
		self::assertTrue(version_compare($this->register['info']['version'], '0.20.0', '>='), 'register version moves past 0.19.0 so the import applies the new rule');

	}//end testTimetableSessionIsReadByTheTimetableGroupTheTeacherAndAdmins()

	/**
	 * Demo data MUST cover the timetableSession schema with rows that carry
	 * every required field (ADR-111 rule 1, gate 101).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-a-timetable-session-schema-carries-the-schools-own-ids-req-001
	 */
	public function testMockRegisterCarriesTimetableSessionDemoRows(): void {
		$path = __DIR__ . '/../../../lib/Settings/planninq_mock_register.json';
		$mock = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		$rows = array_values(
			array_filter(
				$mock['components']['objects'],
				static fn (array $row): bool => ($row['@self']['schema'] ?? '') === 'timetableSession'
			)
		);
		self::assertGreaterThanOrEqual(minimum: 1, actual: count($rows));

		$required = $this->register['components']['schemas']['timetableSession']['required'];
		foreach ($rows as $row) {
			foreach ($required as $field) {
				self::assertNotEmpty(actual: $row[$field] ?? null, message: "demo session {$row['@self']['slug']} lacks {$field}");
			}
		}

	}//end testMockRegisterCarriesTimetableSessionDemoRows()

	/**
	 * The member rule the four project-scoped schemas match on (planninq#681).
	 *
	 * @var array<string,mixed>
	 */
	private const MEMBER_RULE = [
		'group' => 'authenticated',
		'match' => ['members' => ['$contains' => '$userId']],
	];

	/**
	 * The read rule for a portfolio's managers (projects-grouping-hierarchy-fields).
	 *
	 * @var array<string,mixed>
	 */
	private const READER_RULE = [
		'group' => 'authenticated',
		'match' => ['portfolioReaders' => ['$contains' => '$userId']],
	];

	/**
	 * The project's viewers read (projects-members-and-roles).
	 */
	private const VIEWER_RULE = [
		'group' => 'authenticated',
		'match' => ['viewers' => ['$contains' => '$userId']],
	];

	/**
	 * The owning, manager and member groups write (projects-members-and-roles).
	 */
	private const MEMBER_GROUP_RULE = [
		'group' => 'authenticated',
		'match' => ['memberGroups' => ['$contains' => '$user.groups']],
	];

	/**
	 * The viewer groups read (projects-members-and-roles).
	 */
	private const VIEWER_GROUP_RULE = [
		'group' => 'authenticated',
		'match' => ['viewerGroups' => ['$contains' => '$user.groups']],
	];

	/**
	 * Task, column, phase and planned time entry carry a hidden, system-kept members list.
	 *
	 * `visible: false` hides it from every form, widget and table, which is the
	 * intent: planninq writes it, nobody edits it. No `format`, which OpenRegister
	 * would treat as a breaking change, and not required, so a legacy row still
	 * validates before the back-fill reaches it.
	 *
	 * @return void
	 */
	public function testProjectScopedSchemasCarryAHiddenMembersList(): void {
		foreach (['task', 'column', 'projectPhase', 'plannedTimeEntry', 'projectLogEntry', 'risk', 'projectStatusReport', 'projectRelease', 'iteration', 'boardFilter', 'forgeLink'] as $slug) {
			$schema = $this->register['components']['schemas'][$slug];
			$members = ($schema['properties']['members'] ?? null);

			self::assertIsArray(actual: $members, message: "{$slug} has a members property");
			self::assertSame(expected: 'array', actual: $members['type'], message: $slug);
			self::assertSame(expected: ['type' => 'string'], actual: $members['items'], message: $slug);
			self::assertFalse(condition: $members['visible'], message: "{$slug}.members is hidden");
			self::assertArrayNotHasKey(key: 'format', array: $members, message: $slug);
			self::assertNotContains(needle: 'members', haystack: ($schema['required'] ?? []), message: $slug);

			$readers = ($schema['properties']['portfolioReaders'] ?? null);
			self::assertIsArray(actual: $readers, message: "{$slug} has a portfolioReaders property");
			self::assertSame(expected: ['type' => 'string'], actual: $readers['items'], message: $slug);
			self::assertFalse(condition: $readers['visible'], message: "{$slug}.portfolioReaders is hidden");
		}

	}//end testProjectScopedSchemasCarryAHiddenMembersList()

	/**
	 * Read, update and delete of task, column and phase match the denormalised members list.
	 *
	 * The admin rule stays. The former rule matched `project` against a `$lookup`
	 * OpenRegister never evaluated, so it matched nothing.
	 *
	 * @return void
	 */
	public function testProjectScopedSchemasMatchTheMembersList(): void {
		foreach (['task', 'column', 'projectPhase', 'projectLogEntry', 'risk', 'projectStatusReport', 'projectRelease', 'iteration'] as $slug) {
			$authorization = $this->register['components']['schemas'][$slug]['authorization'];

			self::assertSame(
				expected: [self::MEMBER_RULE, self::VIEWER_RULE, self::MEMBER_GROUP_RULE, self::VIEWER_GROUP_RULE, self::READER_RULE, ['group' => 'admin']],
				actual: $authorization['read'],
				message: "{$slug}.read: members, the portfolio's managers, and admins"
			);
			foreach (['update', 'delete'] as $action) {
				self::assertSame(
					expected: [self::MEMBER_RULE, self::MEMBER_GROUP_RULE, ['group' => 'admin']],
					actual: $authorization[$action],
					message: "{$slug}.{$action}: portfolio managers read only"
				);
			}
		}

		self::assertSame(
			expected: [
				['group' => 'authenticated', 'match' => ['user' => '$userId']],
				self::MEMBER_RULE,
				self::VIEWER_RULE,
				self::MEMBER_GROUP_RULE,
				self::VIEWER_GROUP_RULE,
				self::READER_RULE,
				['group' => 'admin'],
			],
			actual: $this->register['components']['schemas']['plannedTimeEntry']['authorization']['read'],
			message: 'plannedTimeEntry: own entries, the project members, and admins'
		);

	}//end testProjectScopedSchemasMatchTheMembersList()

	/**
	 * Create on task, column and phase carries no `match`.
	 *
	 * OpenRegister checks `create` before the object exists
	 * (`ObjectService::checkSavePermissions()` passes no object), so any `match`
	 * on create is evaluated against an empty object and refuses every member.
	 * ProjectMemberAccessListener checks membership of the target project on
	 * ObjectCreatingEvent instead.
	 *
	 * @return void
	 */
	public function testProjectScopedCreateIsGatedByTheListenerNotByAMatch(): void {
		foreach (['task', 'column', 'projectPhase', 'projectLogEntry', 'risk', 'projectStatusReport', 'projectRelease', 'iteration'] as $slug) {
			// A task also takes a client's fault report from the portal, written
			// as the app portaliq without a user; the listener then stamps the
			// project's members onto it like any other create.
			$expected = [['group' => 'authenticated'], ['group' => 'admin']];
			if ($slug === 'task') {
				$expected[] = ['group' => 'app:portaliq'];
			}

			self::assertSame(
				expected: $expected,
				actual: $this->register['components']['schemas'][$slug]['authorization']['create'],
				message: "{$slug}.create"
			);
		}

	}//end testProjectScopedCreateIsGatedByTheListenerNotByAMatch()

	/**
	 * A task may name the installation it is about and keep photos as files,
	 * so a client's fault report from the portal lands on one task with its
	 * photo (board zuidwaard/PtFault).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-from-the-client-portal/spec.md
	 */
	public function testATaskNamesItsInstallationAndKeepsPhotosAsFiles(): void {
		$properties = $this->register['components']['schemas']['task']['properties'];

		self::assertSame(expected: 'installation', actual: $properties['installation']['$ref']);
		self::assertSame(expected: 'uuid', actual: $properties['installation']['format']);
		self::assertSame(expected: 'array', actual: $properties['photos']['type']);
		self::assertSame(expected: ['type' => 'file'], actual: $properties['photos']['items']);
		self::assertSame(expected: 5, actual: $properties['photos']['maxItems']);
	}//end testATaskNamesItsInstallationAndKeepsPhotosAsFiles()
	/**
	 * A project log entry has its type, title, date, body, status, attendees and actions.
	 *
	 * The author and the time are OpenRegister's own object metadata, so the
	 * schema declares no author or created property a client could fill in.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-2.1
	 */
	public function testProjectLogEntrySchemaDeclaresTheLogShape(): void {
		$schema = $this->register['components']['schemas']['projectLogEntry'];
		$properties = $schema['properties'];

		self::assertSame(expected: ['title', 'project', 'type', 'date'], actual: $schema['required']);
		self::assertSame(expected: ['issue', 'lesson', 'meeting', 'decision'], actual: $properties['type']['enum']);
		self::assertSame(expected: ['open', 'closed'], actual: $properties['status']['enum']);
		self::assertSame(expected: 'date', actual: $properties['date']['format']);
		self::assertSame(expected: 'project', actual: $properties['project']['$ref']);
		self::assertSame(expected: ['type' => 'string'], actual: $properties['attendees']['items']);
		self::assertSame(expected: ['type' => 'string', 'format' => 'uuid'], actual: $properties['actions']['items']);
		self::assertArrayNotHasKey(key: 'author', array: $properties);
		self::assertArrayNotHasKey(key: 'created', array: $properties);
		self::assertArrayHasKey(key: 'x-enum-labels', array: $properties['type']);

	}//end testProjectLogEntrySchemaDeclaresTheLogShape()
	/**
	 * A risk has likelihood, impact, owner, response, countermeasures and a score the server calculates.
	 *
	 * `score` is a materialised `x-openregister-calculations` entry, so
	 * OpenRegister's CalculationOnSaveListener overwrites whatever score a
	 * client sends with likelihood times impact.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-3.1
	 */
	public function testRiskSchemaCalculatesItsScore(): void {
		$schema = $this->register['components']['schemas']['risk'];
		$properties = $schema['properties'];

		self::assertSame(expected: ['title', 'project', 'likelihood', 'impact'], actual: $schema['required']);
		foreach (['likelihood', 'impact'] as $axis) {
			self::assertSame(expected: 'integer', actual: $properties[$axis]['type'], message: $axis);
			self::assertSame(expected: 1, actual: $properties[$axis]['minimum'], message: $axis);
			self::assertSame(expected: 5, actual: $properties[$axis]['maximum'], message: $axis);
		}

		self::assertSame(expected: ['open', 'mitigating', 'closed', 'occurred'], actual: $properties['status']['enum']);
		self::assertSame(expected: ['avoid', 'reduce', 'transfer', 'accept'], actual: $properties['response']['enum']);
		self::assertSame(expected: 'integer', actual: $properties['score']['type']);
		self::assertSame(expected: 'date', actual: $properties['reviewDate']['format']);
		self::assertArrayHasKey(key: 'owner', array: $properties);
		self::assertArrayHasKey(key: 'countermeasures', array: $properties);

		self::assertSame(
			expected: [
				'score' => [
					'type' => 'integer',
					'materialise' => true,
					'expression' => ['*' => [['prop' => 'likelihood'], ['prop' => 'impact']]],
				],
			],
			actual: $schema['x-openregister-calculations']
		);

	}//end testRiskSchemaCalculatesItsScore()
	/**
	 * A status report sets six aspects, each with a note, and the server calculates the overall status.
	 *
	 * `overall` is a materialised `x-openregister-calculations` entry: the worst
	 * of the six, so an overall a client sends is overwritten on save.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-1.1
	 */
	public function testProjectStatusReportSchemaCalculatesTheOverallStatus(): void {
		$schema = $this->register['components']['schemas']['projectStatusReport'];
		$properties = $schema['properties'];
		$aspects = ['Money', 'Organisation', 'Time', 'Information', 'Quality', 'Risk'];

		self::assertSame(
			expected: array_merge(['project', 'reportDate'], array_map(static fn (string $a): string => 'status' . $a, $aspects)),
			actual: $schema['required']
		);
		self::assertSame(expected: 'project', actual: $properties['project']['$ref']);
		self::assertSame(expected: 'date', actual: $properties['reportDate']['format']);
		foreach ($aspects as $aspect) {
			self::assertSame(expected: ['onTrack', 'atRisk', 'offTrack'], actual: $properties['status' . $aspect]['enum'], message: $aspect);
			self::assertSame(expected: 'string', actual: $properties['note' . $aspect]['type'], message: $aspect);
		}

		self::assertSame(expected: ['onTrack', 'atRisk', 'offTrack'], actual: $properties['overall']['enum']);
		$calculation = $schema['x-openregister-calculations']['overall'];
		self::assertTrue(condition: $calculation['materialise']);
		self::assertSame(expected: 'string', actual: $calculation['type']);

		$anyIs = static fn (string $value): array => [
			'or' => array_map(
				static fn (string $a): array => ['eq' => [['prop' => 'status' . $a], ['lit' => $value]]],
				$aspects
			),
		];
		self::assertSame(
			expected: [
				'if' => [
					$anyIs('offTrack'),
					['lit' => 'offTrack'],
					['if' => [$anyIs('atRisk'), ['lit' => 'atRisk'], ['lit' => 'onTrack']]],
				],
			],
			actual: $calculation['expression']
		);

	}//end testProjectStatusReportSchemaCalculatesTheOverallStatus()

	/**
	 * A project carries the newest report's statuses and date, nullable, for the portfolio roll-up.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-1.2
	 */
	public function testProjectCarriesTheHealthOfItsNewestReport(): void {
		$properties = $this->register['components']['schemas']['project']['properties'];
		foreach (['Money', 'Organisation', 'Time', 'Information', 'Quality', 'Risk', 'Overall'] as $aspect) {
			$field = $properties['health' . $aspect];
			self::assertSame(expected: ['onTrack', 'atRisk', 'offTrack'], actual: $field['enum'], message: $aspect);
			self::assertTrue(condition: $field['nullable'], message: $aspect);
		}

		self::assertSame(expected: 'date', actual: $properties['healthDate']['format']);
		self::assertNotContains(needle: 'healthOverall', haystack: $this->register['components']['schemas']['project']['required']);

	}//end testProjectCarriesTheHealthOfItsNewestReport()
	/**
	 * A portfolio has a title, managers and an order; every signed-in user reads it, admins create it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-1.1
	 */
	public function testPortfolioSchemaAndTheProjectReaderRule(): void {
		$portfolio = $this->register['components']['schemas']['projectPortfolio'];
		self::assertSame(expected: ['title'], actual: $portfolio['required']);
		self::assertSame(expected: ['type' => 'string'], actual: $portfolio['properties']['managers']['items']);
		self::assertSame(expected: 'integer', actual: $portfolio['properties']['order']['type']);
		self::assertArrayHasKey(key: 'riskScale', array: $portfolio['properties']);
		self::assertSame(expected: [['group' => 'authenticated'], ['group' => 'admin']], actual: $portfolio['authorization']['read']);
		self::assertSame(expected: ['admin'], actual: $portfolio['authorization']['create']);
		self::assertSame(
			expected: [['group' => 'authenticated', 'match' => ['managers' => ['$contains' => '$userId']]], ['group' => 'admin']],
			actual: $portfolio['authorization']['update']
		);
		self::assertSame(expected: ['admin'], actual: $portfolio['authorization']['delete']);

		$project = $this->register['components']['schemas']['project'];
		self::assertSame(expected: 'projectPortfolio', actual: $project['properties']['portfolio']['$ref']);
		self::assertTrue(condition: $project['properties']['portfolio']['nullable']);
		self::assertFalse(condition: $project['properties']['portfolioReaders']['visible']);
		self::assertContains(needle: self::READER_RULE, haystack: $project['authorization']['read']);
		self::assertNotContains(needle: self::READER_RULE, haystack: $project['authorization']['update']);

	}//end testPortfolioSchemaAndTheProjectReaderRule()

	/**
	 * A finance line holds one amount of one kind in one category, readable by
	 * the project owner, the portfolio managers, the import group and admins,
	 * and never by a plain member. The payloads the Finance tab and the import
	 * write pass the validator OpenRegister runs.
	 *
	 * @spec openspec/changes/portfolio-finance/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function testFinanceLineSchemaAndItsRules(): void {
		$schema = $this->register['components']['schemas']['financeLine'];
		self::assertSame(expected: ['kind', 'amount'], actual: $schema['required']);
		self::assertSame(expected: ['budget', 'commitment', 'actual', 'forecast'], actual: $schema['properties']['kind']['enum']);
		self::assertSame(expected: ['manual', 'import'], actual: $schema['properties']['source']['enum']);
		self::assertSame(expected: 'manual', actual: $schema['properties']['source']['default']);
		foreach (['financeReaders', 'projectOwner'] as $hidden) {
			self::assertFalse(condition: $schema['properties'][$hidden]['visible'], message: "{$hidden} is kept by planninq");
			self::assertArrayNotHasKey(key: 'format', array: $schema['properties'][$hidden]);
		}

		$readers = ['group' => 'authenticated', 'match' => ['financeReaders' => ['$contains' => '$userId']]];
		$owner   = ['group' => 'authenticated', 'match' => ['projectOwner' => '$userId']];
		$import  = ['group' => 'planninq-finance-import'];
		self::assertSame(expected: [$readers, $import, ['group' => 'admin']], actual: $schema['authorization']['read']);
		self::assertNotContains(needle: self::MEMBER_RULE, haystack: $schema['authorization']['read'], message: 'members do not read money');
		self::assertSame(expected: [['group' => 'authenticated'], ['group' => 'admin']], actual: $schema['authorization']['create']);
		foreach (['update', 'delete'] as $action) {
			self::assertSame(expected: [$owner, $import, ['group' => 'admin']], actual: $schema['authorization'][$action], message: $action);
		}

		$manual = ['project' => '5b0c7d8e-1f2a-4b3c-9d4e-5f6a7b8c9d0e', 'category' => 'Materials', 'kind' => 'actual', 'amount' => 1500, 'date' => '2026-09-29', 'description' => 'Bricks', 'source' => 'manual', 'phase' => null];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'financeLine', payload: $manual));
		$imported = ['project' => null, 'projectKey' => 'OMG', 'kind' => 'actual', 'amount' => 1200.5, 'externalRef' => 'FIN-778', 'source' => 'import', 'category' => 'Hired staff'];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'financeLine', payload: $imported));
		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'financeLine', payload: ['kind' => 'spent', 'amount' => 1]));

		$project = $this->register['components']['schemas']['project'];
		self::assertSame(expected: ['none', 'fixedPrice', 'hourly'], actual: $project['properties']['billingModel']['enum']);
		$terms = ['title' => 'Stadspark', 'status' => 'active', 'billable' => true, 'billingModel' => 'fixedPrice', 'budgetAmount' => 56000, 'budgetHours' => 400, 'hourlyRate' => 0, 'startDate' => '2026-10-01', 'endDate' => null];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'project', payload: $terms));

	}//end testFinanceLineSchemaAndItsRules()

	/**
	 * A project field has a key, label and type from the six the change names;
	 * admins write fields and everyone signed in reads them; projects carry the
	 * values in customFields.
	 *
	 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-3.1
	 *
	 * @return void
	 */
	public function testProjectFieldSchemaAndTheProjectValues(): void {
		$field = $this->register['components']['schemas']['projectField'];
		self::assertSame(expected: ['key', 'label', 'type'], actual: $field['required']);
		self::assertSame(expected: ['text', 'number', 'date', 'choice', 'person', 'boolean'], actual: $field['properties']['type']['enum']);
		self::assertSame(expected: ['admin'], actual: $field['authorization']['create']);
		self::assertSame(expected: ['admin'], actual: $field['authorization']['update']);
		self::assertSame(expected: ['admin'], actual: $field['authorization']['delete']);
		self::assertContains(needle: ['group' => 'authenticated'], haystack: $field['authorization']['read']);

		$choice = ['key' => 'beleidsveld', 'label' => 'Beleidsveld', 'type' => 'choice', 'options' => ['Wonen', 'Mobiliteit', 'Economie'], 'required' => true, 'order' => 1, 'appliesTo' => 'project'];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'projectField', payload: $choice));
		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'projectField', payload: ['key' => 'Beleids veld', 'label' => 'X', 'type' => 'choice']));
		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'projectField', payload: ['key' => 'x', 'label' => 'X', 'type' => 'colour']));

		self::assertSame(expected: 'object', actual: $this->register['components']['schemas']['project']['properties']['customFields']['type']);
	}//end testProjectFieldSchemaAndTheProjectValues()

	/**
	 * A lesson can be delivered as a draft, and the schema version moved with it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/timetable-draft-review/specs/timetable-draft-review/spec.md#requirement-a-draft-lesson-is-readable-only-by-the-teacher-it-names-and-by-admins
	 */
	public function testTimetableSessionStatusAllowsDraft(): void {
		$status = $this->register['components']['schemas']['timetableSession']['properties']['status'];
		self::assertSame(expected: ['draft', 'scheduled', 'cancelled'], actual: $status['enum']);
		self::assertSame(expected: 'scheduled', actual: $status['default']);
		self::assertSame(expected: 'Draft', actual: $status['x-enum-labels']['draft']);
		self::assertTrue(condition: version_compare($this->register['components']['schemas']['timetableSession']['version'], '0.3.0', '>='), message: 'the draft status arrived in 0.3.0');

		$lesson = ['externalRef' => 'zm-1', 'sourceSystem' => 'roster-zermelo', 'subject' => 'Wiskunde', 'title' => 'Wiskunde', 'startsAt' => '2026-10-05T09:00:00+02:00', 'endsAt' => '2026-10-05T09:50:00+02:00', 'status' => 'draft'];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableSession', payload: $lesson));
		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableSession', payload: array_merge($lesson, ['status' => 'concept'])));
	}//end testTimetableSessionStatusAllowsDraft()

	/**
	 * The timetable group reads published lessons only; the named teacher and admins read drafts too.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/timetable-draft-review/specs/timetable-draft-review/spec.md#requirement-a-draft-lesson-is-readable-only-by-the-teacher-it-names-and-by-admins
	 */
	public function testDraftReadRuleNamesTheTeacher(): void {
		self::assertSame(
			expected: [
				['group' => 'planninq-timetable', 'match' => ['status' => ['$in' => ['scheduled', 'cancelled']]]],
				['group' => 'authenticated', 'match' => ['teacherUserId' => '$userId']],
				['group' => 'admin'],
			],
			actual: $this->register['components']['schemas']['timetableSession']['authorization']['read']
		);
		self::assertSame(expected: ['admin'], actual: $this->register['components']['schemas']['timetableSession']['authorization']['update']);
	}//end testDraftReadRuleNamesTheTeacher()

	/**
	 * A release belongs to one project, which OpenRegister's members rule scopes.
	 *
	 * It carries the hidden members list the other project-scoped schemas carry
	 * (asserted by the two scoped-schema tests above), a status that starts at
	 * planned, and nullable dates. A payload with a null release date and a
	 * released one pass the real validator; an unknown status does not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-1.1
	 */
	public function testReleaseSchemaIsProjectScoped(): void {
		$schema = $this->register['components']['schemas']['projectRelease'];

		self::assertSame(expected: ['title', 'project'], actual: $schema['required']);
		self::assertSame(expected: 'project', actual: $schema['properties']['project']['$ref']);
		self::assertSame(expected: ['planned', 'released', 'archived'], actual: $schema['properties']['status']['enum']);
		self::assertSame(expected: 'planned', actual: $schema['properties']['status']['default']);
		self::assertContains(needle: 'projectRelease', haystack: \OCA\Planninq\Service\ProjectMembershipService::SCOPED_SCHEMAS);

		$planned = ['title' => 'Version 2.0', 'project' => '00000000-0000-4000-8000-000000000001', 'releaseDate' => '2026-12-01', 'startDate' => null, 'status' => 'planned', 'releasedAt' => null];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'projectRelease', payload: $planned));

		$released = ['status' => 'released', 'releasedAt' => '2026-12-01T10:00:00+00:00'] + $planned;
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'projectRelease', payload: $released));

		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'projectRelease', payload: ['status' => 'shipped'] + $planned));

	}//end testReleaseSchemaIsProjectScoped()

	/**
	 * Task 1.1: a code link is readable by the members of its task's project,
	 * the portfolio readers and admins; members change or remove only a link
	 * added by hand; the membership listeners stamp it like every
	 * project-scoped schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-integration-code-forge-links/tasks.md#task-1.1
	 */
	public function testForgeLinkIsProjectScoped(): void {
		$schema = ($this->register['components']['schemas']['forgeLink'] ?? null);
		self::assertIsArray($schema, 'forgeLink is declared');
		self::assertSame(['url'], $schema['required']);
		self::assertSame('task', $schema['properties']['task']['$ref']);
		self::assertSame('project', $schema['properties']['project']['$ref']);
		self::assertContains('forgeLink', \OCA\Planninq\Service\ProjectMembershipService::SCOPED_SCHEMAS);

		$members = ['group' => 'authenticated', 'match' => ['members' => ['$contains' => '$userId']]];
		$readers = ['group' => 'authenticated', 'match' => ['portfolioReaders' => ['$contains' => '$userId']]];
		$manual  = ['group' => 'authenticated', 'match' => ['members' => ['$contains' => '$userId'], 'source' => 'manual']];
		self::assertSame([$members, self::VIEWER_RULE, self::MEMBER_GROUP_RULE, self::VIEWER_GROUP_RULE, $readers, ['group' => 'admin']], $schema['authorization']['read']);
		self::assertSame([['group' => 'authenticated'], ['group' => 'admin']], $schema['authorization']['create']);
		foreach (['update', 'delete'] as $action) {
			self::assertSame([$manual, ['group' => 'authenticated', 'match' => ['memberGroups' => ['$contains' => '$user.groups'], 'source' => 'manual']], ['group' => 'admin']], $schema['authorization'][$action], $action);
		}

		$link = ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-000000000001', 'taskKey' => 'VC-12', 'kind' => 'mergeRequest', 'url' => 'https://gitlab.example.org/acme/portal/-/merge_requests/42', 'title' => '!42', 'repository' => 'acme/portal', 'externalId' => 'gitlab.example.org:acme/portal:mergeRequest:!42', 'state' => 'merged', 'author' => 'anna', 'occurredAt' => '2026-09-30T10:00:00+00:00', 'source' => 'manual', 'members' => ['anna'], 'portfolioReaders' => []];
		self::assertSame([], $this->registerSchemaErrors(slug: 'forgeLink', payload: $link));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'forgeLink', payload: ['kind' => 'pullRequest'] + $link), 'control: kind is an enum');
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'forgeLink', payload: ['source' => 'robot'] + $link), 'control: source is an enum');
	}//end testForgeLinkIsProjectScoped()

	/**
	 * A saved board filter: a name and criteria for one project, private to its
	 * owner unless shared, when every project member reads it. Only the owner
	 * or an admin changes or deletes it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.1
	 */
	public function testBoardFilterSchemaIsOwnedAndSharedWithTheProject(): void {
		$schema = ($this->register['components']['schemas']['boardFilter'] ?? null);
		self::assertIsArray($schema, 'boardFilter is declared');
		self::assertSame(['project', 'name'], $schema['required']);
		self::assertSame('project', $schema['properties']['project']['$ref']);
		self::assertContains('boardFilter', \OCA\Planninq\Service\ProjectMembershipService::SCOPED_SCHEMAS);

		$owner = ['group' => 'authenticated', 'match' => ['owner' => '$userId']];
		self::assertSame(
			[
				$owner,
				['group' => 'authenticated', 'match' => ['members' => ['$contains' => '$userId'], 'shared' => true]],
				['group' => 'authenticated', 'match' => ['viewers' => ['$contains' => '$userId'], 'shared' => true]],
				['group' => 'authenticated', 'match' => ['memberGroups' => ['$contains' => '$user.groups'], 'shared' => true]],
				['group' => 'authenticated', 'match' => ['viewerGroups' => ['$contains' => '$user.groups'], 'shared' => true]],
				['group' => 'admin'],
			],
			$schema['authorization']['read']
		);
		self::assertSame([['group' => 'authenticated'], ['group' => 'admin']], $schema['authorization']['create']);
		foreach (['update', 'delete'] as $action) {
			self::assertSame([$owner, ['group' => 'admin']], $schema['authorization'][$action], $action);
		}

		$saved = ['project' => '00000000-0000-4000-8000-000000000001', 'name' => 'Overdue legal work', 'owner' => 'anna', 'shared' => true, 'criteria' => ['label' => ['op' => 'is', 'values' => ['jur']], 'due' => ['op' => 'is', 'values' => ['overdue']]]];
		self::assertSame([], $this->registerSchemaErrors(slug: 'boardFilter', payload: $saved));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'boardFilter', payload: ['shared' => 'yes'] + $saved), 'control: shared is a boolean');
	}//end testBoardFilterSchemaIsOwnedAndSharedWithTheProject()

	/**
	 * Task 1.1: a cross-project view is a saved selection of projects and
	 * people, never a board: no column, card order or task of its own. The
	 * spec's view passes the real validator; no projects or twenty-one do not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-1.1
	 */
	public function testBoardViewSchemaHoldsNoPlacement(): void {
		$schema = ($this->register['components']['schemas']['boardView'] ?? null);
		self::assertIsArray($schema, 'boardView is declared');
		self::assertSame(['title', 'projects'], $schema['required']);
		self::assertSame(['title', 'owner', 'members', 'projects'], array_keys($schema['properties']));
		self::assertSame(1, $schema['properties']['projects']['minItems']);
		self::assertSame(20, $schema['properties']['projects']['maxItems']);
		self::assertNotContains('boardView', \OCA\Planninq\Service\ProjectMembershipService::SCOPED_SCHEMAS, 'a view spans projects: its members are the people it is shared with');

		$projects = ['00000000-0000-4000-8000-000000000001', '00000000-0000-4000-8000-000000000002'];
		$view     = ['title' => 'IT operations', 'owner' => 'anna', 'members' => ['ben'], 'projects' => $projects];
		self::assertSame([], $this->registerSchemaErrors(slug: 'boardView', payload: $view));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'boardView', payload: ['projects' => []] + $view), 'control: at least one project');

		$many = [];
		for ($i = 0; $i < 21; $i++) {
			$many[] = sprintf('00000000-0000-4000-8000-%012d', $i);
		}

		self::assertNotSame([], $this->registerSchemaErrors(slug: 'boardView', payload: ['projects' => $many] + $view), 'control: at most twenty');
		self::assertSame([], $this->registerSchemaErrors(slug: 'boardView', payload: ['projects' => array_slice($many, 0, 20)] + $view));
	}//end testBoardViewSchemaHoldsNoPlacement()

	/**
	 * Task 1.1: the owner and the people a view is shared with read it; any
	 * signed-in user creates one; only the owner and admins change or delete it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-1.1
	 */
	public function testBoardViewAuthorization(): void {
		$rules = $this->register['components']['schemas']['boardView']['authorization'];
		$owner = ['group' => 'authenticated', 'match' => ['owner' => '$userId']];

		self::assertSame([$owner, ['group' => 'authenticated', 'match' => ['members' => ['$contains' => '$userId']]], ['group' => 'admin']], $rules['read']);
		self::assertSame([['group' => 'authenticated'], ['group' => 'admin']], $rules['create']);
		foreach (['update', 'delete'] as $action) {
			self::assertSame([$owner, ['group' => 'admin']], $rules[$action], $action);
		}
	}//end testBoardViewAuthorization()

	/**
	 * A task points at no release or at one release.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-1.2
	 */
	public function testTaskReleaseReferenceIsNullable(): void {
		$release = $this->register['components']['schemas']['task']['properties']['release'];

		self::assertSame(expected: 'projectRelease', actual: $release['$ref']);
		self::assertTrue(condition: $release['nullable']);
		self::assertSame(expected: 'string', actual: $release['type']);

		$task = ['title' => 'Export to CSV', 'project' => '00000000-0000-4000-8000-000000000001', 'release' => null];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'task', payload: $task));
		$task['release'] = '00000000-0000-4000-8000-000000000002';
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'task', payload: $task));

	}//end testTaskReleaseReferenceIsNullable()

	/**
	 * An iteration is a project-scoped time box that takes over pipelinq's programme cycle.
	 *
	 * It carries the programme cycle's fields (name, dates, status, versioned
	 * snapshots) plus a goal and an optional programme reference. A planned and
	 * a closed payload pass the real validator; pipelinq's old `open` status does not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/iterations/tasks.md#task-1.1
	 */
	public function testIterationSchemaIsProjectScoped(): void {
		$schema = $this->register['components']['schemas']['iteration'];

		self::assertSame(expected: ['name', 'project'], actual: $schema['required']);
		self::assertSame(expected: 'project', actual: $schema['properties']['project']['$ref']);
		self::assertSame(expected: ['planned', 'active', 'closed'], actual: $schema['properties']['status']['enum']);
		self::assertSame(expected: 'planned', actual: $schema['properties']['status']['default']);
		self::assertSame(
			expected: ['version', 'closedAt', 'closedBy', 'done', 'total'],
			actual: array_keys($schema['properties']['snapshots']['items']['properties'])
		);
		self::assertContains(needle: 'iteration', haystack: \OCA\Planninq\Service\ProjectMembershipService::SCOPED_SCHEMAS);

		$planned = ['name' => 'Sprint 12', 'project' => '00000000-0000-4000-8000-000000000001', 'goal' => 'Export works', 'startDate' => '2027-01-04', 'endDate' => '2027-01-15', 'status' => 'planned', 'programme' => null];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'iteration', payload: $planned));

		$closed = ['status' => 'closed', 'snapshots' => [['version' => 1, 'closedAt' => '2027-01-15T17:00:00+00:00', 'closedBy' => 'alice', 'done' => 3, 'total' => 5]]] + $planned;
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'iteration', payload: $closed));

		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'iteration', payload: ['status' => 'open'] + $planned));

	}//end testIterationSchemaIsProjectScoped()

	/**
	 * A task is planned in no iteration or in one iteration.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/iterations/tasks.md#task-1.1
	 */
	public function testTaskIterationReferenceIsNullable(): void {
		$iteration = $this->register['components']['schemas']['task']['properties']['iteration'];

		self::assertSame(expected: 'iteration', actual: $iteration['$ref']);
		self::assertTrue(condition: $iteration['nullable']);

		$task = ['title' => 'Export to CSV', 'project' => '00000000-0000-4000-8000-000000000001', 'iteration' => null];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'task', payload: $task));
		$task['iteration'] = '00000000-0000-4000-8000-000000000003';
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'task', payload: $task));

	}//end testTaskIterationReferenceIsNullable()

	/**
	 * Task 1.1: a wish is about a teacher, group, room or activity, is hard or
	 * soft, carries period keys of the week grid, and only admins write it while
	 * the timetable group reads it. The spec's two example wishes pass the real
	 * validator; an unknown strength, a weight of 4 and a malformed period do not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-1.1
	 */
	public function testTimetableWishSchemaAndItsRules(): void {
		$schema = $this->register['components']['schemas']['timetableWish'];

		self::assertSame(expected: ['appliesTo', 'reference', 'kind', 'strength'], actual: $schema['required']);
		self::assertSame(expected: ['teacher', 'group', 'room', 'activity'], actual: $schema['properties']['appliesTo']['enum']);
		self::assertSame(expected: ['unavailable', 'avoid', 'maxPerDay', 'noGaps', 'sameRoom'], actual: $schema['properties']['kind']['enum']);
		self::assertSame(expected: ['hard', 'soft'], actual: $schema['properties']['strength']['enum']);
		self::assertSame(
			expected: ['read' => [['group' => 'planninq-timetable'], ['group' => 'admin']], 'create' => ['admin'], 'update' => ['admin'], 'delete' => ['admin']],
			actual: $schema['authorization']
		);

		$hard = ['appliesTo' => 'teacher', 'reference' => 'klaas', 'kind' => 'unavailable', 'periods' => ['wed-5', 'wed-6', 'wed-7', 'wed-8'], 'strength' => 'hard', 'weight' => null, 'limit' => null, 'note' => 'Wednesday afternoon off'];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableWish', payload: $hard));

		$soft = ['kind' => 'avoid', 'periods' => ['fri-8'], 'strength' => 'soft', 'weight' => 2] + $hard;
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableWish', payload: $soft));

		$perDay = ['appliesTo' => 'group', 'reference' => '3A', 'kind' => 'maxPerDay', 'limit' => 6, 'strength' => 'soft', 'weight' => 1];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableWish', payload: $perDay));

		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableWish', payload: ['strength' => 'firm'] + $hard));
		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableWish', payload: ['weight' => 4] + $soft));
		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableWish', payload: ['periods' => ['wednesday-5']] + $hard));

	}//end testTimetableWishSchemaAndItsRules()

	/**
	 * Task 1.1: a scenario keeps the solver input it was made from and, once
	 * finished, its placements, unplaced lessons, broken wishes and measures.
	 * The example SolverInput and a finished scenario pass the real validator;
	 * an unknown status or source does not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-1.1
	 */
	public function testTimetableScenarioKeepsItsInputAndResult(): void {
		$schema = $this->register['components']['schemas']['timetableScenario'];

		self::assertSame(expected: ['generated', 'imported'], actual: $schema['properties']['source']['enum']);
		self::assertSame(expected: ['queued', 'running', 'done', 'failed', 'published'], actual: $schema['properties']['status']['enum']);
		self::assertSame(expected: 'queued', actual: $schema['properties']['status']['default']);
		self::assertSame(expected: $this->register['components']['schemas']['timetableWish']['authorization'], actual: $schema['authorization']);

		$input = [
			'periods' => ['mon-1', 'mon-2', 'wed-5'],
			'rooms' => [['reference' => 'r-101', 'capacity' => 30, 'type' => 'classroom']],
			'lessons' => [['key' => '3A-en-1', 'activity' => '3A-en', 'group' => '3A', 'teacher' => 'klaas', 'roomType' => 'classroom', 'length' => 1]],
			'wishes' => [['id' => 'w-1', 'appliesTo' => 'teacher', 'reference' => 'klaas', 'kind' => 'unavailable', 'periods' => ['wed-5'], 'strength' => 'hard']],
		];
		$queued = ['title' => 'Autumn, first try', 'source' => 'generated', 'weekOf' => '2026-10-05', 'windowFrom' => '2026-10-05', 'windowTo' => '2026-10-30', 'status' => 'queued', 'seed' => 7, 'input' => $input, 'publishedAt' => null];
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableScenario', payload: $queued));

		$done = [
			'status' => 'done',
			'placements' => [['lesson' => '3A-en-1', 'period' => 'mon-1', 'room' => 'r-101']],
			'unplaced' => [],
			'brokenWishes' => [['wish' => 'w-2', 'lessons' => ['3A-en-1'], 'weight' => 2]],
			'metrics' => ['placed' => 1, 'unplaced' => 0, 'hardBroken' => 0, 'softBroken' => 1, 'softPenalty' => 2],
		] + $queued;
		self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableScenario', payload: $done));

		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableScenario', payload: ['status' => 'finished'] + $done));
		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableScenario', payload: ['source' => 'manual'] + $done));
		self::assertNotSame(expected: [], actual: $this->registerSchemaErrors(slug: 'timetableScenario', payload: ['placements' => [['lesson' => '3A-en-1']]] + $done));

	}//end testTimetableScenarioKeepsItsInputAndResult()

	/**
	 * Task 1.1: the demo register carries three rows of each new schema, each valid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-1.1
	 */
	public function testMockRegisterCarriesTimetableGeneratorDemoRows(): void {
		$mock = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/planninq_mock_register.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach (['timetableWish', 'timetableScenario'] as $slug) {
			$rows = array_values(
				array_filter(
					$mock['components']['objects'],
					static fn (array $row): bool => ($row['@self']['schema'] ?? '') === $slug
				)
			);
			self::assertCount(expectedCount: 3, haystack: $rows, message: $slug);
			foreach ($rows as $row) {
				unset($row['@self']);
				self::assertSame(expected: [], actual: $this->registerSchemaErrors(slug: $slug, payload: $row), message: $slug);
			}
		}

	}//end testMockRegisterCarriesTimetableGeneratorDemoRows()
	/**
	 * Task 1.1: a wiki page has a project, an optional parent page, an order, a title and a Markdown body,
	 * carries the project's copied access lists, and is read by every role and written by members.
	 *
	 * @spec openspec/changes/projects-wiki/tasks.md#task-1.1
	 */
	public function testAWikiPageIsAProjectScopedTreeNode(): void {
		$schema = $this->register['components']['schemas']['wikiPage'];

		self::assertSame(['title', 'project'], $schema['required']);
		self::assertSame('project', $schema['properties']['project']['$ref']);
		self::assertSame('wikiPage', $schema['properties']['parent']['$ref']);
		self::assertTrue($schema['properties']['parent']['nullable']);
		self::assertSame(['integer', 0], [$schema['properties']['order']['type'], $schema['properties']['order']['default']]);
		self::assertSame('string', $schema['properties']['body']['type']);
		foreach (['members', 'viewers', 'memberGroups', 'viewerGroups', 'portfolioReaders'] as $list) {
			self::assertSame(
				$this->register['components']['schemas']['projectPhase']['properties'][$list],
				$schema['properties'][$list],
				$list . ' is the same kept copy as on every project-scoped schema'
			);
		}

		self::assertSame($this->register['components']['schemas']['projectPhase']['authorization'], $schema['authorization']);
		self::assertContains('wikiPage', $this->register['components']['registers']['planninq']['schemas']);

		$page = ['title' => 'Werkafspraken', 'project' => '33333333-3333-4333-8333-333333333333', 'order' => 0, 'body' => "# Werkafspraken\n"];
		self::assertSame([], $this->registerSchemaErrors('wikiPage', $page + ['parent' => '44444444-4444-4444-8444-444444444444']));
		self::assertSame([], $this->registerSchemaErrors('wikiPage', $page + ['parent' => null]), 'a top-level page');
		self::assertNotSame([], $this->registerSchemaErrors('wikiPage', ['body' => 'no title, no project']));
		self::assertNotSame([], $this->registerSchemaErrors('wikiPage', array_merge($page, ['order' => -1])));
	}//end testAWikiPageIsAProjectScopedTreeNode()

	/**
	 * A template is a project with a flag, off unless set, and the import sees the new property.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.1
	 */
	public function testAProjectCanBeMarkedAsATemplate(): void {
		$project = $this->register['components']['schemas']['project'];

		self::assertSame('boolean', $project['properties']['isTemplate']['type']);
		self::assertFalse($project['properties']['isTemplate']['default']);
		self::assertNotContains('isTemplate', $project['required']);
		self::assertTrue(version_compare($project['version'], '0.16.0', '>='), 'project schema version moves with the property');
		self::assertTrue(version_compare($this->register['info']['version'], '0.38.0', '>='), 'register version moves so the import applies it');
	}//end testAProjectCanBeMarkedAsATemplate()
}//end class
