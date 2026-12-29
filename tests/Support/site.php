<?php

declare(strict_types=1);

/**
 * A small site for tests/js and packages/viewer/test/site: a page of "php -S",
 * or a command.
 *
 *   php site.php flipbook:process
 *   php site.php bucket          makes the S3 bucket, without rules for browsers
 *   php site.php cors <origin>   sets the rules shown in docs/storage.md
 *   php site.php assets          copies the scripts into the public folder
 *
 * SITE is an empty folder for its database and files. The header X-User or the
 * cookie "user" signs somebody in, and the cookie "language" chooses a language.
 * With SITE_COMMANDS set, POST /run/flipbook:process runs that command.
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
$public = "$site/public";
if (PHP_SAPI !== 'cli' && is_file($public.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false; // sent by the web server itself
}
$app = Application::create();
$app->usePublicPath($public);
is_dir("$site/views") || @mkdir("$site/views");
config([
    'app.key' => str_repeat('k', 32),
    'app.url' => getenv('SITE_URL'),
    'app.name' => 'Test site',
    'view.compiled' => "$site/views",
    'session.driver' => 'file',
    'session.files' => $site,
    'cache.default' => 'file',
    'cache.stores.file' => ['driver' => 'file', 'path' => "$site/cache"],
    'database.default' => 'site',
    'database.connections.site' => ['driver' => 'sqlite', 'database' => "$site/site.sqlite", 'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 5000],
    'filesystems.disks.local' => ['driver' => 'local', 'root' => "$site/files", 'throw' => true],
    'filesystems.disks.s3' => [
        'driver' => 's3', 'key' => 'flipbook', 'secret' => 'flipbook-secret', 'region' => 'us-east-1', 'bucket' => 'books',
        'endpoint' => getenv('S3_ENDPOINT'), 'use_path_style_endpoint' => true, 'throw' => true,
    ],
]);
$signIn = static function (Request $request, Closure $next) {
    $name = $request->header('X-User') ?? $_COOKIE['user'] ?? null;
    app()->setLocale($_COOKIE['language'] ?? 'en');
    $request->setUserResolver(static fn () => $name === null ? null : new GenericUser(['id' => $name]));
    $response = $next($request);
    // As strict as docs/viewer.md says that it may be.
    $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; worker-src 'self'; "
        ."font-src 'self' data:; img-src 'self' blob:; form-action 'self'; base-uri 'none'; frame-src https://www.youtube-nocookie.com https://player.vimeo.com; media-src 'self' ".getenv('S3_ENDPOINT')."; connect-src 'self' ".getenv('S3_ENDPOINT'), false);

    return $response;
};
$app->make('router')->aliasMiddleware('sign-in', $signIn);
config(['flipbook.routes' => ['prefix' => 'flipbook', 'reader' => 'read', 'middleware' => ['web', 'sign-in']]]);
$app->register(FlipbookServiceProvider::class);
Route::middleware('web')->get('/', static fn (): string => 'The page with the form.');
Route::middleware(['web', 'sign-in'])->get('/highlights/{slug}', static fn (string $slug): string => '<!DOCTYPE html><html lang="en"><title>Home</title><link rel="stylesheet" href="/vendor/flipbook/highlights.css"><main><h1>Home</h1>'
    .Illuminate\Support\Facades\Blade::render('<x-flipbook-highlights :publication="$slug" heading="In this issue" />', ['slug' => $slug]).'</main></html>');
Gate::define(Access::PUBLISH, static fn (GenericUser $user): bool => true);

if (getenv('SITE_COMMANDS')) {
    Route::post('/run/{command}', static function (string $command): string {
        exec(PHP_BINARY.' '.escapeshellarg(__FILE__).' '.escapeshellarg($command).' 2>&1', $output, $code);
        abort_if($code !== 0, 500);

        return implode("\n", $output);
    });
}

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
    case 'assets':
        $app->make(Console::class)->call('vendor:publish', ['--tag' => 'flipbook-assets', '--force' => true]);
        break;
    default:
        exit($app->make(Console::class)->call($argv[1], $argv[1] === 'migrate' ? ['--force' => true] : [], new StreamOutput(STDOUT)));
}
