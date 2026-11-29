<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Usamamuneerchaudhary\Notifier\FilamentNotifierPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->plugin(FilamentNotifierPlugin::make());
    }
}
