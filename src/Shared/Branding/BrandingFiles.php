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

namespace App\Shared\Branding;

use App\Framework\Exceptions\CoreException;

/**
 * The files of the design in public/var/branding, the web server delivers them.
 */
readonly class BrandingFiles
{
	private const string URL = '/var/branding/';

	public function __construct(private string $directory) {}

	public function url(string $name): string
	{
		return self::URL . $name;
	}

	public function exists(string $name): bool
	{
		return is_file($this->path($name));
	}

	/**
	 * Written to a temporary file and renamed: a browser never gets half a file.
	 *
	 * @throws CoreException
	 */
	public function write(string $name, string $content): void
	{
		$this->create();
		$path      = $this->path($name);
		$temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
		if (@file_put_contents($temporary, $content) !== strlen($content) || !@rename($temporary, $path))
		{
			@unlink($temporary);
			throw new CoreException('Branding file is not writable: ' . $path);
		}
	}

	/**
	 * One of these files or an image of the mediapool.
	 *
	 * @param string $source the whole path
	 * @throws CoreException
	 */
	public function read(string $source): string
	{
		$content = @file_get_contents($source);

		return $content !== false ? $content : throw new CoreException('Branding file is not readable: ' . $source);
	}

	/**
	 * Removes the files of the revisions before and the ones created for the players.
	 *
	 * @param list<string> $names the files which stay
	 */
	public function removeAllExcept(array $names): void
	{
		foreach (glob($this->path('*')) ?: [] as $file)
		{
			if (is_file($file) && !in_array(basename($file), $names, true))
				@unlink($file);
		}
	}

	/**
	 * @throws CoreException
	 */
	private function create(): void
	{
		// a parallel request may create it, too
		if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory))
			throw new CoreException('Branding directory can not be created: ' . $this->directory);
	}

	public function path(string $name): string
	{
		return $this->directory . '/' . $name;
	}
}
