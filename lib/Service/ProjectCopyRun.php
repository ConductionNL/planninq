<?php

/**
 * Planninq ProjectCopyRun
 *
 * The state of one project copy: what to copy, how far dates move, the map
 * from source ids to copies, and what was written for the clean-up.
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
 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use RuntimeException;

/**
 * Mutable state of one copy, owned by ProjectCopyService.
 *
 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
 */
final class ProjectCopyRun {

	/**
	 * The register every planninq object lives in.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * The new project's id, once created.
	 *
	 * @var string
	 */
	public string $projectId = '';

	/**
	 * Source id => copy id, for every copied column, phase and task.
	 *
	 * @var array<string,string>
	 */
	public array $idMap = [];

	/**
	 * Every object written, as [schema, id], in order.
	 *
	 * @var list<array{0:string,1:string}>
	 */
	public array $created = [];

	/**
	 * Which parts to copy.
	 *
	 * @var array<string,bool>
	 */
	public readonly array $parts;

	/**
	 * Days to move dates by; null copies no dates.
	 *
	 * @var int|null
	 */
	public readonly ?int $shiftDays;

	/**
	 * The new project's title, key ('' for none) and owner.
	 *
	 * @var array{title:string,key:string,owner:string}
	 */
	public readonly array $identity;

	/**
	 * Constructor.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param string               $sourceId      The project copied.
	 * @param array<string, mixed> $plan          `parts` (which parts to copy), `starts` (the source's and the
	 *                                            requested start date, from which the shift is worked out) or
	 *                                            `shiftDays` (days to move dates by; null copies no dates), and
	 *                                            `identity` (title, key, owner).
	 */
	public function __construct(
		public readonly object $objectService,
		public readonly string $sourceId,
		array $plan,
	) {
		$this->parts     = (array)($plan['parts'] ?? []);
		$starts          = (array)($plan['starts'] ?? []);
		$this->shiftDays = $this->shiftOf(plan: $plan, starts: $starts);
		$this->identity  = (array)($plan['identity'] ?? []) + ['title' => '', 'key' => '', 'owner' => ''];
	}//end __construct()

	/**
	 * The days to shift by: worked out from the two starts when given, else as planned.
	 *
	 * @param array<string,mixed>  $plan   The copy plan.
	 * @param array<string,string> $starts The source's and the requested start date, or empty.
	 *
	 * @return int|null
	 */
	private function shiftOf(array $plan, array $starts): ?int {
		if ($starts === []) {
			return ($plan['shiftDays'] ?? null);
		}

		return self::shiftDays(sourceStart: (string)($starts['source'] ?? ''), newStart: (string)($starts['new'] ?? ''));
	}//end shiftOf()

	/**
	 * Dates moved by the copy's shift, as Y-m-d; every field null when dates are not copied.
	 *
	 * @param array<string, \DateTimeImmutable> $dates The source row's valid dates.
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
	 */
	public function shifted(array $dates): array {
		$shifted = [];
		foreach ($dates as $field => $day) {
			$shifted[$field] = null;
			if ($this->shiftDays !== null) {
				$shifted[$field] = $day->modify(sprintf('%+d days', $this->shiftDays))->format('Y-m-d');
			}
		}

		return $shifted;
	}//end shifted()

	/**
	 * The valid date fields of a row, as days.
	 *
	 * @param array<int,string>   $fields The schema's date fields.
	 * @param array<string,mixed> $data   The source row.
	 *
	 * @return array<string,DateTimeImmutable>
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
	 */
	public function datesOf(array $fields, array $data): array {
		$dates = [];
		foreach ($fields as $field) {
			$day = self::day(value: (string)($data[$field] ?? ''));
			if ($day !== null) {
				$dates[$field] = $day;
			}
		}

		return $dates;
	}//end datesOf()

	/**
	 * Days to move every date by, or null to copy no dates.
	 *
	 * Without a new start date dates are kept; a source without a start date
	 * has nothing to measure from, so its dates are not copied (design, risks).
	 *
	 * @param string $sourceStart The source's start date.
	 * @param string $newStart    The requested start date.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
	 */
	public static function shiftDays(string $sourceStart, string $newStart): ?int {
		if ($newStart === '') {
			return 0;
		}

		$from = self::day(value: $sourceStart);
		$to   = self::day(value: $newStart);
		if ($from === null || $to === null) {
			return null;
		}

		return (int)$from->diff($to)->format('%r%a');
	}//end shiftDays()

	/**
	 * A `YYYY-MM-DD` as a day, or null.
	 *
	 * @param string $value The date.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public static function day(string $value): ?DateTimeImmutable {
		$day = date_create_immutable_from_format('!Y-m-d', $value);
		if ($day === false || $day->format('Y-m-d') !== $value) {
			return null;
		}

		return $day;
	}//end day()

	/**
	 * Merge fields into objects of the copy in one bulk write, where OpenRegister has one.
	 *
	 * @param string                            $schema The schema slug.
	 * @param array<string,array<string,mixed>> $fields The fields to write, by object uuid.
	 *
	 * @return bool True when every object was written, false when the caller has to save them itself.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
	 */
	public function mergeInto(string $schema, array $fields): bool {
		if (method_exists($this->objectService, 'saveObjects') === false) {
			return false;
		}

		$merged = (new ObjectFieldMerge(objectService: $this->objectService))->merge(schema: $schema, fields: $fields);

		return $merged['refused'] === 0 && $merged['written'] === count($fields);
	}//end mergeInto()

	/**
	 * Create a part's copies in one bulk write, where OpenRegister has one.
	 *
	 * Each copy gets its new uuid up front, so a row the bulk save does not
	 * know yet is created under it. A short write fails the copy, and the
	 * clean-up removes whatever was created.
	 *
	 * @param string                            $schema The schema slug.
	 * @param array<string,array<string,mixed>> $copies The new objects, by the id of the object they copy.
	 *
	 * @return bool True when every copy was written, false when the caller has to save them one by one.
	 *
	 * @throws RuntimeException When the bulk save wrote fewer objects than it was given.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.2
	 */
	public function createAll(string $schema, array $copies): bool {
		if ($copies === [] || method_exists($this->objectService, 'saveObjects') === false) {
			return $copies === [];
		}

		$ids    = $this->newIds(schema: $schema, oldIds: array_keys($copies));
		$rows   = array_map(static fn (string $id, array $data): array => ['id' => $id] + $data, $ids, $copies);
		$result = $this->objectService->saveObjects(objects: $rows, options: self::bulkOptions(schema: $schema), _rbac: false, _multitenancy: false);

		$saved = (int)(((array)($result['statistics'] ?? []))['saved'] ?? 0);
		if ($saved !== count($rows)) {
			throw new RuntimeException('OpenRegister created ' . $saved . ' of ' . count($rows) . ' copied ' . $schema . ' objects');
		}

		return true;
	}//end createAll()

	/**
	 * A new uuid for each copied object, remembered for the id map and the clean-up.
	 *
	 * @param string            $schema The schema slug.
	 * @param array<int,string> $oldIds The ids of the objects copied.
	 *
	 * @return array<string,string> The new uuid by old id.
	 */
	private function newIds(string $schema, array $oldIds): array {
		$ids = [];
		foreach ($oldIds as $oldId) {
			$ids[(string)$oldId] = self::newUuid();
			$this->created[]     = [$schema, $ids[(string)$oldId]];
			$this->idMap[(string)$oldId] = $ids[(string)$oldId];
		}

		return $ids;
	}//end newIds()

	/**
	 * The options of a bulk create: validated, with events and audit, as a single save is.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return BulkSaveOptions
	 */
	private static function bulkOptions(string $schema): BulkSaveOptions {
		$defaults = new BulkBatchDefaults(register: self::REGISTER, schema: $schema);

		return new BulkSaveOptions(defaults: $defaults, validation: true, events: true, audit: true);
	}//end bulkOptions()

	/**
	 * A random version 4 uuid.
	 *
	 * @return string
	 */
	private static function newUuid(): string {
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newUuid()
}//end class
