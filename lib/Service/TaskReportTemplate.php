<?php

/**
 * Planninq TaskReportTemplate
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A saved task report as an OpenRegister report template, the PHP twin of
 * `taskReportToTemplate` in src/utils/reportTemplate.js (design D1 of
 * task-reports-on-engine). Both apply the same guards, so the one-off move and
 * the builder's save path write the same template for the same report.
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
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * Maps a taskReport onto a report-templates object.
 *
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
class TaskReportTemplate {

	/**
	 * The prefix of a template slug; the report's uuid follows it.
	 */
	public const SLUG_PREFIX = 'task-report-';

	/**
	 * The fields a report may filter on with an equality filter.
	 */
	private const FILTER_FIELDS = ['status', 'priority', 'assignedTo', 'labels', 'column', 'issueType'];

	/**
	 * The fields a report may group by.
	 */
	private const GROUP_BY = ['status', 'priority', 'assignedTo', 'labels', 'project', 'column'];

	/**
	 * The fields a report may sum.
	 */
	private const SUM_FIELDS = ['storyPoints', 'estimatedDuration'];

	/**
	 * The ways the page may draw a report.
	 */
	private const DISPLAYS = ['table', 'bar', 'donut'];

	/**
	 * The engine formats a task report offers.
	 */
	private const FORMATS = ['csv', 'xlsx', 'ods', 'html', 'pdf'];

	/**
	 * The report template for a saved report.
	 *
	 * Only the listed fields are read, so nothing else on the report (a token,
	 * a secret, a password) reaches the template.
	 *
	 * @param string              $id     The report's uuid.
	 * @param array<string,mixed> $report The taskReport data.
	 *
	 * @return array<string,mixed> A report-templates object.
	 *
	 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
	 */
	public function fromReport(string $id, array $report): array {
		$template = [
			'name'        => $this->text(value: ($report['title'] ?? null)),
			'description' => $this->text(value: ($report['description'] ?? null)),
		];
		if ($id !== '') {
			$template['slug'] = self::SLUG_PREFIX . $id;
		}

		return $template + [
			'app'        => 'planninq',
			'dataSource' => ['register' => 'planninq', 'schema' => 'task', 'filters' => $this->filters(report: $report)],
			'dateField'  => '_created',
			'sections'   => [$this->section(report: $report)],
			'formats'    => self::FORMATS,
		] + $this->sharing(report: $report);
	}//end fromReport()

	/**
	 * The slug the template of a report carries.
	 *
	 * @param string $id The report's uuid.
	 *
	 * @return string The slug.
	 *
	 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
	 */
	public function slugFor(string $id): string {
		return self::SLUG_PREFIX . $id;
	}//end slugFor()

	/**
	 * The one grouped section of a saved report.
	 *
	 * @param array<string,mixed> $report The taskReport data.
	 *
	 * @return array<string,mixed> The section.
	 */
	private function section(array $report): array {
		$groupBy = $this->oneOf(value: ($report['groupBy'] ?? null), allowed: self::GROUP_BY, fallback: 'status');
		$metric  = 'count';
		if (($report['metric'] ?? null) === 'sum') {
			$metric = 'sum';
		}

		$section = [
			'key'     => 'tasks',
			'title'   => $this->text(value: ($report['title'] ?? null)),
			'type'    => 'grouped',
			'groupBy' => $groupBy,
			'metric'  => $metric,
		];
		if ($metric === 'sum') {
			$section['field'] = $this->oneOf(value: ($report['sumField'] ?? null), allowed: self::SUM_FIELDS, fallback: 'storyPoints');
		}

		$section['x-planninq-display'] = $this->oneOf(value: ($report['display'] ?? null), allowed: self::DISPLAYS, fallback: 'table');
		return $section;
	}//end section()

	/**
	 * The equality filters plus the report's projects.
	 *
	 * @param array<string,mixed> $report The taskReport data.
	 *
	 * @return array<string,mixed> Field to value; `project` is a list.
	 */
	private function filters(array $report): array {
		$filters = [];
		foreach ((array)($report['filters'] ?? []) as $field => $value) {
			if (in_array($field, self::FILTER_FIELDS, true) === false) {
				continue;
			}

			if ((is_string($value) === true && $value !== '') || is_int($value) === true || is_float($value) === true || is_bool($value) === true) {
				$filters[$field] = $value;
			}
		}

		$projects = array_values(
			array_filter((array)($report['projects'] ?? []), static fn ($project): bool => is_string($project) === true && $project !== '')
		);
		if ($projects !== []) {
			$filters['project'] = $projects;
		}

		return $filters;
	}//end filters()

	/**
	 * Who owns and reads the template: the report's own rule (design D3).
	 *
	 * @param array<string,mixed> $report The taskReport data.
	 *
	 * @return array<string,mixed> owner, shared, readers, readerGroups.
	 */
	private function sharing(array $report): array {
		$shared  = (($report['shared'] ?? null) === 'readers');
		$sharing = ['shared' => 'private', 'readers' => [], 'readerGroups' => []];
		if ($shared === true) {
			$sharing = [
				'shared'       => 'readers',
				'readers'      => array_values((array)($report['readers'] ?? [])),
				'readerGroups' => array_values((array)($report['readerGroups'] ?? [])),
			];
		}

		if (is_string($report['owner'] ?? null) === true && $report['owner'] !== '') {
			$sharing = ['owner' => $report['owner']] + $sharing;
		}

		return $sharing;
	}//end sharing()

	/**
	 * A value when it is one of the allowed ones, else the fallback.
	 *
	 * @param mixed             $value    The value.
	 * @param array<int,string> $allowed  The allowed values.
	 * @param string            $fallback The fallback.
	 *
	 * @return string The value or the fallback.
	 */
	private function oneOf(mixed $value, array $allowed, string $fallback): string {
		if (is_string($value) === true && in_array($value, $allowed, true) === true) {
			return $value;
		}

		return $fallback;
	}//end oneOf()

	/**
	 * A string value, or '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private function text(mixed $value): string {
		if (is_string($value) === true) {
			return $value;
		}

		return '';
	}//end text()
}//end class
