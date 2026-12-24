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

/**
 * Where the connects of the players are kept: the counterpart of ReportSource for what garlic-hub knows itself.
 */
interface ConnectSink
{
	/**
	 * The same batch can come again when it failed before.
	 *
	 * @param string $batch starts with its day
	 * @param iterable<array{player_id: string, connected_at: string, refresh: int}> $connects
	 * @throws CoreException when the batch has to come again
	 */
	public function take(string $batch, iterable $connects): void;
}
