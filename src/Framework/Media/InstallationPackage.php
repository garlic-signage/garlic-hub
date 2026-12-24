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

namespace App\Framework\Media;

/**
 * The files which install software on a player: finfo does not know them all or calls them a ZIP archive, so their
 * extension decides. The player or its supervisor knows what to do with them, the hub only hands them over.
 */
final class InstallationPackage
{
	public const array MIME_TYPES = [
		'apk' => 'application/vnd.android.package-archive',
		'pkg' => 'application/x-pkg',
		'exe' => 'application/vnd.microsoft.portable-executable',
		'dmg' => 'application/x-apple-diskimage',
		'xz'  => 'application/x-xz',
	];

	/**
	 * @return string|null null when the name is not the one of a package
	 */
	public static function mimeTypeOf(string $fileName): ?string
	{
		return self::MIME_TYPES[strtolower(pathinfo($fileName, PATHINFO_EXTENSION))] ?? null;
	}
}
