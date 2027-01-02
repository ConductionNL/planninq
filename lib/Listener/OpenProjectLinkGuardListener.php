<?php

/**
 * Planninq OpenProjectLinkGuardListener
 *
 * A portfolio's `openproject` link is written only by the admin's link and unlink actions, which run as the
 * system. A person's own save of a `projectPortfolio`, through the OpenRegister API or the form, keeps the
 * stored value: on create the value is dropped, on update the stored value is put back.
 *
 * @category Listener
 * @package  OCA\Planninq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
 */

declare(strict_types=1);

namespace OCA\Planninq\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Planninq\Kernel\Contracts\TaskScopeResolverInterface;
use OCA\Planninq\Service\OpenRegisterSystemScope;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;

/**
 * Keeps a person's save from writing, changing or removing a portfolio's OpenProject link.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
 */
class OpenProjectLinkGuardListener implements IEventListener {

	/**
	 * The property the link lives in.
	 *
	 * @var string
	 */
	public const PROPERTY = 'openproject';

	/**
	 * Constructor.
	 *
	 * @param TaskScopeResolverInterface $scopeResolver Tells a planninq portfolio from any other object.
	 * @param IUserSession               $userSession   The caller.
	 * @param OpenRegisterSystemScope    $systemScope   OpenRegister's system-operation scope, through its contract.
	 */
	public function __construct(
		private readonly TaskScopeResolverInterface $scopeResolver,
		private readonly IUserSession $userSession,
		private readonly OpenRegisterSystemScope $systemScope = new OpenRegisterSystemScope(),
	) {
	}//end __construct()

	/**
	 * Handle a pre-save event of a portfolio made by a person.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
	 */
	public function handle(Event $event): void {
		if ($this->byAPerson() === false) {
			return;
		}

		if ($event instanceof ObjectCreatingEvent === true) {
			$this->clearOnCreate(event: $event);
			return;
		}

		if ($event instanceof ObjectUpdatingEvent === true && $this->isPortfolio(object: $event->getNewObject()) === true) {
			$this->keepStored(event: $event);
		}
	}//end handle()

	/**
	 * A new portfolio starts without a link, whatever the person sent.
	 *
	 * @param ObjectCreatingEvent $event The event.
	 *
	 * @return void
	 */
	private function clearOnCreate(ObjectCreatingEvent $event): void {
		if ($this->isPortfolio(object: $event->getObject()) === false) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), [self::PROPERTY => null]));
	}//end clearOnCreate()

	/**
	 * Put the stored link back when the new data differs from it.
	 *
	 * @param ObjectUpdatingEvent $event The event.
	 *
	 * @return void
	 */
	private function keepStored(ObjectUpdatingEvent $event): void {
		$old = $event->getOldObject();
		if ($old === null) {
			return;
		}

		$stored = ((array)$old->getObject())[self::PROPERTY] ?? null;
		$sent   = ((array)$event->getNewObject()->getObject())[self::PROPERTY] ?? null;
		if ($sent === $stored) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), [self::PROPERTY => $stored]));
	}//end keepStored()

	/**
	 * Whether the object is a planninq portfolio.
	 *
	 * @param object $object The object.
	 *
	 * @return bool
	 */
	private function isPortfolio(object $object): bool {
		$slug = $this->scopeResolver->planninqSchemaSlug(
			registerId: (string)($object->getRegister() ?? ''),
			schemaId: (string)($object->getSchema() ?? '')
		);

		return $slug === 'projectPortfolio';
	}//end isPortfolio()

	/**
	 * Whether a signed-in person makes the save: not occ, cron, a repair step or an OpenRegister system operation.
	 *
	 * @return bool
	 */
	private function byAPerson(): bool {
		if ($this->userSession->getUser() === null) {
			return false;
		}

		return ($this->systemScope->available() === true && $this->systemScope->isActive() === true) === false;
	}//end byAPerson()
}//end class
