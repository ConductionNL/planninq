<?php

/**
 * OpenRegisterSystemScope reaches OpenRegister's system scope through its contract.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\OpenRegisterSystemScope;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for OpenRegisterSystemScope.
 */
class OpenRegisterSystemScopeTest extends TestCase {

	/**
	 * Against OpenRegister with the contract (run() and isActive() are instance
	 * methods there, a static call is a fatal error) the scope goes through the
	 * contract from the container.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testTheContractIsUsedWhereRunIsAnInstanceMethod(): void {
		eval(
			'namespace OCA\\OpenRegister\\Kernel\\Contracts;'
			. 'interface SystemOperationContextInterface { public function run(callable $operation); public function isActive(): bool; }'
		);
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext implements \\OCA\\OpenRegister\\Kernel\\Contracts\\SystemOperationContextInterface {'
			. 'public int $runs = 0; private bool $active = false;'
			. 'public function run(callable $operation) { $this->runs++; $this->active = true;'
			. ' try { return $operation(); } finally { $this->active = false; } }'
			. 'public function isActive(): bool { return $this->active; } }'
		);
		$context   = new \OCA\OpenRegister\Service\SystemOperationContext();
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->with(OpenRegisterSystemScope::CONTRACT)->willReturn($context);

		$scope = new OpenRegisterSystemScope(container: $container);

		$this->assertTrue(condition: $scope->available());
		$this->assertFalse(condition: $scope->isActive());
		$this->assertTrue(condition: $scope->run(static fn (): bool => $scope->isActive()));
		$this->assertSame(expected: 1, actual: $context->runs);
	}//end testTheContractIsUsedWhereRunIsAnInstanceMethod()

	/**
	 * Scopes on the same container look the contract up once per request; another container looks it up itself.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testTheContractIsLookedUpOncePerContainer(): void {
		eval(
			'namespace OCA\\OpenRegister\\Kernel\\Contracts;'
			. 'interface SystemOperationContextInterface { public function run(callable $operation); public function isActive(): bool; }'
		);
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext implements \\OCA\\OpenRegister\\Kernel\\Contracts\\SystemOperationContextInterface {'
			. 'public function run(callable $operation) { return $operation(); }'
			. 'public function isActive(): bool { return true; } }'
		);
		$context   = new \OCA\OpenRegister\Service\SystemOperationContext();
		$container = $this->createMock(type: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(OpenRegisterSystemScope::CONTRACT)->willReturn($context);
		$other = $this->createMock(type: ContainerInterface::class);
		$other->expects($this->once())->method('get')->with(OpenRegisterSystemScope::CONTRACT)->willReturn($context);

		$first  = new OpenRegisterSystemScope(container: $container);
		$second = new OpenRegisterSystemScope(container: $container);

		$this->assertTrue(condition: $first->isActive());
		$this->assertTrue(condition: $second->isActive());
		$this->assertSame(expected: 'ran', actual: $second->run(static fn (): string => 'ran'));
		$this->assertTrue(condition: (new OpenRegisterSystemScope(container: $other))->isActive());
	}//end testTheContractIsLookedUpOncePerContainer()

	/**
	 * An OpenRegister from before the contract offers the static pair, which is used.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testThePreContractStaticClassIsUsed(): void {
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext { public static int $runs = 0;'
			. 'public static function run(callable $operation): mixed { self::$runs++; return $operation(); }'
			. 'public static function isActive(): bool { return self::$runs > 0; } }'
		);

		$scope = new OpenRegisterSystemScope();

		$this->assertTrue(condition: $scope->available());
		$this->assertSame(expected: 'done', actual: $scope->run(static fn (): string => 'done'));
		$this->assertTrue(condition: $scope->isActive());
		$this->assertSame(expected: 1, actual: \OCA\OpenRegister\Service\SystemOperationContext::$runs);
	}//end testThePreContractStaticClassIsUsed()
}//end class
