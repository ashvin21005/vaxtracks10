<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // @versionedAsset('js/app.js') => /js/app.js?v=<file modified time>, so browsers fetch the new
        // file after every deploy instead of reusing a stale cached copy.
        Blade::directive('versionedAsset', fn (string $path) => "<?php echo e(\\App\\Providers\\AppServiceProvider::versionedAsset({$path})); ?>");
    }

    public static function versionedAsset(string $path): string
    {
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
