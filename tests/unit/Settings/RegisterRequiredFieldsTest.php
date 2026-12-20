<?php

/**
 * Tests for the register-schemas required-field scenarios on lib/Settings/planninq_register.json.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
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

use PHPUnit\Framework\TestCase;

/**
 * Required fields, enums and defaults the register-schemas capability promises.
 */
final class RegisterRequiredFieldsTest extends TestCase {

	/**
	 * The `components.schemas` map of the shipped register file.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $schemas;

	/**
	 * Load the register file.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$json = (string)file_get_contents(__DIR__ . '/../../../lib/Settings/planninq_register.json');
		$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

		$this->schemas = $data['components']['schemas'];
	}//end setUp()

	/**
	 * Task requires title and status; status is a five-value enum defaulting to open.
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-task-schema-has-required-fields-declared
	 *
	 * @return void
	 */
	public function testTaskRequiresTitleAndStatusWithOpenDefault(): void {
		$task = $this->schemas['task'];

		$this->assertContains('title', $task['required']);
		$this->assertContains('status', $task['required']);
		$this->assertSame(['open', 'in_progress', 'blocked', 'done', 'cancelled'], $task['properties']['status']['enum']);
		$this->assertSame('open', $task['properties']['status']['default']);
	}//end testTaskRequiresTitleAndStatusWithOpenDefault()

	/**
	 * Column requires title, project and order; type is active|done defaulting to active.
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-column-schema-has-required-fields-declared
	 *
	 * @return void
	 */
	public function testColumnRequiresTitleProjectOrderWithActiveType(): void {
		$column = $this->schemas['column'];

		foreach (['title', 'project', 'order'] as $field) {
			$this->assertContains($field, $column['required']);
		}

		$this->assertSame(['active', 'done'], $column['properties']['type']['enum']);
		$this->assertSame('active', $column['properties']['type']['default']);
	}//end testColumnRequiresTitleProjectOrderWithActiveType()

	/**
	 * Label requires title and color; color defaults to #4376FC.
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-label-schema-has-required-fields-declared
	 *
	 * @return void
	 */
	public function testLabelRequiresTitleAndColorWithBrandDefault(): void {
		$label = $this->schemas['label'];

		$this->assertContains('title', $label['required']);
		$this->assertContains('color', $label['required']);
		$this->assertSame('#4376FC', $label['properties']['color']['default']);
	}//end testLabelRequiresTitleAndColorWithBrandDefault()

	/**
	 * Dependency requires blocker and blocked, both uuid strings.
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-dependency-schema-has-required-fields-declared
	 *
	 * @return void
	 */
	public function testDependencyRequiresBlockerAndBlockedAsUuids(): void {
		$dependency = $this->schemas['dependency'];

		foreach (['blocker', 'blocked'] as $field) {
			$this->assertContains($field, $dependency['required']);
			$this->assertSame('string', $dependency['properties'][$field]['type']);
			$this->assertSame('uuid', $dependency['properties'][$field]['format']);
		}
	}//end testDependencyRequiresBlockerAndBlockedAsUuids()

	/**
	 * The placeholder `example` schema never ships; the core schemas do, and
	 * the retired `timeEntry` schema is replaced by `plannedTimeEntry`.
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-register-file-contains-required-schemas
	 *
	 * @return void
	 */
	public function testNoExampleSchemaAndCoreSchemasPresent(): void {
		$this->assertArrayNotHasKey('example', $this->schemas);
		$this->assertArrayNotHasKey('timeEntry', $this->schemas);

		foreach (['task', 'project', 'column', 'plannedTimeEntry', 'label', 'dependency'] as $key) {
			$this->assertArrayHasKey($key, $this->schemas);
		}
	}//end testNoExampleSchemaAndCoreSchemasPresent()

	/**
	 * Project requires title and status; status covers the request flow and defaults to active.
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-project-schema-has-required-fields-declared
	 *
	 * @return void
	 */
	public function testProjectRequiresTitleAndStatusWithActiveDefault(): void {
		$project = $this->schemas['project'];

		$this->assertContains('title', $project['required']);
		$this->assertContains('status', $project['required']);
		$this->assertSame(
			['active', 'archived', 'completed', 'cancelled', 'requested', 'rejected'],
			$project['properties']['status']['enum']
		);
		$this->assertSame('active', $project['properties']['status']['default']);
	}//end testProjectRequiresTitleAndStatusWithActiveDefault()

	/**
	 * A planned time entry requires its task (a uuid) and its user.
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-plannedtimeentry-schema-has-required-fields-declared
	 *
	 * @return void
	 */
	public function testPlannedTimeEntryRequiresTaskAndUser(): void {
		$entry = $this->schemas['plannedTimeEntry'];

		$this->assertContains('task', $entry['required']);
		$this->assertContains('user', $entry['required']);
		$this->assertSame('string', $entry['properties']['task']['type']);
		$this->assertSame('uuid', $entry['properties']['task']['format']);
		$this->assertSame('string', $entry['properties']['user']['type']);
	}//end testPlannedTimeEntryRequiresTaskAndUser()
}//end class
