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

namespace App\Modules\Playlists\Helper\ItemSettings;

use App\Modules\Playlists\Helper\ExportSmil\Utils\Properties;
use App\Modules\Playlists\Helper\ItemFit;
use App\Modules\Playlists\Helper\Transition;

/**
 * Checks the settings sent by the editor and reduces them to the known ones. The editor sends only the fields it has:
 * a missing one stays as it is. A wrong value rejects the whole input.
 */
class Schema
{
	private const array SWITCHES = ['disabled', 'locked', 'loggable'];

	/**
	 * @param array<mixed> $input
	 * @return array{disabled?:bool, locked?:bool, loggable?:bool, fit?:string, media_align?:string, transition?:Transition}|null null when the input is invalid
	 */
	public function parse(array $input): ?array
	{
		$settings = [];
		foreach (self::SWITCHES as $key)
		{
			if (!array_key_exists($key, $input))
				continue;

			if (!is_bool($input[$key]))
				return null;

			$settings[$key] = $input[$key];
		}

		if (array_key_exists('fit', $input))
		{
			if (!is_string($input['fit']) || ItemFit::tryFrom($input['fit']) === null)
				return null;

			$settings['fit'] = $input['fit'];
		}

		if (array_key_exists('media_align', $input))
		{
			if (!is_string($input['media_align']) || !in_array($input['media_align'], Properties::MEDIA_ALIGNS, true))
				return null;

			$settings['media_align'] = $input['media_align'];
		}

		if (array_key_exists('transition', $input))
		{
			$transition = Transition::create($input['transition'], $input['transition_duration'] ?? null);
			if ($transition === null)
				return null;

			$settings['transition'] = $transition;
		}

		return $settings;
	}
}
