<?php

namespace ReviewX;

\defined("ABSPATH") || exit;
return ['name' => 'ReviewX', 'slug' => 'reviewx', 'prefix' => 'rvx', 'rest_api_namespace' => 'reviewx', 'version' => '0.0.1', 'initial_handlers' => ['activated' => \ReviewX\Handlers\PluginActivatedHandler::class, 'deactivated' => \ReviewX\Handlers\PluginDeactivatedHandler::class, 'uninstalled' => [\ReviewX\Handlers\PluginUninstallerHandler::class, 'handleUninstall']], 'providers' => [\ReviewX\WPDrill\Providers\ShortcodeServiceProvider::class, \ReviewX\WPDrill\Providers\DBServiceProvider::class, \ReviewX\WPDrill\Providers\RequestServiceProvider::class, \ReviewX\WPDrill\Providers\MenuServiceProvider::class, \ReviewX\WPDrill\Providers\ViewServiceProvider::class, \ReviewX\WPDrill\Providers\ConfigServiceProvider::class, \ReviewX\WPDrill\Providers\EnqueueServiceProvider::class, \ReviewX\WPDrill\Providers\RoutingServiceProvider::class, \ReviewX\WPDrill\Providers\MigrationServiceProvider::class, \ReviewX\WPDrill\Providers\CommonServiceProvider::class, \ReviewX\Providers\PluginServiceProvider::class, \ReviewX\Widgets\WidgetServiceProvider::class], 'build' => ['output_dir' => '.dist', 'commands' => ['before' => [], 'after' => [
    // In the build: no autoload-dev (Tests\) entries in the shipped autoloader.
    ['composer', 'dump-autoload', '--no-dev'],
]], 'cleanup' => [
    // composer.json stays: Plugin Check expects it beside the vendor directory,
    // and it only lists the packages the plugin already ships.
    'composer.lock',
    'scoper.inc.php',
    '.editorconfig',
    '.gitignore',
    '.php-cs-fixer.cache',
    'package.json',
    'package-lock.json',
    '.env.dev',
    '.git',
    'node_modules',
    '.vscode',
    'frontend/.nx.cache',
    'frontend/.vscode',
    'frontend/apps',
    'frontend/libs',
    'frontend/locals',
    'frontend/node_modules',
    'frontend/scripts',
    'frontend/.editorconfig',
    'frontend/.eslintignore',
    'frontend/.eslintrc.json',
    'frontend/.gitignore',
    'frontend/.prettierignore',
    'frontend/.prettierrc',
    'frontend/client-build.sh',
    'frontend/.prettierrc',
    'frontend/gettext-extract.js',
    'frontend/locals.js',
    'frontend/localsToJson.js',
    'frontend/nx.json',
    'frontend/package.json',
    'frontend/README.md',
    'frontend/reset.sh',
    'frontend/tsconfig.base.json',
    'frontend/yarn.lock',
    'frontend/dist/frontend.dist.libs.share-ui',
    "frontend/locals",
    "frontend/package-lock.json",
    "vendor/php-di/php-di/src/Compiler/Template.php",
    "storage/cache/views",
    "php-scoper",
    "build.sh",
    "release.sh",
    "nohup.out",
    "reset-client.sh",
    "run_nohup.sh",
    "tunnel.sh",
    "wpdrill",
    "yarn.lock",
    'storage/cache/views/',
    'client-build.sh',
    'dev-docs',
    'cloudflared_tunnel.log',
    // Unit tests are for development only. Everything that runs or configures them stays
    // out of the package: ours (PHPUnit, Vitest, Playwright; the specs under frontend/apps
    // and frontend/libs go with those two source directories above) and the ones
    // third-party packages ship. scoper.inc.php keeps most of this out of the build in the
    // first place and release.sh refuses to package any of it; this list is the last line.
    // Keep it complete: it is also what tests/Unit/Build/ReleaseCleanupTest.php checks.
    'tests',
    'phpunit.xml',
    'phpunit.xml.dist',
    '.phpunit.result.cache',
    '.phpunit.cache',
    'frontend/tests',
    'frontend/vitest.unit.config.ts',
    'frontend/vitest.workspace.ts',
    'vendor/nahid/apiz/Tests',
]]];
