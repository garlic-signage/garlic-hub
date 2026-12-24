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

namespace Tests\Unit\Framework\Utils\Html;

use App\Framework\Utils\Html\FieldType;
use App\Framework\Utils\Html\TextareaField;
use App\Framework\Utils\Html\TextareaRenderer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class TextareaRendererTest extends TestCase
{
	#[Group('units')]
	public function testTheValueIsTheContent(): void
	{
		$field = new TextareaField([
			'id' => 'place', 'type' => FieldType::TEXTAREA, 'name' => 'place', 'title' => 'the place', 'value' => "first\nsecond",
			'attributes' => ['rows' => 4]
		]);

		static::assertSame(
			"<textarea name=\"place\" id=\"place\" title=\"the place\" rows=\"4\" aria-describedby=\"error_place\">first\nsecond</textarea>",
			(new TextareaRenderer())->render($field)
		);
	}
}
