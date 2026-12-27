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


use App\Framework\Database\BaseRepositories\Transactions;
use App\Shared\Audit\AuditLog;
use App\Shared\Versioning\UnitVersions;
use App\Shared\Acl\AclHelper;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclUnitProvider;
use App\Shared\Acl\TableUnitProvider;
use App\Framework\Config\Config;
use App\Framework\Validation\Sanitizer;
use App\Framework\Http\Session;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Database\Datatable\DatatableQuery;
use App\Framework\Database\Datatable\FilterConditions;
use App\Framework\Media\DataUrlDecoder;
use App\Framework\Media\MediaUrlSigner;
use App\Framework\Utils\Datatable\BuildService;
use App\Framework\Utils\Datatable\DatatableTemplatePreparer;
use App\Framework\Utils\Datatable\PrepareService;
use App\Framework\Utils\Forms\FormTemplatePreparer;
use App\Modules\Auth\UserSession;
use App\Modules\Mediapool\Utils\ImagickFactory;
use App\Modules\Mediapool\Utils\MediaHandlerFactory;
use App\Modules\Templates\Controller\ShowComposerController;
use App\Modules\Templates\Controller\ShowDatatableController;
use App\Modules\Templates\Controller\ShowSettingsController;
use App\Modules\Templates\Helper\Composer\ExportImage;
use App\Modules\Templates\Helper\Datatable\DatatableBuilder;
use App\Modules\Templates\Helper\Datatable\DatatablePreparer;
use App\Modules\Templates\Helper\Datatable\Parameters;
use App\Modules\Templates\Helper\Datatable\TemplatesFilterDefinition;
use App\Modules\Templates\Helper\Settings\SettingsFormBuilder;
use App\Modules\Templates\Helper\Settings\FormInputHandler;
use App\Modules\Templates\Helper\Settings\FormElementsCreator;
use App\Modules\Templates\Helper\Settings\Orchestrator;
use App\Modules\Templates\Helper\Settings\SettingsParametersPolicy;
use App\Modules\Templates\Helper\Settings\TemplatePreparer;
use App\Modules\Templates\Helper\Settings\Validator;
use App\Modules\Templates\Repositories\TemplatesRepository;
use App\Modules\Templates\Services\AclValidator;
use App\Modules\Templates\Services\TemplatesDatatableService;
use App\Modules\Templates\Services\TemplatesService;
use App\Modules\Templates\Contracts\TemplateUsageCounterInterface;
use App\Modules\Templates\Services\TemplatesUsageService;
use App\Modules\Templates\Services\TemplatePackService;
use App\Modules\Templates\Services\TemplateCopyService;
use Psr\Container\ContainerInterface;
use Slim\Flash\Messages;
use App\Shared\Acl\OwnerCell;
use App\Shared\User\UsersService;

$dependencies = [];

$dependencies[TemplatesRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new TemplatesRepository($container->get('SqlConnection'));
});
$dependencies[AclUnitProvider::class . '.templates'] = DI\factory(function (ContainerInterface $container)
{
	return new TableUnitProvider($container->get('SqlConnection'), $container->get(TemplatesRepository::class), 'name');
});
$dependencies[AclValidator::class] = DI\factory(function (ContainerInterface $container)
{
	return new AclValidator(
		$container->get(AclHelper::class),
	);
});
$dependencies[TemplatesService::class] = DI\factory(function (ContainerInterface $container)
{
	return new TemplatesService(
		$container->get(TemplatesRepository::class),
		$container->get(AclValidator::class),
		$container->get(UserSession::class),
		$container->get(AclGrantService::class),
		$container->get(UnitVersions::class),
		$container->get(AuditLog::class),
		$container->get(Transactions::class)
	);
});

$dependencies[\App\Modules\Templates\Helper\Composer\TemplatePreparer::class] = DI\factory(function (ContainerInterface $container)
{
	return new  \App\Modules\Templates\Helper\Composer\TemplatePreparer(
		$container->get(Translator::class),
		$container->get(\App\Shared\Llm\LlmResolver::class),
		$container->get(UserSession::class),
		$container->get(\App\Shared\Layout\LanguageSelectBuilder::class),
		$container->get(Config::class)
	);
});
$dependencies[ExportImage::class] = DI\factory(function (ContainerInterface $container)
{
	return new ExportImage(
		$container->get(DataUrlDecoder::class),
		$container->get(MediaHandlerFactory::class)
	);
});
$dependencies[\App\Modules\Templates\Helper\Composer\Orchestrator::class] = DI\factory(function (ContainerInterface $container)
{
	return new  \App\Modules\Templates\Helper\Composer\Orchestrator(
		$container->get(\App\Modules\Templates\Helper\Composer\TemplatePreparer::class),
		$container->get(TemplatesUsageService::class),
		$container->get(ExportImage::class),
		$container->get(TemplatesService::class),
		$container->get(Config::class),
		$container->get(MediaUrlSigner::class),
		$container->get(\App\Modules\Mediapool\Services\MediaService::class)
	);
});

$dependencies[TemplatePackService::class] = DI\factory(function (ContainerInterface $container)
{
	return new TemplatePackService(
		$container->get(TemplatesRepository::class),
		$container->get(AclValidator::class),
		$container->get(UserSession::class),
		$container->get(ExportImage::class),
		$container->get(Transactions::class),
		$container->get(Config::class)->getPaths('systemDir') . '/resources/templates'
	);
});

$dependencies[ShowComposerController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowComposerController(
		$container->get(\App\Modules\Templates\Helper\Composer\Orchestrator::class),
		$container->get(Messages::class)
	);
});

$dependencies[\App\Modules\Templates\Helper\Settings\Parameters::class] = DI\factory(function (ContainerInterface $container)
{
	return new \App\Modules\Templates\Helper\Settings\Parameters(
		$container->get(Sanitizer::class),
		$container->get(Session::class)
	);
});
$dependencies[SettingsParametersPolicy::class] = DI\factory(function (ContainerInterface $container)
{
	return new SettingsParametersPolicy(
		$container->get(\App\Modules\Templates\Helper\Settings\Parameters::class),
		$container->get(AclValidator::class),
		$container->get(UserSession::class)
	);
});
$dependencies[Validator::class] = DI\factory(function (ContainerInterface $container)
{
	return new Validator(
		$container->get(Translator::class),
		$container->get(\App\Modules\Templates\Helper\Settings\Parameters::class)
	);
});
$dependencies[FormInputHandler::class] = DI\factory(function (ContainerInterface $container)
{
	return new FormInputHandler(
		$container->get(\App\Modules\Templates\Helper\Settings\Parameters::class),
		$container->get(Validator::class),
	);
});
$dependencies[SettingsFormBuilder::class] = DI\factory(function (ContainerInterface $container)
{
	return new SettingsFormBuilder(
		$container->get(\App\Modules\Templates\Helper\Settings\Parameters::class),
		$container->get(UserSession::class),
		$container->get(FormElementsCreator::class)
	);
});

$dependencies[Orchestrator::class] = DI\factory(function (ContainerInterface $container)
{
	return new Orchestrator(
		$container->get(SettingsFormBuilder::class),
		$container->get(SettingsParametersPolicy::class),
		$container->get(TemplatesService::class),
		$container->get(FormInputHandler::class)
	);
});
$dependencies[ShowSettingsController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowSettingsController(
		$container->get(Orchestrator::class),
		new TemplatePreparer(
			$container->get(Translator::class),
			$container->get(FormTemplatePreparer::class)
		),
		$container->get(Messages::class)
	);
});
// Datatable
$dependencies[TemplatesUsageService::class] = DI\factory(function (ContainerInterface $container)
{
	return new TemplatesUsageService(
		$container->get(TemplateUsageCounterInterface::class)
	);
});

$dependencies[TemplatesDatatableService::class] = DI\factory(function (ContainerInterface $container)
{
	return new TemplatesDatatableService(
		new TemplatesFilterDefinition($container->get(FilterConditions::class)),
		$container->get(DatatableQuery::class),
		$container->get(Parameters::class),
		$container->get(UserSession::class),
		$container->get(TemplatesUsageService::class),
		$container->get(AclValidator::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[Parameters::class] = DI\factory(function (ContainerInterface $container)
{
	return new Parameters(
		$container->get(Sanitizer::class),
		$container->get(Session::class)
	);
});
$dependencies[DatatableBuilder::class] = DI\factory(function (ContainerInterface $container)
{
	return new DatatableBuilder(
		$container->get(BuildService::class),
		$container->get(Parameters::class),
		$container->get(AclValidator::class),
		$container->get(Translator::class),
		$container->get(UsersService::class)
	);
});
$dependencies[DatatablePreparer::class] = DI\factory(function (ContainerInterface $container)
{
	return new DatatablePreparer(
		$container->get(PrepareService::class),
		$container->get(AclValidator::class),
		$container->get(Parameters::class),
		$container->get(Translator::class),
		$container->get(OwnerCell::class)
	);
});
$dependencies[\App\Modules\Templates\Helper\Datatable\Orchestrator::class] = DI\factory(function (ContainerInterface $container)
{
	return new \App\Modules\Templates\Helper\Datatable\Orchestrator(
		$container->get(DatatableBuilder::class),
		$container->get(DatatablePreparer::class),
		$container->get(TemplatesDatatableService::class),
		$container->get(UserSession::class),
		$container->get(TemplatePackService::class)
	);
});

$dependencies[ShowDatatableController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowDatatableController(
		$container->get(\App\Modules\Templates\Helper\Datatable\Orchestrator::class),
		$container->get(DatatableTemplatePreparer::class)
	);
});

$dependencies[TemplateCopyService::class] = DI\factory(function (ContainerInterface $container)
{
	return new TemplateCopyService(
		$container->get(TemplatesRepository::class),
		$container->get(AclValidator::class),
		$container->get(UserSession::class),
		$container->get(Translator::class),
		$container->get('LocalFileSystem'),
		$container->get(Config::class),
		$container->get(Transactions::class)
	);
});

return $dependencies;