<?php

namespace Usamamuneerchaudhary\Notifier\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Support\ViewErrorBag;
use Livewire\LivewireServiceProvider;
use Livewire\Mechanisms\DataStore;
use Usamamuneerchaudhary\Notifier\NotifierServiceProvider;
use Usamamuneerchaudhary\Notifier\Tests\Fixtures\AdminPanelProvider;

/**
 * A booted Filament panel with the Notifier plugin, for testing resource pages and actions.
 */
abstract class FilamentTestCase extends UserTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Livewire's validation feature reads the shared error bag through one DataStore instance.
        $this->app['view']->share('errors', new ViewErrorBag);
        $store = $this->app->make(DataStore::class);
        $this->app->instance(DataStore::class, $store);

        $this->actingAs($this->makeUser());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function getPackageProviders($app)
    {
        return array_values(array_filter([
            LivewireServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            class_exists(SchemasServiceProvider::class) ? SchemasServiceProvider::class : null,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            class_exists(InfolistsServiceProvider::class) ? InfolistsServiceProvider::class : null,
            NotificationsServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            NotifierServiceProvider::class,
            AdminPanelProvider::class,
        ]));
    }
}
