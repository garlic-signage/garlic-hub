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

namespace Tests\Integration\Modules\Player\Index;

use App\Modules\Player\Enums\PlayerStatus;
use Imagick;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The pictures of the branding page for the players without content.
 */
#[Group('acl')]
class PlaceholderIndexTest extends PlayerIndexTestCase
{
	/** the first 32 characters of the sha256 of the uuid */
	private function player(string $uuid = self::UUID): string
	{
		return substr(hash('sha256', $uuid), 0, 32);
	}

	/**
	 * @param array<string,bool|string> $values
	 */
	private function giveBranding(array $values): void
	{
		mkdir($this->directory . '/settings');
		file_put_contents($this->directory . '/settings/branding.json', (string) json_encode($values + ['revision' => 3]));
	}

	private function givePicture(string $name, string $color = '#0000ff', int $width = 400, int $height = 200): void
	{
		@mkdir($this->directory . '/public/var/branding', 0775, true);
		$image = new Imagick();
		$image->newImage($width, $height, $color, 'jpeg');
		$image->writeImage($this->directory . '/public/var/branding/' . $name);
	}

	private function request(): string
	{
		return $this->service()->handleIndexRequest(2, self::AGENT, [], false);
	}

	/**
	 * @return array{int,int} the rows between which the picture has red text
	 */
	private function redRows(string $file): array
	{
		$image  = new Imagick($file);
		$width  = $image->getImageWidth();
		$rows   = [];
		/** @var list<int> $pixels */
		$pixels = $image->exportImagePixels(0, 0, $width, $image->getImageHeight(), 'RGB', Imagick::PIXEL_CHAR);
		for ($i = 0, $count = count($pixels); $i < $count; $i += 3)
		{
			if ($pixels[$i] > 180 && $pixels[$i + 1] < 80 && $pixels[$i + 2] < 80)
				$rows[] = intdiv($i, 3 * $width);
		}
		static::assertNotSame([], $rows, 'There is no text on the picture.');

		return [min($rows), max($rows)];
	}

	/**
	 * @return array<string,array{PlayerStatus,string}>
	 */
	public static function states(): array
	{
		return [
			'not released'     => [PlayerStatus::UNRELEASED, 'unreleased'],
			'without playlist' => [PlayerStatus::RELEASED, 'no_playlist']
		];
	}

	#[DataProvider('states')]
	public function testAPictureWithoutTheIdIsTheSameFileForAllPlayers(PlayerStatus $status, string $name): void
	{
		$this->giveBranding([$name => $name . '-2.jpg']);
		$this->givePicture($name . '-2.jpg');
		$this->givePlayer($status->value);

		$path = $this->request();

		static::assertSame('/public/var/branding/' . $name . '-3.smil', $this->relative($path));
		$content = (string) file_get_contents($path);
		static::assertSame(3, substr_count($content, 'src="var/branding/' . $name . '-2.jpg"'));
		static::assertStringNotContainsString('smil/defaults', $content);
	}

	#[DataProvider('states')]
	public function testTheIdIsAlsoOnThePictureOfGarlicHub(PlayerStatus $status, string $name): void
	{
		$this->giveBranding(['show_player_id' => true, 'text_color' => '#ff0000']);
		$this->givePlayer($status->value);

		$path = $this->request();

		$base = $name . '-3-' . $this->player();
		static::assertSame('/public/var/branding/' . $base . '.smil', $this->relative($path));
		static::assertStringContainsString('src="var/branding/' . $base . '.jpg"', (string) file_get_contents($path));
		$picture = $this->directory . '/public/var/branding/' . $base . '.jpg';
		static::assertSame([1920, 1080, IMAGETYPE_JPEG], array_slice((array) getimagesize($picture), 0, 3));
		static::assertGreaterThan(900, $this->redRows($picture)[0]);
	}

	/**
	 * A picture of 400 x 200: the box is 19 high and has 10 to the edges.
	 *
	 * @return array<string,array{string,string,int,int}>
	 */
	public static function positions(): array
	{
		return ['top left' => ['top', 'left', 10, 20], 'middle' => ['middle', 'center', 200, 100], 'bottom right' => ['bottom', 'right', 389, 180]];
	}

	/**
	 * @param int $x a column of the box
	 * @param int $y the row in the middle of the box
	 */
	#[DataProvider('positions')]
	public function testTheIdIsInABoxAtItsPosition(string $position, string $alignment, int $x, int $y): void
	{
		$this->giveBranding(['no_playlist' => 'no_playlist-3.jpg', 'show_player_id' => true, 'text_position' => $position, 'text_align' => $alignment, 'text_color' => '#ff0000']);
		$this->givePicture('no_playlist-3.jpg');
		$this->givePlayer(PlayerStatus::RELEASED->value);

		$file          = substr($this->request(), 0, -5) . '.jpg';
		[$first, $last] = $this->redRows($file);

		static::assertEqualsWithDelta($y, ($first + $last) / 2, 2);
		$image = new Imagick($file);
		// 60 % black on the blue of the picture, in the row above the text
		static::assertEqualsWithDelta(102, $image->getImagePixelColor($alignment === 'center' ? $x : $x + ($alignment === 'left' ? 4 : -4), $y - 8)->getColor()['b'], 25);
		static::assertGreaterThan(230, $image->getImagePixelColor($x, $y - 14)->getColor()['b'], 'Outside of the box is the picture.');
		if ($alignment !== 'center')
			static::assertGreaterThan(200, $image->getImagePixelColor($alignment === 'left' ? 5 : 394, $y)->getColor()['b'], 'There is a margin at the edge.');
	}

	public function testANewPlayerHasItsOwnIdOnThePicture(): void
	{
		$this->givePlayer(PlayerStatus::UNRELEASED->value, 0, 'another-uuid', 41);
		$this->giveBranding(['show_player_id' => true]);

		$new = (string) file_get_contents(substr($this->request(), 0, -5) . '.jpg');

		// the same picture again, now with the player of the database
		static::assertSame(42, (int) $this->playerRow()['player_id']);
		array_map(unlink(...), glob($this->directory . '/public/var/branding/*') ?: []);
		$this->connection->executeStatement('UPDATE player SET status = ? WHERE player_id = 42', [PlayerStatus::UNRELEASED->value]);
		static::assertSame($new, (string) file_get_contents(substr($this->request(), 0, -5) . '.jpg'));
	}

	public function testThePictureIsCreatedOnlyOnce(): void
	{
		$this->giveBranding(['show_player_id' => true]);
		$this->givePlayer(PlayerStatus::RELEASED->value);
		$picture = substr($this->request(), 0, -5) . '.jpg';
		file_put_contents($picture, 'the first one');

		$this->request();

		static::assertSame('the first one', file_get_contents($picture));
	}

	public function testABrokenPictureGivesTheDefaultAndAnEntryInTheLog(): void
	{
		$this->giveBranding(['no_playlist' => 'no_playlist-3.jpg', 'show_player_id' => true]);
		$this->givePlayer(PlayerStatus::RELEASED->value);

		static::assertSame('/public/smil/defaults/released.smil', $this->relative($this->request()));
		static::assertTrue($this->logs->hasErrorThatContains('Placeholder of the branding failed'));
	}
}
