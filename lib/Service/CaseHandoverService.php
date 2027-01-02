<?php

/**
 * Planninq case handover service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Hands a project's record over to the case it is linked to: every file on the
 * project and on its tasks is copied byte for byte to the case object in
 * Dossiq's register, followed by a metadata file describing the project and
 * its tasks. Each file's SHA-256 is taken before the copy and read back after
 * it; a mismatch fails that file. The handover is recorded on the project with
 * the names and checksums, so "unchanged" can be proven later.
 *
 * Everything runs as the acting user: the project and tasks are read with
 * OpenRegister's access rules on, and the case must be readable by that user,
 * which is the same rule OpenRegister's own files API applies before it adds
 * a file to an object.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Planninq\Exception\CaseHandoverException;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Copies a project's files and metadata to its case.
 *
 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.1
 */
class CaseHandoverService {

	/**
	 * The case app's id, as Dossiq declares it in appinfo/info.xml.
	 *
	 * @var string
	 */
	public const CASE_APP = 'dossiq';

	/**
	 * Dossiq's register slug.
	 *
	 * @var string
	 */
	private const CASE_REGISTER = 'dossiq';

	/**
	 * Dossiq's case schema slug.
	 *
	 * @var string
	 */
	private const CASE_SCHEMA = 'case';

	/**
	 * Planninq's register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * The metadata file's name.
	 *
	 * @var string
	 */
	private const METADATA_FILE = 'project-metadata.json';


	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container   Resolves OpenRegister's ObjectService and FileService.
	 * @param IAppManager        $appManager  Tells whether the case app is installed.
	 * @param IUserSession       $userSession The acting user.
	 * @param LoggerInterface    $logger      The logger.
	 * @param OpenRegisterSystemScope $systemScope OpenRegister's system-operation scope, through its contract.
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppManager $appManager,
		private IUserSession $userSession,
		private LoggerInterface $logger,
		private readonly OpenRegisterSystemScope $systemScope = new OpenRegisterSystemScope(),
	) {
	}//end __construct()

	/**
	 * Whether a handover can run on this instance: OpenRegister and the case app are installed.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.3
	 */
	public function isAvailable(): bool {
		return $this->appManager->isInstalled('openregister') === true && $this->appManager->isInstalled(self::CASE_APP) === true;
	}//end isAvailable()

	/**
	 * The handovers recorded on a project, read with the acting user's rights.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.3
	 */
	public function handovers(string $projectId): array {
		if ($this->appManager->isInstalled('openregister') === false) {
			return [];
		}

		$project = $this->find(schema: 'project', id: $projectId, register: self::REGISTER);

		return array_values((array)($project['data']['caseHandovers'] ?? []));
	}//end handovers()

	/**
	 * Hand the project over to its case and record it on the project.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return array<string,mixed> The handover record.
	 *
	 * @throws CaseHandoverException When there is no case app, no case link or no readable case.
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.1
	 */
	public function handOver(string $projectId): array {
		$run    = $this->linkedCase(projectId: $projectId);
		$record = $this->copyRecord(run: $run);

		$data = $run['project']['data'];
		unset($data['@self'], $data['id']);
		$data['caseHandovers']   = array_values((array)($data['caseHandovers'] ?? []));
		$data['caseHandovers'][] = $record;
		$this->saveAsSystem(data: $data, projectId: $projectId);

		$this->logger->info(
			'Planninq: project handed over to its case',
			['project' => $projectId, 'case' => $record['case'], 'files' => count($record['files']), 'failures' => count($record['failures'])]
		);

		return $record;
	}//end handOver()

	/**
	 * The project and the case it is linked to, read for a handover.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return array<string,mixed> The handover run: projectId, project, caseId and case.
	 *
	 * @throws CaseHandoverException When the case app is missing, or the project or its case cannot be read.
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.1
	 */
	private function linkedCase(string $projectId): array {
		if ($this->isAvailable() === false) {
			throw new CaseHandoverException(reason: CaseHandoverException::NO_CASE_APP, message: 'The case app is not installed.');
		}

		$project = $this->find(schema: 'project', id: $projectId, register: self::REGISTER);
		if ($project === null) {
			throw new CaseHandoverException(reason: CaseHandoverException::NO_CASE, message: 'The project cannot be read.');
		}

		$caseId = (string)($project['data']['caseReference'] ?? '');
		if ($caseId === '') {
			throw new CaseHandoverException(reason: CaseHandoverException::NO_CASE, message: 'The project is not linked to a case.');
		}

		return ['projectId' => $projectId, 'project' => $project, 'caseId' => $caseId, 'case' => $this->readCase(caseId: $caseId)];
	}//end linkedCase()

	/**
	 * The linked case, read in the case app's register.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string,mixed> The case entity and data.
	 *
	 * @throws CaseHandoverException When the case cannot be read.
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.1
	 */
	private function readCase(string $caseId): array {
		$case = $this->find(schema: self::CASE_SCHEMA, id: $caseId, register: self::CASE_REGISTER);
		if ($case === null) {
			throw new CaseHandoverException(reason: CaseHandoverException::CASE_NOT_FOUND, message: 'The linked case was not found or cannot be read.');
		}

		return $case;
	}//end readCase()

	/**
	 * Copy the documents of the project and its tasks, then the metadata file,
	 * into the case, and return the handover record of what was copied.
	 *
	 * @param array<string,mixed> $run The handover run: projectId, project, caseId and case.
	 *
	 * @return array<string,mixed> The handover record.
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.1
	 */
	private function copyRecord(array $run): array {
		$tasks         = $this->tasks(projectId: $run['projectId']);
		$run['record'] = [
			'date'     => (new DateTimeImmutable())->format(DATE_ATOM),
			'by'       => (string)($this->userSession->getUser()?->getUID() ?? ''),
			'case'     => $run['caseId'],
			'files'    => [],
			'failures' => [],
		];

		$this->copyDocuments(sources: $this->documentSources(project: $run['project'], tasks: $tasks), run: $run);

		$flags    = (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$metadata = (string)json_encode($this->metadata(project: $run['project'], tasks: $tasks), $flags);
		$this->copy(case: $run['case']['entity'], name: self::METADATA_FILE, content: $metadata, record: $run['record']);

		return $run['record'];
	}//end copyRecord()

	/**
	 * The objects whose documents go to the case: the project, then each task
	 * with its key and title as a file name prefix.
	 *
	 * @param array<string,mixed>            $project The project entity and data.
	 * @param array<int,array<string,mixed>> $tasks   The project's tasks.
	 *
	 * @return array<int,array{entity:object,prefix:string}>
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.1
	 */
	private function documentSources(array $project, array $tasks): array {
		$sources = [['entity' => $project['entity'], 'prefix' => '']];
		foreach ($tasks as $task) {
			$sources[] = ['entity' => $task['entity'], 'prefix' => $this->taskPrefix(task: $task['data'])];
		}

		return $sources;
	}//end documentSources()

	/**
	 * Copy every file of each source object into the case, noting each in the run's record.
	 *
	 * @param array<int,array{entity:object,prefix:string}> $sources The objects and their name prefixes.
	 * @param array<string,mixed>                           $run     The handover run; its record is updated.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.1
	 */
	private function copyDocuments(array $sources, array &$run): void {
		foreach ($sources as $source) {
			foreach ($this->fileService()->getFiles($source['entity']) as $file) {
				if ($file instanceof File === false) {
					// A folder in the object's folder is not a document of the record.
					continue;
				}

				$name = $source['prefix'] . $file->getName();
				$this->copy(case: $run['case']['entity'], name: $name, content: (string)$file->getContent(), record: $run['record']);
			}
		}
	}//end copyDocuments()

	/**
	 * Copy one file to the case and check it reads back unchanged.
	 *
	 * @param ObjectEntity        $case    The case entity.
	 * @param string              $name    The file name wanted.
	 * @param string              $content The bytes.
	 * @param array<string,mixed> $record  The handover record, updated.
	 *
	 * @return void
	 */
	private function copy(ObjectEntity $case, string $name, string $content, array &$record): void {
		$before = hash('sha256', $content);
		$target = $this->freeName(case: $case, name: $name);

		try {
			$written = $this->fileService()->addFile(target: new FileTarget(object: $case), upload: self::upload(name: $target, content: $content));
			$after   = hash('sha256', (string)$written->getContent());
		} catch (\Throwable $e) {
			$this->logger->warning('Planninq: a file was not handed over', ['name' => $name, 'exception' => $e->getMessage()]);
			$record['failures'][] = ['name' => $name, 'reason' => 'write'];
			return;
		}

		if ($after !== $before) {
			$record['failures'][] = ['name' => $name, 'reason' => 'checksum'];
			return;
		}

		$record['files'][] = ['name' => $target, 'sha256' => $before, 'size' => strlen($content)];
	}//end copy()

	/**
	 * A handed-over file as OpenRegister writes it: unshared and without tags.
	 *
	 * @param string $name    The file name.
	 * @param string $content The bytes.
	 *
	 * @return FileUpload
	 */
	private static function upload(string $name, string $content): FileUpload {
		return new FileUpload(fileName: $name, content: $content, share: false);
	}//end upload()

	/**
	 * A name not yet taken on the case: "plan.pdf", else "plan (1).pdf", and so on.
	 *
	 * @param object $case The case entity.
	 * @param string $name The name wanted.
	 *
	 * @return string
	 */
	private function freeName(object $case, string $name): string {
		$dot  = strrpos($name, '.');
		$stem = $name;
		$ext  = '';
		if ($dot !== false && $dot > 0) {
			$stem = substr($name, 0, $dot);
			$ext  = substr($name, $dot);
		}

		$candidate = $name;
		for ($i = 1; $i < 1000 && $this->fileService()->getFile($case, $candidate) !== null; $i++) {
			$candidate = $stem . ' (' . $i . ')' . $ext;
		}

		return $candidate;
	}//end freeName()

	/**
	 * The prefix a task's files get on the case: its key and title.
	 *
	 * @param array<string,mixed> $task The task data.
	 *
	 * @return string
	 */
	private function taskPrefix(array $task): string {
		$label = trim(trim((string)($task['key'] ?? '')) . ' ' . trim((string)($task['title'] ?? '')));
		$label = str_replace(['/', '\\'], '-', $label);
		if ($label === '') {
			return '';
		}

		return $label . ' - ';
	}//end taskPrefix()

	/**
	 * What the metadata file says about the project and its tasks.
	 *
	 * @param array{data:array<string,mixed>}       $project The project.
	 * @param list<array{id:string,data:array<string,mixed>}> $tasks   Its tasks.
	 *
	 * @return array<string,mixed>
	 */
	private function metadata(array $project, array $tasks): array {
		$data = $project['data'];
		unset($data['@self'], $data['caseHandovers'], $data['portfolioReaders']);

		$rows = [];
		foreach ($tasks as $task) {
			$rows[] = [
				'id'         => $task['id'],
				'key'        => ($task['data']['key'] ?? null),
				'title'      => ($task['data']['title'] ?? null),
				'status'     => ($task['data']['status'] ?? null),
				'startDate'  => ($task['data']['startDate'] ?? null),
				'dueDate'    => ($task['data']['dueDate'] ?? null),
				'assignedTo' => ($task['data']['assignedTo'] ?? null),
			];
		}

		return ['source' => 'planninq', 'project' => $data, 'tasks' => $rows];
	}//end metadata()

	/**
	 * The project's tasks, read with the acting user's rights.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return list<array{id:string,data:array<string,mixed>,entity:object}>
	 */
	private function tasks(string $projectId): array {
		$rows = $this->objectService()->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: 'task'),
			filters: ['project' => $projectId]
		);
		if (is_array($rows) === true && array_key_exists('results', $rows) === true) {
			$rows = (array)$rows['results'];
		}

		$tasks = [];
		foreach ((array)$rows as $row) {
			if (is_object($row) === false) {
				continue;
			}

			$tasks[] = ['id' => (string)$row->getUuid(), 'data' => (array)$row->getObject(), 'entity' => $row];
		}

		return $tasks;
	}//end tasks()

	/**
	 * One object read with the acting user's rights, or null when it is missing or unreadable.
	 *
	 * @param string $schema   The schema slug.
	 * @param string $id       The UUID.
	 * @param string $register The register slug.
	 *
	 * @return array{entity:ObjectEntity,data:array<string,mixed>}|null
	 */
	private function find(string $schema, string $id, string $register): ?array {
		try {
			$entity = $this->objectService()->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			$this->logger->info('Planninq: handover could not read an object', ['schema' => $schema, 'id' => $id, 'exception' => $e->getMessage()]);
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return ['entity' => $entity, 'data' => (array)$entity->getObject()];
	}//end find()

	/**
	 * Save the project with its new handover record as the system: the audit
	 * fields are kept from every signed-in write (ProjectReviewListener), and
	 * the controller has already checked that the caller owns the project.
	 *
	 * @param array<string,mixed> $data      The project data.
	 * @param string              $projectId The project UUID.
	 *
	 * @return void
	 */
	private function saveAsSystem(array $data, string $projectId): void {
		$objectService = $this->objectService();
		$save          = static fn () => $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'project'), uuid: $projectId)
		);
		$scope         = $this->systemScope;
		if ($scope->available() === true) {
			$scope->run($save);
			return;
		}

		$save();
	}//end saveAsSystem()

	/**
	 * OpenRegister's ObjectService.
	 *
	 * @return object
	 */
	private function objectService(): object {
		return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
	}//end objectService()

	/**
	 * OpenRegister's FileService.
	 *
	 * @return object
	 */
	private function fileService(): object {
		return $this->container->get('OCA\\OpenRegister\\Service\\FileService');
	}//end fileService()
}//end class
