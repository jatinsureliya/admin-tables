<?php

namespace Shree\AdminTables;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Yajra\DataTables\EloquentDataTable;

class AdminTablesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/admin-tables.php', 'admin-tables');
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/admin-tables.php' => config_path('admin-tables.php')], 'admin-tables-config');
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../stubs' => base_path('stubs')], 'admin-tables-stubs');
            $this->commands(MakeAdminTable::class);
        }
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'admin-tables');

        // Yajra asks the config which class answers an Eloquent table. An app that set its own class keeps it.
        if (in_array(config('datatables.engines.eloquent'), [null, EloquentDataTable::class], true)) {
            config(['datatables.engines.eloquent' => AdminTable::class]);
        }
    }
}
