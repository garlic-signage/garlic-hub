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

namespace Tests\Integration\Modules\Player\Controller;

use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Controller\ShowMasterDataController;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;
use Slim\Flash\Messages;

/**
 * The page /player/master-data/{id} with the owner and the location of a player, stored through the real
 * validation and the database.
 */
#[Group('acl')]
class ShowMasterDataControllerTest extends PlayerControllerTestCase
{
	private const array MASTER_DATA = [
		'owner_company'        => 'Kaffee & Co',
		'owner_name'           => 'Berta Beispiel',
		'owner_phone'          => '+49 221 1234',
		'owner_fax'            => '+49 221 1235',
		'owner_mobile'         => '+49 170 1236',
		'owner_email'          => 'berta@example.com',
		'location_description' => "Eingang links,\nhinter der Kasse",
		'location_name'        => 'Filiale Dom',
		'location_street'      => 'Domstraße 1',
		'location_country'     => 'Deutschland',
		'location_zip'         => '01067',
		'location_city'        => 'Köln',
		'location_longitude'   => '6.9603',
		'location_latitude'    => '50.9375',
	];

	private ShowMasterDataController $controller;

	protected function setUp(): void
	{
		parent::setUp();
		$this->controller = $this->container->get(ShowMasterDataController::class);
	}

	private function show(int|string $playerId): ResponseInterface
	{
		return $this->controller->show($this->request('GET', '/player/master-data/' . $playerId), $this->newResponse(), ['player_id' => (string) $playerId]);
	}

	/**
	 * @param array<string,mixed> $body
	 */
	private function store(array $body): ResponseInterface
	{
		return $this->controller->store($this->request('POST', '/player/master-data', $body), $this->newResponse());
	}

	/**
	 * @return array<string,string> the html of the fields of the form by their names
	 */
	private function fields(ResponseInterface $page): array
	{
		static::assertInstanceOf(PageResponse::class, $page);
		$fields = [];
		$data   = $page->getTemplateData();
		foreach (array_merge(array_column($data['form_element'], 'HTML_ELEMENT'), array_column($data['element_hidden'], 'HIDDEN_HTML_ELEMENT')) as $html)
		{
			if (preg_match('/name="([^"]+)"/', $html, $match) === 1)
				$fields[$match[1]] = $html;
		}

		return $fields;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function row(int $playerId): array
	{
		$row = $this->connection->fetchAssociative('SELECT * FROM player WHERE player_id = ?', [$playerId]);
		static::assertIsArray($row);

		return $row;
	}

	private function assertRedirect(ResponseInterface $response): void
	{
		static::assertSame(302, $response->getStatusCode());
		static::assertSame('/player', $response->getHeaderLine('Location'));
	}

	private function shareWithAnna(): void
	{
		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 2, 'player', AclSections::EDITOR, true);
		$grants->setUnitRole(1, 2, 'player', 3, AclSections::EDITOR);
	}

	public function testAnAdminStoresTheMasterDataAndSeesThemAgain(): void
	{
		$this->actingAs(1);

		$this->assertRedirect($this->store(['player_id' => '3', 'UID' => '2'] + self::MASTER_DATA));

		$row = $this->row(3);
		static::assertSame(2, (int) $row['UID']);
		static::assertSame(['description' => self::MASTER_DATA['location_description']], unserialize($row['location_data'], ['allowed_classes' => false]));
		foreach (array_diff_key(self::MASTER_DATA, ['location_description' => '']) as $field => $value)
			static::assertSame($value, $row[$field], $field);

		$fields = $this->fields($this->show(3));
		static::assertEqualsCanonicalizing(['UID', ...array_keys(self::MASTER_DATA), 'player_id', 'csrf_token'], array_keys($fields));
		static::assertStringContainsString('value="anna"', $fields['UID']);
		static::assertStringContainsString('>' . self::MASTER_DATA['location_description'] . '</textarea>', $fields['location_description']);
		static::assertStringContainsString('value="01067"', $fields['location_zip']);
	}

	public function testAnEditorOfASharedPlayerChangesTheDataButNotTheOwner(): void
	{
		$this->shareWithAnna();
		$this->actingAs(2);

		static::assertArrayNotHasKey('UID', $this->fields($this->show(3)));
		$this->assertRedirect($this->store(['player_id' => '3', 'UID' => '2'] + self::MASTER_DATA));

		static::assertSame(3, (int) $this->row(3)['UID']);
		static::assertSame('Köln', $this->row(3)['location_city']);
	}

	public function testTheOwnerChangesTheDataOfHisPlayerButDoesNotGiveItAway(): void
	{
		$this->actingAs(3);

		static::assertArrayNotHasKey('UID', $this->fields($this->show(3)));
		$this->assertRedirect($this->store(['player_id' => '3', 'UID' => '2'] + self::MASTER_DATA));

		static::assertSame(3, (int) $this->row(3)['UID']);
		static::assertSame('Köln', $this->row(3)['location_city']);
	}

	public function testThePlayerOfAnotherUserIsNeitherShownNorChanged(): void
	{
		$this->actingAs(2);
		$before = $this->row(3);

		$this->assertRedirect($this->show(3));
		$this->assertRedirect($this->store(['player_id' => '3'] + self::MASTER_DATA));

		static::assertSame($before, $this->row(3));
	}

	/**
	 * @return array<string,array{int|string}>
	 */
	public static function noPlayers(): array
	{
		return ['unknown' => [999], 'no id' => [0], 'text' => ['abc']];
	}

	#[DataProvider('noPlayers')]
	public function testWithoutAPlayerThePageLeadsBackToTheList(int|string $playerId): void
	{
		$this->actingAs(1);

		$this->assertRedirect($this->show($playerId));
		$this->assertRedirect($this->store(['player_id' => (string) $playerId]));
	}

	/**
	 * @return array<string,array{array<string,mixed>, string}>
	 */
	public static function wrongInput(): array
	{
		return [
			'no owner'                => [['UID' => ''], 'no_owner'],
			'a wrong email'           => [['owner_email' => 'berta'], 'invalid_owner_email'],
			'only a longitude'        => [['location_latitude' => ''], 'invalid_coordinates'],
			'only a latitude'         => [['location_longitude' => ''], 'invalid_coordinates'],
			'longitude out of range'  => [['location_longitude' => '180.1'], 'invalid_coordinates'],
			'latitude out of range'   => [['location_latitude' => '-90.1'], 'invalid_coordinates'],
			'a text as a coordinate'  => [['location_latitude' => 'north'], 'invalid_coordinates'],
		];
	}

	/**
	 * @param array<string,mixed> $input
	 */
	#[DataProvider('wrongInput')]
	public function testWrongInputShowsTheFormAgainAndChangesNothing(array $input, string $message): void
	{
		$this->actingAs(1);
		$before = $this->row(3);

		$fields = $this->fields($this->store($input + ['player_id' => '3', 'UID' => '2'] + self::MASTER_DATA));

		static::assertSame($before, $this->row(3));
		static::assertSame([$this->text($message)], $this->container->get(Messages::class)->getMessages()['error'] ?? []);
		static::assertStringContainsString('value="Köln"', $fields['location_city']);
		// name and number of the owner belong together: both are the stored ones
		static::assertStringContainsString('value="bernd" data-id="3"', $fields['UID']);
	}

	public function testTheLimitsOfTheCoordinatesAndEmptyFieldsAreAllowed(): void
	{
		$this->actingAs(1);

		$this->assertRedirect($this->store(['player_id' => '3', 'UID' => '3', 'location_longitude' => '-180', 'location_latitude' => '90']));
		static::assertSame('-180', $this->row(3)['location_longitude']);

		$this->assertRedirect($this->store(['player_id' => '3', 'UID' => '3', 'location_longitude' => '', 'location_latitude' => '']));
		static::assertSame('', $this->row(3)['location_longitude']);
	}

	public function testTheFormHasASectionForTheOwnerAndOneForTheLocation(): void
	{
		$this->actingAs(1);

		$page = $this->show(3);

		static::assertInstanceOf(PageResponse::class, $page);
		static::assertSame('player/master_data', $page->getTemplate());
		static::assertSame($this->text('copy_owner'), $page->getTemplateData()['LANG_COPY_OWNER']);
		static::assertSame($this->text('copy_location'), $page->getTemplateData()['LANG_COPY_LOCATION']);
		$sections = $page->getTemplateData()['sections'];
		static::assertSame([$this->text('owner', 'main'), $this->text('location')], array_column($sections, 'LANG_SECTION'));
		static::assertSame(['owner_company', 'UID', 'owner_name', 'owner_phone', 'owner_fax', 'owner_mobile', 'owner_email'], array_column($sections[0]['section_element'], 'HTML_ELEMENT_ID'));
		static::assertSame(['location_name', 'location_street', 'location_country', 'location_zip', 'location_city', 'location_description', 'location_longitude', 'location_latitude'], array_column($sections[1]['section_element'], 'HTML_ELEMENT_ID'));
	}

	public function testTheDescriptionIsShownEscaped(): void
	{
		$this->actingAs(1);
		$this->store(['player_id' => '3', 'UID' => '3', 'location_description' => '</textarea><script>alert(1)</script>']);

		static::assertStringNotContainsString('<script>', $this->fields($this->show(3))['location_description']);
	}
}
