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
use App\Framework\Http\Session;
use App\Framework\Localization\Translate\Translator;
use Doctrine\DBAL\Exception;

/**
 * The tabs of the administration: the areas of the user, the current one is marked. The layout puts the page below
 * them. Other pages have none, and neither has the editor of the templates: it needs the whole width.
 */
readonly class AdministrationMenuBuilder
{
	private const array PATHS = ['/users', '/templates', '/system'];
	private const string TEMPLATE_EDITOR = '/templates/composer';

	public function __construct(private Session $session, private Translator $translator, private AdministrationLinks $administrationLinks)
	{
	}

	/**
	 * @return list<array{LANG_ADMINISTRATION: string, areas: list<array{URL: string, LANG_MENU_POINT: string, is_active: bool}>}>
	 * @throws CoreException
	 * @throws FrameworkException
	 * @throws Exception
	 */
	public function build(string $currentPath): array
	{
		$user = $this->session->get('user');
		// the rights are asked only where tabs are possible
		if (!is_array($user) || $this->isBelow($currentPath, self::TEMPLATE_EDITOR) || !array_any(self::PATHS, fn(string $path): bool => $this->isBelow($currentPath, $path)))
			return [];

		$links  = $this->administrationLinks->build((int) ($user['UID'] ?? 0));
		$active = '';
		// /users/llm is below /users, too: the longest one is the area
		foreach ($links as $link)
		{
			if ($this->isBelow($currentPath, $link['LINK']) && strlen($link['LINK']) > strlen($active))
				$active = $link['LINK'];
		}
		if ($active === '')
			return [];

		return [[
			'LANG_ADMINISTRATION' => $this->translator->translate('administration', 'system'),
			'areas'               => array_map(static fn(array $link): array => [
				'URL'             => $link['LINK'],
				'LANG_MENU_POINT' => $link['LANG_AREA'],
				'is_active'       => $link['LINK'] === $active
			], $links)
		]];
	}

	private function isBelow(string $path, string $area): bool
	{
		return $path === $area || str_starts_with($path, $area . '/');
	}
}
