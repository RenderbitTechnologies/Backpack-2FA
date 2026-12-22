<?php

namespace Renderbit\Backpack2fa\Tests\Fixtures;

use Backpack\ThemeCoreuiv2\AddonServiceProvider;

/** See ThemeServiceProvider for why the path is set. */
class CoreUiV2ServiceProvider extends AddonServiceProvider
{
    protected string $path = __DIR__.'/../../vendor/backpack/theme-coreuiv2';
}
