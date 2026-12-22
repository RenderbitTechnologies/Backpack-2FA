<?php

namespace Renderbit\Backpack2fa\Tests\Fixtures;

use Backpack\ThemeTabler\AddonServiceProvider;

/** The theme looks for its files in base_path('vendor'), which Testbench moves. */
class ThemeServiceProvider extends AddonServiceProvider
{
    protected string $path = __DIR__.'/../../vendor/backpack/theme-tabler';
}
