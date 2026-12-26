<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

namespace App\Modules\Playlists\Helper;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;

/**
 * The options of the select with the transitions, for a playlist and for an item.
 */
final class TransitionOptions
{
	/**
	 * @param string $inherit the key of the text for no own transition
	 * @return list<array{OPTION:string, LANG_OPTION:string, SELECTED:string}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public static function build(Translator $translator, string $inherit, ?TransitionType $selected = null): array
	{
		$names = $translator->translateArrayForOptions('transition_selects', 'playlists');

		return array_map(static function (TransitionType $type) use ($names, $inherit, $selected): array
		{
			// "none" is no key in an ini file
			$key = match ($type)
			{
				TransitionType::INHERIT => $inherit,
				TransitionType::NONE    => 'cut',
				default                 => $type->value
			};

			return ['OPTION' => $type->value, 'LANG_OPTION' => $names[$key] ?? $key, 'SELECTED' => $type === $selected ? 'selected' : ''];
		}, TransitionType::cases());
	}
}
