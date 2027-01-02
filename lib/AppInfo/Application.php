<?php

/**
 * Planninq Application
 *
 * Main application class for the Planninq Nextcloud app.
 *
 * @category AppInfo
 * @package  OCA\Planninq\AppInfo
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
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

namespace OCA\Planninq\AppInfo;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Planninq\Event\TimetableSessionsQueryEvent;
use OCA\Planninq\Event\TimetableUpsertRequestedEvent;
use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Listener\ProjectPrincipalCleanupListener;
use OCA\Planninq\Listener\SetupStatusStateListener;
use OCA\Planninq\Listener\RegisterProjectsLeafListener;
use OCA\Planninq\Listener\ProjectActivityListener;
use OCA\Planninq\Listener\TaskActivityListener;
use OCA\Planninq\Listener\TimetableSessionsQueryListener;
use OCA\Planninq\Listener\TimetableUpsertRequestedListener;
use OCA\Planninq\Middleware\ApiContractMiddleware;
use OCA\Planninq\Middleware\ParameterRangeMiddleware;
use OCA\Planninq\Notification\Notifier;
use OCA\Planninq\Service\CurrentUserGroupsState;
use OCA\Planninq\Service\MailIntake\ImapConnector;
use OCA\Planninq\Service\MailIntake\MailboxConnector;
use OCA\Planninq\Timetabling\LocalSearchSolver;
use OCA\Planninq\Timetabling\TimetableSolver;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;
use Psr\Container\ContainerInterface;

/**
 * Main application class for the Planninq Nextcloud app.
 *
 * @spec openspec/specs/app-metadata/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) This IS the composition
 * root: its job is to name every class the app wires together, so the count
 * measures the size of the app rather than a design fault. The wiring is
 * already split into per-concern register* methods one layer down.
 */
class Application extends App implements IBootstrap {
	public const APP_ID = AppIdentity::APP_ID;

	/**
	 * Constructor for the Application class.
	 *
	 * @return void
	 */
	public function __construct() {
		parent::__construct(appName: self::APP_ID);
	}//end __construct()

	/**
	 * Register event listeners and services.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OpenRegisterAutoloader::register()
	 * is static because it runs at the composition root, before any container
	 * exists to resolve an instance from — the same reason it cannot be
	 * injected here.
	 *
	 * @spec openspec/specs/app-shell-and-data-store/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerMiddlewares(context: $context);
		// LOAD-ORDER HAZARD: an app's register() runs before the PSR-4 prefix of
		// every alphabetically-LATER app exists, so the class_exists() probes
		// below answer TRUE today only because `planninq` sorts after
		// `openregister` — a property of the NAME, not of this app. See
		// OpenRegisterAutoloader for the full reasoning; it never throws, and a
		// false return means the degraded path below is the correct one.
		OpenRegisterAutoloader::register();

		// AppHost adoption (ADR-040): alias the mechanical plumbing classes
		// (dashboard SPA serving, observability controllers, admin settings
		// panel, settings section, deep-link listener) to OpenRegister's
		// shared generic engine. The factory closures reference OR classes by
		// string, so a disabled/absent OpenRegister never fatals NC bootstrap —
		// the closure only runs when the leaf DI container resolves the service
		// (i.e. when a route is dispatched), surfacing as a degraded 5xx.
		//
		// The domain controllers/services (SettingsController + SettingsService
		// with per-user due-reminder logic, Repair\InitializeSettings register
		// import, the kanban Project/Dependency/Label controllers) are kept.
		$this->registerAppHost(context: $context);

		// The timetable generator's engine (timetabling-generator design decision 1, DECISIONS row 21):
		// the PHP local search now; a CP-SAT sidecar can be bound here per instance later.
		$context->registerServiceAlias(TimetableSolver::class, LocalSearchSolver::class);

		// The intake mailbox's IMAP client (tasks-create-by-email task 2.1).
		$context->registerServiceAlias(MailboxConnector::class, ImapConnector::class);
		(new ContractRegistrar())->register(context: $context);

		// The caller's group ids for the browser's role helper (projects-members-and-roles task 4.1).
		$context->registerInitialStateProvider(CurrentUserGroupsState::class);

		// Publish the projects leaf on OpenRegister's integration registry, so
		// sibling apps render planninq's projects instead of querying for them.
		$this->registerProjectsLeaf(context: $context);

		// The school timetable doors (ADR-041, school-timetable-target): the
		// integriq rostering adapter delivers a batch, learniq reads sessions.
		// Both events are planninq's own classes, so no load-order hazard.
		$context->registerEventListener(event: TimetableUpsertRequestedEvent::class, listener: TimetableUpsertRequestedListener::class);
		$context->registerEventListener(event: TimetableSessionsQueryEvent::class, listener: TimetableSessionsQueryListener::class);

		// Planninq's own notifications: a project export that is ready or failed (project-data-export task 3.1).
		$context->registerNotifierService(Notifier::class);

		// A deleted account or group leaves every project (projects-members-and-roles task 5.3).
		// Both are OCP events, so no load-order hazard.
		$context->registerEventListener(event: UserDeletedEvent::class, listener: ProjectPrincipalCleanupListener::class);
		// Speed: an administrator's SPA page carries the setup status the shell reads (nextcloud-vue useSetupStatus).
		$context->registerEventListener(event: BeforeTemplateRenderedEvent::class, listener: SetupStatusStateListener::class);
		$context->registerEventListener(event: GroupDeletedEvent::class, listener: ProjectPrincipalCleanupListener::class);

		// NOTE: the task-lifecycle Activity listener is subscribed from boot(),
		// not here — see registerFilteredObjectListener().
		//
		// NOTE: the Activity Provider + Filter are registered declaratively via
		// the <activity> block in appinfo/info.xml — IRegistrationContext has no
		// activity-registration methods in this Nextcloud version.
	}//end register()

	/**
	 * Register the API contract and parameter range middlewares.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-shell-and-data-store/spec.md
	 */
	private function registerMiddlewares(IRegistrationContext $context): void {
		// The API contract (version header, deprecation of unversioned paths,
		// problem details). Registered first: Nextcloud runs afterController in
		// reverse order, so it sees the final response of every other middleware.
		$context->registerMiddleware(class: ApiContractMiddleware::class);

		// Nextcloud range-checks every int parameter named `limit` (1..500) before
		// the controller runs; out of range is a 400, not a bare 500 page.
		$context->registerMiddleware(ParameterRangeMiddleware::class);

	}//end registerMiddlewares()

	/**
	 * Register an object-lifecycle listener that declares its interest up front.
	 *
	 * OpenRegister's `ObjectEventSubscription` records the register/schema slugs
	 * a listener reacts to and routes dispatches through a single shared proxy,
	 * so an uninterested listener is neither constructed nor invoked. When
	 * OpenRegister is absent — planninq carries no hard dependency on it — this
	 * degrades to the plain global registration it replaced, which is exactly
	 * the behaviour every listener had before.
	 *
	 * MUST be called from boot(), never from register(). Nextcloud enables each
	 * app's own autoloader immediately before calling that app's register(), so
	 * during register() OpenRegister's classes are only autoloadable to apps
	 * that happen to be registered after it — the class_exists() guard below
	 * would then resolve differently purely by app load order and silently fall
	 * back to an unfiltered registration. boot() runs only after every app's
	 * register() has completed, so the guard is order-independent there.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param array{event:string,listener:string,schemas:array<int,string>} $binding OpenRegister event class name, listener class name, schema slugs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-collaboration/spec.md
	 */
	private function registerFilteredObjectListener(IEventDispatcher $dispatcher, array $binding): void {
		['event' => $event, 'listener' => $listener, 'schemas' => $schemas] = $binding;

		$subscription = '\\OCA\\OpenRegister\\Event\\ObjectEventSubscription';
		if (class_exists($subscription) === true) {
			$subscription::subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: $listener,
				registers: [self::APP_ID],
				schemas: $schemas
			);
			return;
		}

		$this->warnUnfiltered(event: $event, listener: $listener);

		$dispatcher->addServiceListener($event, $listener);
	}//end registerFilteredObjectListener()

	/**
	 * Say that a listener fell back to an unfiltered registration.
	 *
	 * Loud on purpose. The fallback is correct but UNFILTERED, and while it was
	 * silent it was indistinguishable from a working narrowing.
	 *
	 * @param string $event    OpenRegister event class name.
	 * @param string $listener Listener class name.
	 *
	 * @return void
	 */
	private function warnUnfiltered(string $event, string $listener): void {
		\OCP\Server::get(\Psr\Log\LoggerInterface::class)->warning(
			'OpenRegister ObjectEventSubscription unavailable: ' . $listener
			. ' fell back to an UNFILTERED registration for ' . $event
			. ' and will be invoked on every object write instance-wide.',
			['app' => self::APP_ID]
		);
	}//end warnUnfiltered()

	/**
	 * Subscribe a table of listener groups: per group, for each event in turn,
	 * every listener of the group in table order, filtered to the planninq
	 * register and the listener's schemas.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 * @param array<int,array{0:array<int,string>,1:array<string,array<int,string>>}> $groups The listener groups.
	 *
	 * @return void
	 *
	 * @spec exclude Shared registration loop; each listener group's spec is named at the method that passes it.
	 */
	private function registerListenerGroups(IEventDispatcher $dispatcher, array $groups): void {
		foreach ($groups as [$events, $listeners]) {
			foreach ($events as $event) {
				foreach ($listeners as $listener => $schemas) {
					$this->registerFilteredObjectListener(
						dispatcher: $dispatcher,
						binding: [
							'event'    => 'OCA\\OpenRegister\\Event\\' . $event,
							'listener' => 'OCA\\Planninq\\Listener\\' . $listener,
							'schemas'  => $schemas,
						]
					);
				}
			}
		}
	}//end registerListenerGroups()

	/**
	 * OpenRegister's leaf-provider collect-event name (ADR-066).
	 *
	 * @var string
	 */
	private const OR_LEAF_REGISTRATION_EVENT = 'OCA\\OpenRegister\\Event\\RegisterLeafProvidersEvent';

	/**
	 * Leaf DI service id for the AppHost health controller.
	 *
	 * @var string
	 */
	private const LEAF_HEALTH_CONTROLLER = 'OCA\\Planninq\\Controller\\HealthController';

	/**
	 * Leaf DI service id for the AppHost metrics controller.
	 *
	 * @var string
	 */
	private const LEAF_METRICS_CONTROLLER = 'OCA\\Planninq\\Controller\\MetricsController';

	/**
	 * Wire the AppHost generic engine for the mechanical plumbing classes.
	 *
	 * AppHostRegistration explains the aliasing; the observability controllers
	 * are wired here, in between, in the original order.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerAppHost(IRegistrationContext $context): void {
		$registration = new AppHostRegistration();
		$registration->registerUi(context: $context);
		$this->registerAppHostObservability(context: $context);
		$registration->registerSettings(context: $context);
		$registration->registerDeepLinks(context: $context);
		$registration->registerStore(context: $context);
	}//end registerAppHost()

	/**
	 * Alias the observability health + metrics controllers.
	 *
	 * Driven by the `observability` block in src/manifest.json. URLs unchanged.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerAppHostObservability(IRegistrationContext $context): void {
		$appId = self::APP_ID;

		// Health (public).
		$context->registerService(
			self::LEAF_HEALTH_CONTROLLER,
			static function (ContainerInterface $c) use ($appId) {
				$class = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericHealthController';
				return new $class(
					appName: $appId,
					request: $c->get('OCP\\IRequest'),
					manifestLoader: $c->get('OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader'),
					executor: $c->get('OCA\\OpenRegister\\AppHost\\Observability\\HealthCheckExecutor')
				);
			}
		);

		// Metrics (admin).
		$context->registerService(
			self::LEAF_METRICS_CONTROLLER,
			static function (ContainerInterface $c) use ($appId) {
				$class = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericMetricsController';
				return new $class(
					appName: $appId,
					request: $c->get('OCP\\IRequest'),
					manifestLoader: $c->get('OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader'),
					engine: $c->get('OCA\\OpenRegister\\AppHost\\Observability\\MetricsEngine'),
					// Without the guard the controller refuses every caller
					// (403), the admin included: it fails closed by design.
					accessGuard: $c->get('OCA\\OpenRegister\\AppHost\\Observability\\MetricsAccessGuard')
				);
			}
		);
	}//end registerAppHostObservability()

	/**
	 * Subscribe the `planninq-projects` leaf to OpenRegister's collect-event.
	 *
	 * Planninq owns the project entity, so sibling apps render it through this
	 * leaf rather than reading planninq's register from their own manifests.
	 * Pipelinq did the latter and, on an install without the owning app, showed
	 * an empty table that looked exactly like a client with no projects.
	 *
	 * The event NAME is a plain string for the same reason every OpenRegister
	 * FQCN in this class is: IEventDispatcher keys on the string, so nothing
	 * here needs OpenRegister to be autoloadable at bootstrap. The listener
	 * class itself is only constructed when OpenRegister dispatches, which it
	 * can only do when it is installed.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/project-delivery/spec.md#requirement-both-halves-of-the-projects-leaf-agree
	 */
	private function registerProjectsLeaf(IRegistrationContext $context): void {
		$context->registerService(
			RegisterProjectsLeafListener::class,
			static fn (ContainerInterface $c): RegisterProjectsLeafListener => new RegisterProjectsLeafListener(
				l10n: $c->get('OCP\\IL10N'),
				logger: $c->get('Psr\\Log\\LoggerInterface')
			)
		);
		$context->registerEventListener(
			event: self::OR_LEAF_REGISTRATION_EVENT,
			listener: RegisterProjectsLeafListener::class
		);
	}//end registerProjectsLeaf()

	/**
	 * Boot the application.
	 *
	 * @param IBootContext $context The boot context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-collaboration/spec.md
	 */
	public function boot(IBootContext $context): void {
		$dispatcher = $context->getServerContainer()->get(IEventDispatcher::class);

		// Publish task lifecycle events to the Nextcloud Activity stream.
		//
		// The listener's own scope check (TaskScopeResolver::isPlanninqTask,
		// REGISTER_SLUG `planninq` + TASK_SCHEMA_SLUG `task` — spelled out as
		// literals here so Application does not import the resolver and push
		// its already-over-threshold PHPMD coupling count up by one) is now
		// also declared at SUBSCRIPTION time, so an unrelated app's write no longer
		// constructs the listener — nor performs the two mapper lookups the
		// scope resolver needs to reject it. The in-listener guard stays in
		// place as defence in depth.
		//
		// The register slug below moved from `planix` to `planninq` together with
		// the MigrateRegisterSlug repair step, which renames the register ROW
		// before InitializeSettings triggers the import. Moving the literal
		// WITHOUT that step is what would have pointed the app at a register
		// that does not exist and silently orphaned every stored task; moving
		// them together is what makes it resolve. It must stay in step with
		// TaskScopeResolver::REGISTER_SLUG, which the listener re-checks.
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				binding: ['event' => $event, 'listener' => TaskActivityListener::class, 'schemas' => ['task']]
			);
		}

		// Project events reach the activity stream of the project's people
		// (project-events-in-activity): created, archived, restored, deleted,
		// and a person added or removed.
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				binding: ['event' => $event, 'listener' => ProjectActivityListener::class, 'schemas' => ['project']]
			);
		}

		// The reporter guard first: a delete it refuses must not lose the edges.
		$this->registerTaskGuardListeners(dispatcher: $dispatcher);

		// Dependency-edge cascade, on the PRE-delete event.
		//
		// ADR-078 / gate-61 forbid a synchronous write in a POST-event listener
		// and require deferral; a `*ing` listener is the sanctioned place for
		// work that must happen INSIDE the delete, which this is — the edges
		// have to go with the task, not eventually. Before this registration
		// `DependencyService::removeEdgesForTask()` had no caller at all, so
		// deleting a task left its edges pointing at nothing (gate-57).
		//
		// Both class names are LITERAL STRINGS, not imports, for the same reason
		// the scope resolver's slugs are literals above: `Application` sits at
		// PHPMD's CouplingBetweenObjects threshold, and two more `use` lines
		// measured 14 against a limit of 13. The helper takes `string`, so
		// nothing is lost but the coupling count.
		//
		// A task moved to another project (an update) loses its edges in the same
		// write too (tasks-move-between-projects): edges never cross projects.
		foreach (['ObjectDeletingEvent', 'ObjectUpdatingEvent'] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				binding: [
					'event'    => 'OCA\\OpenRegister\\Event\\'.$event,
					'listener' => 'OCA\\Planninq\\Listener\\TaskDependencyCleanupListener',
					'schemas'  => ['task'],
				]
			);
		}

		$this->registerMembershipListeners(dispatcher: $dispatcher);
		$this->registerBoardColumnListeners(dispatcher: $dispatcher);
		$this->registerWorkItemKeyListeners(dispatcher: $dispatcher);
	}//end boot()

	/**
	 * The listener groups registerBoardColumnListeners() subscribes: OpenRegister event short
	 * names, then Planninq listener short names with their schema filter.
	 *
	 * @var array<int,array{0:array<int,string>,1:array<string,array<int,string>>}>
	 */
	private const BOARD_COLUMN_LISTENERS = [
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['TaskCompletionListener' => ['task'], 'ColumnAutomationListener' => ['task']]],
		// A project's closedAt, which its retention and its tasks' retention date from (retention-on-planninq-records).
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['ProjectClosureListener' => ['project']]],
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent', 'ObjectDeletingEvent', 'ObjectLeavingEvent'], ['ColumnOwnerGuardListener' => ['column']]],
		[
			['ObjectCreatingEvent', 'ObjectUpdatingEvent'],
			[
				'BoardFilterOwnerListener' => \OCA\Planninq\Listener\BoardFilterOwnerListener::OWNED_SCHEMAS,
				// A shared report is read by whoever reads one of its projects (custom-reports).
				'TaskReportReadersListener' => ['taskReport'],
			],
		],
		// A new code link finds its task by key or id and takes the task's
		// project; a repeat of the same forge item is refused; a person's
		// link is always `manual` (integration-code-forge-links).
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['ForgeLinkResolveListener' => ['forgeLink']]],
		// A release is shipped only through the ship action, at the server's time.
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['ReleaseShipGuardListener' => ['projectRelease']]],
		// An iteration is closed, with its snapshot, only through the close action (iterations).
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['IterationCloseGuardListener' => ['iteration']]],
		// Every task change rewrites the task's VTODO in the "Planninq" task
		// list of each person on it who switched the export on
		// (planning-calendar). Post-events: the save has happened.
		[['ObjectCreatedEvent', 'ObjectUpdatedEvent', 'ObjectDeletedEvent'], ['TaskCalendarExportListener' => ['task']]],
	];

	/**
	 * Register the two board-column listeners (boards-configurable-columns).
	 *
	 * TaskCompletionListener stamps `completedAt` in the save that moves a task
	 * to `done`, whichever client moved it. ColumnOwnerGuardListener keeps
	 * column create, update and delete to the project owner and admins, a rule
	 * OpenRegister cannot express because it matches no field across schemas.
	 * ColumnAutomationListener runs the rules of the column a task enters, in
	 * the same save (boards-column-automation). BoardFilterOwnerListener
	 * stamps and keeps the owner of a saved board filter (boards-filters).
	 * Class names are literal strings for the same coupling reason as above.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2b
	 * @spec openspec/changes/archive/2026-09-30-boards-column-automation/tasks.md#task-1.2
	 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.1
	 * @spec openspec/changes/archive/2026-09-30-integration-code-forge-links/tasks.md#task-1.2
	 */
	private function registerBoardColumnListeners(IEventDispatcher $dispatcher): void {
		$this->registerListenerGroups(dispatcher: $dispatcher, groups: self::BOARD_COLUMN_LISTENERS);
	}//end registerBoardColumnListeners()

	/**
	 * The listener groups registerTaskGuardListeners() subscribes: OpenRegister event short
	 * names, then Planninq listener short names with their schema filter.
	 *
	 * @var array<int,array{0:array<int,string>,1:array<string,array<int,string>>}>
	 */
	private const TASK_GUARD_LISTENERS = [
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent', 'ObjectDeletingEvent', 'ObjectLeavingEvent'], ['TaskReporterGuardListener' => ['task']]],
		// A task's epic, parent, column, release, phase and people stay inside its project.
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['TaskReferenceGuardListener' => ['task']]],
		// A portfolio's OpenProject link is written only by the admin's link actions (openproject-portfoliq-link).
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['OpenProjectLinkGuardListener' => ['projectPortfolio']]],
	];

	/**
	 * Register the task reporter guard (tasks-create-edit-delete).
	 *
	 * TaskReporterGuardListener stamps the creator as `reporter`, keeps it on
	 * every update, and holds a task delete to the reporter, the project owner
	 * and admins, refusing a task with logged time. It is subscribed before
	 * TaskDependencyCleanupListener, so a refused delete stops before the
	 * edges are removed. The class name is a literal string for the coupling
	 * reason given in boot().
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-5.1
	 */
	private function registerTaskGuardListeners(IEventDispatcher $dispatcher): void {
		$this->registerListenerGroups(dispatcher: $dispatcher, groups: self::TASK_GUARD_LISTENERS);
	}//end registerTaskGuardListeners()

	/**
	 * The listener groups registerWorkItemKeyListeners() subscribes: OpenRegister event short
	 * names, then Planninq listener short names with their schema filter.
	 *
	 * @var array<int,array{0:array<int,string>,1:array<string,array<int,string>>}>
	 */
	private const WORK_ITEM_KEY_LISTENERS = [
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['WorkItemKeyListener' => ['project', 'task']]],
		// Project requests (projects-lifecycle-policy): a review is stamped in
		// its own save, and an approved request gets its board afterwards.
		[['ObjectUpdatingEvent', 'ObjectUpdatedEvent'], ['ProjectReviewListener' => ['project']]],
	];

	/**
	 * Register the key listener (tasks-readable-keys).
	 *
	 * WorkItemKeyListener gives a new task the next key of its project and
	 * holds project writes to the key rules. It must be a pre-event listener
	 * to set the key in the same save and to refuse a used key. The class
	 * name is a literal string for the coupling reason given in boot().
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	private function registerWorkItemKeyListeners(IEventDispatcher $dispatcher): void {
		$this->registerListenerGroups(dispatcher: $dispatcher, groups: self::WORK_ITEM_KEY_LISTENERS);
	}//end registerWorkItemKeyListeners()

	/**
	 * The listener groups registerMembershipListeners() subscribes: OpenRegister event short
	 * names, then Planninq listener short names with their schema filter.
	 *
	 * @var array<int,array{0:array<int,string>,1:array<string,array<int,string>>}>
	 */
	private const MEMBERSHIP_LISTENERS = [
		[
			['ObjectCreatingEvent', 'ObjectUpdatingEvent'],
			[
				// Must equal ProjectMembershipService::SCOPED_SCHEMAS (asserted by
				// BoardColumnWiringTest): a schema missing here is never stamped.
				'ProjectMemberAccessListener' => [
					'task',
					'column',
					'projectPhase',
					'plannedTimeEntry',
					'projectLogEntry',
					'risk',
					'projectStatusReport',
					'projectRelease',
					'iteration',
					'boardFilter',
					'forgeLink',
					'dependency',
					'wikiPage',
				],
			],
		],
		// Time entries: the author, the task's project and the rate terms are
		// set by the server, not by the client (time-tracking).
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent'], ['TimeEntryGuardListener' => ['plannedTimeEntry']]],
		// A time entry created with its hours on it (the portal, the objects API)
		// has them booked on humaniq, the owner of logged hours, after the save
		// (plannedtimeentry-reads-humaniqs-hours).
		[['ObjectCreatedEvent'], ['LoggedHoursHandoverListener' => ['plannedTimeEntry']]],
		// Portfolios: a project's readers are the managers of its portfolio,
		// derived on every project write and pushed out when a portfolio's
		// managers change or it is deleted (projects-grouping-hierarchy-fields).
		// Wiki pages: a parent of the same project, never the page itself or its subpage (projects-wiki).
		[
			['ObjectCreatingEvent', 'ObjectUpdatingEvent', 'ObjectDeletingEvent'],
			['ProjectHierarchyGuardListener' => ['project', 'projectPortfolio', 'wikiPage']],
		],
		// Status reports: owner-only writes, and the newest report copied onto
		// its project inside the report's own save (portfolio-status-overview).
		[
			['ObjectCreatingEvent', 'ObjectUpdatingEvent', 'ObjectDeletingEvent', 'ObjectLeavingEvent'],
			['ProjectStatusListener' => ['project', 'projectStatusReport']],
		],
		// Finance lines: hand-entered money is the project owner's, imported
		// money the finance import's, and each line carries who may read it
		// (portfolio-finance).
		[['ObjectCreatingEvent', 'ObjectUpdatingEvent', 'ObjectDeletingEvent', 'ObjectLeavingEvent'], ['FinanceLineListener' => ['financeLine']]],
		[['ObjectUpdatedEvent'], ['ProjectMembershipSyncListener' => ['project']]],
		// Shared workflows: a workflow's columns reach every project on it, and a
		// project put on a workflow gets its columns (projects-templates-shared-workflow).
		[['ObjectCreatedEvent', 'ObjectUpdatedEvent', 'ObjectDeletingEvent'], ['WorkflowColumnSyncListener' => ['workflow', 'project']]],
	];

	/**
	 * Subscribe the listeners that keep project membership on project objects (planninq#681).
	 *
	 * `task`, `column`, `projectPhase` and `plannedTimeEntry` are scoped by
	 * their own `members` list. ProjectMemberAccessListener writes it on every
	 * create and update, and refuses a create or a move into a project the
	 * caller is not a member of; it has to be a PRE-event listener to change
	 * the data and to veto. ProjectMembershipSyncListener copies a project's
	 * changed membership to its objects after the project is saved.
	 * ProjectStatusListener keeps status reports to the project owner and
	 * copies the newest one onto its project.
	 *
	 * Class names are literal strings for the reason given in boot(): each
	 * import adds to this class's PHPMD coupling count.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	private function registerMembershipListeners(IEventDispatcher $dispatcher): void {
		$this->registerListenerGroups(dispatcher: $dispatcher, groups: self::MEMBERSHIP_LISTENERS);
	}//end registerMembershipListeners()
}//end class
