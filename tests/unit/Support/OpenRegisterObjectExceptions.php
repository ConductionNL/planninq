<?php

/**
 * OpenRegister's validation and provider exceptions, declared for unit tests that run without openregister.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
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

namespace OCA\OpenRegister\Exception;

if (class_exists(ValidationException::class) === false) {
	/**
	 * Thrown by OpenRegister when an object fails its schema.
	 */
	class ValidationException extends \Exception {
	}
}

if (class_exists(CustomValidationException::class) === false) {
	/**
	 * Thrown by OpenRegister when an object fails a custom validation rule.
	 */
	class CustomValidationException extends \Exception {
		/**
		 * Same signature as OpenRegister main: a message and the errors per field.
		 *
		 * @param string                              $message The error message.
		 * @param array<string, string|array<string>> $errors  The validation errors.
		 */
		public function __construct(string $message, public readonly array $errors) {
			parent::__construct(message: $message);
		}
	}
}

if (class_exists(ProviderUnavailableException::class) === false) {
	/**
	 * Thrown by OpenRegister when an upstream data provider cannot be reached.
	 */
	class ProviderUnavailableException extends \Exception {
		/**
		 * Same signature as OpenRegister main: a message, a cause and the wrapped throwable.
		 *
		 * @param string          $message  The error message.
		 * @param string          $cause    The cause classification.
		 * @param \Throwable|null $previous The wrapped throwable.
		 */
		public function __construct(string $message, public readonly string $cause, ?\Throwable $previous = null) {
			parent::__construct(message: $message, code: 0, previous: $previous);
		}
	}
}
