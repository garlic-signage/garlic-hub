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

namespace App\Modules\Player\Helper\MasterData;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Utils\Forms\AbstractBaseFormElementsCreator;
use App\Framework\Utils\FormParameters\BaseParameters;
use App\Framework\Utils\Html\FieldInterface;
use App\Framework\Utils\Html\FieldType;

class FormElementsCreator extends AbstractBaseFormElementsCreator
{
	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function createUIDField(int $UID, string $username): FieldInterface
	{
		$title = $this->translator->translate('username', 'main');

		return $this->formBuilder->createField([
			'type'       => FieldType::AUTOCOMPLETE,
			'id'         => BaseParameters::PARAMETER_UID,
			'name'       => BaseParameters::PARAMETER_UID,
			'title'      => $title,
			'label'      => $title,
			'value'      => $UID,
			'data-label' => $username
		]);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function createDescriptionField(string $value): FieldInterface
	{
		return $this->createPlayerField(FieldType::TEXTAREA, Parameters::PARAMETER_LOCATION_DESCRIPTION, $value, ['rows' => 4]);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function createTextField(string $name, string $value): FieldInterface
	{
		return $this->createPlayerField(FieldType::TEXT, $name, $value, ['maxlength' => 255]);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function createEmailField(string $name, string $value): FieldInterface
	{
		return $this->createPlayerField(FieldType::EMAIL, $name, $value, ['maxlength' => 254]);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function createCoordinateField(string $name, string $value, int $max): FieldInterface
	{
		return $this->createPlayerField(FieldType::NUMBER, $name, $value, ['min' => -$max, 'max' => $max, 'step' => 'any']);
	}

	/**
	 * @throws FrameworkException
	 */
	public function createHiddenPlayerIdField(int $value): FieldInterface
	{
		return $this->formBuilder->createField([
			'type'  => FieldType::HIDDEN,
			'id'    => 'player_id',
			'name'  => 'player_id',
			'value' => $value,
		]);
	}

	/**
	 * @param array<string,int|string> $attributes
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function createPlayerField(FieldType $type, string $name, string $value, array $attributes): FieldInterface
	{
		$title = $this->translator->translate($name, 'player');

		return $this->formBuilder->createField([
			'type'       => $type,
			'id'         => $name,
			'name'       => $name,
			'title'      => $title,
			'label'      => $title,
			'value'      => $value,
			'attributes' => $attributes
		]);
	}
}
