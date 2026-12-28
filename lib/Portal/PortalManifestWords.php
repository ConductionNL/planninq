<?php

/**
 * Planninq Portal Manifest Words
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Portal
 * @package  OCA\Planninq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Planninq\Portal;

use OCP\IL10N;

/**
 * Puts the words of a portal manifest in the reader's language.
 *
 * A manifest is data: the words a visitor reads are its page and block
 * `label`s, a page's `group` (the menu heading), the `valueLabels` that name
 * a field's values and a rows block's `subtitleTemplate(s)` (the sub line, its
 * `{field}` parts left as they are). They are written in English, the catalogue's source
 * language, and translated here through planninq's own IL10N. portaliq asks
 * for a contribution with the portal's language forced for that one call, so
 * a Dutch portal reads Dutch and an English one English. Everything else
 * (ids, field names, collection references, tones) is left as it is.
 *
 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
 */
final class PortalManifestWords {
	/**
	 * The keys whose string value a visitor reads.
	 *
	 * @var array<int, string>
	 */
	private const TEXT_KEYS = ['label', 'group', 'subtitleTemplate', 'titleTemplate', 'emptyLabel'];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Planninq's translator, in the reader's language.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The manifest with every word a visitor reads translated.
	 *
	 * @param array<int|string, mixed> $manifest The manifest, words in English.
	 *
	 * @return array<int|string, mixed> The same manifest in the reader's language.
	 *
	 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
	 */
	public function translate(array $manifest): array {
		foreach ($manifest as $key => $value) {
			$manifest[$key] = $this->translateEntry(key: $key, value: $value);
		}

		return $manifest;
	}//end translate()

	/**
	 * One manifest entry in the reader's language: a nested list translated, the words of a text key translated, the rest kept.
	 *
	 * @param int|string $key   The entry's key.
	 * @param mixed      $value The entry's value.
	 *
	 * @return mixed
	 */
	private function translateEntry(int|string $key, mixed $value): mixed {
		if (is_array($value) === true) {
			return $this->translateList(key: $key, list: $value);
		}

		if (is_string($value) === true && in_array($key, self::TEXT_KEYS, true) === true && self::holdsWords(text: $value) === true) {
			return $this->l10n->t($value);
		}

		return $value;
	}//end translateEntry()

	/**
	 * A nested list in the reader's language: the label tables as plain values, any other list entry by entry.
	 *
	 * @param int|string               $key  The list's key.
	 * @param array<int|string, mixed> $list The list.
	 *
	 * @return array<int|string, mixed>
	 */
	private function translateList(int|string $key, array $list): array {
		if (in_array($key, ['valueLabels', 'subtitleTemplates'], true) === true) {
			return $this->translateValues(values: $list);
		}

		return $this->translate(manifest: $list);
	}//end translateList()

	/**
	 * Whether a text holds a word outside its {field} places: a sentence of
	 * places only, such as '{accessNote}', is the field itself and stays.
	 *
	 * @param string $text The text.
	 *
	 * @return bool True when a reader reads a word of it.
	 */
	public static function holdsWords(string $text): bool {
		return preg_match('/\pL/u', (string) preg_replace('/\{[^}]*\}/', '', $text)) === 1;
	}//end holdsWords()

	/**
	 * A field's value names, translated; anything that is not a string stays.
	 *
	 * @param array<int|string, mixed> $values Value => name.
	 *
	 * @return array<int|string, mixed> Value => name in the reader's language.
	 */
	private function translateValues(array $values): array {
		foreach ($values as $value => $name) {
			if (is_string($name) === true) {
				$values[$value] = $this->l10n->t($name);
			}
		}

		return $values;
	}//end translateValues()
}//end class
