<?php

/**
 * Unit tests for the Portaliq portal contribution provider.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pins planninq's ADR-046 contract-v2.1 contribution: the dependency-free
 * duck-typed shape (inert without portaliq), the v2 getAudiences() + v1
 * getAudience() pair for the single `external-employee` audience, the
 * fail-closed null for every other audience, the contractor-scoped read
 * collections (task, timeEntry, project), the conservative log-time
 * create-action whitelist, and the absence of any minTrust threshold
 * (default low).
 *
 * It also pins the scoping map + projection whitelists against
 * planninq_register.json at HEAD so a schema drift fails HERE instead of silently
 * scoping portal reads to nothing: every scopeField must exist on its schema,
 * every projected `fields` entry must be a real property, and the internal
 * Nextcloud-uid identity fields (assignedTo / user / owner / members /
 * defaultAssignee) must NEVER appear in a projected read set (ADR-046 A4).
 *
 * Subjects use nil-pattern UUIDs — self-evidently fake, never colliding with
 * live data. The provider is constructed directly (no mocks, no container): it
 * is a plain dependency-free class by contract (amendment A1).
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Portal;

use OCA\Planninq\Portal\PortalContributionProvider;
use OCA\Planninq\Service\ProjectReferenceLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Pin the declarative portal contribution manifest.
 *
 *
 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
 */
#[CoversClass(\OCA\Planninq\Portal\PortalContributionProvider::class)]
final class PortalContributionProviderTest extends TestCase {

	/**
	 * Server-derived subject fixture for the external-employee audience.
	 *
	 * @var array<string, mixed>
	 */
	private const CONTRACTOR_SUBJECT = [
		'subjectRef' => '00000000-0000-0000-0000-000000000001',
		'audience' => 'external-employee',
		'organisation' => '00000000-0000-0000-0000-000000000002',
		'trust' => 'low',
	];

	/**
	 * Nextcloud-uid identity fields that MUST never be portal-projected (A4).
	 *
	 * @var array<int, string>
	 */
	private const NC_UID_FIELDS = [
		'assignedTo',
		'user',
		'owner',
		'members',
		'defaultAssignee',
	];

	/**
	 * The provider under test (direct construction — no container).
	 *
	 * @var PortalContributionProvider
	 */
	private PortalContributionProvider $provider;

	/**
	 * Decoded planninq_register.json, for the drift-pin assertions.
	 *
	 * @var array<string, mixed>
	 */
	private array $register;

	/**
	 * Construct the provider directly, as portaliq's registry would.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->provider = new PortalContributionProvider();

		$path = __DIR__ . '/../../../lib/Settings/planninq_register.json';
		$this->register = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

	}//end setUp()

	/**
	 * Scenario: Provider is discoverable and inert without portaliq.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testProviderIsPlainAndDependencyFree(): void {
		$reflection = new ReflectionClass(PortalContributionProvider::class);

		$this->assertSame(
			'OCA\\Planninq\\Portal\\PortalContributionProvider',
			$reflection->getName(),
			'Provider must live at the convention FQCN portaliq probes for'
		);
		$this->assertSame([], $reflection->getInterfaceNames(), 'Duck-typed: no implements clause allowed');
		$this->assertFalse($reflection->getParentClass(), 'Provider must not extend anything');
		$constructor = $reflection->getConstructor();
		foreach (($constructor?->getParameters() ?? []) as $parameter) {
			$this->assertTrue($parameter->isOptional(), 'Provider must have no required constructor dependencies');
		}

		$this->assertInstanceOf(PortalContributionProvider::class, new PortalContributionProvider());

		$source = (string)file_get_contents((string)$reflection->getFileName());
		$codeOnly = (preg_replace('/\/\*.*?\*\/|\/\/[^\n]*/s', '', $source) ?? '');
		$this->assertStringNotContainsStringIgnoringCase(
			'portaliq',
			$codeOnly,
			'Provider code must reference no portaliq symbol (comments excluded)'
		);

	}//end testProviderIsPlainAndDependencyFree()

	/**
	 * Scenario: v2 and v1 audience methods agree on external-employee.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testAudienceMethodsDeclareExternalEmployee(): void {
		$this->assertSame(['external-employee', 'client', 'customer'], $this->provider->getAudiences());
		$this->assertSame('external-employee', $this->provider->getAudience());
		$this->assertContains(
			$this->provider->getAudience(),
			$this->provider->getAudiences(),
			'v1 primary audience must be one of the v2 audiences'
		);

	}//end testAudienceMethodsDeclareExternalEmployee()

	/**
	 * Scenario: any non-external-employee subject receives null (fail-closed).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testGetContributionIsFailClosedForOtherAudiences(): void {
		foreach (['supplier', 'citizen', 'student', ''] as $audience) {
			$subject = self::CONTRACTOR_SUBJECT;
			$subject['audience'] = $audience;
			$this->assertNull(
				$this->provider->getContribution($subject),
				"audience '{$audience}' must contribute nothing"
			);
		}

		$this->assertNull($this->provider->getContribution([]), 'absent audience must contribute nothing');

	}//end testGetContributionIsFailClosedForOtherAudiences()

	/**
	 * Scenario: external-employee subject receives the labelled manifest.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testContractorSubjectReceivesManifest(): void {
		$manifest = $this->provider->getContribution(self::CONTRACTOR_SUBJECT);

		$this->assertIsArray($manifest);
		$this->assertSame('Planninq', $manifest['label']);
		$this->assertArrayHasKey('collections', $manifest);
		$this->assertArrayHasKey('actions', $manifest);
		$this->assertSame([], $manifest['notifications'], 'no per-subject inbox collection exists in planninq');

	}//end testContractorSubjectReceivesManifest()

	/**
	 * Scenario: the three reads are contractor-scoped by the UUID domain refs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testCollectionsAreContractorScoped(): void {
		$manifest = $this->provider->getContribution(self::CONTRACTOR_SUBJECT);
		$collections = $manifest['collections'];

		$this->assertSame(
			['contractorTasks', 'contractorTimeEntries', 'contractorProjects'],
			array_column($collections, 'id')
		);
		$this->assertSame(['task', 'plannedTimeEntry', 'project'], array_column($collections, 'schema'));
		$this->assertSame(
			['contractorRef', 'contractorRef', 'contractorRefs'],
			array_column($collections, 'scopeField')
		);

		foreach ($collections as $collection) {
			$this->assertSame(self::REGISTER_EXPECTATION(), $collection['register']);
			$this->assertSame('contractorRef', $collection['scopeClaim'], 'every read scopes on the contractorRef claim');
			$this->assertTrue($collection['listable']);
			$this->assertArrayNotHasKey('minTrust', $collection, 'no minTrust — default low');
		}

	}//end testCollectionsAreContractorScoped()

	/**
	 * Scenario: the log-time create-action whitelists only submittable fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testLogTimeActionWhitelist(): void {
		$manifest = $this->provider->getContribution(self::CONTRACTOR_SUBJECT);
		$actions = $manifest['actions'];

		$this->assertCount(1, $actions);
		$action = $actions[0];

		$this->assertSame('logTime', $action['id']);
		$this->assertSame('create', $action['type']);
		$this->assertSame('plannedTimeEntry', $action['schema']);
		$this->assertSame(['task', 'date', 'duration', 'description'], $action['fields']);
		$this->assertNotContains('user', $action['fields'], 'the logging NC user is server-authoritative');
		$this->assertNotContains('contractorRef', $action['fields'], 'the scope key is derived from the claim, not submitted');

	}//end testLogTimeActionWhitelist()

	/**
	 * Drift pin: the portal-identity change added the contractorRef props.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-identity/specs/portal-identity/spec.md
	 */
	public function testRegisterCarriesContractorRefProperties(): void {
		$schemas = $this->register['components']['schemas'];

		foreach (['task', 'plannedTimeEntry'] as $schemaName) {
			$prop = $schemas[$schemaName]['properties']['contractorRef'];
			$this->assertSame('string', $prop['type'], "{$schemaName}.contractorRef must be a string");
			$this->assertSame('uuid', $prop['format'], "{$schemaName}.contractorRef must be format uuid");
			$this->assertNotContains(
				'contractorRef',
				$schemas[$schemaName]['required'],
				"{$schemaName}.contractorRef must stay optional (fail-closed additive)"
			);
		}

		// project carries the array form alongside members.
		$refs = $schemas['project']['properties']['contractorRefs'];
		$this->assertSame('array', $refs['type']);
		$this->assertSame('uuid', $refs['items']['format']);
		$this->assertNotContains('contractorRefs', $schemas['project']['required']);

		// The NC-uid props they sit ALONGSIDE are kept, not replaced.
		$this->assertArrayHasKey('assignedTo', $schemas['task']['properties']);
		$this->assertArrayHasKey('user', $schemas['plannedTimeEntry']['properties']);
		$this->assertArrayHasKey('members', $schemas['project']['properties']);

	}//end testRegisterCarriesContractorRefProperties()

	/**
	 * Drift pin: every scopeField + projected field is a real schema property,
	 * and no Nextcloud-uid identity field is ever projected (A4 leak guard).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testManifestReferencesOnlyRealNonLeakingProperties(): void {
		$schemas = $this->register['components']['schemas'];
		$manifest = $this->provider->getContribution(self::CONTRACTOR_SUBJECT);

		foreach ($manifest['collections'] as $collection) {
			$properties = $schemas[$collection['schema']]['properties'];

			$this->assertArrayHasKey(
				$collection['scopeField'],
				$properties,
				"scopeField '{$collection['scopeField']}' must exist on schema '{$collection['schema']}'"
			);

			foreach ($collection['fields'] as $field) {
				$this->assertArrayHasKey(
					$field,
					$properties,
					"projected field '{$field}' must exist on schema '{$collection['schema']}'"
				);
				$this->assertNotContains(
					$field,
					self::NC_UID_FIELDS,
					"projected field '{$field}' is a Nextcloud-uid identity field and must not leak (A4)"
				);
			}
		}//end foreach

		// The log-time create-action must not accept an NC-uid field either.
		foreach ($manifest['actions'] as $action) {
			foreach ($action['fields'] as $field) {
				$this->assertNotContains(
					$field,
					self::NC_UID_FIELDS,
					"create field '{$field}' is a Nextcloud-uid identity field and must not be submittable (A4)"
				);
			}
		}

	}//end testManifestReferencesOnlyRealNonLeakingProperties()

	/**
	 * Scenario: a client reads their own projects, and the phases and tasks of those projects through the project.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-follows-their-project/specs/portal-contribution/spec.md
	 */
	public function testClientReadsTheirProjectsAndFollowsThemThroughTheProject(): void {
		$subject = self::CONTRACTOR_SUBJECT;
		$subject['audience'] = 'client';
		$manifest = $this->provider->getContribution($subject);
		$subject['audience'] = 'customer';
		$this->assertSame($manifest, $this->provider->getContribution($subject), 'a household reads what an organisation reads');

		$this->assertIsArray($manifest);
		$this->assertSame(['changeAccessNote'], array_column($manifest['actions'], 'id'), 'a client only writes the access note');
		$this->assertSame(['accessNote'], $manifest['actions'][0]['fields']);
		$this->assertSame('update', $manifest['actions'][0]['type']);
		$this->assertSame('client', $manifest['actions'][0]['scopeField'], 'portaliq re-proves the installation is the client\'s');
		$collections = array_column($manifest['collections'], null, 'id');
		$this->assertSame(
			expected: ['clientProjects', 'clientPhases', 'clientAppointments', 'clientInstallations', 'clientAccess', 'clientVisits', 'clientMoney'],
			actual: array_keys(array: $collections)
		);
		$this->assertSame(['title', 'accessNote'], $collections['clientAccess']['fields']);
		$this->assertSame(['changeAccessNote'], $collections['clientAccess']['rowActions']);
		$this->assertSame('client', $collections['clientAccess']['scopeField']);

		$projects = $collections['clientProjects'];
		$this->assertSame('project', $projects['schema']);
		$this->assertSame('client', $projects['scopeField']);
		$this->assertSame('clientRef', $projects['scopeClaim']);
		$this->assertArrayNotHasKey('via', $projects);

		foreach (['clientPhases' => 'projectPhase', 'clientAppointments' => 'task', 'clientVisits' => 'task'] as $id => $schema) {
			$collection = $collections[$id];
			$this->assertSame($schema, $collection['schema']);
			$this->assertSame('project', $collection['scopeField']);
			$this->assertSame('clientRef', $collection['scopeClaim']);
			$this->assertSame(
				['register' => 'planninq', 'schema' => 'project', 'scopeField' => 'client', 'targetField' => 'id', 'match' => 'scopeField'],
				$collection['via'],
				"{$id} follows the client's own projects, one hop"
			);
		}

		$pageIds = array_column($manifest['pages'], 'id');
		foreach ($manifest['pages'] as $page) {
			foreach ($page['blocks'] as $block) {
				if (isset($block['collection']) === true) {
					$this->assertArrayHasKey($block['collection'], $collections, 'a page block names a collection of this manifest');
				}

				if (isset($block['page']) === true) {
					$this->assertContains($block['page'], $pageIds, 'a cta opens a page of this manifest');
				}
			}
		}

	}//end testClientReadsTheirProjectsAndFollowsThemThroughTheProject()

	/**
	 * The client's /mijn opens on their own overview: a greeting, the latest visits and the project.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-overview-on-the-portal/specs/portal-contribution/spec.md
	 */
	public function testClientOverviewIsTheHomePage(): void {
		$subject = self::CONTRACTOR_SUBJECT;
		$subject['audience'] = 'customer';
		$manifest = $this->provider->getContribution($subject);
		$this->assertIsArray($manifest);

		$home = array_values(array_filter($manifest['pages'], static fn (array $page): bool => ($page['home'] ?? false) === true));
		$this->assertCount(1, $home, 'exactly one home page, so its greeting heads /mijn');
		$overview = $home[0];
		$this->assertSame('clientOverview', $overview['id']);
		$this->assertFalse($overview['menu'], 'the menu already opens /mijn as Overzicht');

		$types = array_column($overview['blocks'], 'type');
		$this->assertSame('greeting', $types[0], 'the overview opens with the greeting');
		$this->assertArrayNotHasKey('action', $overview['blocks'][0], 'the portal places its own buttons beside a bare greeting');

		$visits = $overview['blocks'][1];
		$this->assertSame('clientAppointments', $visits['collection']);
		$this->assertSame(['field' => 'startDate', 'direction' => 'desc'], $visits['sort']);
		$this->assertSame(3, $visits['limit']);

		$collections = array_column($manifest['collections'], null, 'id');
		foreach (['clientProjects', 'clientPhases', 'clientAppointments', 'clientInstallations'] as $id) {
			$labels = $collections[$id]['fieldConfigs']['status']['valueLabels'];
			$enum   = $this->register['components']['schemas'][$collections[$id]['schema']]['properties']['status']['enum'];
			$this->assertEqualsCanonicalizing($enum, array_keys($labels), "{$id}: every status reads in words");
		}

		foreach ($overview['blocks'] as $block) {
			foreach (['dateField', 'subtitleField', 'statusField'] as $key) {
				if (isset($block[$key]) === true) {
					$this->assertContains($block[$key], $collections[$block['collection']]['fields'], "{$key} is a projected field");
				}
			}
		}

	}//end testClientOverviewIsTheHomePage()

	/**
	 * The project page reads as the board's steps: the project as a card, its phases and visits as dated rows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-overview-on-the-portal/specs/portal-contribution/spec.md
	 */
	public function testClientProjectPageReadsAsSteps(): void {
		$subject = self::CONTRACTOR_SUBJECT;
		$subject['audience'] = 'customer';
		$manifest    = $this->provider->getContribution($subject);
		$pages       = array_column($manifest['pages'], null, 'id');
		$collections = array_column($manifest['collections'], null, 'id');

		$displays = [];
		foreach ($pages['clientProjects']['blocks'] as $block) {
			if ($block['type'] === 'collection') {
				$displays[$block['collection']] = $block['display'];
				foreach (['dateField', 'subtitleField', 'statusField'] as $key) {
					if (isset($block[$key]) === true) {
						$this->assertContains($block[$key], $collections[$block['collection']]['fields'], "{$key} is a projected field");
					}
				}
			}
		}

		$this->assertSame(
			expected: ['clientProjects' => 'cards', 'clientPhases' => 'rows', 'clientVisits' => 'rows', 'clientAppointments' => 'rows', 'clientMoney' => 'rows'],
			actual: $displays
		);

	}//end testClientProjectPageReadsAsSteps()

	/**
	 * The project page ends with the money: each line's name, what the client
	 * reads beside it and a note under it, in the office's order (board
	 * zuidwaard/PtProject "Geld en subsidie"). The lines are read through the
	 * client's own projects and never carry the project's internal finance.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-sees-money-and-subsidy/specs/portal-contribution/spec.md
	 */
	public function testClientProjectPageShowsMoneyAndSubsidy(): void {
		$subject = self::CONTRACTOR_SUBJECT;
		$subject['audience'] = 'customer';
		$manifest    = $this->provider->getContribution($subject);
		$pages       = array_column($manifest['pages'], null, 'id');
		$collections = array_column($manifest['collections'], null, 'id');

		$money = $collections['clientMoney'];
		$this->assertSame(expected: 'clientMoneyLine', actual: $money['schema']);
		$this->assertSame(expected: 'project', actual: $money['scopeField']);
		$this->assertSame(expected: 'client', actual: $money['via']['scopeField'], message: 'read through the client\'s own projects');
		$this->assertFalse(condition: $money['listable'], message: 'no menu page of its own');
		$properties = array_keys($this->register['components']['schemas']['clientMoneyLine']['properties']);
		foreach ($money['fields'] as $field) {
			$this->assertContains(needle: $field, haystack: $properties);
		}

		$blocks = array_values(
			array: array_filter(
				array: $pages['clientProjects']['blocks'],
				callback: static fn (array $block): bool => ($block['collection'] ?? '') === 'clientMoney'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $blocks);
		$block = $blocks[0];
		$this->assertSame(expected: 'Money and subsidy', actual: $block['label']);
		$this->assertSame(expected: ['field' => 'order', 'direction' => 'asc'], actual: $block['sort']);
		$this->assertSame(expected: 'value', actual: $block['statusNoteField']);
		$this->assertSame(expected: 'note', actual: $block['subtitleField']);
		$this->assertTrue(condition: $block['hideWhenEmpty']);
		$last = $pages['clientProjects']['blocks'][array_key_last(array: $pages['clientProjects']['blocks'])];
		$this->assertSame(expected: 'clientMoney', actual: $last['collection'], message: 'the money closes the page, after the documents');

	}//end testClientProjectPageShowsMoneyAndSubsidy()

	/**
	 * The project page says who comes on the next visit: the technician and
	 * their crew by name (portaliq's `render: user` columns), the visits still
	 * to come only, and the note the planner wrote for the client.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-sees-who-comes/specs/portal-contribution/spec.md
	 */
	public function testClientProjectPageSaysWhoComes(): void {
		$subject = self::CONTRACTOR_SUBJECT;
		$subject['audience'] = 'customer';
		$manifest    = $this->provider->getContribution($subject);
		$pages       = array_column($manifest['pages'], null, 'id');
		$collections = array_column($manifest['collections'], null, 'id');

		$visits = $collections['clientVisits'];
		$this->assertSame('task', $visits['schema']);
		$this->assertSame(
			[['field' => 'assignedTo', 'render' => 'user'], ['field' => 'sharedWith', 'render' => 'user']],
			$visits['columns'],
			'the people who come answer with their names'
		);
		$this->assertFalse($visits['listable'], 'no page of its own: it is a part of the project page');

		$blocks = array_values(array_filter($pages['clientProjects']['blocks'], static fn (array $block): bool => ($block['collection'] ?? '') === 'clientVisits' && ($block['label'] ?? '') === 'Who is coming'));
		$this->assertCount(1, $blocks);
		$block = $blocks[0];
		$this->assertSame(1, $block['limit']);
		$this->assertSame(['field' => 'startDate', 'direction' => 'asc'], $block['sort']);
		$this->assertSame(['field' => 'status', 'in' => ['open', 'in_progress']], $block['rowsWhen']);
		$this->assertSame('assignedTo', $block['avatarField']);
		$this->assertSame('{assignedTo} is coming, with {sharedWith}', $block['titleTemplate']);
		$this->assertSame('clientNote', $block['subtitleField']);
		$this->assertTrue($block['hideWhenEmpty']);
		foreach (['assignedTo', 'sharedWith', 'clientNote', 'status', 'startDate'] as $field) {
			$this->assertContains($field, $visits['fields']);
		}

	}//end testClientProjectPageSaysWhoComes()

	/**
	 * The project page lists what the client can get ready for the next
	 * visit still to come: the visit's `clientPreparation` as a list under it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-sees-what-to-prepare/specs/portal-contribution/spec.md
	 */
	public function testClientProjectPageListsWhatToPrepare(): void {
		$subject = self::CONTRACTOR_SUBJECT;
		$subject['audience'] = 'customer';
		$manifest    = $this->provider->getContribution(subject: $subject);
		$pages       = array_column(array: $manifest['pages'], column_key: null, index_key: 'id');
		$collections = array_column(array: $manifest['collections'], column_key: null, index_key: 'id');

		$blocks = array_values(
			array: array_filter(
				array: $pages['clientProjects']['blocks'],
				callback: static fn (array $block): bool => ($block['label'] ?? '') === 'What you can prepare'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $blocks);
		$block = $blocks[0];
		$this->assertSame(expected: 'clientVisits', actual: $block['collection']);
		$this->assertSame(expected: 'rows', actual: $block['display']);
		$this->assertSame(expected: 'clientPreparation', actual: $block['listField']);
		$this->assertSame(expected: 1, actual: $block['limit']);
		$this->assertSame(expected: ['field' => 'startDate', 'direction' => 'asc'], actual: $block['sort']);
		$this->assertSame(expected: ['field' => 'status', 'in' => ['open', 'in_progress']], actual: $block['rowsWhen']);
		$this->assertTrue(condition: $block['hideWhenEmpty']);
		$this->assertContains(needle: 'clientPreparation', haystack: $collections['clientVisits']['fields']);

		$register    = json_decode(json: (string) file_get_contents(filename: __DIR__.'/../../../lib/Settings/planninq_register.json'), associative: true);
		$preparation = $register['components']['schemas']['task']['properties']['clientPreparation'];
		$this->assertSame(expected: 'array', actual: $preparation['type']);
		$this->assertSame(expected: 'string', actual: $preparation['items']['type']);

	}//end testClientProjectPageListsWhatToPrepare()

	/**
	 * The overview lists what was installed at the client's address, read on the client claim itself.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-sees-their-installations/specs/portal-contribution/spec.md
	 */
	public function testClientOverviewListsTheirInstallations(): void {
		$subject = self::CONTRACTOR_SUBJECT;
		$subject['audience'] = 'customer';
		$manifest    = $this->provider->getContribution($subject);
		$collections = array_column($manifest['collections'], null, 'id');

		$installations = $collections['clientInstallations'];
		$this->assertSame('installation', $installations['schema']);
		$this->assertSame('client', $installations['scopeField']);
		$this->assertSame('clientRef', $installations['scopeClaim']);
		$this->assertArrayNotHasKey('via', $installations, 'an installation names its client itself');

		$blocks = array_values(
			array_filter(
				$manifest['pages'][0]['blocks'],
				static fn (array $block): bool => ($block['collection'] ?? '') === 'clientInstallations'
			)
		);
		$this->assertCount(1, $blocks);
		$block = $blocks[0];
		$this->assertSame('rows', $block['display']);
		$this->assertSame('status', $block['statusField']);
		$this->assertSame('warning', $block['statusTones']['installing'], 'being installed reads as under way');
		$this->assertSame('success', $block['statusTones']['in_use']);

		$enum = $this->register['components']['schemas']['installation']['properties']['status']['enum'];
		$this->assertEqualsCanonicalizing($enum, array_keys($block['statusTones']));
		foreach (array_keys($block['subtitleTemplates']) as $status) {
			$this->assertContains($status, $enum);
		}

		foreach (array_merge([$block['subtitleTemplate']], array_values($block['subtitleTemplates'])) as $template) {
			preg_match_all('/\\{(\\w+)\\}/', $template, $parts);
			foreach ($parts[1] as $field) {
				$this->assertContains($field, $installations['fields'], "the sub line's {{$field}} is a projected field");
			}
		}

	}//end testClientOverviewListsTheirInstallations()

	/**
	 * Drift pin: the client's collections name real properties and keep staff, budget and board fields back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-follows-their-project/specs/portal-contribution/spec.md
	 */
	public function testClientManifestReferencesOnlyRealNonLeakingProperties(): void {
		$schemas = $this->register['components']['schemas'];
		$subject = self::CONTRACTOR_SUBJECT;
		$subject['audience'] = 'client';
		$manifest = $this->provider->getContribution($subject);
		$internal = [
			'budgetAmount',
			'budgetHours',
			'hourlyRate',
			'billingModel',
			'billable',
			'healthOverall',
			'column',
			'columnOrder',
			'estimatedDuration',
			'percentComplete',
			'zaakUuid',
			'caseReference',
			'calendarEventUid',
			'client',
		];

		foreach ($manifest['collections'] as $collection) {
			$properties = $schemas[$collection['schema']]['properties'];
			$this->assertArrayHasKey($collection['scopeField'], $properties);
			$this->assertArrayHasKey($collection['via']['scopeField'] ?? $collection['scopeField'], $schemas[$collection['via']['schema'] ?? $collection['schema']]['properties']);
			// A uid field may be projected only as a `render: user` column:
			// portaliq answers it as the person's name and never sends the uid.
			$names = array_column(array_filter(($collection['columns'] ?? []), static fn (array $column): bool => ($column['render'] ?? '') === 'user'), 'field');
			foreach ($collection['fields'] as $field) {
				$this->assertArrayHasKey($field, $properties, "projected field '{$field}' must exist on '{$collection['schema']}'");
				if (in_array($field, $names, true) === false) {
					$this->assertNotContains($field, self::NC_UID_FIELDS, "'{$field}' is a Nextcloud-uid field (A4)");
				}

				$this->assertNotContains($field, $internal, "'{$field}' stays with the office");
			}
		}

	}//end testClientManifestReferencesOnlyRealNonLeakingProperties()

	/**
	 * The register slug every portal collection reads from.
	 *
	 * @return string The OpenRegister register slug (post-rename `planninq`).
	 */
	private static function REGISTER_EXPECTATION(): string {
		return 'planninq';
	}//end REGISTER_EXPECTATION()

	/**
	 * Without a container, or with one that cannot answer, there is no lookup and no documents.
	 *
	 * @return void
	 */
	public function testLookupAndDocumentsNeedAWorkingContainer(): void {
		$this->assertNull((new PortalContributionProvider())->lookupByReference('portal', 'PQ-1', '1234AB', 'nl'));

		$broken = $this->createMock(ContainerInterface::class);
		$broken->method('get')->willThrowException(new RuntimeException('no such service'));
		$provider = new PortalContributionProvider(container: $broken);

		$this->assertNull($provider->lookupByReference('portal', 'PQ-1', '1234AB', 'nl'));
		$this->assertSame([], $provider->clientProjectDocuments('p-1'), 'no translator, no documents');
	}//end testLookupAndDocumentsNeedAWorkingContainer()

	/**
	 * The reference lookup is answered by ProjectReferenceLookup with the reference, postcode and locale.
	 *
	 * @return void
	 */
	public function testLookupByReferenceAsksTheLookup(): void {
		$lookup = $this->createMock(ProjectReferenceLookup::class);
		$lookup->expects($this->once())->method('answer')
			->with(['reference' => 'PQ-1', 'postcode' => '1234AB', 'locale' => 'en'])
			->willReturn(['title' => 'Warmtepomp']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ProjectReferenceLookup::class)->willReturn($lookup);

		$this->assertSame(
			['title' => 'Warmtepomp'],
			(new PortalContributionProvider(container: $container))->lookupByReference('portal', 'PQ-1', '1234AB', 'en')
		);
	}//end testLookupByReferenceAsksTheLookup()
}//end class
