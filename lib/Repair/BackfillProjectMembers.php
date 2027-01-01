<?php

/**
 * Planninq BackfillProjectMembers repair step
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Fills the `members` list of every task, column, phase and planned time entry
 * from its project (planninq#681).
 *
 * Rows stored before this release have no list, and the new authorization rule
 * `{"members": {"$contains": "$userId"}}` would hide them from every member.
 * Registered after InitializeSettings in both `<post-migration>` and
 * `<install>`: the register import that adds the property has to run first,
 * and `<install>` is the block that ran for the planix to planninq rename.
 * Idempotent: an object already in step is not written. It never throws, since
 * an exception under `<install>` aborts the install.
 *
 * @category Repair
 * @package  OCA\Planninq\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/projects/spec.md
 */

declare(strict_types=1);

namespace OCA\Planninq\Repair;

use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Back-fills the denormalised members list on existing project objects.
 *
 * @spec openspec/specs/projects/spec.md
 */
class BackfillProjectMembers implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param ProjectMembershipServiceInterface $membership Computes and writes the members list.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private ProjectMembershipServiceInterface $membership,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The name shown while the step runs.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	public function getName(): string {
		return 'Fill the members list of Planninq tasks, columns, phases and time entries from their project';
	}//end getName()

	/**
	 * Bring every project's objects in step.
	 *
	 * @param IOutput $output Progress output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	public function run(IOutput $output): void {
		if ($this->membership->isAvailable() === false) {
			$output->warning('OpenRegister is not installed; skipping the Planninq members back-fill.');
			return;
		}

		$this->fill(output: $output);
	}//end run()

	/**
	 * Sync every project's members list and report what was written.
	 *
	 * @param IOutput $output Progress output.
	 *
	 * @return void
	 */
	private function fill(IOutput $output): void {
		try {
			$result = $this->membership->syncAll();
			$output->info(
				sprintf(
					'Filled the members list on %d object(s) across %d project(s).',
					$result['written'],
					$result['projects']
				)
			);
		} catch (\Throwable $e) {
			$this->reportFailure(output: $output, failure: $e);
		}
	}//end fill()

	/**
	 * Tell the operator and the log that the back-fill failed.
	 *
	 * @param IOutput    $output  Progress output.
	 * @param \Throwable $failure What went wrong.
	 *
	 * @return void
	 */
	private function reportFailure(IOutput $output, \Throwable $failure): void {
		$output->warning('Could not fill the Planninq members lists: ' . $failure->getMessage());
		$this->logger->error(
			'Planninq: members back-fill failed; members may not see existing tasks until it runs again',
			['exception' => $failure->getMessage()]
		);
	}//end reportFailure()
}//end class
