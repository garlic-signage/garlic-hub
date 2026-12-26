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

namespace App\Shared\Transitions;

/**
 * A transition as the admin defined it in the settings. The media only name it by its id, the index has the definition.
 */
final readonly class Transition
{
	public const float MIN_DURATION    = 0.1;
	public const float MAX_DURATION    = 10.0;
	public const string DEFAULT_COLOR  = '#000000';
	private const string NAME_PATTERN  = '/^\P{C}{1,50}$/uD';
	private const string COLOR_PATTERN = '/^#[0-9a-f]{6}$/D';

	private function __construct(
		public int $id,
		public string $name,
		public TransitionType $type,
		public ?TransitionVariant $variant,
		public bool $isReverse,
		public string $color,
		public float $duration
	) {}

	/**
	 * @param array<mixed> $values name, type, duration in seconds, variant and reverse for a wipe (without a variant
	 *        the first one of the type) or color (#rrggbb) for a fade
	 * @return self|null null when a value is invalid
	 */
	public static function create(int $id, array $values): ?self
	{
		$text      = static fn(string $key, string $default = ''): string => is_string($values[$key] ?? null) ? trim($values[$key]) : $default;
		$name      = $text('name');
		$type      = TransitionType::tryFrom($text('type'));
		$variants  = $type?->variants() ?? [];
		$variant   = isset($values['variant']) ? TransitionVariant::tryFrom($text('variant')) : ($variants[0] ?? null);
		$isReverse = $type?->isReversible() === true && in_array($values['reverse'] ?? false, [true, '1'], true);
		$color     = $type === TransitionType::FADE_COLOR ? strtolower($text('color')) : self::DEFAULT_COLOR;
		$duration  = $values['duration'] ?? null;

		if ($id < 1 || $type === null || ($variants !== [] && !in_array($variant, $variants, true)) || preg_match(self::NAME_PATTERN, $name) !== 1 || preg_match(self::COLOR_PATTERN, $color) !== 1)
			return null;
		if (!is_numeric($duration) || $duration < self::MIN_DURATION || $duration > self::MAX_DURATION)
			return null;

		return new self($id, $name, $type, $variants === [] ? null : $variant, $isReverse, $color, (float) $duration);
	}

	/**
	 * @return array{id:int, name:string, type:string, variant:string|null, reverse:bool, color:string, duration:float}
	 */
	public function toValues(): array
	{
		return ['id' => $this->id, 'name' => $this->name, 'type' => $this->type->value, 'variant' => $this->variant?->value, 'reverse' => $this->isReverse, 'color' => $this->color, 'duration' => $this->duration];
	}

	/**
	 * The media name every transition as transIn and, with "-out", as transOut (see TransitionChoice). Only a fade through
	 * a color has a second definition: the medium before has to go into the color. For the others there is no transOut.
	 *
	 * @return list<string>
	 */
	public function toSmil(string $xmlId): array
	{
		$duration = 'dur="' . $this->duration . 's"';
		if ($this->type === TransitionType::FADE_COLOR)
			return [
				'<transition xml:id="' . $xmlId . '" type="fade" subtype="fadeFromColor" fadeColor="' . $this->color . '" ' . $duration . ' />',
				'<transition xml:id="' . $xmlId . '-out" type="fade" subtype="fadeToColor" fadeColor="' . $this->color . '" ' . $duration . ' />'
			];

		$variant = $this->variant === null ? '' : $this->variant->toAttributes($this->isReverse) . ' ';

		return ['<transition xml:id="' . $xmlId . '" type="' . $this->type->value . '" ' . $variant . $duration . ' />'];
	}
}
