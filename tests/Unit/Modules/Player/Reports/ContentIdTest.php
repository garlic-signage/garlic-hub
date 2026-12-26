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

namespace Tests\Unit\Modules\Player\Reports;

use App\Modules\Player\Reports\ContentId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class ContentIdTest extends TestCase
{
	/**
	 * @return array<string,array{string,string,string,int,int}>
	 */
	public static function contentIds(): array
	{
		return [
			'a file'                  => ['2-17-e572fb', 'e572fb', 'e572fb', 17, 2],
			'a file with digits only' => ['2-17-123', '123', '123', 17, 2],
			'a template'              => ['2-17', 'item17', '', 17, 2],
			'an old file'             => ['e572fb', 'e572fb', 'e572fb', 0, 0],
			'an old template'         => ['item17', 'item17', '', 17, 0],
			'from another system'     => ['spot-17', 'spot-17', 'spot-17', 0, 0],
			'a line break'            => ["2-17\n", "2-17\n", "2-17\n", 0, 0],
		];
	}

	#[Group('units')]
	#[DataProvider('contentIds')]
	public function testTheNewAndTheOldIdsAreRead(string $contentId, string $medium, string $checksum, int $itemId, int $playlistId): void
	{
		$id = ContentId::of($contentId);

		static::assertSame([$medium, $checksum, $itemId, $playlistId], [$id->medium, $id->checksum, $id->itemId, $id->playlistId]);
	}
}
