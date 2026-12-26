<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2026 Nikolaos Sagiadinos <garlic@saghiadinos.de>
 This file is part of the garlic-hub source code

 This program is free software: you can redistribute it and/or modify
 it under the terms of the GNU Affero General Public License, version 3,
 as published by the Free Software Foundation.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU Affero General Public License for more details.

 You should have received a copy of the GNU Affero General Public License
 along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/
declare(strict_types=1);

namespace App\Shared\Layout;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Locales\Locales;
use App\Framework\Localization\Translate\Translator;

/**
 * The online help of a page: /player/device-management/5 has the file translations/<language>/help/player.html and opens it at
 * the section help-device-management. A page without a file has no help. See docs/online-help.md.
 */
readonly class HelpBuilder
{
	/** in the texts of the help */
	private const string PRODUCT_NAME = '{PRODUCT_NAME}';
	private const string FALLBACK_LANGUAGE = 'en';
	/** the editor of a template in a playlist is the one of the templates */
	private const array SHARED_FILES = ['playlist-item' => 'templates'];

	public function __construct(private string $translationDir, private Locales $locales, private Translator $translator) {}

	/**
	 * @return list<array{CONTENT: string, LANGUAGE: string, TOPIC: string, LANG_HELP: string, LANG_CLOSE: string}> empty without a help
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function build(string $path, string $productName): array
	{
		if (preg_match('#^/([a-z-]+)(?:/([a-z-]+))?(?:/|$)#', $path, $matches) !== 1)
			return [];

		$page = self::SHARED_FILES[$matches[1]] ?? $matches[1];
		foreach (array_unique([$this->locales->getLanguageCode(), self::FALLBACK_LANGUAGE]) as $language)
		{
			$file = $this->translationDir . '/' . $language . '/help/' . $page . '.html';
			if (!is_file($file))
				continue;

			return [[
				'CONTENT'    => str_replace(self::PRODUCT_NAME, htmlspecialchars($productName), (string) file_get_contents($file)),
				'LANGUAGE'   => $language,
				'TOPIC'      => $matches[2] ?? '',
				'LANG_HELP'  => $this->translator->translate('help', 'menu'),
				'LANG_CLOSE' => $this->translator->translate('close', 'main')
			]];
		}

		return [];
	}
}
