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

namespace App\Modules\Player\Reports\Sinks;

use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\ReportStore;
use App\Modules\Player\Reports\ReportType;

final readonly class StoreConnectSink implements ConnectSink
{
	public function __construct(private ReportStore $store, private string $temporaryDirectory) {}

	public function take(string $batch, iterable $connects): void
	{
		if ($this->store->has(ReportType::CONNECT, $batch))
			return;

		ReportStore::createDirectory($this->temporaryDirectory);
		$rowsFile = $this->temporaryDirectory . '/' . ReportType::CONNECT->value . '-' . $batch . '.json';
		$rows     = @fopen($rowsFile, 'w');
		if ($rows === false)
			throw new CoreException($rowsFile . ' can not be written.');

		try
		{
			$size = 0;
			foreach ($connects as $connect)
			{
				$line = json_encode($connect) . "\n";
				if (fwrite($rows, $line) !== strlen($line))
					throw new CoreException($rowsFile . ' can not be written.');
				$size += strlen($line);
			}
			fclose($rows);
			if ($size > 0)
				$this->store->write(ReportType::CONNECT, $batch, $rowsFile);
		}
		finally
		{
			unlink($rowsFile);
		}
	}
}
