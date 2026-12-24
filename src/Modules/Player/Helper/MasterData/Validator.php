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
use App\Framework\Exceptions\ModuleException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Utils\FormParameters\BaseParameters;
use App\Framework\Validation\BaseValidator;

class Validator extends BaseValidator
{
	public function __construct(Translator $translator, private readonly Parameters $parameters)
	{
		parent::__construct($translator);
	}

	/**
	 * @return string[]
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function validateUserInput(): array
	{
		$errors = [];

		if ($this->parameters->hasParameter(BaseParameters::PARAMETER_UID) && $this->parameters->getValueOfParameter(BaseParameters::PARAMETER_UID) <= 0)
			$errors[] = $this->translator->translate('no_owner', 'player');

		$email = (string) $this->parameters->getValueOfParameter(Parameters::PARAMETER_OWNER_EMAIL);
		if ($email !== '' && !$this->isEmail($email))
			$errors[] = $this->translator->translate('invalid_owner_email', 'player');

		$longitude = (string) $this->parameters->getValueOfParameter(Parameters::PARAMETER_LOCATION_LONGITUDE);
		$latitude  = (string) $this->parameters->getValueOfParameter(Parameters::PARAMETER_LOCATION_LATITUDE);

		// one coordinate alone is no place
		if (($longitude !== '' || $latitude !== '') && (!$this->isCoordinate($longitude, 180) || !$this->isCoordinate($latitude, 90)))
			$errors[] = $this->translator->translate('invalid_coordinates', 'player');

		return $errors;
	}

	private function isCoordinate(string $value, int $max): bool
	{
		return preg_match('/^-?\d{1,3}(\.\d{1,15})?$/D', $value) === 1 && abs((float) $value) <= $max;
	}
}
