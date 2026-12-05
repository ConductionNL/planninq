<?php

/**
 * Planninq Portal Contribution Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Planninq's contribution to the shared Portaliq external portal (hydra ADR-046 +
 * contribution contract v2.1). Portaliq — the ONE shared portal for people
 * WITHOUT Nextcloud accounts — discovers this class by convention FQCN
 * (`OCA\{Namespace}\Portal\PortalContributionProvider`) and duck-types it via
 * method_exists(), never instanceof. This class is therefore deliberately
 * PLAIN: no portaliq imports, no `implements` clause, no info.xml dependency,
 * no required constructor dependencies. Without portaliq installed it is inert and
 * Planninq behaves exactly as before.
 *
 * It declares — for the single `external-employee` (contractor) audience — the
 * OpenRegister collections a portal subject may read and the whitelisted
 * create-action they may perform. Scoping uses the UUID domain-ref properties
 * added by the portal-identity change (`task.contractorRef`,
 * `timeEntry.contractorRef`, `project.contractorRefs`) — NEVER the Nextcloud
 * user ids Planninq uses internally (`task.assignedTo`, `timeEntry.user`,
 * `project.members`), because external contractors have no Nextcloud account by
 * premise (ADR-046 amendment A4). Rows whose contractorRef is unset are
 * invisible to the portal (fail-closed); see
 * openspec/changes/portal-contribution/design.md.
 *
 * @category Portal
 * @package  OCA\Planninq\Portal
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

namespace OCA\Planninq\Portal;

use OCA\Planninq\Service\ProjectReferenceLookup;
use OCP\IL10N;
use OCP\L10N\IFactory;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Declares what an external portal subject may see and do in Planninq.
 *
 * The contribution is a declarative manifest (pure data — no I/O, no
 * callbacks). All subject identity (subjectRef, audience, organisation, trust)
 * is derived server-side by portaliq's auth edge and MUST never be trusted
 * from the client (ADR-005). Scoping uses UUID domain refs (the contractor
 * contact object UUID carried by `contractorRef`/`contractorRefs`) — never
 * Nextcloud user ids, because externals have no Nextcloud account by premise.
 *
 * Every read surface is field-projected: portaliq whitelist-projects rows after
 * per-row verification (identifiers always survive; a malformed `fields`
 * declaration degrades to identifiers-only). The `fields` lists here drop every
 * internal/estimate/private property — Nextcloud staff identity
 * (`assignedTo`/`user`/`owner`/`members`/`defaultAssignee`), effort estimates
 * and management metrics (`estimatedDuration`/`percentComplete`), kanban board
 * structure (`column`/`columnOrder`), government case linkage
 * (`zaakUuid`/`caseReference`) and integration ids (`calendarEventUid`). The
 * single create-action (log time) whitelists only the contractor-submittable
 * fields; `user` and `contractorRef` are server-authoritative. Rationale +
 * whitelist tables: openspec/changes/portal-contribution/design.md.
 *
 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
 */
class PortalContributionProvider {
	/**
	 * Constructor. The container is optional, so `new PortalContributionProvider()`
	 * stays plain data for every caller that only asks for the contribution.
	 *
	 * @param ContainerInterface|null $container For the reference lookup.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container=null,
	) {
	}//end __construct()

	/**
	 * The OpenRegister register slug every collection below lives in.
	 *
	 * Moved from `planix` to `planninq` together with the MigrateRegisterSlug
	 * repair step, which renames the register ROW. This literal only resolves
	 * because that step runs first: OpenRegister looks a register up by slug and
	 * by nothing else, so a renamed slug here without the row rename would find
	 * no register at all.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * The `external-employee` manifest, as externalEmployeeContribution() returns it.
	 *
	 * @var array<string, mixed>
	 */
	private const EXTERNAL_EMPLOYEE_MANIFEST = [
		'label' => 'Planninq',
		'collections' => [
			[
				'id' => 'contractorTasks',
				'register' => self::REGISTER,
				'schema' => 'task',
				'scopeField' => 'contractorRef',
				'scopeClaim' => 'contractorRef',
				'label' => 'My tasks',
				'listable' => true,
				'fields' => [
					'title',
					'description',
					'status',
					'priority',
					'project',
					'dueDate',
					'startDate',
					'completedAt',
					'labels',
				],
			],
			[
				'id' => 'contractorTimeEntries',
				'register' => self::REGISTER,
				'schema' => 'plannedTimeEntry',
				'scopeField' => 'contractorRef',
				'scopeClaim' => 'contractorRef',
				'label' => 'My time entries',
				'listable' => true,
				'fields' => [
					'task',
					'date',
					'duration',
					'description',
				],
			],
			[
				'id' => 'contractorProjects',
				'register' => self::REGISTER,
				'schema' => 'project',
				'scopeField' => 'contractorRefs',
				'scopeClaim' => 'contractorRef',
				'label' => 'My projects',
				'listable' => true,
				'fields' => [
					'title',
					'description',
					'status',
					'color',
					'icon',
					'labels',
				],
			],
		],
		'actions' => [
			[
				'id' => 'logTime',
				'type' => 'create',
				'label' => 'Log time',
				'register' => self::REGISTER,
				'schema' => 'plannedTimeEntry',
				'fields' => [
					'task',
					'date',
					'duration',
					'description',
				],
			],
		],
		'notifications' => [],
	];

	/**
	 * The client claim every `client` read scopes on.
	 *
	 * Planninq's own claim (`claims.planninq.clientRef` on the portal account),
	 * holding the uuid of the pipelinq client a project names in `client`. Its
	 * own namespace, so a household that only follows its installation is not
	 * also given the organisation pages another app serves on a client id.
	 *
	 * @var string
	 */
	private const CLIENT_CLAIM = 'clientRef';

	/**
	 * The one-hop join from a project's rows to the client's projects.
	 *
	 * A phase or a task names its project, not its client: portaliq first finds
	 * the client's own projects (`project.client` equals the claim) and then
	 * keeps the rows whose `project` is one of them (reverse join, `match:
	 * scopeField`). An empty project set yields no rows.
	 *
	 * @var array<string, string>
	 */
	private const VIA_CLIENT_PROJECTS = [
		'register' => self::REGISTER,
		'schema' => 'project',
		'scopeField' => 'client',
		'targetField' => 'id',
		'match' => 'scopeField',
	];

	/**
	 * An installation's sub line while it is planned or being installed
	 * (portaliq's rows `subtitleTemplate`; a part whose fields are empty is left out).
	 *
	 * @var string
	 */
	private const INSTALLATION_LINE_NEW = '{address} · in use from {inServiceFrom} · warranty {warrantyYears} years';

	/**
	 * An installation's sub line once it is in use: when it was placed and its note.
	 *
	 * @var string
	 */
	private const INSTALLATION_LINE_IN_USE = '{address} · placed {installedOn} · {note}';

	/**
	 * The page group the client's project pages sit in.
	 *
	 * @var string
	 */
	public const GROUP_CLIENT = 'My project';

	/**
	 * The `client` manifest, as clientContribution() returns it.
	 *
	 * @var array<string, mixed>
	 */
	private const CLIENT_MANIFEST = [
		'label' => self::GROUP_CLIENT,
		'pages' => [
			[
				'id' => 'clientOverview',
				'label' => 'Overview',
				'group' => self::GROUP_CLIENT,
				'icon' => 'ViewDashboardOutline',
				'home' => true,
				'menu' => false,
				'blocks' => [
					['type' => 'greeting'],
					[
						'type' => 'collection',
						'collection' => 'clientAppointments',
						'label' => 'Your appointments',
						'limit' => 3,
						'sort' => [
							'field' => 'startDate',
							'direction' => 'desc',
						],
						'display' => 'rows',
						'dateField' => 'startDate',
						'titleFields' => ['title'],
						'subtitleField' => 'description',
						'statusField' => 'status',
						'statusTones' => [
							'open' => 'neutral',
							'in_progress' => 'warning',
							'done' => 'success',
						],
						'hideWhenEmpty' => true,
					],
					[
						'type' => 'collection',
						'collection' => 'clientProjects',
						'label' => 'My project',
						'limit' => 1,
						'display' => 'cards',
						'titleFields' => ['title'],
						'subtitleFields' => ['description'],
						'statusField' => 'status',
						'statusTones' => [
							'active' => 'warning',
							'completed' => 'success',
						],
					],
					[
						'type' => 'cta',
						'page' => 'clientProjects',
						'label' => 'Everything about your project',
					],
					// The newest messages of every inbox (portaliq's `inbox`
					// block), so the overview shows what the client was sent.
					[
						'type' => 'inbox',
						'label' => 'Messages',
						'limit' => 3,
					],
					// What the company installed at the client's address and
					// looks after (board zuidwaard/PtOverview, 'Je installaties').
					[
						'type' => 'collection',
						'collection' => 'clientInstallations',
						'label' => 'Your installations',
						'display' => 'rows',
						'titleFields' => ['title'],
						'statusField' => 'status',
						'statusTones' => [
							'planned' => 'neutral',
							'installing' => 'warning',
							'in_use' => 'success',
							'out_of_use' => 'neutral',
						],
						'subtitleTemplate' => self::INSTALLATION_LINE_NEW,
						'subtitleTemplates' => [
							'in_use' => self::INSTALLATION_LINE_IN_USE,
							'out_of_use' => self::INSTALLATION_LINE_IN_USE,
						],
						'hideWhenEmpty' => true,
					],
				],
			],
			// The client's installations on the portal's details page ('Mijn
			// gegevens', board zuidwaard/PtAccount 'Je adres en installaties'):
			// out of the menu, its blocks join that page (detailsSection).
			[
				'id' => 'clientAddress',
				'label' => 'Your installations',
				'group' => self::GROUP_CLIENT,
				'menu' => false,
				'detailsSection' => true,
				'blocks' => [
					[
						'type' => 'collection',
						'collection' => 'clientInstallations',
						'label' => 'Your installations',
						'display' => 'rows',
						'titleFields' => ['title'],
						'statusField' => 'status',
						'statusTones' => [
							'planned' => 'neutral',
							'installing' => 'warning',
							'in_use' => 'success',
							'out_of_use' => 'neutral',
						],
						'subtitleTemplate' => self::INSTALLATION_LINE_NEW,
						'subtitleTemplates' => [
							'in_use' => self::INSTALLATION_LINE_IN_USE,
							'out_of_use' => self::INSTALLATION_LINE_IN_USE,
						],
						'headLink' => [
							'label' => 'My project',
							'page' => 'clientProjects',
						],
						'hideWhenEmpty' => true,
					],
					// How the technician gets in at each installation, which
					// the client changes here (board zuidwaard/PtAccount
					// 'Toegang voor de monteur').
					[
						'type' => 'collection',
						'collection' => 'clientAccess',
						'label' => 'Access for the technician',
						'display' => 'rows',
						'titleFields' => ['title'],
						'subtitleFields' => ['accessNote'],
						'hideWhenEmpty' => true,
					],
				],
			],
			[
				'id' => 'clientProjects',
				'label' => 'My project',
				'group' => self::GROUP_CLIENT,
				'icon' => 'HomeOutline',
				'blocks' => [
					[
						'type' => 'collection',
						'collection' => 'clientProjects',
						'display' => 'cards',
						'titleFields' => ['title'],
						'subtitleFields' => ['description'],
						'statusField' => 'status',
						'statusTones' => [
							'active' => 'warning',
							'completed' => 'success',
						],
					],
					['type' => 'detail', 'collection' => 'clientProjects'],
					[
						'type' => 'collection',
						'collection' => 'clientPhases',
						'label' => 'What happens next',
						'display' => 'rows',
						'dateField' => 'startDate',
						'titleFields' => ['title'],
						'statusField' => 'status',
						'statusTones' => [
							'open' => 'neutral',
							'in_progress' => 'warning',
							'completed' => 'success',
						],
					],
					// What the client can get ready for the next visit (board
					// zuidwaard/PtProject: "Vandaag 14.00 uur: wat je kunt
					// voorbereiden"), as a list under the visit.
					[
						'type' => 'collection',
						'collection' => 'clientVisits',
						'label' => 'What you can prepare',
						'display' => 'rows',
						'limit' => 1,
						'sort' => [
							'field' => 'startDate',
							'direction' => 'asc',
						],
						'rowsWhen' => [
							'field' => 'status',
							'in' => ['open', 'in_progress'],
						],
						'dateField' => 'startDate',
						'titleFields' => ['title'],
						'listField' => 'clientPreparation',
						'hideWhenEmpty' => true,
					],
					// Who comes on the next visit, and how they announce
					// themselves (board zuidwaard/PtProject: "Kees Rozendaal
					// komt, met Niek en Youssef").
					[
						'type' => 'collection',
						'collection' => 'clientVisits',
						'label' => 'Who is coming',
						'display' => 'rows',
						'limit' => 1,
						'sort' => [
							'field' => 'startDate',
							'direction' => 'asc',
						],
						'rowsWhen' => [
							'field' => 'status',
							'in' => ['open', 'in_progress'],
						],
						'avatarField' => 'assignedTo',
						'titleTemplate' => '{assignedTo} is coming, with {sharedWith}',
						'titleFields' => ['assignedTo'],
						'subtitleField' => 'clientNote',
						'hideWhenEmpty' => true,
					],
					[
						'type' => 'collection',
						'collection' => 'clientAppointments',
						'label' => 'Your appointments',
						'display' => 'rows',
						'dateField' => 'startDate',
						'titleFields' => ['title'],
						'subtitleField' => 'description',
						'statusField' => 'status',
						'statusTones' => [
							'open' => 'neutral',
							'in_progress' => 'warning',
							'done' => 'success',
						],
						'hideWhenEmpty' => true,
					],
					// The papers of the project: quote, mandate, drawings,
					// manuals (board zuidwaard/PtProject "Documenten").
					[
						'type' => 'documents',
						'collection' => 'clientProjects',
						// One group per project the client has: this page is
						// no record page, and portaliq keeps a documents block
						// off any other page unless it is per record.
						'eachRecord' => true,
						'label' => 'Documents',
						'emptyLabel' => 'There are no documents on your project yet.',
					],
					// What the project costs, what is paid and what is still to
					// come, and the subsidy (board zuidwaard/PtProject "Geld en
					// subsidie"): the line's name left, what the client reads
					// right, a note under it.
					[
						'type' => 'collection',
						'collection' => 'clientMoney',
						'label' => 'Money and subsidy',
						// The board's "Facturen" beside the heading: the
						// client's invoices, a page of the invoicing app.
						'headLink' => [
							'label' => 'Invoices',
							'app' => 'shillinq',
							'page' => 'salesInvoices',
						],
						'display' => 'rows',
						'sort' => [
							'field' => 'order',
							'direction' => 'asc',
						],
						'titleFields' => ['title'],
						'subtitleField' => 'note',
						'statusNoteField' => 'value',
						// The board's info callout under the lines ("De
						// subsidie wordt op jouw rekening gestort ...").
						'calloutField' => 'callout',
						'hideWhenEmpty' => true,
					],
				],
			],
			[
				'id' => 'clientAppointments',
				'label' => 'My appointments',
				'group' => self::GROUP_CLIENT,
				'icon' => 'Calendar',
				'blocks' => [
					['type' => 'collection', 'collection' => 'clientAppointments'],
					['type' => 'detail', 'collection' => 'clientAppointments'],
				],
			],
		],
		'collections' => [
			[
				'id' => 'clientProjects',
				'register' => self::REGISTER,
				'schema' => 'project',
				'scopeField' => 'client',
				'scopeClaim' => self::CLIENT_CLAIM,
				'label' => 'My project',
				'listable' => true,
				'fields' => [
					'title',
					'description',
					'status',
					'startDate',
					'endDate',
				],
				'defaultSort' => [
					'field' => 'startDate',
					'direction' => 'desc',
				],
				'fieldConfigs' => [
					'status' => [
						'valueLabels' => [
							'requested' => 'Requested',
							'active' => 'Under way',
							'completed' => 'Handed over',
							'cancelled' => 'No longer going ahead',
							'archived' => 'Wrapped up',
							'rejected' => 'Rejected',
						],
					],
				],
				// The papers the project's clientDocuments list names
				// (clientProjectDocuments()).
				'documents' => [
					'provider' => 'clientProjectDocuments',
					'label' => 'Documents',
				],
			],
			[
				'id' => 'clientPhases',
				'register' => self::REGISTER,
				'schema' => 'projectPhase',
				'scopeField' => 'project',
				'scopeClaim' => self::CLIENT_CLAIM,
				'via' => self::VIA_CLIENT_PROJECTS,
				'label' => 'Steps',
				'listable' => true,
				'fields' => [
					'title',
					'project',
					'status',
					'order',
					'startDate',
					'endDate',
				],
				'defaultSort' => [
					'field' => 'order',
					'direction' => 'asc',
				],
				'fieldConfigs' => [
					'status' => [
						'valueLabels' => [
							'open' => 'Still to do',
							'in_progress' => 'Happening now',
							'completed' => 'Finished',
							'cancelled' => 'No longer going ahead',
						],
					],
				],
			],
			[
				'id' => 'clientAppointments',
				'register' => self::REGISTER,
				'schema' => 'task',
				'scopeField' => 'project',
				'scopeClaim' => self::CLIENT_CLAIM,
				'via' => self::VIA_CLIENT_PROJECTS,
				'label' => 'My appointments',
				'listable' => true,
				'fields' => [
					'title',
					'description',
					'status',
					'project',
					'phase',
					'startDate',
					'dueDate',
					'completedAt',
				],
				'defaultSort' => [
					'field' => 'startDate',
					'direction' => 'asc',
				],
				'fieldConfigs' => [
					'status' => [
						'valueLabels' => [
							'open' => 'Planned',
							'in_progress' => 'Busy',
							'blocked' => 'On hold',
							'done' => 'Taken care of',
							'cancelled' => 'No longer going ahead',
						],
					],
				],
			],
			[
				'id' => 'clientInstallations',
				'register' => self::REGISTER,
				'schema' => 'installation',
				'scopeField' => 'client',
				'scopeClaim' => self::CLIENT_CLAIM,
				'label' => 'Your installations',
				'listable' => true,
				'fields' => [
					'title',
					'address',
					'status',
					'installedOn',
					'inServiceFrom',
					'warrantyYears',
					'note',
				],
				'defaultSort' => [
					'field' => 'installedOn',
					'direction' => 'desc',
				],
				'fieldConfigs' => [
					'status' => [
						'valueLabels' => [
							'planned' => 'Planned',
							'installing' => 'Being installed',
							'in_use' => 'In use',
							'out_of_use' => 'Out of use',
						],
					],
				],
			],
			// The same installations as the way in: only the name and the
			// access note, which the client may change (changeAccessNote).
			[
				'id' => 'clientAccess',
				'register' => self::REGISTER,
				'schema' => 'installation',
				'scopeField' => 'client',
				'scopeClaim' => self::CLIENT_CLAIM,
				'label' => 'Access for the technician',
				'intro' => 'Tell the technician how to get in, so they do not have to call to find the way.',
				'listable' => false,
				'fields' => [
					'title',
					'accessNote',
				],
				'defaultSort' => [
					'field' => 'installedOn',
					'direction' => 'desc',
				],
				'rowActions' => ['changeAccessNote'],
			],
			// The same appointments as the people who come: the technician
			// and their crew answer with their names, never their account ids
			// (portaliq's `render: user` columns).
			[
				'id' => 'clientVisits',
				'register' => self::REGISTER,
				'schema' => 'task',
				'scopeField' => 'project',
				'scopeClaim' => self::CLIENT_CLAIM,
				'via' => self::VIA_CLIENT_PROJECTS,
				'label' => 'Who is coming',
				'listable' => false,
				'fields' => [
					'title',
					'status',
					'startDate',
					'assignedTo',
					'sharedWith',
					'clientNote',
					'clientPreparation',
				],
				'columns' => [
					['field' => 'assignedTo', 'render' => 'user'],
					['field' => 'sharedWith', 'render' => 'user'],
				],
				'defaultSort' => [
					'field' => 'startDate',
					'direction' => 'asc',
				],
			],
			// The money lines the office wrote for the client on their
			// project: amounts as the client reads them, never the project's
			// own budget or costs (financeLine stays internal).
			[
				'id' => 'clientMoney',
				'register' => self::REGISTER,
				'schema' => 'clientMoneyLine',
				'scopeField' => 'project',
				'scopeClaim' => self::CLIENT_CLAIM,
				'via' => self::VIA_CLIENT_PROJECTS,
				'label' => 'Money and subsidy',
				'listable' => false,
				'fields' => [
					'title',
					'value',
					'note',
					'callout',
					'order',
					'project',
				],
				'defaultSort' => [
					'field' => 'order',
					'direction' => 'asc',
				],
			],
		],
		'actions' => [
			// The client writes only the access note of their own
			// installation; the scope field is re-stamped by portaliq.
			[
				'id' => 'changeAccessNote',
				'type' => 'update',
				'register' => self::REGISTER,
				'schema' => 'installation',
				'label' => 'Change',
				'fields' => ['accessNote'],
				'fieldConfigs' => [
					'accessNote' => [
						'label' => 'Access for the technician',
						'size' => 'large',
					],
				],
			],
		],
		'notifications' => [],
	];

	/**
	 * The audiences this provider contributes to (contract v2, preferred).
	 *
	 * The registry probes for this method first. Planninq serves external
	 * contractors (`external-employee`) and the clients its projects are for:
	 * an organisation (`client`) or a household (`customer`), both found
	 * through `project.client`, the pipelinq client a project is done for.
	 *
	 * @return array<int, string> The audience identifiers.
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function getAudiences(): array {
		return ['external-employee', 'client', 'customer'];
	}//end getAudiences()

	/**
	 * The primary audience this provider contributes to (contract v1 fallback).
	 *
	 * Kept alongside getAudiences() so the provider also works against a v1
	 * registry that predates multi-audience support.
	 *
	 * @return string The primary audience identifier.
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function getAudience(): string {
		return 'external-employee';
	}//end getAudience()

	/**
	 * Build the declarative portal manifest for one resolved subject.
	 *
	 * The subject array is server-derived by portaliq (subjectRef UUID,
	 * audience, organisation, trust level low|substantial|high). Returns null
	 * for any audience Planninq does not serve (fail-closed; the registry already
	 * filters by audience, but a provider must not rely on that). No `minTrust`
	 * threshold is declared, so every collection defaults to low trust — a
	 * contractor bearing a resolved `contractorRef` claim is sufficient.
	 *
	 * @param array<string, mixed> $subject The resolved portal subject.
	 *
	 * @return array<string, mixed>|null The manifest, or null when not contributing.
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function getContribution(array $subject): ?array {
		$audience = ($subject['audience'] ?? '');

		if ($audience === 'external-employee') {
			return $this->externalEmployeeContribution();
		}

		if ($audience === 'client' || $audience === 'customer') {
			return $this->clientContribution();
		}

		return null;
	}//end getContribution()

	/**
	 * Manifest for the `external-employee` audience (external contractor).
	 *
	 * Read surfaces are contractor-scoped: the subject's `contractorRef` claim
	 * (the contractor contact object UUID) matches `task.contractorRef`,
	 * `timeEntry.contractorRef` and — for the project list — is contained in
	 * `project.contractorRefs`. All three collections ship field-projected so
	 * the internal Nextcloud-uid assignment fields, effort estimates, kanban
	 * board structure, government case linkage and integration ids never reach
	 * the contractor. The single create-action lets a contractor log time
	 * against a task with a strict field whitelist; the logging `user` and the
	 * `contractorRef` scope key are set server-side, and any future
	 * approval/billing fields stay back-office-only.
	 *
	 * @return array<string, mixed> The external-employee manifest.
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	private function externalEmployeeContribution(): array {
		return self::EXTERNAL_EMPLOYEE_MANIFEST;
	}//end externalEmployeeContribution()

	/**
	 * Manifest for the `client` and `customer` audiences (the client a project is done for).
	 *
	 * Read-only. The client's projects are those whose `client` equals the
	 * account's `clientRef` claim; their phases and tasks follow through the
	 * project (one-hop reverse join). An account without the claim reads
	 * nothing (fail-closed). Every collection is field-projected: the staff
	 * identity, board structure, budget, billing, health and case fields never
	 * reach the client. A task shows as an appointment: what happens, when, and
	 * whether it is done.
	 *
	 * The words are written in English and read in the reader's language:
	 * portaliq forces the portal's language for this call, and planninq's own
	 * catalogue translates them (PortalManifestWords). Without a container
	 * the manifest stays in English.
	 *
	 * @return array<string, mixed> The client manifest.
	 *
	 * @spec openspec/changes/client-follows-their-project/specs/portal-contribution/spec.md
	 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
	 */
	private function clientContribution(): array {
		$l10n = $this->translator();
		if ($l10n === null) {
			return self::CLIENT_MANIFEST;
		}

		return (new PortalManifestWords(l10n: $l10n))->translate(manifest: self::CLIENT_MANIFEST);
	}//end clientContribution()

	/**
	 * Planninq's translator in the language of this request, or null without one.
	 *
	 * Resolved per call, never in the constructor: the language portaliq
	 * forces holds only for the duration of the provider call.
	 *
	 * @return IL10N|null The translator.
	 *
	 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
	 */
	private function translator(): ?IL10N {
		if ($this->container === null) {
			return null;
		}

		try {
			return $this->container->get(IFactory::class)->get('planninq');
		} catch (Throwable) {
			return null;
		}
	}//end translator()

	/**
	 * The documents a client may open on their project (portaliq's documents
	 * provider for collection `clientProjects`). Portaliq has proven
	 * the project is the subject's before it asks.
	 *
	 * @param string $projectId The project's uuid.
	 *
	 * @return array<int, array<string, mixed>> The entries, none without a container.
	 *
	 * @spec openspec/changes/client-sees-project-documents/tasks.md#task-1
	 */
	public function clientProjectDocuments(string $projectId): array {
		$l10n = $this->translator();
		if ($this->container === null || $l10n === null) {
			return [];
		}

		return (new ClientProjectDocuments(container: $this->container, l10n: $l10n))->forProject(projectId: $projectId);
	}//end clientProjectDocuments()

	/**
	 * What a client sees of their project without signing in: the number they
	 * know it by and the postcode of their address must belong together
	 * (portaliq's reference lookup). Null for anything else.
	 *
	 * @param string $portal    The portal slug (unused: one answer for every portal).
	 * @param string $reference The reference, upper case.
	 * @param string $postcode  The postcode as `1234AB`.
	 * @param string $locale    `nl` or `en`.
	 *
	 * @return array<string, mixed>|null `{title, facts, sections}`.
	 *
	 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) -- the contract passes the portal.
	 */
	public function lookupByReference(string $portal, string $reference, string $postcode, string $locale): ?array {
		if ($this->container === null) {
			return null;
		}

		try {
			$lookup = $this->container->get(ProjectReferenceLookup::class);
		} catch (Throwable) {
			return null;
		}

		return $lookup->answer(reference: $reference, postcode: $postcode, locale: $locale);
	}//end lookupByReference()
}//end class
