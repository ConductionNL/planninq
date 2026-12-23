<?php

/**
 * The client's portal pages read in the reader's language.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Portal;

use OCA\Planninq\Portal\PortalContributionProvider;
use OCA\Planninq\Portal\PortalManifestWords;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/CatalogueContainer.php';

#[CoversClass(\OCA\Planninq\Portal\PortalManifestWords::class)]
#[CoversClass(\OCA\Planninq\Portal\PortalContributionProvider::class)]
final class PortalManifestWordsTest extends TestCase {
	use CatalogueContainer;

	/**
	 * Scenario: a Dutch portal reads the client's overview in Dutch.
	 *
	 * @return void
	 */
	public function testDutchPortalReadsDutch(): void {
		$manifest = $this->client(language: 'nl');

		self::assertSame(
			['Mijn project', 'Overzicht', 'Je afspraken', 'Mijn project', 'Alles over je project', 'Berichten', 'Je installaties'],
			$this->overviewWords(manifest: $manifest)
		);
		self::assertSame('Loopt', $manifest['collections'][0]['fieldConfigs']['status']['valueLabels']['active']);
		self::assertSame('Nu bezig', $manifest['collections'][1]['fieldConfigs']['status']['valueLabels']['in_progress']);
		self::assertSame('Gedaan', $manifest['collections'][2]['fieldConfigs']['status']['valueLabels']['done']);
		self::assertSame('In aanbouw', $manifest['collections'][3]['fieldConfigs']['status']['valueLabels']['installing']);
		self::assertSame(
			'{address} · in bedrijf vanaf {inServiceFrom} · garantie {warrantyYears} jaar',
			$this->installationsBlock(manifest: $manifest)['subtitleTemplate']
		);
		self::assertSame('{address} · geplaatst {installedOn} · {note}', $this->installationsBlock(manifest: $manifest)['subtitleTemplates']['in_use']);
	}//end testDutchPortalReadsDutch()

	/**
	 * Scenario: an English portal (?lang=en) reads the same pages in English.
	 *
	 * @return void
	 */
	public function testEnglishPortalReadsEnglish(): void {
		$manifest = $this->client(language: 'en');

		self::assertSame(
			['My project', 'Overview', 'Your appointments', 'My project', 'Everything about your project', 'Messages', 'Your installations'],
			$this->overviewWords(manifest: $manifest)
		);
		self::assertSame('Under way', $manifest['collections'][0]['fieldConfigs']['status']['valueLabels']['active']);
		self::assertSame('Happening now', $manifest['collections'][1]['fieldConfigs']['status']['valueLabels']['in_progress']);
		self::assertSame('Taken care of', $manifest['collections'][2]['fieldConfigs']['status']['valueLabels']['done']);
		self::assertSame('In use', $manifest['collections'][3]['fieldConfigs']['status']['valueLabels']['in_use']);
	}//end testEnglishPortalReadsEnglish()

	/**
	 * Every word the client reads is a catalogue key, so the parity gate holds
	 * every required language to it, and has a Dutch entry of its own.
	 *
	 * @return void
	 */
	public function testEveryClientWordIsInTheCatalogue(): void {
		$english = (new PortalContributionProvider())->getContribution(['audience' => 'customer']);
		$words   = [];
		$this->collect(node: $english, words: $words);

		$catalogue = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/en.json'), true)['translations'];
		$dutch     = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/nl.json'), true)['translations'];
		self::assertGreaterThan(15, count($words));
		foreach (array_unique($words) as $word) {
			self::assertArrayHasKey($word, $catalogue, 'not in l10n/en.json: ' . $word);
			self::assertNotSame($word, ($dutch[$word] ?? $word), 'no Dutch for: ' . $word);
		}
	}//end testEveryClientWordIsInTheCatalogue()

	/**
	 * A sentence of places only, such as the access note's '{accessNote}', is no word to translate.
	 *
	 * @return void
	 */
	public function testASentenceOfPlacesOnlyStays(): void {
		self::assertFalse(PortalManifestWords::holdsWords(text: '{accessNote}'));
		self::assertFalse(PortalManifestWords::holdsWords(text: '{address} · {note}'));
		self::assertTrue(PortalManifestWords::holdsWords(text: '{address} · placed {installedOn}'));

		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->never())->method('t');
		$words = new PortalManifestWords(l10n: $l10n);
		self::assertSame(['subtitleTemplate' => '{accessNote}'], $words->translate(manifest: ['subtitleTemplate' => '{accessNote}']));
	}//end testASentenceOfPlacesOnlyStays()

	/**
	 * Only words are translated: ids, fields, tones and other values stay.
	 *
	 * @return void
	 */
	public function testOnlyWordsAreTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => strtoupper($text));

		$manifest = (new PortalManifestWords(l10n: $l10n))->translate(
			manifest: [
				'label' => 'Steps',
				'pages' => [['id' => 'steps', 'group' => 'My project', 'blocks' => [['type' => 'cta', 'page' => 'steps', 'label' => 'Go']]]],
				'fieldConfigs' => ['status' => ['valueLabels' => ['open' => 'Planned', 'n' => 3]]],
				'statusTones' => ['open' => 'neutral'],
				'subtitleTemplate' => '{a} · from {b}',
				'subtitleTemplates' => ['in_use' => 'placed {c}'],
				'subtitleField' => 'description',
			]
		);

		self::assertSame(
			[
				'label' => 'STEPS',
				'pages' => [['id' => 'steps', 'group' => 'MY PROJECT', 'blocks' => [['type' => 'cta', 'page' => 'steps', 'label' => 'GO']]]],
				'fieldConfigs' => ['status' => ['valueLabels' => ['open' => 'PLANNED', 'n' => 3]]],
				'statusTones' => ['open' => 'neutral'],
				'subtitleTemplate' => '{A} · FROM {B}',
				'subtitleTemplates' => ['in_use' => 'PLACED {C}'],
				'subtitleField' => 'description',
			],
			$manifest
		);
	}//end testOnlyWordsAreTranslated()

	/**
	 * The contractor manifest is not run through the translator.
	 *
	 * @return void
	 */
	public function testContractorManifestIsUnchanged(): void {
		$plain      = (new PortalContributionProvider())->getContribution(['audience' => 'external-employee']);
		$translated = (new PortalContributionProvider(container: $this->catalogueContainer(language: 'nl')))
			->getContribution(['audience' => 'external-employee']);

		self::assertSame($plain, $translated);
	}//end testContractorManifestIsUnchanged()

	/**
	 * The client manifest as a reader of `$language` gets it.
	 *
	 * @param string $language The catalogue.
	 *
	 * @return array<string, mixed> The manifest.
	 */
	private function client(string $language): array {
		$provider = new PortalContributionProvider(container: $this->catalogueContainer(language: $language));

		return (array)$provider->getContribution(['audience' => 'customer']);
	}//end client()

	/**
	 * The manifest label, then the overview's label and its block labels.
	 *
	 * @param array<string, mixed> $manifest The manifest.
	 *
	 * @return array<int, string> The words in order.
	 */
	private function overviewWords(array $manifest): array {
		$overview = $manifest['pages'][0];
		$words    = [$manifest['label'], $overview['label']];
		foreach ($overview['blocks'] as $block) {
			if (isset($block['label']) === true) {
				$words[] = $block['label'];
			}
		}

		return $words;
	}//end overviewWords()

	/**
	 * The overview's installations block.
	 *
	 * @param array<string, mixed> $manifest The manifest.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function installationsBlock(array $manifest): array {
		foreach ($manifest['pages'][0]['blocks'] as $block) {
			if (($block['collection'] ?? '') === 'clientInstallations') {
				return $block;
			}
		}

		self::fail('the overview lists the installations');
	}//end installationsBlock()

	/**
	 * Every label, group, value name and sub line in a manifest.
	 *
	 * @param mixed              $node  A manifest node.
	 * @param array<int, string> $words Collected so far.
	 *
	 * @return void
	 */
	private function collect(mixed $node, array &$words): void {
		if (is_array($node) === false) {
			return;
		}

		foreach ($node as $key => $value) {
			if (in_array($key, ['valueLabels', 'subtitleTemplates'], true) === true && is_array($value) === true) {
				array_push($words, ...array_values($value));
				continue;
			}

			if (in_array($key, ['label', 'group', 'subtitleTemplate'], true) === true && is_string($value) === true && PortalManifestWords::holdsWords(text: $value) === true) {
				$words[] = $value;
				continue;
			}

			$this->collect(node: $value, words: $words);
		}
	}//end collect()
}//end class
