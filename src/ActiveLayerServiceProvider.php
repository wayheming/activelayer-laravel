<?php

namespace ActiveLayer\Laravel;

use ActiveLayer\Laravel\Contracts\IpResolver;
use ActiveLayer\Laravel\Contracts\SpamResponder;
use ActiveLayer\Laravel\Http\Middleware\ProtectAgainstSpam;
use ActiveLayer\Laravel\Responders\RedirectBackResponder;
use ActiveLayer\Laravel\Signals\SignalFields;
use ActiveLayer\Laravel\Support\RequestIpResolver;
use ActiveLayer\Laravel\View\Components\Signals;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class ActiveLayerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/activelayer.php', 'activelayer');

        $this->app->bind(IpResolver::class, static function (Application $app): IpResolver {
            $resolver = $app->make(Config::class)->get('activelayer.ip_resolver');

            return $app->make(is_string($resolver) && $resolver !== '' ? $resolver : RequestIpResolver::class);
        });

        $this->app->bind(SpamResponder::class, static function (Application $app): SpamResponder {
            $responder = $app->make(Config::class)->get('activelayer.responder');

            return $app->make(is_string($responder) && $responder !== '' ? $responder : RedirectBackResponder::class);
        });

        $this->app->scoped(ActiveLayer::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'activelayer');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'activelayer');

        // The signal fields are large and single-use: keep them out of the
        // old input that Laravel flashes after a failed validation.
        $this->callAfterResolving(ExceptionHandler::class, static function (ExceptionHandler $handler): void {
            if (method_exists($handler, 'dontFlash')) {
                $handler->dontFlash(SignalFields::names());
            }
        });

        Blade::component('activelayer-signals', Signals::class);
        Blade::directive('activelayerSignalsStyles', static fn (): string => '<?php echo \\'.Signals::class.'::stylesheetTag(); ?>');
        Blade::directive('activelayerSignalsScript', static fn (): string => '<?php echo \\'.Signals::class.'::scriptTag(); ?>');

        $this->app->make(Router::class)->aliasMiddleware('activelayer.protect', ProtectAgainstSpam::class);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/activelayer.php' => config_path('activelayer.php'),
            ], 'activelayer-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/activelayer'),
            ], 'activelayer-views');

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->langPath('vendor/activelayer'),
            ], 'activelayer-lang');

            // The built client-signals script (@activelayer/signals) and the
            // stylesheet for sites that forbid inline styles.
            $this->publishes([
                __DIR__.'/../resources/dist' => public_path(Signals::PUBLIC_DIRECTORY),
            ], 'activelayer-assets');
        }
    }
}
