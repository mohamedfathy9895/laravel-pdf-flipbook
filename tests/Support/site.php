<?php

declare(strict_types=1);

/**
 * A small site for tests/js: a page of "php -S", or a command.
 *
 *   php site.php flipbook:process
 *   php site.php bucket          makes the S3 bucket, without rules for browsers
 *   php site.php cors <origin>   sets the rules shown in docs/storage.md
 *
 * SITE is an empty folder for its database and files. The header X-User signs
 * somebody in.
 */

use FlipbookKit\FlipbookServiceProvider;
use FlipbookKit\Http\Access;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\Foundation\Application;
use Symfony\Component\Console\Output\StreamOutput;

require __DIR__.'/../../vendor/autoload.php';

$site = (string) getenv('SITE');
$app = Application::create();
config([
    'app.key' => str_repeat('k', 32),
    'app.url' => getenv('SITE_URL'),
    'session.driver' => 'file',
    'session.files' => $site,
    'database.default' => 'site',
    'database.connections.site' => ['driver' => 'sqlite', 'database' => "$site/site.sqlite", 'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 5000],
    'filesystems.disks.local' => ['driver' => 'local', 'root' => "$site/files", 'throw' => true],
    'filesystems.disks.s3' => [
        'driver' => 's3', 'key' => 'flipbook', 'secret' => 'flipbook-secret', 'region' => 'us-east-1', 'bucket' => 'books',
        'endpoint' => getenv('S3_ENDPOINT'), 'use_path_style_endpoint' => true, 'throw' => true,
    ],
]);
$signIn = static function (Request $request, Closure $next) {
    $name = $request->header('X-User');
    $request->setUserResolver(static fn () => $name === null ? null : new GenericUser(['id' => $name]));

    return $next($request);
};
$app->make('router')->aliasMiddleware('sign-in', $signIn);
config(['flipbook.routes' => ['prefix' => 'flipbook', 'middleware' => ['web', 'sign-in']]]);
$app->register(FlipbookServiceProvider::class);
Route::middleware('web')->get('/', static fn (): string => 'The page with the form.');
Gate::define(Access::PUBLISH, static fn (GenericUser $user): bool => true);

if (PHP_SAPI !== 'cli') {
    $kernel = $app->make(Http::class);
    $response = $kernel->handle($request = Request::capture())->send();
    $kernel->terminate($request, $response);

    return;
}
switch ($argv[1]) {
    case 'bucket':
        Storage::disk('s3')->getClient()->createBucket(['Bucket' => 'books']);
        break;
    case 'cors':
        preg_match('/```json\n(.+?)```/s', (string) file_get_contents(__DIR__.'/../../docs/storage.md'), $m);
        Storage::disk('s3')->getClient()->putBucketCors(['Bucket' => 'books', 'CORSConfiguration' => [
            'CORSRules' => json_decode(str_replace('https://www.example.com', $argv[2], $m[1]), true, flags: JSON_THROW_ON_ERROR),
        ]]);
        break;
    default:
        exit($app->make(Console::class)->call($argv[1], $argv[1] === 'migrate' ? ['--force' => true] : [], new StreamOutput(STDOUT)));
}
