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

namespace App\Shared\Transitions;

use App\Framework\Exceptions\CoreException;

/**
 * The transitions of the admin: transitions.json, beside the other changed settings in var/settings. So the index
 * of a player needs no query for them.
 */
readonly class TransitionStore
{
	private string $file;

	public function __construct(string $directory)
	{
		$this->file = $directory . '/transitions.json';
	}

	/**
	 * A transition which was written by hand and is invalid is left out.
	 */
	public function load(): TransitionList
	{
		$values = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
		if (!is_array($values))
			return new TransitionList();

		$transitions = [];
		foreach (is_array($values['transitions'] ?? null) ? $values['transitions'] : [] as $row)
		{
			// the variant of a barWipe was called direction
			if (is_array($row) && ($row['type'] ?? null) === TransitionType::BAR_WIPE->value)
				$row += ['variant' => $row['direction'] ?? null];

			$transition = is_array($row) && is_int($row['id'] ?? null) ? Transition::create($row['id'], $row) : null;
			if ($transition !== null)
				$transitions[] = $transition;
		}
		$ids = array_map(static fn(Transition $transition): int => $transition->id, $transitions);

		return new TransitionList(
			$transitions,
			is_int($values['default'] ?? null) ? $values['default'] : 0,
			max(is_int($values['next_id'] ?? null) ? $values['next_id'] : 1, 1, ...array_map(static fn(int $id): int => $id + 1, $ids))
		);
	}

	/**
	 * Written to a temporary file and renamed: an index never reads half a file.
	 *
	 * @throws CoreException
	 */
	public function save(TransitionList $list): void
	{
		$content   = json_encode([
			'default'     => $list->defaultId,
			'next_id'     => $list->nextId,
			'transitions' => array_map(static fn(Transition $transition): array => $transition->toValues(), $list->transitions)
		], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
		$directory = dirname($this->file);
		$temporary = $this->file . '.' . bin2hex(random_bytes(4)) . '.tmp';
		if ((!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory))
			|| @file_put_contents($temporary, $content) !== strlen($content)
			|| !@rename($temporary, $this->file))
		{
			@unlink($temporary);
			throw new CoreException('The transitions are not writable: ' . $this->file);
		}
	}
}
