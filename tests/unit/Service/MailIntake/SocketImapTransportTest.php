<?php

/**
 * Unit tests for SocketImapTransport, against a loopback socket in the same process.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service\MailIntake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service\MailIntake;

use OCA\Planninq\Service\MailIntake\SocketImapTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Planninq\Service\MailIntake\SocketImapTransport::class)]
class SocketImapTransportTest extends TestCase {

	/**
	 * The listening loopback socket.
	 *
	 * @var resource
	 */
	private $listener;

	/**
	 * Its port.
	 *
	 * @var int
	 */
	private int $port;

	/**
	 * Listen on a free loopback port.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
		$this->assertNotFalse(condition: $listener, message: 'a loopback socket can be opened');
		$this->listener = $listener;
		$this->port     = (int)substr((string)strrchr((string)stream_socket_get_name($listener, false), ':'), 1);
	}//end setUp()

	/**
	 * Stop listening.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		fclose($this->listener);
	}//end tearDown()

	/**
	 * Lines and counted bytes come in as the server sent them; writes reach the server whole.
	 *
	 * @return void
	 */
	public function testReadsLinesAndLiteralsAndWrites(): void {
		$transport = new SocketImapTransport(host: '127.0.0.1', port: $this->port, tls: false, timeout: 5);
		$server    = stream_socket_accept($this->listener, 5);
		$this->assertNotFalse(condition: $server);

		fwrite($server, "* OK ready\r\n{5}\r\nhello there\r\n");
		$this->assertSame(expected: "* OK ready\r\n", actual: $transport->readLine());
		$this->assertSame(expected: "{5}\r\n", actual: $transport->readLine());
		$this->assertSame(expected: 'hello', actual: $transport->read(5));
		$this->assertSame(expected: " there\r\n", actual: $transport->readLine());

		$transport->write("P0001 NOOP\r\n");
		$this->assertSame(expected: "P0001 NOOP\r\n", actual: fgets($server));

		fclose($server);
		$transport->close();
	}//end testReadsLinesAndLiteralsAndWrites()

	/**
	 * A connection the server closed reads as an error, not as an empty answer.
	 *
	 * @return void
	 */
	public function testAClosedServerIsAnError(): void {
		$transport = new SocketImapTransport(host: '127.0.0.1', port: $this->port, tls: false, timeout: 5);
		$server    = stream_socket_accept($this->listener, 5);
		$this->assertNotFalse(condition: $server);
		fclose($server);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The mail server did not answer.');
		$transport->readLine();
	}//end testAClosedServerIsAnError()

	/**
	 * After close, every use is refused, and closing again does nothing.
	 *
	 * @return void
	 */
	public function testAClosedTransportRefusesUse(): void {
		$transport = new SocketImapTransport(host: '127.0.0.1', port: $this->port, tls: false, timeout: 5);
		$transport->close();
		$transport->close();

		$uses = [
			static fn () => $transport->readLine(),
			static fn () => $transport->read(1),
			static fn () => $transport->write('x'),
			static fn () => $transport->startTls(),
		];
		foreach ($uses as $use) {
			try {
				$use();
				$this->fail(message: 'A closed transport must refuse use.');
			} catch (RuntimeException $e) {
				$this->assertSame(expected: 'The mail connection is closed.', actual: $e->getMessage());
			}
		}
	}//end testAClosedTransportRefusesUse()

	/**
	 * A server that cannot be reached is a RuntimeException naming no internals.
	 *
	 * @return void
	 */
	public function testAnUnreachableServerThrows(): void {
		$port = $this->port;
		fclose($this->listener);
		$this->listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The mail server could not be reached.');
		new SocketImapTransport(host: '127.0.0.1', port: $port, tls: false, timeout: 2);
	}//end testAnUnreachableServerThrows()

	/**
	 * A TLS connection to a port nobody listens on is unreachable too.
	 *
	 * @return void
	 */
	public function testAnUnreachableTlsServerThrows(): void {
		$port = $this->port;
		fclose($this->listener);
		$this->listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The mail server could not be reached.');
		new SocketImapTransport(host: '127.0.0.1', port: $port, tls: true, timeout: 2);
	}//end testAnUnreachableTlsServerThrows()

	/**
	 * Counted bytes the server never sends read as an error.
	 *
	 * @return void
	 */
	public function testAShortLiteralIsAnError(): void {
		$transport = new SocketImapTransport(host: '127.0.0.1', port: $this->port, tls: false, timeout: 5);
		$server    = stream_socket_accept($this->listener, 5);
		$this->assertNotFalse(condition: $server);
		fwrite($server, 'abc');
		fclose($server);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The mail server did not answer.');
		$transport->read(10);
	}//end testAShortLiteralIsAnError()

	/**
	 * Writing to a server that hung up is an error once the socket notices.
	 *
	 * @return void
	 */
	public function testWritingToAClosedServerIsAnError(): void {
		$transport = new SocketImapTransport(host: '127.0.0.1', port: $this->port, tls: false, timeout: 5);
		$server    = stream_socket_accept($this->listener, 5);
		$this->assertNotFalse(condition: $server);
		fclose($server);

		try {
			for ($i = 0; $i < 50; $i++) {
				$transport->write(str_repeat('x', 65536));
				usleep(1000);
			}

			$this->fail(message: 'Writing to a closed server must fail.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'The mail server closed the connection.', actual: $e->getMessage());
		}
	}//end testWritingToAClosedServerIsAnError()

	/**
	 * A server that answers STARTTLS with plain text is refused.
	 *
	 * @return void
	 */
	public function testAFailedTlsUpgradeIsRefused(): void {
		$transport = new SocketImapTransport(host: '127.0.0.1', port: $this->port, tls: false, timeout: 5);
		$server    = stream_socket_accept($this->listener, 5);
		$this->assertNotFalse(condition: $server);
		fwrite($server, "this is not a TLS server hello at all, just some plain text\r\n");
		fclose($server);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The mail server refused a secure connection.');
		$transport->startTls();
	}//end testAFailedTlsUpgradeIsRefused()
}//end class
