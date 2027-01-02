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

namespace App\Modules\System\Services;

/**
 * The logs of garlic-hub and of the web server with the older ones which logrotate keeps: module.log, module.log.1,
 * module.log.2.gz. A name from a request is only good when it is in this list, so no other file below var/ is reached.
 */
readonly class LogFiles
{
	public const string AREA_HUB = 'logs';
	public const string AREA_WEB = 'weblogs';
	/** a larger one is only for the download: it would not fit into the memory of a small device */
	public const int MAX_SHOWN_BYTES = 5 * 1024 * 1024;
	private const string NAME_PATTERN = '/^[a-z0-9_-]+\.log(\.\d+(\.gz)?)?$/iD';

	/** @var array<string,string> */
	private array $directories;

	public function __construct(string $logDir, string $weblogDir)
	{
		$this->directories = [self::AREA_HUB => $logDir, self::AREA_WEB => $weblogDir];
	}

	/**
	 * Every log with the newest file first.
	 *
	 * @return list<array{name:string, size:int, time:int}>
	 */
	public function list(string $area): array
	{
		$directory = $this->directories[$area] ?? '';
		if ($directory === '' || !is_dir($directory))
			return [];

		$names = array_filter(scandir($directory) ?: [], fn(string $name): bool => $this->isLog($directory, $name));
		natsort($names);

		$files = [];
		foreach ($names as $name)
			$files[] = ['name' => $name, 'size' => (int) filesize($directory . '/' . $name), 'time' => (int) filemtime($directory . '/' . $name)];

		return $files;
	}

	/**
	 * @return string|null the path of the file, null when there is no such log
	 */
	public function find(string $area, string $name): ?string
	{
		$directory = $this->directories[$area] ?? '';

		return $directory !== '' && $this->isLog($directory, $name) ? $directory . '/' . $name : null;
	}

	/**
	 * @return string|null the whole text, also of a compressed file, null when it is too large
	 */
	public function read(string $path): ?string
	{
		// reads a file which is not compressed as it is
		$file = gzopen($path, 'rb');
		if ($file === false)
			return '';

		$content = (string) stream_get_contents($file, self::MAX_SHOWN_BYTES + 1);
		gzclose($file);

		return strlen($content) > self::MAX_SHOWN_BYTES ? null : $content;
	}

	private function isLog(string $directory, string $name): bool
	{
		$path = $directory . '/' . $name;

		return preg_match(self::NAME_PATTERN, $name) === 1 && is_file($path) && !is_link($path) && is_readable($path);
	}
}
