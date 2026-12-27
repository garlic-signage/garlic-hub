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

namespace App\Shared\Llm;

use App\Framework\Exceptions\CoreException;

/**
 * The internal addresses an admin has released for LLMs (LlmAllowlist), by company: llm_networks.json, beside the
 * other changed settings in var/settings. Without the file, or with a broken one, nothing is released.
 */
readonly class LlmNetworkStore
{
	private string $file;

	public function __construct(string $directory)
	{
		$this->file = $directory . '/llm_networks.json';
	}

	/**
	 * @return list<string>
	 */
	public function load(int $companyId): array
	{
		return $this->loadAll()[$companyId] ?? [];
	}

	/**
	 * Replaces the addresses of the company, the ones of the others stay. Written to a temporary file and renamed: a
	 * request never reads half a file.
	 *
	 * @param list<string> $networks
	 * @throws CoreException
	 */
	public function save(int $companyId, array $networks): void
	{
		$companies = [$companyId => $networks] + $this->loadAll();
		ksort($companies);
		$content   = json_encode($companies, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
		$directory = dirname($this->file);
		$temporary = $this->file . '.' . bin2hex(random_bytes(4)) . '.tmp';
		if ((!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory))
			|| @file_put_contents($temporary, $content) !== strlen($content)
			|| !@rename($temporary, $this->file))
		{
			@unlink($temporary);
			throw new CoreException('The internal addresses are not writable: ' . $this->file);
		}
	}

	/**
	 * @return array<int,list<string>> by company
	 */
	private function loadAll(): array
	{
		$values = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;

		$companies = [];
		foreach (is_array($values) ? $values : [] as $companyId => $networks)
		{
			if (is_int($companyId) && is_array($networks))
				$companies[$companyId] = array_values(array_filter($networks, is_string(...)));
		}

		return $companies;
	}
}
