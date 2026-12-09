<?php

declare(strict_types=1);

namespace App\Providers;

use App\Agents\AgentScope;
use App\Agents\CurrentRun;
use App\Evidence\ObjectStore;
use App\Evidence\S3ObjectStore;
use App\Ocsf\EventValidator;
use App\OpenApi\DataToSchema;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Server;
use Illuminate\Routing\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentRun::class);
        $this->app->singleton(EventValidator::class);
        $this->app->singleton(ObjectStore::class, static fn (): ObjectStore => S3ObjectStore::fromConfig());
    }

    public function boot(): void
    {
        Passport::viewPrefix('passport');
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::tokensCan(array_column(AgentScope::cases(), 'value', 'value'));

        $scramble = Scramble::configure();
        $scramble->routes(static fn (Route $route): bool => $route->uri() === 'healthz' || str_starts_with($route->uri(), 'api/'));
        // A relative server keeps openapi.json identical on every machine, so drift checks are meaningful.
        $scramble->withDocumentTransformers(static function (OpenApi $document): void {
            $document->servers = [new Server('/')];
        });

        Scramble::registerExtension(DataToSchema::class);
    }
}
