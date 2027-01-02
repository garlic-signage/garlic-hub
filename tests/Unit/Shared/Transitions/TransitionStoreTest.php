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

namespace Tests\Unit\Shared\Transitions;

use App\Framework\Exceptions\CoreException;
use App\Shared\Transitions\Transition;
use App\Shared\Transitions\TransitionList;
use App\Shared\Transitions\TransitionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The file can be written by hand, so reading it has to cope with everything.
 */
#[Group('units')]
class TransitionStoreTest extends TestCase
{
	private const array FADE = ['name' => 'Überblenden', 'type' => 'fade', 'duration' => 1.5];

	private string $base;
	private string $directory;
	private TransitionStore $store;

	protected function setUp(): void
	{
		parent::setUp();
		$this->base      = sys_get_temp_dir() . '/garlic-hub-transitions-' . bin2hex(random_bytes(4));
		$this->directory = $this->base . '/var/settings';
		$this->store     = new TransitionStore($this->directory);
		mkdir($this->base);
	}

	protected function tearDown(): void
	{
		foreach ([...$this->files(), $this->base . '/var'] as $file)
			if (is_file($file))
				unlink($file);
		foreach ([$this->directory . '/transitions.json', $this->directory, $this->base . '/var', $this->base] as $directory)
			if (is_dir($directory))
				rmdir($directory);
		parent::tearDown();
	}

	/**
	 * @return list<string>
	 */
	private function files(): array
	{
		return glob($this->directory . '/{,.}*', GLOB_BRACE) ?: [];
	}

	/**
	 * @return list<string> without the directories . and ..
	 */
	private function fileNames(): array
	{
		return array_values(array_diff(array_map(basename(...), $this->files()), ['.', '..']));
	}

	private function write(string $content): void
	{
		mkdir($this->directory, 0775, true);
		file_put_contents($this->directory . '/transitions.json', $content);
	}

	/**
	 * @param array<string,mixed> $values
	 */
	private function transition(int $id, array $values): Transition
	{
		$transition = Transition::create($id, $values);
		static::assertNotNull($transition);

		return $transition;
	}

	/**
	 * @throws CoreException
	 */
	public function testTheSavedTransitionsAreLoadedAgain(): void
	{
		$list = new TransitionList([$this->transition(2, self::FADE), $this->transition(5, ['name' => 'Iris', 'type' => 'irisWipe', 'variant' => 'diamond', 'reverse' => true, 'duration' => 2])], 5, 9);

		$this->store->save($list);

		static::assertEquals($list, $this->store->load());
	}

	/**
	 * An admin can read and change the file. No temporary file stays.
	 *
	 * @throws CoreException
	 */
	public function testTheFileIsReadable(): void
	{
		$this->store->save(new TransitionList());
		$this->store->save(new TransitionList([$this->transition(1, self::FADE)], 1, 2));

		static::assertSame(['transitions.json'], $this->fileNames());
		static::assertSame(<<<'JSON'
			{
			    "default": 1,
			    "next_id": 2,
			    "transitions": [
			        {
			            "id": 1,
			            "name": "Überblenden",
			            "type": "fade",
			            "variant": null,
			            "reverse": false,
			            "color": "#000000",
			            "duration": 1.5
			        }
			    ]
			}

			JSON, file_get_contents($this->directory . '/transitions.json'));
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function provideFilesWithoutTransitions(): array
	{
		return [
			'empty'               => [''],
			'no JSON'             => ['{"default": 1,'],
			'no object'           => ['7'],
			'nothing in it'       => ['{}'],
			'wrong types'         => ['{"default": "1", "next_id": "7", "transitions": "fade"}'],
			'a next id too small' => ['{"next_id": -3, "transitions": []}'],
		];
	}

	#[DataProvider('provideFilesWithoutTransitions')]
	public function testAFileWithoutTransitionsIsAnEmptyList(string $content): void
	{
		$this->write($content);

		static::assertEquals(new TransitionList([], 0, 1), $this->store->load());
	}

	public function testWithoutAFileTheListIsEmpty(): void
	{
		static::assertEquals(new TransitionList([], 0, 1), $this->store->load());
	}

	public function testInvalidTransitionsAreLeftOut(): void
	{
		$this->write((string) json_encode(['default' => 3, 'next_id' => 20, 'transitions' => [
			'fade',
			self::FADE,
			['id' => '1'] + self::FADE,
			['id' => 2, 'name' => 'Unknown', 'type' => 'explosion', 'duration' => 1],
			['id' => 3] + self::FADE
		]]));

		static::assertEquals(new TransitionList([$this->transition(3, self::FADE)], 3, 20), $this->store->load());
	}

	/**
	 * A playlist may still name a deleted transition, so an id must not come twice: the next one is behind all others.
	 */
	public function testTheNextIdIsBehindAllOthers(): void
	{
		$this->write((string) json_encode(['next_id' => 4, 'transitions' => [['id' => 7] + self::FADE, ['id' => 3] + self::FADE]]));

		static::assertSame(8, $this->store->load()->nextId);
	}

	/**
	 * The variant of a barWipe was called direction. For every other type it means nothing.
	 */
	public function testTheFormerDirectionOfABarWipeIsItsVariant(): void
	{
		$this->write((string) json_encode(['transitions' => [
			['id' => 1, 'name' => 'Old', 'type' => 'barWipe', 'direction' => 'topToBottom', 'duration' => 1],
			['id' => 2, 'name' => 'New', 'type' => 'barWipe', 'variant' => 'rightToLeft', 'direction' => 'topToBottom', 'duration' => 1],
			['id' => 3, 'name' => 'Iris', 'type' => 'irisWipe', 'direction' => 'diamond', 'duration' => 1]
		]]));

		static::assertSame(['topToBottom', 'rightToLeft', 'rectangle'], array_map(static fn(Transition $transition): ?string => $transition->variant?->value, $this->store->load()->transitions));
	}

	public function testADirectoryWhichCanNotBeCreatedIsAnError(): void
	{
		file_put_contents($this->base . '/var', 'a file');

		$this->expectException(CoreException::class);
		$this->expectExceptionMessage('The transitions are not writable: ' . $this->directory . '/transitions.json');
		$this->store->save(new TransitionList());
	}

	/**
	 * The temporary file goes when it can not take the place of the real one.
	 */
	public function testAFailedSaveLeavesNoTemporaryFile(): void
	{
		mkdir($this->directory . '/transitions.json', 0775, true);

		try
		{
			$this->store->save(new TransitionList());
			static::fail('Expected a CoreException');
		}
		catch (CoreException)
		{
			static::assertSame(['transitions.json'], $this->fileNames());
		}
	}
}
