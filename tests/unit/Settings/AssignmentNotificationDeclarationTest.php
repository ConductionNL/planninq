<?php

/**
 * Assignment notifications are declared in the register, not dispatched by code.
 *
 * @category Test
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
 * @e2e exclude assignment-notification::the-rule-is-declared-not-dispatched
 * @spec openspec/specs/assignment-notification/spec.md
 */
class AssignmentNotificationDeclarationTest extends TestCase {

	private const ROOT = __DIR__ . '/../../..';

	/**
	 * The task schema's notification rules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function taskRules(): array {
		$register = json_decode(
			(string) file_get_contents(self::ROOT . '/lib/Settings/planninq_register.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		return $register['components']['schemas']['task']['x-openregister-notifications'];
	}

	/**
	 * The assignment rules are declared in the canonical dialect.
	 *
	 * @return void
	 */
	public function testAssignmentRulesAreDeclaredInTheCanonicalDialect(): void {
		$rules = $this->taskRules();

		foreach (['taskAssignedOnCreate' => 'created', 'taskAssigned' => 'updated'] as $name => $trigger) {
			$this->assertArrayHasKey(key: $name, array: $rules);
			$rule = $rules[$name];
			$this->assertSame(expected: $trigger, actual: $rule['trigger']['type']);
			$this->assertSame(expected: ['nc-notification'], actual: $rule['channels']);
			$this->assertSame(expected: 'field', actual: $rule['recipients'][0]['kind']);
			$this->assertSame(expected: 'assignedTo', actual: $rule['recipients'][0]['field']);
			$this->assertTrue(condition: $rule['recipients'][0]['excludeActor'], message: 'the person who assigns is not notified');
			$this->assertArrayHasKey(key: 'en', array: $rule['subject']);
			$this->assertArrayHasKey(key: 'nl', array: $rule['subject']);
		}

		$this->assertSame(
			expected: ['field' => 'assignedTo', 'operator' => 'changed'],
			actual: $rules['taskAssigned']['trigger']['condition']
		);
	}

	/**
	 * No code under lib/ dispatches a task notification itself.
	 *
	 * @return void
	 */
	public function testNoTaskEventCodeCallsTheNotificationManager(): void {
		$offenders = [];
		$files     = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/lib'));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$path = str_replace('\\', '/', $file->getPathname());
			// Export completion is not a task event; it reports a finished job.
			if (str_ends_with($path, '/BackgroundJob/ExportProjectJob.php') === true) {
				continue;
			}

			$source = (string) file_get_contents($path);
			if (preg_match('/OCP\\\\Notification\\\\IManager|INotificationManager|->notify\(/', $source) === 1) {
				$offenders[] = $path;
			}
		}

		$this->assertSame(expected: [], actual: $offenders, message: 'assignment notifications are declared, never dispatched from lib/');
	}
}
