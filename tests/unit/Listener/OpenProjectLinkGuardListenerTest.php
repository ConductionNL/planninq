<?php

/**
 * Tests for OpenProjectLinkGuardListener: a person's save never writes a portfolio's OpenProject link.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Listener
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
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-a-client-cannot-write-the-link
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Listener;

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Planninq\Kernel\Contracts\TaskScopeResolverInterface;
use OCA\Planninq\Listener\OpenProjectLinkGuardListener;
use OCA\Planninq\Tests\Unit\Support\InMemoryObjectService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The create and update guard on a portfolio's `openproject` link.
 */
#[CoversClass(OpenProjectLinkGuardListener::class)]
#[UsesClass(\OCA\Planninq\Service\OpenRegisterSystemScope::class)]
class OpenProjectLinkGuardListenerTest extends TestCase {

	private const LINK = ['projectId' => 1, 'name' => 'Digital services', 'state' => 'linked'];

	/**
	 * The listener for a schema slug and a session that has a person or not.
	 *
	 * @param string $slug     The schema slug the resolver reports.
	 * @param bool   $signedIn Whether a person is signed in.
	 *
	 * @return OpenProjectLinkGuardListener
	 */
	private function listener(string $slug = 'projectPortfolio', bool $signedIn = true): OpenProjectLinkGuardListener {
		$resolver = $this->createStub(type: TaskScopeResolverInterface::class);
		$resolver->method('planninqSchemaSlug')->willReturn($slug);
		$session = $this->createStub(type: IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createStub(type: IUser::class) : null);

		return new OpenProjectLinkGuardListener(scopeResolver: $resolver, userSession: $session);
	}//end listener()

	/**
	 * A portfolio with the given data.
	 *
	 * @param array<string,mixed> $data The data.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity
	 */
	private function portfolio(array $data): \OCA\OpenRegister\Db\ObjectEntity {
		return InMemoryObjectService::entity(uuid: 'p1', data: $data, register: '1', schema: '2');
	}//end portfolio()

	/**
	 * A person who creates a portfolio with a link gets none.
	 *
	 * @return void
	 */
	public function testACreateDropsTheLink(): void {
		$event = new ObjectCreatingEvent($this->portfolio(data: ['title' => 'Ruimte', 'openproject' => self::LINK]));

		$this->listener()->handle($event);

		self::assertSame(expected: ['openproject' => null], actual: $event->getModifiedData());
	}//end testACreateDropsTheLink()

	/**
	 * Scenario: A client cannot write the link. An update that changes it gets the stored value back.
	 *
	 * @return void
	 */
	public function testAnUpdateKeepsTheStoredLink(): void {
		$stored = $this->portfolio(data: ['title' => 'Ruimte', 'openproject' => self::LINK]);
		$event  = new ObjectUpdatingEvent($this->portfolio(data: ['title' => 'Ruimte', 'openproject' => ['projectId' => 9]]), $stored);

		$this->listener()->handle($event);
		self::assertSame(expected: ['openproject' => self::LINK], actual: $event->getModifiedData());

		$removed = new ObjectUpdatingEvent($this->portfolio(data: ['title' => 'Ruimte']), $stored);
		$this->listener()->handle($removed);
		self::assertSame(expected: ['openproject' => self::LINK], actual: $removed->getModifiedData());
	}//end testAnUpdateKeepsTheStoredLink()

	/**
	 * An update that leaves the link as it is changes nothing.
	 *
	 * @return void
	 */
	public function testAnUpdateThatLeavesTheLinkAloneChangesNothing(): void {
		$stored = $this->portfolio(data: ['title' => 'Ruimte', 'openproject' => self::LINK]);
		$event  = new ObjectUpdatingEvent($this->portfolio(data: ['title' => 'Other', 'openproject' => self::LINK]), $stored);

		$this->listener()->handle($event);

		self::assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnUpdateThatLeavesTheLinkAloneChangesNothing()

	/**
	 * Other objects, and saves without a person (occ, cron, the system), are left alone.
	 *
	 * @return void
	 */
	public function testOtherObjectsAndSystemSavesPass(): void {
		$other = new ObjectCreatingEvent($this->portfolio(data: ['openproject' => self::LINK]));
		$this->listener(slug: 'task')->handle($other);
		self::assertSame(expected: [], actual: $other->getModifiedData());

		$system = new ObjectCreatingEvent($this->portfolio(data: ['openproject' => self::LINK]));
		$this->listener(signedIn: false)->handle($system);
		self::assertSame(expected: [], actual: $system->getModifiedData());
	}//end testOtherObjectsAndSystemSavesPass()
}//end class
