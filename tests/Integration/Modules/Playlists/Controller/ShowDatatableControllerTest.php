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

namespace Tests\Integration\Modules\Playlists\Controller;

use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Auth\UserSession;
use DI\Container;
use App\Modules\Playlists\Controller\ShowDatatableController;
use App\Modules\Playlists\Services\AclValidator;
use App\Modules\Playlists\Services\PlaylistRelease;
use App\Modules\Playlists\Services\PlaylistsService;
use App\Shared\User\UserStatus;
use PHPUnit\Framework\Attributes\Group;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The list of the playlists /playlists: who sees which playlist, the columns, the filters and the actions.
 * The controller keeps the input of the request, so every test makes one request.
 * Playlists: 1 and 3 belong to anna (3 is nested in 2), 2 to bernd (2 is nested in 1).
 */
#[Group('acl')]
class ShowDatatableControllerTest extends PlaylistsControllerTestCase
{
	/**
	 * @param array<string,string|int> $query
	 */
	private function list(array $query = []): PageResponse
	{
		$response = $this->container->get(ShowDatatableController::class)->show($this->request('GET', '/playlists')->withQueryParams($query), $this->newResponse());
		static::assertInstanceOf(PageResponse::class, $response);

		return $response;
	}

	/**
	 * @param array<string,string|int> $query
	 * @return list<int>
	 */
	private function idsOf(array $query = []): array
	{
		return array_values(array_map(static fn(array $row): int => (int) $row['UNIT_ID'], $this->list($query)->getTemplateData()['elements_results']));
	}

	public function testThePageHasItsTemplateTheColumnsAndTheCreateMenu(): void
	{
		$this->actingAs(2);

		$page = $this->list();
		$data = $page->getTemplateData();

		static::assertSame('playlists/datatable', $page->getTemplate());
		static::assertSame(['playlist_name', 'playlist_mode', 'duration'], array_column($data['elements_result_header'], 'CONTROL_NAME'));
		static::assertSame(['internal', 'master', 'multizone'], array_column($data['create_playlist_contextmenu'], 'CREATE_PLAYLIST_MODE'));
		foreach ($data['create_playlist_contextmenu'] as $entry)
			static::assertNotSame('', $entry['LANG_CREATE_PLAYLIST_MODE']);
		static::assertSame(['/css/playlists/overview.css'], $page->getMainLayoutData()['additional_css']);
		static::assertSame(['/js/playlists/overview/init.js'], $page->getMainLayoutData()['footer_modules']);
	}

	/**
	 * The parameters of the list are configured for the user: while the release is on, the status is a column.
	 */
	public function testWhileTheReleaseIsOnTheListHasTheReleaseStatus(): void
	{
		$container = $this->container;
		static::assertInstanceOf(Container::class, $container);
		$container->set(PlaylistRelease::class, new PlaylistRelease(
			true,
			$this->container->get(PlaylistsService::class),
			$this->container->get(AclValidator::class),
			$this->container->get(UserSession::class)
		));
		$this->actingAs(2);

		$data = $this->list()->getTemplateData();

		static::assertSame(['playlist_name', 'playlist_mode', 'duration', 'release_status'], array_column($data['elements_result_header'], 'CONTROL_NAME'));
	}

	/**
	 * @param array<string,string|int> $query
	 * @return list<string>
	 */
	private function ownersOf(array $query = []): array
	{
		return array_values(array_map(static fn(array $row): string => $row['elements_result_element'][1]['is_UID']['OWNER_NAME'], $this->list($query)->getTemplateData()['elements_results']));
	}

	public function testTheAdminSortsByTheNameOfTheOwner(): void
	{
		$this->actingAs(1);
		// the order of the names is not the one of the numbers
		$this->connection->executeStatement("UPDATE user_main SET username = 'zoe' WHERE UID = 2");

		$owners = $this->ownersOf(['sort_column' => 'UID', 'sort_order' => 'ASC']);
		$sorted = $owners;
		sort($sorted);

		static::assertContains('zoe', $owners);
		static::assertContains('bernd', $owners);
		static::assertSame($sorted, $owners);
	}

	public function testTheAdminFiltersByTheOwnerAndSeesTheNameInTheField(): void
	{
		$this->actingAs(1);

		static::assertSame(['anna'], array_values(array_unique($this->ownersOf(['UID' => 2]))));
		$fields = implode('', array_column($this->list(['UID' => 2])->getTemplateData()['form_element'], 'HTML_ELEMENT'));
		static::assertStringContainsString('value="anna"', $fields);
	}

	/**
	 * @param list<string> $owners
	 */
	#[TestWith(['nn', ['anna']])]
	#[TestWith(['ER', ['bernd']])]
	#[TestWith(['b*d', ['bernd']])]
	#[TestWith(['n', ['anna', 'bernd']])]
	#[TestWith(['0', []])]
	#[TestWith(['', ['anna', 'bernd']])]
	#[TestWith(['nobody', []])]
	#[TestWith(['99', []])]
	public function testTheAdminSearchesInTheNamesOfTheOwners(string $search, array $owners): void
	{
		$this->actingAs(1);

		$found = array_values(array_unique($this->ownersOf(['UID' => $search])));
		sort($found);

		static::assertSame($owners, $found);
	}

	public function testTheSearchedTextStaysInTheField(): void
	{
		$this->actingAs(1);

		$fields = implode('', array_column($this->list(['UID' => 'nn'])->getTemplateData()['form_element'], 'HTML_ELEMENT'));

		static::assertStringContainsString('id="UID_search" list="UID_suggestions" value="nn"', $fields);
		static::assertStringContainsString('name="UID" value="nn"', $fields);
	}

	/**
	 * @return array<string,string> name of the owner => link
	 */
	private function ownerLinks(): array
	{
		$cells = array_map(static fn(array $row): array => $row['elements_result_element'][1]['is_UID'], $this->list()->getTemplateData()['elements_results']);

		return array_column($cells, 'OWNER_LINK', 'OWNER_NAME');
	}

	/**
	 * Nobody grants rights to himself or to a deleted user (status 0): their names are only a text.
	 */
	public function testTheNameOfTheOwnerLinksToHisRights(): void
	{
		$this->actingAs(1);
		$this->connection->executeStatement('UPDATE playlists SET UID = 1 WHERE playlist_id = 3');

		$links = $this->ownerLinks();
		static::assertSame('/users/rights/2', $links['anna']);
		static::assertSame('/users/rights/3', $links['bernd']);
		static::assertSame('', $links['admin']);

		$this->connection->executeStatement('UPDATE user_main SET status = ' . UserStatus::DELETED->value . ' WHERE UID = 2');
		static::assertSame('', $this->ownerLinks()['anna']);
	}

	/**
	 * The admin of the playlists without rights for the users grants the rights of the playlists.
	 */
	public function testAnAdminOfOnlyThePlaylistsGetsTheLink(): void
	{
		$this->connection->executeStatement("DELETE FROM user_acl WHERE UID = 1 AND module <> 'playlists'");
		$this->actingAs(1);

		static::assertSame('/users/rights/2', $this->ownerLinks()['anna']);
	}

	public function testAPlaylistWithoutAnOwnerHasAnEmptyName(): void
	{
		$this->actingAs(1);
		$this->connection->executeStatement('UPDATE playlists SET UID = 0 WHERE playlist_id = 1');

		static::assertContains('', $this->ownersOf());
	}

	public function testTheAdminSeesAllPlaylistsAndTheUsersTheirOwn(): void
	{
		$this->actingAs(1);
		static::assertSame([1, 2, 3], $this->idsOf());
	}

	public function testAUserSeesOnlyHisOwnPlaylists(): void
	{
		$this->actingAs(2);
		static::assertSame([1, 3], $this->idsOf());
		static::assertStringContainsString('2', (string) $this->list()->getTemplateData()['LANG_COUNT_SEARCH_RESULTS']);
	}

	public function testAnotherUserSeesOnlyHisOwnPlaylists(): void
	{
		$this->actingAs(3);
		static::assertSame([2], $this->idsOf());
	}

	/**
	 * The management list shows the playlists shared for editing, the ones shared for using are only in the selections.
	 */
	public function testAnEditorSeesHisOwnAndTheSharedPlaylistsButNotTheOnesForUsing(): void
	{
		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 2, 'playlists', AclSections::EDITOR, true);
		$grants->setRole(1, 2, 'playlists', AclSections::VIEWER, true);
		$this->actingAs(2);
		static::assertSame([1, 3], $this->sortedIds(), 'The role alone shows the own playlists.');

		$grants->setUnitRole(1, 2, 'playlists', 2, AclSections::VIEWER);
		static::assertSame([1, 3], $this->sortedIds());

		$grants->setUnitRole(1, 2, 'playlists', 2, AclSections::EDITOR);
		static::assertSame([1, 2, 3], $this->sortedIds());
		static::assertSame([2], $this->sortedIds(['playlist_name' => 'Bernd']), 'The filters apply to the shared playlists, too.');
	}

	/**
	 * @param array<string,string|int> $query
	 * @return list<int>
	 */
	private function sortedIds(array $query = []): array
	{
		$ids = $this->idsOf($query);
		sort($ids);

		return $ids;
	}

	public function testThePlaylistsAreFilteredByMode(): void
	{
		$this->actingAs(1);
		static::assertSame([2], $this->idsOf(['playlist_mode' => 'internal']));
	}

	public function testThePlaylistsAreFilteredByTheStartOfTheNameWithoutRegardToCase(): void
	{
		$this->actingAs(1);
		static::assertSame([1, 3], $this->idsOf(['playlist_name' => 'annas L']));
	}

	public function testAUserCanNotFilterHimselfIntoThePlaylistsOfOthers(): void
	{
		$this->actingAs(2);
		static::assertSame([], $this->idsOf(['playlist_name' => 'Bernd']));
	}

	public function testThePlaylistsAreSortedByTheChosenColumn(): void
	{
		$this->actingAs(1);
		static::assertSame([2, 1, 3], $this->idsOf(['sort_column' => 'playlist_name', 'sort_order' => 'DESC']));
	}

	public function testAnUnknownSortColumnFallsBackToTheDefaultOrder(): void
	{
		$this->actingAs(1);
		static::assertSame([1, 2, 3], $this->idsOf(['sort_column' => 'bogus; DROP TABLE playlists', 'sort_order' => 'sideways']));
		static::assertSame(3, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM playlists'));
	}

	public function testThePlaylistsAreOnPages(): void
	{
		$this->actingAs(1);
		static::assertSame([3], $this->idsOf(['elements_per_page' => 1, 'elements_page' => 3]));
	}

	public function testTheDurationIsShownAsTime(): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement('UPDATE playlists SET duration = 3725 WHERE playlist_id = 1');

		$cells = $this->list()->getTemplateData()['elements_results'][0]['elements_result_element'];

		static::assertSame('duration', $cells[2]['CONTROL_NAME_BODY']);
		static::assertSame('01:02:05', $cells[2]['is_text']['CONTROL_ELEMENT_VALUE_TEXT']);
	}

	/**
	 * A playlist which is nested in another one or assigned to a player has no delete button.
	 */
	public function testTheAdminGetsTheContextMenuOfEveryPlaylistAndTheUserOfHisOwn(): void
	{
		$this->actingAs(1);
		foreach ($this->list()->getTemplateData()['elements_results'] as $row)
		{
			static::assertSame(['playlist-contextmenu'], array_column($row['has_action'], 'ACTION_NAME'));
		}

		$this->actingAs(2);
		foreach ($this->list()->getTemplateData()['elements_results'] as $row)
		{
			static::assertArrayHasKey('has_action', $row);
		}
	}

	public function testTheNameOfAPlaylistIsALinkToTheComposer(): void
	{
		$this->actingAs(2);

		$row = $this->list()->getTemplateData()['elements_results'][0];

		static::assertSame('Annas Lobby', $row['elements_result_element'][0]['is_link']['CONTROL_ELEMENT_VALUE_NAME']);
		static::assertSame('/playlists/compose/1', $row['elements_result_element'][0]['is_link']['CONTROL_ELEMENT_VALUE_LINK']);
	}
}
