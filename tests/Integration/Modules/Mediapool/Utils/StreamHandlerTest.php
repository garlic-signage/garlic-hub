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

namespace Tests\Integration\Modules\Mediapool\Utils;

use App\Modules\Mediapool\Utils\Stream;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tests\Integration\Support\MediaWorkspace;

/**
 * A stream has no file: the hub never connects to it, so there is nothing to measure and the thumbnail is an icon.
 */
#[Group('io')]
class StreamHandlerTest extends TestCase
{
	private MediaWorkspace $workspace;
	private Stream $handler;

	protected function setUp(): void
	{
		parent::setUp();
		$this->workspace = new MediaWorkspace();
		$this->handler   = new Stream($this->workspace->config, $this->workspace->filesystem);
		$this->handler->setStoragePaths('mediapool');
	}

	protected function tearDown(): void
	{
		$this->workspace->remove();
		parent::tearDown();
	}

	public function testAStreamHasNoSizeAndNoDuration(): void
	{
		static::assertSame(0, $this->handler->getFileSize());
		static::assertSame(0.0, $this->handler->getDuration());
		static::assertSame([], $this->handler->getDimensions());
	}

	public function testTheThumbnailIsTheIconOfAStream(): void
	{
		$this->handler->createThumbnail('abc');

		static::assertSame(['abc.svg'], $this->workspace->listing('thumbs'));
		static::assertFileEquals($this->workspace->dir . '/public/images/icons/stream.svg', $this->workspace->dir . '/var/storage/mediapool/thumbs/abc.svg');
		static::assertSame('svg', $this->handler->getThumbExtension());
	}
}
