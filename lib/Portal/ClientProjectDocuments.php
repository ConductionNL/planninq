<?php

/**
 * Planninq Client Project Documents
 *
 * The papers a client finds on their project page in the portal: the files
 * attached to the project that the project's `clientDocuments` list names,
 * each with its title, a short line and its status.
 *
 * @category Portal
 * @package  OCA\Planninq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/client-sees-project-documents/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Planninq\Portal;

use DateTimeImmutable;
use IntlDateFormatter;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Lists a project's client documents in portaliq's documents-provider shape.
 *
 * Only a file the list names is shown: a file a colleague attaches to the
 * project for the team stays internal until it is added to `clientDocuments`.
 * portaliq has already proven the project is the signed-in client's before it
 * asks, so the read here is not narrowed by RBAC.
 *
 * @spec openspec/changes/client-sees-project-documents/tasks.md#task-1
 */
class ClientProjectDocuments {

	/**
	 * OpenRegister's ObjectService, resolved lazily so planninq runs without it.
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * OpenRegister's FileService.
	 *
	 * @var string
	 */
	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * The status a list entry may carry, with the tone portaliq draws it in.
	 *
	 * @var array<string, string>
	 */
	private const TONES = [
		'signed' => 'success',
		'final'  => 'success',
		'read'   => 'warning',
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container For OpenRegister's object and file services.
	 * @param IL10N              $l10n      The words, in the reader's language.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The client documents of one project, in the order the list gives them.
	 *
	 * @param string $projectId The project's uuid.
	 *
	 * @return array<int, array<string, mixed>> Entries `{id, title, date, meta, status?, statusTone?, file}`.
	 *
	 * @spec openspec/changes/client-sees-project-documents/tasks.md#task-1
	 */
	public function forProject(string $projectId): array {
		$entity = $this->project(projectId: $projectId);
		if ($entity === null) {
			return [];
		}

		$listed = (array)(((array)$entity->getObject())['clientDocuments'] ?? []);
		$files  = $this->filesByName(entity: $entity);
		$file   = ['register' => 'planninq', 'schema' => 'project', 'id' => $projectId];

		$entries = [];
		foreach ($listed as $document) {
			if (is_array($document) === false) {
				continue;
			}

			$node = self::listedFile(document: $document, files: $files);
			if ($node === null) {
				continue;
			}

			$entries[] = $this->entry(document: $document, node: $node, file: $file);
		}

		return $entries;
	}//end forProject()

	/**
	 * The attached file a list entry names, or null when the file is missing or the entry has no title.
	 *
	 * @param array<string, mixed>  $document The list entry.
	 * @param array<string, object> $files    The project's attached files by name.
	 *
	 * @return object|null
	 */
	private static function listedFile(array $document, array $files): ?object {
		if (trim((string)($document['title'] ?? '')) === '') {
			return null;
		}

		return ($files[(string)($document['file'] ?? '')] ?? null);
	}//end listedFile()

	/**
	 * One entry: the file's id is the entry's id, so a renamed title keeps its link.
	 *
	 * @param array<string, mixed>                           $document The list entry.
	 * @param object                                         $node     The attached file.
	 * @param array{register: string, schema: string, id: string} $file The object the file sits on.
	 *
	 * @return array<string, mixed>
	 */
	private function entry(array $document, object $node, array $file): array {
		$fileId = (string)$node->getId();
		$date   = (string)($document['date'] ?? '');
		$entry  = [
			'id'       => $fileId,
			'title'    => trim((string)$document['title']),
			'date'     => $date,
			'meta'     => $this->line(document: $document, name: (string)$node->getName(), date: $date),
			'mimeType' => (string)$node->getMimetype(),
			'size'     => (int)$node->getSize(),
			'file'     => $file + ['fileId' => $fileId],
		];

		$status = (string)($document['status'] ?? '');
		if (isset(self::TONES[$status]) === true) {
			$entry['status']     = $this->statusWord(status: $status);
			$entry['statusTone'] = self::TONES[$status];
		}

		return $entry;
	}//end entry()

	/**
	 * The short line under the title: "pdf · 4 november · 6 pagina's".
	 *
	 * @param array<string, mixed> $document The list entry.
	 * @param string               $name     The file's name.
	 * @param string               $date     The document's date, `Y-m-d`.
	 *
	 * @return string
	 */
	private function line(array $document, string $name, string $date): string {
		$parts = [strtolower((string)pathinfo($name, PATHINFO_EXTENSION)), $this->day(date: $date)];

		// From two pages only, and abbreviated in every language ("6 blz."),
		// so the count needs no plural forms.
		$pages = (int)($document['pages'] ?? 0);
		if ($pages > 1) {
			$parts[] = $this->l10n->t('%s pages', [(string)$pages]);
		}

		$version = (int)($document['version'] ?? 0);
		if ($version > 0) {
			$parts[] = $this->l10n->t('version %s', [(string)$version]);
		}

		return implode(' · ', array_filter($parts, static fn (string $part): bool => $part !== ''));
	}//end line()

	/**
	 * A date as day and month in the reader's language ("4 november"), or ''.
	 *
	 * @param string $date The date, `Y-m-d`.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) -- DateTimeImmutable::createFromFormat, the strict parse.
	 */
	private function day(string $date): string {
		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
		if ($parsed === false) {
			return '';
		}

		// Day and month without the year, in the order the language writes them.
		$pattern = 'd MMMM';
		if ($this->l10n->getLanguageCode() === 'en') {
			$pattern = 'MMMM d';
		}

		$formatter = new IntlDateFormatter($this->l10n->getLanguageCode(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, $pattern);

		$day = $formatter->format($parsed);
		if (is_string($day) === false) {
			return '';
		}

		return $day;
	}//end day()

	/**
	 * The status in words.
	 *
	 * @param string $status `signed`, `final` or `read`.
	 *
	 * @return string
	 */
	private function statusWord(string $status): string {
		return match ($status) {
			'signed' => $this->l10n->t('Signed'),
			'final'  => $this->l10n->t('Final'),
			default  => $this->l10n->t('To read'),
		};
	}//end statusWord()

	/**
	 * The project entity, or null when it cannot be read.
	 *
	 * @param string $projectId The project's uuid.
	 *
	 * @return object|null
	 */
	private function project(string $projectId): ?object {
		try {
			$entity = $this->container->get(self::OBJECT_SERVICE)->find(
				id: $projectId,
				options: new ObjectFindOptions(register: 'planninq', schema: 'project'),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}

		if (is_object($entity) === false || is_callable([$entity, 'getObject']) === false) {
			return null;
		}

		return $entity;
	}//end project()

	/**
	 * The project's attached files by name.
	 *
	 * @param object $entity The project.
	 *
	 * @return array<string, object>
	 */
	private function filesByName(object $entity): array {
		try {
			$nodes = $this->container->get(self::FILE_SERVICE)->getFiles($entity);
		} catch (Throwable) {
			return [];
		}

		$byName = [];
		foreach ((array)$nodes as $node) {
			if (self::isFileNode(node: $node) === true) {
				$byName[(string)$node->getName()] = $node;
			}
		}

		return $byName;
	}//end filesByName()

	/**
	 * Whether a node from the file service is a file with a name and an id.
	 *
	 * @param mixed $node The node.
	 *
	 * @return bool
	 */
	private static function isFileNode(mixed $node): bool {
		return is_object($node) === true && method_exists($node, 'getName') === true && method_exists($node, 'getId') === true;
	}//end isFileNode()
}//end class
