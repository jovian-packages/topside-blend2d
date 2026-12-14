<?php

namespace Jovian\Graphics\Blend2D\Providers;

use ReflectionException;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Fonts\FontLoadingManager;
use Surface\Fonts\TextSettingManager;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\Graphics\Blend2D\Fonts\Blend2DText;
use Jovian\Graphics\Blend2D\Fonts\Blend2DFontLoader;
use Jovian\Graphics\Blend2D\Images\Blend2DImageBridge;
use Jovian\Graphics\Blend2D\Painting\Blend2DPaintingBridge;

class Blend2DServiceProvider extends ServiceProvider
{
    /**
     * @throws ReflectionException
     */
    public function register(): void
    {
        $this->mergeConfigs();
        $this->registerSingletons();
        $this->registerFontLoader();
        $this->registerTextSetter();
    }

    public function boot(): void
    {
        $this->publishConfigs();
    }

    protected function configs(): array
    {
        $dir = dirname(__DIR__, 2).'/config';

        return ['painting.libraries.blend2d' => "{$dir}/blend2d.php"];
    }

    protected function mergeConfigs(): void
    {
        foreach ($this->configs() as $key => $path) {
            $this->mergeConfigFrom($path, $key);
        }
    }

    protected function publishConfigs(): void
    {
        $published = [];
        foreach ($this->configs() as $key => $path) {
            $published[$path] = $this->app->configPath("{$key}.php");
        }

        $this->publishes($published, 'surface-config');
    }

    /**
     * @throws ReflectionException
     */
    protected function registerSingletons(): void
    {
        $this->app->registerSingleton(
            'painting-bridge:blend2d',
            fn(FrameworkCore $app) => new Blend2DPaintingBridge($app),
        );

        $this->app->registerSingleton(
            'image-bridge:blend2d',
            fn(FrameworkCore $app) => new Blend2DImageBridge($app),
        );
    }

    /**
     * Adds this library's font loading driver to topside's manager, for the code that draws text
     * with this library to ask for by name.
     */
    protected function registerFontLoader(): void
    {
        $this->callAfterResolving(
            FontLoadingManager::class,
            fn(FontLoadingManager $loaders) => $loaders->extend(
                'blend2d',
                fn(FrameworkCore $app) => new Blend2DFontLoader($app),
            ),
        );
    }

    /**
     * Adds this library's text setting driver to topside's manager under the painting bridge's name,
     * so an app that paints with this library sets its text with it.
     */
    protected function registerTextSetter(): void
    {
        $this->callAfterResolving(
            TextSettingManager::class,
            fn(TextSettingManager $setters) => $setters->extend(
                'blend2d',
                fn(FrameworkCore $app) => new Blend2DText($app),
            ),
        );
    }
}
