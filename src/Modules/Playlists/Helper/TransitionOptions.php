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

namespace App\Modules\Playlists\Helper;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Shared\Transitions\TransitionStore;

/**
 * The options of the select with the transitions of the settings, for a playlist and for an item.
 */
readonly class TransitionOptions
{
	public function __construct(private Translator $translator, private TransitionStore $transitionStore) {}

	/**
	 * @param string $inherit the key of the text for no own choice
	 * @return list<array{OPTION:string, LANG_OPTION:string, SELECTED:string}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function build(string $inherit, string $selected): array
	{
		$names   = $this->translator->translateArrayForOptions('transition_selects', 'playlists');
		// "none" is no key in an ini file
		$options = [TransitionChoice::INHERIT => $names[$inherit] ?? $inherit, TransitionChoice::NONE => $names['cut'] ?? 'cut'];
		foreach ($this->transitionStore->load()->transitions as $transition)
			$options[(string) $transition->id] = $transition->name;

		// a deleted transition is a cut
		if (!isset($options[$selected]))
			$selected = TransitionChoice::NONE;

		$result = [];
		foreach ($options as $value => $name)
			$result[] = ['OPTION' => (string) $value, 'LANG_OPTION' => $name, 'SELECTED' => (string) $value === $selected ? 'selected' : ''];

		return $result;
	}
}
