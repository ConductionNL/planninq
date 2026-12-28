<?php

/**
 * Planninq ProjectReferenceLookup
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a client sees of their project without signing in, given the number
 * they know it by (`project.clientReference`, e.g. a job number on the
 * quote) and the postcode of the client's address: where the work stands,
 * the next appointment, who comes, and the steps. Portaliq asks this through
 * the provider's `lookupByReference` (a-visitor-follows-a-job-by-reference-and-postcode).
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
 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers only for exactly one project with that reference whose client's
 * address holds that postcode; null for everything else, the same for a
 * wrong number and a wrong postcode. Reads as the system, since the visitor
 * has no account; the answer carries no names but the technician's first
 * name, no amounts and no internal fields.
 *
 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) -- dates, OpenRegister, users and the logger.
 */
class ProjectReferenceLookup {

	/**
	 * OpenRegister's ObjectService, resolved lazily so planninq runs without it.
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The register this lookup reads.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * Where the client a project names lives.
	 *
	 * @var string[]
	 */
	private const CLIENT = ['pipelinq', 'client'];

	/**
	 * The page's words by language.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const WORDS = [
		'nl' => [
			'reference'   => 'Klusnummer',
			'stage'       => 'Stand',
			'next'        => 'Volgende afspraak',
			'technician'  => 'Monteur',
			'steps'       => 'Stappen',
			'today'       => 'vandaag',
			'tomorrow'    => 'morgen',
			'completed'   => 'klaar',
			'in_progress' => 'nu bezig',
			'open'        => 'gepland',
			'finished'    => 'Afgerond',
			'none'        => 'Er staat geen afspraak meer gepland.',
			'intl'        => 'nl_NL',
		],
		'en' => [
			'reference'   => 'Job number',
			'stage'       => 'Where it stands',
			'next'        => 'Next appointment',
			'technician'  => 'Engineer',
			'steps'       => 'Steps',
			'today'       => 'today',
			'tomorrow'    => 'tomorrow',
			'completed'   => 'done',
			'in_progress' => 'in progress',
			'open'        => 'planned',
			'finished'    => 'Finished',
			'none'        => 'No appointment is planned any more.',
			'intl'        => 'en_GB',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container   For OpenRegister's ObjectService.
	 * @param IUserManager       $userManager For the technician's first name.
	 * @param LoggerInterface    $logger      Records a read that failed.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The client's view of the project, or null.
	 *
	 * @param array{reference:string,postcode:string,locale:string} $query The reference the client knows the project by
	 *                                                                     (upper case), the postcode as `1234AB`, and `nl` or `en`.
	 * @param string                                                 $today Today as Y-m-d; empty for the real today.
	 *
	 * @return array<string, mixed>|null `{title, facts, sections}`.
	 *
	 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
	 */
	public function answer(array $query, string $today=''): ?array {
		if (trim($query['reference']) === '' || preg_match('/^[1-9][0-9]{3}[A-Z]{2}$/', $query['postcode']) !== 1) {
			return null;
		}

		$read = $this->projectRows(reference: $query['reference'], postcode: $query['postcode']);
		if ($read === null) {
			return null;
		}

		[$project, $phases, $tasks] = $read;

		$words = (self::WORDS[$query['locale']] ?? self::WORDS['nl']);
		$today = self::dayOr(today: $today);
		$next  = $this->nextFacts(next: $this->nextTask(tasks: $tasks, today: $today), words: $words, today: $today);

		return $this->view(project: $project, phases: $phases, nextFacts: $next, words: $words);
	}//end answer()

	/**
	 * The project the reference and postcode name, with its phases and tasks; null when there is none or a read fails.
	 *
	 * @param string $reference The number the client knows the project by (upper case).
	 * @param string $postcode  The postcode as `1234AB`.
	 *
	 * @return array<int, array<mixed>>|null The project, its phases and its tasks.
	 *
	 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
	 */
	private function projectRows(string $reference, string $postcode): ?array {
		try {
			$project = $this->projectFor(reference: $reference, postcode: $postcode);
			if ($project === null) {
				return null;
			}

			return [
				$project,
				$this->rows(schema: 'projectPhase', filters: ['project' => $project['id']]),
				$this->rows(schema: 'task', filters: ['project' => $project['id']]),
			];
		} catch (Throwable $e) {
			$this->logger->warning('Planninq: a reference lookup could not read', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end projectRows()

	/**
	 * The given day, or today in Amsterdam when none is given.
	 *
	 * @param string $today Today as Y-m-d, or empty.
	 *
	 * @return string Y-m-d.
	 */
	private static function dayOr(string $today): string {
		if ($today !== '') {
			return $today;
		}

		return (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d');
	}//end dayOr()

	/**
	 * The one project with this reference whose client lives at this postcode.
	 *
	 * @param string $reference The reference.
	 * @param string $postcode  The postcode.
	 *
	 * @return array<string, mixed>|null The project's data with its `id`.
	 */
	private function projectFor(string $reference, string $postcode): ?array {
		$found = $this->rows(schema: 'project', filters: ['clientReference' => $reference]);
		if (count($found) !== 1 || strtoupper((string)($found[0]['clientReference'] ?? '')) !== $reference) {
			return null;
		}

		$client = (string)($found[0]['client'] ?? '');
		if ($client === '' || $this->clientPostcode(client: $client) !== $postcode) {
			return null;
		}

		return $found[0];
	}//end projectFor()

	/**
	 * The postcode in the client's address, as `1234AB`, or '' when it has none.
	 *
	 * @param string $client The client's uuid.
	 *
	 * @return string
	 */
	private function clientPostcode(string $client): string {
		$entity = $this->container->get(self::OBJECT_SERVICE)->find(
			id: $client,
			options: new ObjectFindOptions(register: self::CLIENT[0], schema: self::CLIENT[1]),
			_rbac: false,
			_multitenancy: false
		);
		if (is_object($entity) === false) {
			return '';
		}

		return self::postcodeIn(address: ($this->dataOf(row: $entity)['address'] ?? ''));
	}//end clientPostcode()

	/**
	 * The postcode in an address, as a line or as `{postcode}` / `{postalCode}`.
	 *
	 * @param mixed $address The address.
	 *
	 * @return string `1234AB`, or ''.
	 *
	 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
	 */
	public static function postcodeIn(mixed $address): string {
		if (is_array($address) === true) {
			$address = (string)($address['postcode'] ?? ($address['postalCode'] ?? ''));
		}

		if (is_string($address) === false
			|| preg_match('/\b([1-9][0-9]{3})\s?([A-Za-z]{2})\b/', $address, $match) !== 1
		) {
			return '';
		}

		return $match[1].strtoupper($match[2]);
	}//end postcodeIn()

	/**
	 * The page: title, facts and the steps.
	 *
	 * @param array<string, mixed>                            $project   The project.
	 * @param array<int, array<string, mixed>>                $phases    Its phases.
	 * @param array<int, array{label: string, value: string}> $nextFacts The next appointment facts.
	 * @param array<string, string>                           $words     The words.
	 *
	 * @return array<string, mixed>
	 */
	private function view(array $project, array $phases, array $nextFacts, array $words): array {
		usort($phases, static fn (array $a, array $b): int => ((int)($a['order'] ?? 0) <=> (int)($b['order'] ?? 0)));

		$facts = [['label' => $words['reference'], 'value' => (string)$project['clientReference']]];
		$stage = $this->stage(phases: $phases, words: $words);
		if ($stage !== '') {
			$facts[] = ['label' => $words['stage'], 'value' => $stage];
		}

		$facts = array_merge($facts, $nextFacts);

		$answer = ['title' => (string)($project['title'] ?? ''), 'facts' => $facts, 'sections' => []];
		$steps  = $this->steps(phases: $phases, words: $words);
		if ($steps !== '') {
			$answer['sections'][] = ['heading' => $words['steps'], 'markdown' => $steps];
		}

		return $answer;
	}//end view()

	/**
	 * The next appointment and who comes, or that nothing is planned.
	 *
	 * @param array<string, mixed>|null $next  The next task.
	 * @param array<string, string>     $words The words.
	 * @param string                    $today Today as Y-m-d.
	 *
	 * @return array<int, array{label: string, value: string}>
	 */
	private function nextFacts(?array $next, array $words, string $today): array {
		if ($next === null) {
			return [['label' => $words['next'], 'value' => $words['none']]];
		}

		$when  = $this->day(date: (string)$next['startDate'], words: $words, today: $today);
		$facts = [['label' => $words['next'], 'value' => $when.': '.(string)($next['title'] ?? '')]];
		$name  = $this->firstName(uid: (string)($next['assignedTo'] ?? ''));
		if ($name !== '') {
			$facts[] = ['label' => $words['technician'], 'value' => $name];
		}

		return $facts;
	}//end nextFacts()

	/**
	 * The phase under way, else the first one still to come, else "finished".
	 *
	 * @param array<int, array<string, mixed>> $phases The ordered phases.
	 * @param array<string, string>            $words  The words.
	 *
	 * @return string
	 */
	private function stage(array $phases, array $words): string {
		foreach (['in_progress', 'open'] as $status) {
			foreach ($phases as $phase) {
				if (($phase['status'] ?? '') === $status) {
					return (string)($phase['title'] ?? '');
				}
			}
		}

		if ($phases === []) {
			return '';
		}

		return $words['finished'];
	}//end stage()

	/**
	 * The first open task from today on.
	 *
	 * @param array<int, array<string, mixed>> $tasks The tasks.
	 * @param string                           $today Today as Y-m-d.
	 *
	 * @return array<string, mixed>|null
	 */
	private function nextTask(array $tasks, string $today): ?array {
		$coming = array_values(
			array_filter(
				$tasks,
				static fn (array $task): bool => in_array(($task['status'] ?? ''), ['open', 'in_progress'], true) === true
					&& substr((string)($task['startDate'] ?? ''), 0, 10) >= $today
			)
		);
		usort($coming, static fn (array $a, array $b): int => strcmp((string)$a['startDate'], (string)$b['startDate']));

		return ($coming[0] ?? null);
	}//end nextTask()

	/**
	 * A day as "vandaag", "morgen" or "maandag 8 december".
	 *
	 * @param string                $date  The date.
	 * @param array<string, string> $words The words.
	 * @param string                $today Today as Y-m-d.
	 *
	 * @return string
	 */
	private function day(string $date, array $words, string $today): string {
		$day = substr($date, 0, 10);
		if ($day === $today) {
			return ucfirst($words['today']);
		}

		$tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
		if ($day === $tomorrow) {
			return ucfirst($words['tomorrow']);
		}

		$formatter = new IntlDateFormatter($words['intl'], IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'Europe/Amsterdam', null, 'EEEE d MMMM');
		$text      = $formatter->format(new DateTimeImmutable($day.' 12:00', new DateTimeZone('Europe/Amsterdam')));

		return ucfirst((string)$text);
	}//end day()

	/**
	 * The first word of a user's display name, or ''.
	 *
	 * @param string $uid The user id.
	 *
	 * @return string
	 */
	private function firstName(string $uid): string {
		if ($uid === '') {
			return '';
		}

		$name = trim((string)$this->userManager->getDisplayName($uid));
		if ($name === '' || $name === $uid) {
			return '';
		}

		return explode(' ', $name)[0];
	}//end firstName()

	/**
	 * The phases as a list: title and how far it is.
	 *
	 * @param array<int, array<string, mixed>> $phases The ordered phases.
	 * @param array<string, string>            $words  The words.
	 *
	 * @return string Markdown.
	 */
	private function steps(array $phases, array $words): string {
		$lines = [];
		foreach ($phases as $phase) {
			$status = (string)($phase['status'] ?? 'open');
			if ($status === 'cancelled') {
				continue;
			}

			$lines[] = '- '.str_replace(["\n", '*', '_'], [' ', '', ''], (string)($phase['title'] ?? '')).': '.($words[$status] ?? $words['open']);
		}

		return implode("\n", $lines);
	}//end steps()

	/**
	 * The rows of one planninq schema matching the filters, read as the system, as plain data with `id`.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		$results = $this->container->get(self::OBJECT_SERVICE)->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: $schema),
			filters: $filters,
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($results) === true && array_key_exists('results', $results) === true) {
			$results = $results['results'];
		}

		return array_map(fn ($row): array => $this->withId(row: $row), array_values((array)$results));
	}//end rows()

	/**
	 * A row's data with its `id`: the entity's uuid, else the data's own `id` or `@self.id`.
	 *
	 * @param mixed $row An entity, a serialised row or an array.
	 *
	 * @return array<string, mixed>
	 */
	private function withId(mixed $row): array {
		$data = $this->dataOf(row: $row);
		$id   = (string)($data['id'] ?? ($data['@self']['id'] ?? ''));
		if (is_object($row) === true && is_callable([$row, 'getUuid']) === true) {
			$id = (string)$row->getUuid();
		}

		$data['id'] = $id;
		return $data;
	}//end withId()

	/**
	 * A row's data: an entity's object, a serialised row, or the array itself.
	 *
	 * @param mixed $row The row or entity.
	 *
	 * @return array<string, mixed>
	 */
	private function dataOf(mixed $row): array {
		if (is_object($row) === true && is_callable([$row, 'getObject']) === true) {
			return (array)$row->getObject();
		}

		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array)$row->jsonSerialize();
		}

		return (array)$row;
	}//end dataOf()
}//end class
