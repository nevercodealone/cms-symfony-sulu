#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Kernel-free entry point for the schema validation (CI: validate_schema_stage).
 *
 * bin/console boots the full Sulu kernel, which needs a database connection.
 * The validation only does HTTP, so the command is wired by hand here:
 *   php bin/validate-schema.php --base-url=https://user:pass@stage.example
 */

use App\Command\ValidateSchemaCommand;
use App\Service\SchemaMarkupValidator;
use Symfony\Component\Console\Application;
use Symfony\Component\HttpClient\HttpClient;

require dirname(__DIR__) . '/vendor/autoload.php';

$httpClient = HttpClient::create();
$command = new ValidateSchemaCommand($httpClient, new SchemaMarkupValidator($httpClient));

$application = new Application('nca-schema-validate');
$application->addCommand($command);
$application->setDefaultCommand((string) $command->getName(), true);
$application->run();
