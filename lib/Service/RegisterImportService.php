<?php

/**
 * Planninq Register Import Service
 *
 * Owns one concern: importing `lib/Settings/planninq_register.json` into
 * OpenRegister. Split out of SettingsService, which had accumulated both the
 * app/user settings plane AND the register bootstrap plane and tripped PHPMD's
 * ExcessiveClassComplexity threshold — the rule was correctly naming a real
 * Single Responsibility violation.
 *
 * Behaviour is unchanged: load() is the non-forced import the repair step runs,
 * reload() is the forced import the admin "Load configuration" button runs.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Imports the Planninq register definition into OpenRegister.
 *
 * @spec openspec/specs/register-schemas/spec.md
 */
class RegisterImportService {
	/**
	 * Constructor for the RegisterImportService.
	 *
	 * @param SettingsService $settingsService The settings service (OpenRegister availability probe)
	 * @param ContainerInterface $container The container
	 * @param LoggerInterface $logger The logger
	 *
	 * @return void
	 */
	public function __construct(
		private SettingsService $settingsService,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Import planninq_register.json via OpenRegister if it is not already applied.
	 *
	 * OpenRegister skips the import when the register is already at the declared
	 * version. Use reload() to force a re-import over an existing register.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-1
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-2
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-3
	 */
	public function load(): array {
		return $this->import(force: false);
	}//end load()

	/**
	 * Force a re-import of planninq_register.json via OpenRegister.
	 *
	 * Same as load() but re-applies the register even when it is already at the
	 * declared version — the behaviour the admin "Load configuration" button
	 * needs, because a non-forced import advances the recorded version WITHOUT
	 * applying changed schemas.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-1
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-2
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-3
	 */
	public function reload(): array {
		return $this->import(force: true);
	}//end reload()

	/**
	 * Read, validate and parse planninq_register.json.
	 *
	 * @return array{ok:true,data:array<string,mixed>}|array{ok:false,message:string}
	 *                                                                                The decoded register definition, or the reason it is unusable.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-2
	 */
	private function readRegisterDefinition(): array {
		$read = $this->readRegisterFile(configPath: __DIR__ . '/../Settings/planninq_register.json');
		if ($read['ok'] === false) {
			return $read;
		}

		return $this->forThisApp(configData: $read['data']);
	}//end readRegisterDefinition()

	/**
	 * Read and decode the register file.
	 *
	 * @param string $configPath The path of planninq_register.json.
	 *
	 * @return array{ok:true,data:mixed}|array{ok:false,message:string}
	 */
	private function readRegisterFile(string $configPath): array {
		if (file_exists($configPath) === false) {
			$this->logger->error('Planninq: planninq_register.json not found at ' . $configPath);
			return ['ok' => false, 'message' => 'Configuration file planninq_register.json not found.'];
		}

		$configContent = file_get_contents($configPath);
		if ($configContent === false) {
			$this->logger->error('Planninq: failed to read planninq_register.json');
			return ['ok' => false, 'message' => 'Failed to read configuration file.'];
		}

		$configData = json_decode($configContent, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$this->logger->error('Planninq: failed to parse planninq_register.json: ' . json_last_error_msg());
			return ['ok' => false, 'message' => 'Failed to parse configuration file: ' . json_last_error_msg()];
		}

		return ['ok' => true, 'data' => $configData];
	}//end readRegisterFile()

	/**
	 * The register definition, when it declares this app.
	 *
	 * Validate that the imported JSON belongs to this app to prevent
	 * accidentally loading a register file from a different application.
	 *
	 * @param mixed $configData The decoded register file.
	 *
	 * @return array{ok:true,data:array<string,mixed>}|array{ok:false,message:string}
	 */
	private function forThisApp(mixed $configData): array {
		$declaredApp = ($configData['x-openregister']['app'] ?? '');
		if ($declaredApp !== AppIdentity::APP_ID) {
			$this->logger->error(
				'Planninq: register JSON x-openregister.app mismatch',
				['expected' => AppIdentity::APP_ID, 'got' => $declaredApp]
			);
			return [
				'ok' => false,
				'message' => sprintf(
					'Register JSON is for app "%s", expected "%s".',
					$declaredApp,
					AppIdentity::APP_ID
				),
			];
		}

		return ['ok' => true, 'data' => $configData];
	}//end forThisApp()

	/**
	 * Shared implementation behind load() / reload().
	 *
	 * @param bool $force Force re-import even if already configured.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-1
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-2
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-3
	 */
	private function import(bool $force): array {
		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			return $this->openRegisterMissing();
		}

		try {
			$definition = $this->readRegisterDefinition();
			if ($definition['ok'] === false) {
				return ['success' => false, 'message' => $definition['message']];
			}

			return $this->applyDefinition(configData: $definition['data'], force: $force);
		} catch (\Throwable $e) {
			$this->logger->error('Planninq: configuration import failed', ['exception' => $e->getMessage()]);
			return ['success' => false, 'message' => $e->getMessage()];
		}//end try

	}//end import()

	/**
	 * Hand a validated register definition to OpenRegister's importer.
	 *
	 * @param array<string,mixed> $configData The register definition.
	 * @param bool                $force      Force re-import even if already configured.
	 *
	 * @return array<string,mixed> Result with success flag, message, and version.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-1
	 */
	private function applyDefinition(array $configData, bool $force): array {
		$configurationService = $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
		$importVersion = ($configData['info']['version'] ?? '0.0.0');
		$result = (new OpenRegisterAppImport())->run(
			importer: $configurationService,
			import: ['appId' => AppIdentity::APP_ID, 'data' => $configData, 'version' => $importVersion, 'force' => $force]
		);

		$this->forgetCachedRegister();

		if (empty($result) === true) {
			return ['success' => false, 'message' => 'Import returned an empty result.'];
		}

		$this->logger->info('Planninq: register configuration imported successfully');
		return ['success' => true, 'message' => 'Configuration imported successfully.', 'version' => ($result['version'] ?? 'unknown')];
	}//end applyDefinition()

	/**
	 * Log and answer that OpenRegister is not there to import into.
	 *
	 * @return array<string,mixed> The failed result.
	 */
	private function openRegisterMissing(): array {
		$this->logger->warning('Planninq: OpenRegister not available, skipping register initialization');
		return ['success' => false, 'message' => 'OpenRegister is not installed or enabled.'];
	}//end openRegisterMissing()

	/**
	 * Drop OpenRegister's request-scoped copies of the planninq register.
	 *
	 * RegisterMapper::find() caches a register per slug and RBAC/tenancy flags
	 * for the rest of the request, and the import updates the register through
	 * another copy. A step that reads the register later in the same request
	 * (the members back-fill during `occ upgrade`) then got the pre-import
	 * schema list and refused every new schema (live pass P1, 2 Oct).
	 * Never throws: the import already succeeded.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	private function forgetCachedRegister(): void {
		try {
			$mapper = $this->container->get('OCA\OpenRegister\Db\RegisterMapper');
			if (is_object($mapper) === false || method_exists($mapper, 'clearFindCache') === false) {
				return;
			}

			$register = $mapper->find(id: ProjectMembershipService::REGISTER, _rbac: false, _multitenancy: false);
			$mapper->clearFindCache(registerId: (int)$register->getId());
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Planninq: could not refresh the cached register after the import',
				['exception' => $e->getMessage()]
			);
		}
	}//end forgetCachedRegister()
}//end class
