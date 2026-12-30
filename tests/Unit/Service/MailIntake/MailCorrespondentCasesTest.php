<?php

/**
 * How the mail correspondent finds a sender's account, replies to the sender and links a task.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of the mail intake correspondent, no requirement of its own.
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service\MailIntake;

use OCA\Planninq\Service\MailIntake\IncomingMail;
use OCA\Planninq\Service\MailIntake\MailCorrespondent;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Mail\Headers\AutoSubmitted;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The account lookup, the automatic reply and the task link of MailCorrespondent.
 */
#[CoversClass(MailCorrespondent::class)]
#[UsesClass(IncomingMail::class)]
class MailCorrespondentCasesTest extends TestCase {

	/**
	 * A user manager that finds the given users for any address.
	 *
	 * @param array<int,IUser> $found The users found by email.
	 *
	 * @return IUserManager
	 */
	private function usersFound(array $found): IUserManager {
		$users = $this->createStub(IUserManager::class);
		$users->method('getByEmail')->willReturn($found);

		return $users;
	}//end usersFound()

	/**
	 * A user with the given uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * A correspondent over the given user manager and mailer.
	 *
	 * @param IUserManager $users  The user manager.
	 * @param IMailer|null $mailer The mailer, a stub when none is given.
	 * @param IURLGenerator|null $urls The URL generator, a stub when none is given.
	 *
	 * @return MailCorrespondent
	 */
	private function correspondent(IUserManager $users, ?IMailer $mailer = null, ?IURLGenerator $urls = null): MailCorrespondent {
		return new MailCorrespondent(
			users: $users,
			mailer: ($mailer ?? $this->createStub(IMailer::class)),
			urls: ($urls ?? $this->createStub(IURLGenerator::class))
		);
	}//end correspondent()

	/**
	 * Exactly one account with the address gives its uid.
	 *
	 * @return void
	 */
	public function testOneAccountGivesItsUid(): void {
		$correspondent = $this->correspondent(users: $this->usersFound([$this->user('anna')]));

		$this->assertSame('anna', $correspondent->senderUid(address: 'anna@example.com'));
	}//end testOneAccountGivesItsUid()

	/**
	 * No account, several accounts or an empty address give no uid.
	 *
	 * @return void
	 */
	public function testNoAccountSeveralAccountsOrAnEmptyAddressGiveNoUid(): void {
		$this->assertNull($this->correspondent(users: $this->usersFound([]))->senderUid(address: 'nobody@example.com'));
		$this->assertNull($this->correspondent(users: $this->usersFound([$this->user('a'), $this->user('b')]))->senderUid(address: 'shared@example.com'));

		$users = $this->createMock(IUserManager::class);
		$users->expects($this->never())->method('getByEmail');
		$this->assertNull($this->correspondent(users: $users)->senderUid(address: ''));
	}//end testNoAccountSeveralAccountsOrAnEmptyAddressGiveNoUid()

	/**
	 * The reply goes to the sender, is titled "Re: <title>", carries the body and is marked as an automatic reply.
	 *
	 * @return void
	 */
	public function testTheReplyIsAnAutomaticReplyToTheSender(): void {
		$message = $this->createMock(IMessage::class);
		$message->expects($this->once())->method('setTo')->with(['anna@example.com'])->willReturnSelf();
		$message->expects($this->once())->method('setSubject')->with('Re: Order paper')->willReturnSelf();
		$message->expects($this->once())->method('setPlainBody')->with('Your task is made.')->willReturnSelf();
		$message->expects($this->once())->method('setAutoSubmitted')->with(AutoSubmitted::VALUE_AUTO_REPLIED)->willReturnSelf();
		$mailer = $this->createMock(IMailer::class);
		$mailer->method('createMessage')->willReturn($message);
		$mailer->expects($this->once())->method('send')->with($message);

		$this->correspondent(users: $this->usersFound([]), mailer: $mailer)->reply(
			mail: new IncomingMail(uid: '7', message: ['from' => 'anna@example.com', 'subject' => 'Order paper']),
			title: 'Order paper',
			body: 'Your task is made.'
		);
	}//end testTheReplyIsAnAutomaticReplyToTheSender()

	/**
	 * The task link is the absolute URL of the task in its project, with both ids encoded.
	 *
	 * @return void
	 */
	public function testTheTaskLinkEncodesBothIds(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->once())->method('getAbsoluteURL')
			->with('/index.php/apps/planninq/projects/p%2F1/tasks/t%201')
			->willReturn('https://cloud.example/index.php/apps/planninq/projects/p%2F1/tasks/t%201');

		$link = $this->correspondent(users: $this->usersFound([]), urls: $urls)->taskLink(projectId: 'p/1', taskId: 't 1');

		$this->assertSame('https://cloud.example/index.php/apps/planninq/projects/p%2F1/tasks/t%201', $link);
	}//end testTheTaskLinkEncodesBothIds()
}//end class
