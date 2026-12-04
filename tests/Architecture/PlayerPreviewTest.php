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

namespace Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The player preview (public/js/player/preview) is a copy of the web player of garlic-player. It takes the SMIL index
 * from the URL only of the own origin when its index.html has the mark which scripts/player-builds/wasm.sh of
 * garlic-player sets. A copy by hand loses the mark without a sound: then a link with a foreign index runs its widgets
 * in the origin of the hub, with the session of whoever opens it.
 */
class PlayerPreviewTest extends TestCase
{
	private const string DIRECTORY = __DIR__ . '/../../public/js/player/preview/';

	public function testTheIndexHtmlIsMarkedForTheOwnOrigin(): void
	{
		$html = (string) file_get_contents(self::DIRECTORY . 'index.html');

		static::assertMatchesRegularExpression('#<meta\s+name="garlic-index-origin"\s+content="same"\s*/?>#', $html);
	}

	public function testThePlayerChecksTheMark(): void
	{
		$script = (string) file_get_contents(self::DIRECTORY . 'player.js');

		static::assertStringContainsString('meta[name="garlic-index-origin"]', $script);
	}
}
