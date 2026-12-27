<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Support\Facades\Schema;
use Shree\AdminTables\AdminTablesServiceProvider;
use Shree\AdminTables\Tests\Fixtures\Member;
use Shree\AdminTables\Tests\Fixtures\Payment;
use Yajra\DataTables\DataTablesServiceProvider;
use Yajra\DataTables\Utilities\Request as DataTablesRequest;

/**
 * A bare Laravel app with members and payments, on SQLite in memory. To run on MySQL, make an EMPTY database first: the
 * tables members, payments, people, friends, banners and requests in it are dropped. In PowerShell:
 *
 * $env:TABLES_DB='mysql'; $env:TABLES_DB_DATABASE='admin_tables_test'; vendor/bin/phpunit
 */
abstract class TestCase extends LaravelTestCase
{
    public function createApplication(): Application
    {
        $base = sys_get_temp_dir().'/admin-tables-test-app';
        foreach (['bootstrap/cache', 'config', 'storage/framework/views', 'storage/framework/cache', 'storage/logs'] as $folder) {
            is_dir("$base/$folder") || mkdir("$base/$folder", 0777, true);
        }

        // Blade reads the app's namespace from it.
        file_put_contents("$base/composer.json", '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
        is_dir("$base/app") || mkdir("$base/app");

        $app = Application::configure($base)->withExceptions()->create();
        $app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'app.debug' => true,
            'admin-tables.export' => true,
            'view.compiled' => "$base/storage/framework/views",
            'database.default' => 'tables',
            'database.connections.tables' => getenv('TABLES_DB') === 'mysql' ? [
                'driver' => 'mysql',
                'host' => getenv('TABLES_DB_HOST') ?: '127.0.0.1',
                'port' => getenv('TABLES_DB_PORT') ?: '3306',
                'database' => getenv('TABLES_DB_DATABASE'),
                'username' => getenv('TABLES_DB_USERNAME') ?: 'root',
                'password' => getenv('TABLES_DB_PASSWORD') ?: '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
            ] : ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
        ]);
        $app->register(DataTablesServiceProvider::class);
        $app->register(AdminTablesServiceProvider::class);
        // One request object per request, as in a real app: a test sends several.
        $app->bind('datatables.request', fn () => new DataTablesRequest);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['payments', 'friends', 'people', 'members'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('friends', function (Blueprint $table) {
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('friend_id');
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members');
            $table->decimal('amount', 12, 2);
            $table->unsignedTinyInteger('status')->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    protected function member(string $name = 'Asha'): Member
    {
        // An id and a date a payment never has, so a mixed-up row shows.
        return Member::forceCreate(['id' => 9000 + Member::count(), 'name' => $name, 'created_at' => '2001-01-01 00:00:00']);
    }

    /** @param  array<string, mixed>  $values */
    protected function payment(array $values = []): Payment
    {
        return Payment::forceCreate($values + ['member_id' => Member::value('id') ?? $this->member()->id, 'amount' => 10, 'created_at' => '2026-12-10 12:00:00']);
    }
}
