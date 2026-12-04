<?php

declare(strict_types=1);

namespace App\Providers;

use App\Evidence\MultipartUploads;
use App\Evidence\S3MultipartUploads;
use App\Evidence\StoreEvidence;
use App\OpenApi\DataToSchema;
use Aws\S3\S3Client;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Server;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MultipartUploads::class, static function (): MultipartUploads {
            $name = StoreEvidence::disk();
            $disk = Storage::disk($name);
            assert($disk instanceof AwsS3V3Adapter, "Evidence disk {$name} must be an S3 disk for multipart uploads.");
            $config = config("filesystems.disks.{$name}");
            assert(is_array($config) && is_string($config['bucket']));
            $public = config('evidence.public_endpoint');
            $ttl = config('evidence.multipart.url_ttl_minutes');
            assert(($public === null || is_string($public)) && is_int($ttl));

            $signer = is_string($public) && $public !== ''
                ? new S3Client([
                    'version' => 'latest',
                    'region' => $config['region'],
                    'endpoint' => $public,
                    'use_path_style_endpoint' => (bool) ($config['use_path_style_endpoint'] ?? false),
                    'credentials' => ['key' => $config['key'], 'secret' => $config['secret']],
                ])
                : $disk->getClient();

            return new S3MultipartUploads($disk->getClient(), $signer, $config['bucket'], $ttl);
        });
    }

    public function boot(): void
    {
        Passport::viewPrefix('passport');
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));

        $scramble = Scramble::configure();
        $scramble->routes(static fn (Route $route): bool => $route->uri() === 'healthz' || str_starts_with($route->uri(), 'api/'));
        // A relative server keeps openapi.json identical on every machine, so drift checks are meaningful.
        $scramble->withDocumentTransformers(static function (OpenApi $document): void {
            $document->servers = [new Server('/')];
        });

        Scramble::registerExtension(DataToSchema::class);
    }
}
