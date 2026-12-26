<?php

/**
 * Planninq MoveTaskReportsToTemplates repair step
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Moves every saved `taskReport` onto one OpenRegister `report-templates`
 * object (design D1 of task-reports-on-engine). The template's slug carries the
 * report's uuid, so a second run finds the template it made and writes nothing.
 * The `taskReport` objects stay, read-only, for one release (design D4). The
 * step never throws, since an exception under `<install>` aborts the install.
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
 * @spec openspec/changes/task-reports-on-engine/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Service\ObjectRows;
use OCA\Planninq\Service\TaskReportTemplate;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Writes one report template per saved task report that has none yet.
 *
 * @spec openspec/changes/task-reports-on-engine/tasks.md#task-2.2
 */
class MoveTaskReportsToTemplates implements IRepairStep {

	/**
	 * The register and schema of the engine's templates.
	 */
	public const TEMPLATES = 'report-templates';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface                $container  Resolves OpenRegister's ObjectService.
	 * @param ProjectMembershipServiceInterface $membership Reads the taskReport rows and tells whether OpenRegister is installed.
	 * @param TaskReportTemplate                $mapping    Maps a report onto a template.
	 * @param LoggerInterface                   $logger     The logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private ProjectMembershipServiceInterface $membership,
		private TaskReportTemplate $mapping,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name, shown by occ.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/task-reports-on-engine/tasks.md#task-2.2
	 */
	public function getName(): string {
		return 'Move saved Planninq task reports onto OpenRegister report templates';
	}//end getName()

	/**
	 * Write a template for every report without one; never throws.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/task-reports-on-engine/tasks.md#task-2.2
	 */
	public function run(IOutput $output): void {
		if ($this->membership->isAvailable() === false) {
			$output->warning('OpenRegister is not installed; skipping the move of Planninq task reports.');
			return;
		}

		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$existing      = $this->existingSlugs(objectService: $objectService);
			$written       = 0;
			foreach ($this->membership->rows(schema: 'taskReport', filters: []) as $report) {
				if (isset($existing[$this->mapping->slugFor(id: $report['id'])]) === true) {
					continue;
				}

				$written += $this->writeTemplate(objectService: $objectService, report: $report);
			}

			$output->info(sprintf('Moved %d task report(s) onto report templates.', $written));
		} catch (\Throwable $e) {
			$output->warning('Could not move Planninq task reports: ' . $e->getMessage());
			$this->logger->error(
				'Planninq: moving task reports onto report templates failed; it runs again on the next upgrade',
				['exception' => $e->getMessage()]
			);
		}
	}//end run()

	/**
	 * The slugs of the templates Planninq already wrote.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 *
	 * @return array<string,true> Slug to true.
	 */
	private function existingSlugs(object $objectService): array {
		$slugs = [];
		$rows  = (new ObjectRows())->search(
			objectService: $objectService,
			register: self::TEMPLATES,
			schema: self::TEMPLATES,
			filters: ['app' => 'planninq']
		);
		foreach ($rows as $row) {
			if (is_string($row['data']['slug'] ?? null) === true) {
				$slugs[$row['data']['slug']] = true;
			}
		}

		return $slugs;
	}//end existingSlugs()

	/**
	 * Store the template of one report, owned by the report's owner, counting nothing on failure.
	 *
	 * @param object                                    $objectService OpenRegister's ObjectService.
	 * @param array{id:string,data:array<string,mixed>} $report        The taskReport row.
	 *
	 * @return int 1 when written, 0 when not.
	 */
	private function writeTemplate(object $objectService, array $report): int {
		$owner = $report['data']['owner'] ?? null;
		if (is_string($owner) === false || $owner === '') {
			$owner = null;
		}

		$options = new Value\ObjectSaveOptions(
			target: new Value\ObjectFindTarget(register: self::TEMPLATES, schema: self::TEMPLATES),
			policy: new Value\SavePolicy(silent: true),
			actor: new Value\SaveActor(owner: $owner)
		);
		try {
			$template = $this->mapping->fromReport(id: $report['id'], report: $report['data']);
			$objectService->saveObject(object: $template, options: $options, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->error('Planninq: could not move a task report onto a template', ['report' => $report['id'], 'exception' => $e->getMessage()]);
			return 0;
		}

		return 1;
	}//end writeTemplate()
}//end class
