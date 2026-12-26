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

/**
 * The pictures for the logo and the favicon. The mediapool has them, the design page copies them: neither has to
 * know the other one.
 */
interface BrandingImageProvider
{
	/**
	 * @return array{path: string, extension: string, size: int}|null
	 *         null when it is no picture for a browser, its file is missing or the user may not read it
	 */
	public function findImage(string $mediaId): ?array;
}
