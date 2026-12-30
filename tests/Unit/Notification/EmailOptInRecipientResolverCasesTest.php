<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Notification;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Planninq\Notification\AssignmentEmailRecipientResolver;
use OCA\Planninq\Notification\DueSoonEmailRecipientResolver;
use OCA\Planninq\Notification\EmailOptInRecipientResolver;
use OCA\Planninq\Service\NotificationSwitchService;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * A task's assignee gets mail only when they switched email on, did not switch the matching in-app kind off, and have an address.
 */
class EmailOptInRecipientResolverCasesTest extends TestCase {

	/**
	 * Per-user config values the test hands out, keyed by setting.
	 *
	 * @var array<string, string>
	 */
	private array $settings = [];

	/**
	 * The user the user manager returns, or null for an unknown account.
	 *
	 * @var IUser|null
	 */
	private ?IUser $user = null;

	/**
	 * Start every test with email on, no in-app switch set and a user with an address.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = [NotificationSwitchService::EMAIL_KEY => 'true'];
		$this->user     = $this->createStub(IUser::class);
		$this->user->method('getEMailAddress')->willReturn('anna@example.test');
	}//end setUp()

	/**
	 * Build a resolver of the given class over the test's settings and user.
	 *
	 * @param class-string<EmailOptInRecipientResolver> $class The resolver to build.
	 *
	 * @return EmailOptInRecipientResolver
	 */
	private function resolver(string $class): EmailOptInRecipientResolver {
		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, $default = '') => ($this->settings[$key] ?? $default)
		);
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturn($this->user);

		return new $class($config, $users);
	}//end resolver()

	/**
	 * A task object assigned to the given uid.
	 *
	 * @param mixed $assignedTo The assignee value stored on the task.
	 *
	 * @return ObjectEntity
	 */
	private function task(mixed $assignedTo): ObjectEntity {
		$task = new ObjectEntity();
		$task->setObject(['assignedTo' => $assignedTo]);

		return $task;
	}//end task()

	/**
	 * An opted-in assignee with an address is the one recipient.
	 *
	 * @return void
	 */
	public function testAnOptedInAssigneeWithAnAddressIsTheRecipient(): void {
		$resolver = $this->resolver(AssignmentEmailRecipientResolver::class);

		$this->assertSame(['anna'], $resolver->resolve($this->task('anna'), []));
	}//end testAnOptedInAssigneeWithAnAddressIsTheRecipient()

	/**
	 * A task nobody is assigned to has no recipient.
	 *
	 * @return void
	 */
	public function testAnUnassignedTaskHasNoRecipient(): void {
		$resolver = $this->resolver(AssignmentEmailRecipientResolver::class);

		$this->assertSame([], $resolver->resolve($this->task(null), []));
		$this->assertSame([], $resolver->resolve($this->task(''), []));
	}//end testAnUnassignedTaskHasNoRecipient()

	/**
	 * Mail that was never switched on is not sent.
	 *
	 * @return void
	 */
	public function testEmailThatIsOffGivesNoRecipient(): void {
		unset($this->settings[NotificationSwitchService::EMAIL_KEY]);
		$resolver = $this->resolver(AssignmentEmailRecipientResolver::class);

		$this->assertSame([], $resolver->resolve($this->task('anna'), []));
	}//end testEmailThatIsOffGivesNoRecipient()

	/**
	 * The assignment mail follows the in-app "assigned" switch.
	 *
	 * @return void
	 */
	public function testSwitchingAssignedOffSilencesTheAssignmentMail(): void {
		$this->settings[NotificationSwitchService::ASSIGNED_KEY] = 'false';
		$resolver = $this->resolver(AssignmentEmailRecipientResolver::class);

		$this->assertSame([], $resolver->resolve($this->task('anna'), []));
	}//end testSwitchingAssignedOffSilencesTheAssignmentMail()

	/**
	 * The due-soon mail follows the in-app "due reminder" switch, not the assigned one.
	 *
	 * @return void
	 */
	public function testTheDueSoonMailFollowsTheDueReminderSwitch(): void {
		$this->settings[NotificationSwitchService::ASSIGNED_KEY] = 'false';
		$resolver = $this->resolver(DueSoonEmailRecipientResolver::class);
		$this->assertSame(['anna'], $resolver->resolve($this->task('anna'), []));

		$this->settings[NotificationSwitchService::DUE_REMINDER_KEY] = 'false';
		$this->assertSame([], $resolver->resolve($this->task('anna'), []));
	}//end testTheDueSoonMailFollowsTheDueReminderSwitch()

	/**
	 * An unknown account or one without an address cannot be mailed.
	 *
	 * @return void
	 */
	public function testNoAccountOrNoAddressGivesNoRecipient(): void {
		$this->user = $this->createStub(IUser::class);
		$this->user->method('getEMailAddress')->willReturn(null);
		$this->assertSame([], $this->resolver(AssignmentEmailRecipientResolver::class)->resolve($this->task('anna'), []));

		$this->user = null;
		$this->assertSame([], $this->resolver(AssignmentEmailRecipientResolver::class)->resolve($this->task('anna'), []));
	}//end testNoAccountOrNoAddressGivesNoRecipient()
}//end class
