<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/client-sees-project-documents/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Portal;

use OCA\Planninq\Portal\ClientProjectDocuments;
use OCA\Planninq\Portal\PortalContributionProvider;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * An attached file as OpenRegister's FileService hands it out.
 */
class FakeProjectFile {

	/**
	 * Constructor.
	 *
	 * @param int    $id   The file id.
	 * @param string $name The file name.
	 */
	public function __construct(private int $id, private string $name) {
	}

	/**
	 * @return int
	 */
	public function getId(): int {
		return $this->id;
	}

	/**
	 * @return string
	 */
	public function getName(): string {
		return $this->name;
	}

	/**
	 * @return string
	 */
	public function getMimetype(): string {
		return 'application/pdf';
	}

	/**
	 * @return int
	 */
	public function getSize(): int {
		return 1024;
	}
}

/**
 * The client documents of a project, as portaliq's documents provider.
 *
 * @spec openspec/changes/client-sees-project-documents/tasks.md#task-1
 */
final class ClientProjectDocumentsTest extends TestCase {

	/**
	 * Wilma's project: four listed papers, one of them without its file, and an internal file nobody listed.
	 *
	 * @var array<string, mixed>
	 */
	private const PROJECT = [
		'title'           => 'Warmtepomp Dijkweg 14',
		'clientDocuments' => [
			['file' => 'offerte.pdf', 'title' => 'Offerte OFF-2026-0146, getekend', 'date' => '2026-11-04', 'status' => 'signed', 'pages' => 6],
			['file' => 'tekening.pdf', 'title' => 'Tekening opstelling en leidingloop', 'date' => '2026-10-28', 'status' => 'final', 'version' => 2],
			['file' => 'handleiding.pdf', 'title' => 'Handleiding Thermoflux', 'status' => 'read', 'pages' => 1],
			['file' => 'opleverrapport.pdf', 'title' => 'Opleverrapport'],
		],
	];

	/**
	 * The documents with OpenRegister answering for one project.
	 *
	 * @param array<string, mixed>|null $project The project, or null when it cannot be read.
	 * @param string                    $lang    The reader's language.
	 *
	 * @return ClientProjectDocuments
	 */
	private function documents(?array $project, string $lang='nl'): ClientProjectDocuments {
		return new ClientProjectDocuments(container: $this->container(project: $project), l10n: $this->l10n(lang: $lang));
	}//end documents()

	/**
	 * A container with OpenRegister's object and file services.
	 *
	 * @param array<string, mixed>|null $project The project.
	 * @param IL10N|null                $l10n    The translator the factory hands out.
	 *
	 * @return ContainerInterface
	 */
	private function container(?array $project, ?IL10N $l10n=null): ContainerInterface {
		$entity = $project === null ? null : new class($project) {
			/**
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}
		};
		$objects = new class($entity) {
			/**
			 * @var array<int, array{string, bool}>
			 */
			public array $asked = [];

			/**
			 * @param object|null $entity The project.
			 */
			public function __construct(private ?object $entity) {
			}

			/**
			 * @param string $id            The uuid.
			 * @param object $options       The register and schema.
			 * @param bool   $_rbac         Whether RBAC applies.
			 * @param bool   $_multitenancy Whether the tenant applies.
			 *
			 * @return object|null
			 */
			public function find(string $id, object $options, bool $_rbac=true, bool $_multitenancy=true): ?object {
				$this->asked[] = [$options->register.'/'.$options->schema.'/'.$id, $_rbac];
				return $this->entity;
			}
		};
		$files = new class {
			/**
			 * @param object $entity The object.
			 *
			 * @return array<int, FakeProjectFile>
			 */
			public function getFiles(object $entity): array {
				return [
					new FakeProjectFile(id: 11, name: 'offerte.pdf'),
					new FakeProjectFile(id: 12, name: 'tekening.pdf'),
					new FakeProjectFile(id: 13, name: 'handleiding.pdf'),
					new FakeProjectFile(id: 14, name: 'interne-calculatie.xlsx'),
				];
			}
		};
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n ?? $this->l10n(lang: 'nl'));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCA\\OpenRegister\\Service\\ObjectService' => $objects,
				'OCA\\OpenRegister\\Service\\FileService' => $files,
				IFactory::class => $factory,
			}
		);

		return $container;
	}//end container()

	/**
	 * A translator that knows the Dutch words of this feature.
	 *
	 * @param string $lang The language code.
	 *
	 * @return IL10N
	 */
	private function l10n(string $lang): IL10N {
		$words = $lang === 'nl' ? ['Signed' => 'Getekend', 'Final' => 'Definitief', 'To read' => 'Lezen', 'version %s' => 'versie %s', '%s pages' => '%s blz.'] : [];
		$l10n  = $this->createMock(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($lang);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(($words[$text] ?? $text), $parameters)
		);

		return $l10n;
	}//end l10n()

	/**
	 * Only listed papers whose file is attached show, in the list's order, with line and status.
	 *
	 * @return void
	 */
	public function testListsTheNamedFilesWithTheirLineAndStatus(): void {
		$entries = $this->documents(project: self::PROJECT)->forProject(projectId: 'p-1');

		self::assertSame(['11', '12', '13'], array_column($entries, 'id'), 'the internal spreadsheet and the paper without a file stay out');
		self::assertSame('Offerte OFF-2026-0146, getekend', $entries[0]['title']);
		self::assertSame('pdf · 4 november · 6 blz.', $entries[0]['meta']);
		self::assertSame('Getekend', $entries[0]['status']);
		self::assertSame('success', $entries[0]['statusTone']);
		self::assertSame(['register' => 'planninq', 'schema' => 'project', 'id' => 'p-1', 'fileId' => '11'], $entries[0]['file']);
		self::assertSame('pdf · 28 oktober · versie 2', $entries[1]['meta']);
		self::assertSame('Definitief', $entries[1]['status']);
		self::assertSame('pdf', $entries[2]['meta'], 'no date and a single page: only the type');
		self::assertSame(['Lezen', 'warning'], [$entries[2]['status'], $entries[2]['statusTone']]);
	}//end testListsTheNamedFilesWithTheirLineAndStatus()

	/**
	 * English readers get month first.
	 *
	 * @return void
	 */
	public function testEnglishPutsTheMonthFirst(): void {
		$entries = $this->documents(project: self::PROJECT, lang: 'en')->forProject(projectId: 'p-1');

		self::assertSame('pdf · November 4 · 6 pages', $entries[0]['meta']);
		self::assertSame('Signed', $entries[0]['status']);
	}//end testEnglishPutsTheMonthFirst()

	/**
	 * A project that cannot be read, or lists nothing, has no documents.
	 *
	 * @return void
	 */
	public function testNothingWithoutAReadableProjectOrAList(): void {
		self::assertSame([], $this->documents(project: null)->forProject(projectId: 'p-1'));
		self::assertSame([], $this->documents(project: ['title' => 'x'])->forProject(projectId: 'p-1'));
	}//end testNothingWithoutAReadableProjectOrAList()

	/**
	 * The provider method portaliq calls hands the project to the reader.
	 *
	 * @return void
	 */
	public function testTheProviderAnswersThroughTheReader(): void {
		$provider = new PortalContributionProvider(container: $this->container(project: self::PROJECT));

		self::assertCount(3, $provider->clientProjectDocuments('p-1'));
		self::assertSame([], (new PortalContributionProvider())->clientProjectDocuments('p-1'), 'no container, no documents');
	}//end testTheProviderAnswersThroughTheReader()

	/**
	 * A list entry that is not a document is skipped.
	 *
	 * @return void
	 */
	public function testAListEntryThatIsNoDocumentIsSkipped(): void {
		$project = ['clientDocuments' => ['offerte.pdf', ['file' => 'offerte.pdf', 'title' => 'Offerte']]];

		self::assertSame(['11'], array_column($this->documents(project: $project)->forProject(projectId: 'p-1'), 'id'));
	}//end testAListEntryThatIsNoDocumentIsSkipped()

	/**
	 * When OpenRegister cannot read the project or its files there are no documents.
	 *
	 * @return void
	 */
	public function testFailingServicesGiveNoDocuments(): void {
		$entity = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['clientDocuments' => [['file' => 'offerte.pdf', 'title' => 'Offerte']]];
			}
		};
		$failing = new class {
			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return never
			 */
			public function find(mixed ...$args): never {
				throw new \RuntimeException('not found');
			}

			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return never
			 */
			public function getFiles(mixed ...$args): never {
				throw new \RuntimeException('storage offline');
			}
		};
		$reading = new class($entity) {
			/**
			 * @param object $entity The project.
			 */
			public function __construct(private object $entity) {
			}

			/**
			 * @param mixed ...$args Anything.
			 *
			 * @return object
			 */
			public function find(mixed ...$args): object {
				return $this->entity;
			}
		};

		$unreadable = $this->createMock(ContainerInterface::class);
		$unreadable->method('get')->willReturn($failing);
		self::assertSame([], (new ClientProjectDocuments(container: $unreadable, l10n: $this->l10n(lang: 'nl')))->forProject(projectId: 'p-1'));

		$noFiles = $this->createMock(ContainerInterface::class);
		$noFiles->method('get')->willReturnCallback(
			static fn (string $id): object => ($id === 'OCA\\OpenRegister\\Service\\ObjectService') ? $reading : $failing
		);
		self::assertSame([], (new ClientProjectDocuments(container: $noFiles, l10n: $this->l10n(lang: 'nl')))->forProject(projectId: 'p-1'));
	}//end testFailingServicesGiveNoDocuments()
}//end class
