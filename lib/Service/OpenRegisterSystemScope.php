<?php

/**
 * Planninq OpenRegisterSystemScope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OpenRegister's system-operation scope, reached through its
 * SystemOperationContextInterface contract. Since openregister 23323cda
 * SystemOperationContext::run() and ::isActive() are instance methods, so a
 * static call into them is a fatal error; an OpenRegister from before the
 * contract still offers the static pair, which is used only when it is
 * statically callable. Without OpenRegister the write runs plainly and no
 * scope is active.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use Psr\Container\ContainerInterface;
use Throwable;
use WeakMap;

/**
 * OpenRegister's system-operation scope through its contract.
 */
final class OpenRegisterSystemScope {

	/**
	 * OpenRegister's scope contract.
	 *
	 * @var string
	 */
	public const CONTRACT = 'OCA\\OpenRegister\\Kernel\\Contracts\\SystemOperationContextInterface';

	/**
	 * OpenRegister's scope class from before the contract (static run() and isActive()).
	 *
	 * @var string
	 */
	public const CONTEXT = 'OCA\\OpenRegister\\Service\\SystemOperationContext';

	/**
	 * The contract service each container resolved, so a request looks it up once.
	 *
	 * Every guard listener asks whether a system write is running on each
	 * object event, and the container lookup of OpenRegister's service from
	 * planninq's container took about 6 ms a time (some 35 ms of a task create).
	 *
	 * @var WeakMap<ContainerInterface,object>|null
	 */
	private static ?WeakMap $resolved = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves the contract (Nextcloud's DI injects it); null leaves
	 *                                           only the pre-contract static class, or the plain write.
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function __construct(
		private readonly ?ContainerInterface $container = null,
	) {
	}//end __construct()

	/**
	 * Whether this OpenRegister has a system-operation scope at all.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function available(): bool {
		return interface_exists(self::CONTRACT) === true
			|| $this->hasLegacy(method: 'run') === true
			|| $this->sharedInstance() !== null;
	}//end available()

	/**
	 * Run the operation inside OpenRegister's system scope, or plainly without one.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed The operation's answer.
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function run(callable $operation): mixed {
		$context = $this->contract();
		if ($context !== null) {
			return $context->run($operation);
		}

		if ($this->hasLegacy(method: 'run') === true) {
			return call_user_func([self::CONTEXT, 'run'], $operation);
		}

		$shared = $this->sharedInstance();
		if ($shared !== null) {
			return $shared->run($operation);
		}

		return $operation();
	}//end run()

	/**
	 * Whether a system operation is running.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function isActive(): bool {
		$context = $this->contract();
		if ($context !== null) {
			return $context->isActive() === true;
		}

		if ($this->hasLegacy(method: 'isActive') === true) {
			return call_user_func([self::CONTEXT, 'isActive']) === true;
		}

		return $this->sharedInstance()?->isActive() === true;
	}//end isActive()

	/**
	 * OpenRegister's scope service, when it publishes the contract.
	 *
	 * @return object|null The service, or null.
	 */
	private function contract(): ?object {
		if (interface_exists(self::CONTRACT) === false || $this->container === null) {
			return null;
		}

		return self::cachedContract(container: $this->container);
	}//end contract()

	/**
	 * The contract service of a container, looked up once per request.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return object|null The service, or null when the container has none or answers something else.
	 */
	private static function cachedContract(ContainerInterface $container): ?object {
		self::$resolved ??= new WeakMap();
		if (isset(self::$resolved[$container]) === false) {
			$context = self::lookupContract(container: $container);
			if ($context === null) {
				return null;
			}

			self::$resolved[$container] = $context;
		}

		return self::$resolved[$container];
	}//end cachedContract()

	/**
	 * Ask a container for the contract service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return object|null The service, or null when the container has none or answers something else.
	 */
	private static function lookupContract(ContainerInterface $container): ?object {
		try {
			$context = $container->get(self::CONTRACT);
		} catch (Throwable) {
			return null;
		}

		return match (is_a($context, self::CONTRACT)) {
			true => $context,
			false => null,
		};
	}//end lookupContract()

	/**
	 * OpenRegister's scope class as an instance, when no container resolved the contract.
	 *
	 * The depth lives in a per-request static, so a fresh instance sees the same scope as the shared service.
	 *
	 * @return object|null The instance, or null when the class is absent or has no usable constructor.
	 */
	private function sharedInstance(): ?object {
		$class = (string)constant(self::class . '::CONTEXT');
		if (class_exists($class) === false) {
			return null;
		}

		try {
			$context = new $class();
		} catch (Throwable) {
			return null;
		}

		return match (method_exists($context, 'run') === true && method_exists($context, 'isActive') === true) {
			true => $context,
			false => null,
		};
	}//end sharedInstance()

	/**
	 * Whether an OpenRegister from before the contract offers the static method.
	 *
	 * @param string $method The method.
	 *
	 * @return bool
	 */
	private function hasLegacy(string $method): bool {
		return class_exists(self::CONTEXT) === true && is_callable([self::CONTEXT, $method]) === true;
	}//end hasLegacy()
}//end class
