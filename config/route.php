<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2024 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

use App\Controller\HomeController;
use App\Framework\Middleware\FinalRenderMiddleware;
use App\Modules\Auth\LoginController;
use App\Modules\Auth\SsoCallbackController;
use App\Modules\Users\Controller\SsoProvidersController;
use App\Modules\Auth\OAuth2Controller;
use App\Modules\Mediapool\Controller\ImageGenerationController;
use App\Modules\Mediapool\Controller\MediaController;
use App\Modules\Mediapool\Controller\MediaTaggingController;
use App\Modules\Mediapool\Controller\NodesController;
use App\Modules\Mediapool\Controller\ShowController;
use App\Modules\Mediapool\Controller\UploadController;
use App\Modules\Player\Controller\PlayerController;
use App\Modules\Player\Controller\PlayerPlaylistController;
use App\Modules\Player\Controller\PlayerIndexController;
use App\Modules\Player\Controller\PlayerTasksController;
use App\Modules\Player\Controller\ShowDeviceManagementController;
use App\Modules\Player\Controller\ShowMediaReportsController;
use App\Modules\Player\Controller\ShowPlaylistReportsController;
use App\Modules\Player\Controller\ShowReportsController;
use App\Modules\Player\Controller\ShowScreenTimesController;
use App\Modules\Player\Controller\ShowMasterDataController;
use App\Modules\Playlists\Controller\ConditionalPlayController;
use App\Modules\Playlists\Controller\ExportController;
use App\Modules\Playlists\Controller\ItemsController;
use App\Modules\Playlists\Controller\ItemSettingsController;
use App\Modules\Playlists\Controller\PlaylistsController;
use App\Modules\Playlists\Controller\ShowComposeController;
use App\Modules\Playlists\Controller\ShowDatatableController;
use App\Modules\Playlists\Controller\ShowSettingsController;
use App\Modules\Playlists\Controller\ShowTemplateComposer;
use App\Modules\Playlists\Controller\PlaylistFillingController;
use App\Modules\Playlists\Controller\TriggerController;
use App\Modules\Playlists\Controller\WidgetsController;
use App\Modules\Account\Controller\EditLocalesController;
use App\Modules\Account\Controller\ShowPasswordController;
use App\Modules\Templates\Controller\ShowComposerController;
use App\Modules\Templates\Controller\TemplatesController;
use App\Modules\Templates\Controller\TextCorrectionController;
use App\Modules\Users\Controller\ShowAdminController;
use App\Modules\Users\Controller\ShowInitialAdminController;
use App\Modules\Users\Controller\UsersController;
use App\Modules\Users\Controller\UserTokenController;
use App\Modules\Users\Controller\UnitSharesController;
use App\Modules\Users\Controller\UserRightsController;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/**
 * @param string[] $controllerCallable
 */
function resolve(array $controllerCallable, ContainerInterface $container): Closure
{
	if (count($controllerCallable) !== 2)
		throw new InvalidArgumentException('Controller callable must be an array like [ControllerClass::class, \'methodName\'].');

	[$controllerClass, $methodName] = $controllerCallable;

	return function (Request $request, Response $response, array $args) use ($controllerClass, $methodName, $container)
	{
		$controller = $container->get($controllerClass);
		return $controller->{$methodName}($request, $response, $args);
	};
}
// Do not catch any exception here. This job is done by the Slim Middleware!
/* @var App $app */
/** @phpstan-ignore-next-line */
assert($app instanceof App);
/** @var ContainerInterface $container */
$container = $app->getContainer();

$app->get('/smil-index', resolve([PlayerIndexController::class, 'index'], $container));
$app->options('/smil-index', resolve([PlayerIndexController::class, 'preflight'], $container));
// the pending commands of a player: its index has the address of the task list
$app->get('/smil-index/{uuid}/task_scheduler.xml', resolve([PlayerTasksController::class, 'taskSchedule'], $container));
$app->get('/smil-index/{uuid}/configuration-{checksum:[0-9a-f]+}.xml', resolve([PlayerTasksController::class, 'configuration'], $container));
$app->options('/smil-index/{uuid}/{file}', resolve([PlayerIndexController::class, 'preflight'], $container));

$app->group('', function (RouteCollectorProxy $group) use ($container)
{
	$group->get('/', resolve([HomeController::class, 'index'], $container));
	$group->get('/create-initial', resolve([ShowInitialAdminController::class, 'show'], $container));
	$group->post('/create-initial', resolve([ShowInitialAdminController::class, 'store'], $container));
	$group->get('/legals', resolve([HomeController::class, 'legals'], $container));
	// the index of a player for its preview in the hub: one segment, so the relative paths in the index stay below /
	$group->get('/smil-preview', resolve([PlayerIndexController::class, 'preview'], $container));
	$group->get('/login', resolve([LoginController::class, 'showLogin'], $container));
	$group->post('/login', resolve([LoginController::class, 'login'], $container));
	$group->get('/login/two-factor', resolve([LoginController::class, 'showSecondFactor'], $container));
	$group->post('/login/two-factor', resolve([LoginController::class, 'loginWithSecondFactor'], $container));
	$group->get('/login/sso/{id:\d+}', resolve([LoginController::class, 'startSso'], $container));
	$group->get('/login/sso/callback', resolve([SsoCallbackController::class, 'callback'], $container));
	$group->get('/login/sso/finish', resolve([LoginController::class, 'finishSso'], $container));
	$group->get('/logout', resolve([LoginController::class, 'logout'], $container));
	$group->get('/set-locales/{locale}', resolve([EditLocalesController::class, 'setLocales'], $container));

	$group->get('/system/audit', resolve([\App\Modules\System\Controller\ShowAuditController::class, 'show'], $container));
	$group->get('/system/logs', resolve([\App\Modules\System\Controller\ShowLogsController::class, 'show'], $container));
	$group->get('/system/logs/download/{area:logs|weblogs}/{file}', resolve([\App\Modules\System\Controller\ShowLogsController::class, 'download'], $container));
	$group->get('/system/settings', resolve([\App\Modules\System\Controller\ShowSettingsController::class, 'show'], $container));
	$group->post('/system/settings', resolve([\App\Modules\System\Controller\ShowSettingsController::class, 'store'], $container));
	$group->post('/system/transitions', resolve([\App\Modules\System\Controller\ShowSettingsController::class, 'storeTransitions'], $container));
	$group->get('/system/design', resolve([\App\Modules\System\Controller\ShowDesignController::class, 'show'], $container));
	$group->post('/system/design', resolve([\App\Modules\System\Controller\ShowDesignController::class, 'store'], $container));
	$group->get('/system/update', resolve([\App\Modules\System\Controller\ShowUpdateController::class, 'show'], $container));
	$group->post('/system/update', resolve([\App\Modules\System\Controller\ShowUpdateController::class, 'request'], $container));

	$group->get('/users', resolve([\App\Modules\Users\Controller\ShowDatatableController::class, 'show'], $container));
	$group->post('/users/edit', resolve([ShowAdminController::class, 'store'], $container));
	$group->get('/users/new', resolve([ShowAdminController::class, 'newUserForm'], $container));
	$group->get('/users/edit/{UID:\d+}', resolve([ShowAdminController::class, 'editUserForm'], $container));
	$group->get('/users/rights/{UID:\d+}', resolve([UserRightsController::class, 'show'], $container));
	$group->get('/users/sso', resolve([SsoProvidersController::class, 'show'], $container));
	$group->get('/users/llm', resolve([\App\Modules\Users\Controller\CompanyLlmController::class, 'show'], $container));
	$group->post('/users/llm/connection', resolve([\App\Modules\Users\Controller\CompanyLlmController::class, 'storeConnection'], $container));
	$group->post('/users/llm/connection/delete', resolve([\App\Modules\Users\Controller\CompanyLlmController::class, 'deleteConnection'], $container));
	$group->post('/users/llm/tasks', resolve([\App\Modules\Users\Controller\CompanyLlmController::class, 'storeTasks'], $container));
	$group->post('/users/llm/networks', resolve([\App\Modules\Users\Controller\CompanyLlmController::class, 'storeNetworks'], $container));
	$group->post('/users/llm/models', resolve([\App\Modules\Users\Controller\CompanyLlmController::class, 'models'], $container));
	$group->get('/users/sso/new', resolve([SsoProvidersController::class, 'newForm'], $container));
	$group->get('/users/sso/edit/{id:\d+}', resolve([SsoProvidersController::class, 'editForm'], $container));
	$group->post('/users/sso/edit', resolve([SsoProvidersController::class, 'store'], $container));

	// for later profile call
//	$group->get('/user/{UID:\d}', createControllerCallable([xxxx::class, 'profile'], $container));
	$group->get('/account/settings', resolve([ShowPasswordController::class, 'showPasswordForm'], $container));
	$group->post('/account/two-factor', resolve([\App\Modules\Account\Controller\TwoFactorController::class, 'confirm'], $container));
	$group->post('/account/two-factor/recovery-codes', resolve([\App\Modules\Account\Controller\TwoFactorController::class, 'createRecoveryCodes'], $container));
	$group->post('/account/two-factor/disable', resolve([\App\Modules\Account\Controller\TwoFactorController::class, 'disable'], $container));
	$group->post('/account/llm/connection', resolve([\App\Modules\Account\Controller\LlmController::class, 'storeConnection'], $container));
	$group->post('/account/llm/connection/delete', resolve([\App\Modules\Account\Controller\LlmController::class, 'deleteConnection'], $container));
	$group->post('/account/llm/tasks', resolve([\App\Modules\Account\Controller\LlmController::class, 'storeTasks'], $container));
	$group->post('/account/llm/models', resolve([\App\Modules\Account\Controller\LlmController::class, 'models'], $container));
	$group->get('/account/password', resolve([ShowPasswordController::class, 'showPasswordForm'], $container));
	$group->post('/account/password', resolve([ShowPasswordController::class, 'store'], $container));
	$group->get('/force-password', resolve([ShowPasswordController::class, 'showForcedPasswordForm'], $container));
	$group->post('/force-password', resolve([ShowPasswordController::class, 'storeForcedPassword'], $container));

	$group->get('/mediapool', resolve([ShowController::class, 'show'], $container));
	$group->get('/mediapool/reports/{media_id}', resolve([ShowMediaReportsController::class, 'show'], $container));
	$group->get('/mediapool/reports/{media_id}/csv', resolve([ShowMediaReportsController::class, 'download'], $container));

	$group->get('/playlists', resolve([ShowDatatableController::class, 'show'], $container));
	$group->get('/playlists/settings/{playlist_mode:master|internal|external|multizone|channel}', resolve([ShowSettingsController::class, 'newPlaylistForm'], $container));
	$group->get('/playlists/settings/{playlist_id:\d+}', resolve([ShowSettingsController::class, 'editPlaylistForm'], $container));
	$group->post('/playlists/settings', resolve([ShowSettingsController::class, 'store'], $container));
	$group->get('/playlists/reports/{playlist_id:\d+}', resolve([ShowPlaylistReportsController::class, 'show'], $container));
	$group->get('/playlists/reports/{playlist_id:\d+}/csv', resolve([ShowPlaylistReportsController::class, 'download'], $container));
	$group->get('/playlists/compose/{playlist_id}', resolve([ShowComposeController::class, 'show'], $container));
	$group->get('/playlist-item/composer/{item_id}', resolve([ShowTemplateComposer::class, 'show'], $container));

	$group->get('/player', resolve([\App\Modules\Player\Controller\ShowDatatableController::class, 'show'], $container));
	$group->get('/player/device-management/{player_id}', resolve([ShowDeviceManagementController::class, 'show'], $container));
	$group->post('/player/device-management/general', resolve([ShowDeviceManagementController::class, 'storeGeneral'], $container));
	$group->post('/player/device-management/commands', resolve([ShowDeviceManagementController::class, 'storeCommands'], $container));
	$group->post('/player/device-management/configuration', resolve([ShowDeviceManagementController::class, 'storeConfiguration'], $container));
	$group->post('/player/device-management/reports', resolve([ShowDeviceManagementController::class, 'storeReports'], $container));
	$group->post('/player/device-management/connectivity', resolve([ShowDeviceManagementController::class, 'storeConnectivity'], $container));
	$group->get('/player/screen-times/{player_id:\d+}', resolve([ShowScreenTimesController::class, 'show'], $container));
	$group->post('/player/screen-times', resolve([ShowScreenTimesController::class, 'store'], $container));
	$group->get('/player/reports/{player_id:\d+}', resolve([ShowReportsController::class, 'show'], $container));
	$group->get('/player/reports/{player_id:\d+}/csv', resolve([ShowReportsController::class, 'download'], $container));
	$group->get('/player/master-data/{player_id}', resolve([ShowMasterDataController::class, 'show'], $container));
	$group->post('/player/master-data', resolve([ShowMasterDataController::class, 'store'], $container));

	$group->get('/templates', resolve([\App\Modules\Templates\Controller\ShowDatatableController::class, 'show'], $container));
	$group->get('/templates/settings/{type:canvas|svg|html}', resolve([\App\Modules\Templates\Controller\ShowSettingsController::class, 'create'], $container));
	$group->get('/templates/settings/{template_id:\d+}', resolve([\App\Modules\Templates\Controller\ShowSettingsController::class, 'edit'], $container));
	$group->post('/templates/settings', resolve([\App\Modules\Templates\Controller\ShowSettingsController::class, 'store'], $container));

	$group->get('/templates/composer/{template_id:\d+}', resolve([ShowComposerController::class, 'show'], $container));


})->add($container->get(FinalRenderMiddleware::class));

$app->group('/api', function (RouteCollectorProxy $group) use ($container)
{
	$group->get('/authorize', resolve([OAuth2Controller::class, 'authorize'], $container));
	$group->post('/token', resolve([OAuth2Controller::class, 'token'], $container));
});

$app->group('/async', function (RouteCollectorProxy $group) use ($container)
{

	$group->get('/mediapool/node[/{parent_id:\d+}]', resolve([NodesController::class, 'list'], $container)); // parent_id is optional with []
	$group->post('/mediapool/node', resolve([NodesController::class, 'add'], $container));
	$group->delete('/mediapool/node', resolve([NodesController::class, 'delete'], $container));
	$group->patch('/mediapool/node', resolve([NodesController::class, 'edit'], $container));
	$group->post('/mediapool/node/move', resolve([NodesController::class, 'move'], $container));
	$group->post('/mediapool/uploadLocalFile', resolve([UploadController::class, 'uploadLocalFile'], $container));
	$group->post('/mediapool/uploadFromUrl', resolve([UploadController::class, 'uploadFromUrl'], $container));
	$group->post('/mediapool/uploadStreamUrl', resolve([UploadController::class, 'uploadStreamUrl'], $container));
	$group->post('/mediapool/searchStockImages', resolve([UploadController::class, 'searchStockImages'], $container));
	$group->post('/mediapool/generateImage', resolve([ImageGenerationController::class, 'generate'], $container));
	$group->get('/mediapool/media/list/{node_id:\d+}',resolve( [MediaController::class, 'list'], $container));
	$group->get('/mediapool/media/search', resolve([MediaController::class, 'search'], $container));
	$group->get('/mediapool/media/{media_id}', resolve([MediaController::class, 'getInfo'], $container));
	$group->delete('/mediapool/media', resolve([MediaController::class, 'delete'], $container));
	$group->post('/mediapool/media/edit', resolve([MediaController::class, 'edit'], $container));
	$group->post('/mediapool/media/move', resolve([MediaController::class, 'move'], $container));
	$group->post('/mediapool/media/clone', resolve([MediaController::class, 'clone'], $container));
	$group->post('/mediapool/media/tags', resolve([MediaTaggingController::class, 'suggest'], $container));

	$group->get('/playlists/find/{playlist_mode:master|internal|external|multizone|channel}[/{playlist_name}]', resolve([PlaylistsController::class, 'findByName'], $container));
	$group->get('/playlists/find/for-player[/{playlist_name}]', resolve([PlaylistsController::class, 'findForPlayerAssignment'], $container));
	$group->delete('/playlists', resolve([PlaylistsController::class, 'delete'], $container));
	$group->put('/playlists', resolve([ExportController::class, 'export'], $container));
	$group->patch('/playlists/release', resolve([ExportController::class, 'requestRelease'], $container));
	$group->get('/playlists/find/{playlist_id:\d+}', resolve([PlaylistsController::class, 'findById'], $container));
	$group->get('/playlists/acls/{playlist_id:\d+}', resolve([PlaylistsController::class, 'determineRights'], $container));
	$group->get('/playlists/versions/{playlist_id:\d+}', resolve([\App\Modules\Playlists\Controller\PlaylistVersionsController::class, 'list'], $container));
	$group->post('/playlists/versions/{playlist_id:\d+}', resolve([\App\Modules\Playlists\Controller\PlaylistVersionsController::class, 'restore'], $container));
	$group->get('/playlists/multizone/{playlist_id:\d+}', resolve([PlaylistsController::class, 'loadZone'], $container));
	$group->post('/playlists/multizone/{playlist_id:\d+}', resolve([PlaylistsController::class, 'saveZone'], $container));
	$group->patch('/playlists/settings', resolve([PlaylistsController::class, 'storeSettings'], $container));

	$group->get('/playlists/items/load/{playlist_id:\d+}', resolve([ItemsController::class, 'loadItems'], $container));
	$group->get('/playlists/items/preview/{playlist_id:\d+}', resolve([ItemsController::class, 'loadPreview'], $container));
	$group->post('/playlists/items/insert', resolve([ItemsController::class, 'insert'], $container));
	$group->post('/playlists/ai/suggest', resolve([PlaylistFillingController::class, 'suggest'], $container));
	$group->delete('/playlists/items', resolve([ItemsController::class, 'delete'], $container));
	$group->patch('/playlists/items', resolve([ItemsController::class, 'updateItemOrders'], $container));
	$group->get('/playlists/item/{item_id:\d+}', resolve([ItemsController::class, 'fetch'], $container));
	$group->patch('/playlists/item', resolve([ItemsController::class, 'edit'], $container));

	$group->get('/playlists/widget/fetch/{item_id:\d+}', resolve([WidgetsController::class, 'fetch'], $container));
	$group->patch('/playlists/widget/save', resolve([WidgetsController::class, 'save'], $container));
	$group->get('/playlists/item/conditional-play/{item_id:\d+}', resolve([ConditionalPlayController::class, 'fetch'], $container));
	$group->patch('/playlists/item/conditional-play', resolve([ConditionalPlayController::class, 'save'], $container));
	$group->get('/playlists/item/settings/{item_id:\d+}', resolve([ItemSettingsController::class, 'fetch'], $container));
	$group->patch('/playlists/item/settings', resolve([ItemSettingsController::class, 'save'], $container));
	$group->get('/playlists/item/begin-trigger/{item_id:\d+}', resolve([TriggerController::class, 'fetchTrigger'], $container));
	$group->patch('/playlists/item/begin-trigger', resolve([TriggerController::class, 'save'], $container));
	$group->get('/playlist-item/composer/load/{item_id}', resolve([ShowTemplateComposer::class, 'load'], $container));
	$group->patch('/playlist-item/composer/save', resolve([ShowTemplateComposer::class, 'save'], $container));

	$group->patch('/player/playlist', resolve([PlayerPlaylistController::class, 'replacePlaylist'], $container));
	$group->patch('/player/push', resolve([PlayerPlaylistController::class, 'pushPlaylist'], $container));
	$group->get('/player/acls/{player_id:\d+}', resolve([PlayerController::class, 'determineRights'], $container));
	$group->get('/player/{player_id:\d+}', resolve([PlayerController::class, 'fetchPlayer'], $container));
	$group->get('/player/find[/{player_name}]', resolve([PlayerController::class, 'findByName'], $container));
	$group->get('/player/master-data/{player_id:\d+}', resolve([PlayerController::class, 'fetchMasterData'], $container));
	$group->delete('/player', resolve([PlayerController::class, 'delete'], $container));

	$group->get('/users/find/{username}', resolve([UsersController::class, 'findByName'], $container));
	$group->delete('/users', resolve([UsersController::class, 'delete'], $container));
	$group->get('/users/acls/{UID:\d+}', resolve([UsersController::class, 'determineRights'], $container));
	$group->get('/acl/{module:\w+}/find[/{search}]', resolve([UnitSharesController::class, 'findUnits'], $container));
	$group->get('/acl/{module:\w+}/units/{unit_id:[\w-]+}', resolve([UnitSharesController::class, 'show'], $container));
	$group->put('/users/rights/{UID:\d+}', resolve([UserRightsController::class, 'updateRole'], $container));
	$group->put('/acl/{module:\w+}/units/{unit_id:[\w-]+}', resolve([UnitSharesController::class, 'update'], $container));

	$group->post('/users/tokens', resolve([UserTokenController::class, 'refresh'], $container));
	$group->delete('/users/tokens', resolve([UserTokenController::class, 'delete'], $container));

	$group->delete('/templates', resolve([TemplatesController::class, 'delete'], $container));
	$group->get('/templates/{template_id:\d+}', resolve([TemplatesController::class, 'load'], $container));
	$group->get('/templates/acls/{template_id:\d+}', resolve([TemplatesController::class, 'determineRights'], $container));
	$group->get('/templates/versions/{template_id:\d+}', resolve([\App\Modules\Templates\Controller\TemplateVersionsController::class, 'list'], $container));
	$group->post('/templates/versions/{template_id:\d+}', resolve([\App\Modules\Templates\Controller\TemplateVersionsController::class, 'restore'], $container));
	$group->get('/templates/find', resolve([TemplatesController::class, 'find'], $container));
	$group->patch('/templates', resolve([TemplatesController::class, 'save'], $container));
	$group->post('/templates/copy', resolve([TemplatesController::class, 'copy'], $container));
	$group->post('/templates/pack', resolve([\App\Modules\Templates\Controller\TemplatePackController::class, 'install'], $container));
	$group->post('/templates/shorten-text', resolve([TextCorrectionController::class, 'shorten'], $container));
	$group->post('/templates/translate-text', resolve([TextCorrectionController::class, 'translate'], $container));
	$group->post('/templates/correct-text', resolve([TextCorrectionController::class, 'correct'], $container));
	$group->post('/templates/suggest-images', resolve([\App\Modules\Templates\Controller\ImageSuggestionController::class, 'suggest'], $container));


});
