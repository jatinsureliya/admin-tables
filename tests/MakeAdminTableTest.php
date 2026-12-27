<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Shree\AdminTables\Testing\AsksAdminTables;
use Shree\AdminTables\Tests\Fixtures\Banner;
use Shree\AdminTables\Tests\Fixtures\Request as RequestFixture;

class MakeAdminTableTest extends TestCase
{
    use AsksAdminTables;

    private const MODEL = 'Shree/AdminTables/Tests/Fixtures/Banner';

    private string $controller;

    private string $view;

    protected function setUp(): void
    {
        parent::setUp();
        Banner::makeTable();
        $this->controller = app_path('Http/Controllers/Admin/BannerController.php');
        $this->view = resource_path('views/admin/banners/index.blade.php');
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    /** Only what these tests write, in the bare app in the computer's folder for temporary files. */
    private function clean(): void
    {
        File::delete([$this->controller, $this->view, base_path('stubs/admin-table.controller.stub'), base_path('stubs/admin-table.view.stub')]);
    }

    private function make(array $options = [], string $model = self::MODEL): array
    {
        return [Artisan::call('make:admin-table', ['model' => $model] + $options), Artisan::output()];
    }

    /** @return class-string the made controller, under a name of its own: PHP keeps a class for the whole run */
    private function load(): string
    {
        $name = 'Made'.bin2hex(random_bytes(6));
        eval(str_replace(['<?php', 'class BannerController'], ['', "class $name"], File::get($this->controller)));

        return app()->getNamespace().'Http\\Controllers\\Admin\\'.$name;
    }

    public function test_the_made_list_works(): void
    {
        [$code, $said] = $this->make();
        $this->assertSame(0, $code, $said);
        $this->assertStringContainsString("Route::get('banners/data', [\\App\\Http\\Controllers\\Admin\\BannerController::class, 'data'])->name('admin.banners.data');", $said);

        $this->app['view']->addLocation(resource_path('views'));
        $made = $this->load();
        Route::get('admin/banners', [$made, 'index'])->name('admin.banners.index');
        Route::get('admin/banners/data', [$made, 'data'])->name('admin.banners.data');
        Route::getRoutes()->refreshNameLookups();
        Banner::forceCreate(['title' => 'One <b>', 'status' => 1, 'price' => 1234.5, 'pin' => '4321', 'api_token' => 'SECRET', 'internal_note' => 'PRIVATE', 'body' => 'LONG', 'shown_on' => '2026-12-05', 'paid_at' => '2026-12-06 10:00:00', 'is_active' => true, 'position' => 4, 'created_at' => '2026-12-01 09:00:00']);
        Banner::forceCreate(['title' => 'Two', 'status' => 0, 'is_active' => false]);

        $this->assertSame([], $this->assertAdminTablesAnswer());
        $this->get('admin/banners')->assertOk()->assertSee('data-table-filter="status"', false)->assertSee('data-table-filter="paid_from"', false)->assertSee('data-table-filter="date_from"', false);

        $answer = $this->askTable('admin.banners.data', ['status' => '1', 'is_active' => '1', 'paid_from' => '2026-12-06', 'shown_to' => '2026-12-05'], sortBy: 'price');
        $rows = $answer->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame(['id', 'title', 'status', 'position', 'price', 'is_active', 'shown_on', 'paid_at', 'created_at'], array_keys($rows[0]));
        $this->assertSame(['1,234.50', '2026-12-05', '2026-12-06 10:00:00', 'One &lt;b&gt;'], [$rows[0]['price'], $rows[0]['shown_on'], $rows[0]['paid_at'], $rows[0]['title']]);
        $this->assertStringContainsString('Shown', $rows[0]['status']);
        foreach (['SECRET', 'PRIVATE', 'LONG', '4321', 'api_token', 'pin'] as $private) {
            $this->assertStringNotContainsString($private, $answer->content());
        }
    }

    public function test_a_model_with_a_taken_name_that_adds_things_of_its_own(): void
    {
        RequestFixture::makeTable();
        $row = RequestFixture::forceCreate(['title' => 'One', 'body' => 'LONG', 'note' => 'PRIVATE', 'paid_at' => '2026-01-05 10:00:00', 'paid_on' => '2026-03-01', "it's" => 'x']);
        $this->controller = app_path('Http/Controllers/Admin/RequestController.php');
        $this->view = resource_path('views/admin/requests/index.blade.php');
        $this->clean();

        [$code, $said] = $this->make(model: 'Shree/AdminTables/Tests/Fixtures/Request');
        $this->assertSame(0, $code, $said);
        $this->assertStringContainsString("it's: its name has signs", $said);
        $this->assertStringContainsString('note: it looks secret', $said);

        eval(str_replace(['<?php', 'class RequestController'], ['', $class = 'class Made'.bin2hex(random_bytes(6))], File::get($this->controller)));
        $made = app()->getNamespace().'Http\\Controllers\\Admin\\'.substr($class, 6);
        Route::get('requests/data', [$made, 'data'])->name('requests.data');
        Route::getRoutes()->refreshNameLookups();

        // Two dates, two filters.
        $page = File::get($this->view);
        $this->assertStringContainsString('dates name="paid" compact', $page);
        $this->assertStringContainsString('dates name="paid_on" compact', $page);
        RequestFixture::preventAccessingMissingAttributes();
        try {
            foreach ([['paid_from' => '2026-01-05', 'paid_to' => '2026-01-05'], ['paid_on_from' => '2026-03-01']] as $asked) {
                $rows = $this->get('requests/data?'.http_build_query($asked))->assertOk()->json('data');
                $this->assertSame([[$row->id, 'One']], array_map(fn (array $one) => [$one['id'], $one['title']], $rows));
                $this->assertSame(['id', 'title', 'paid_at', 'paid_on'], array_keys($rows[0]));
            }
        } finally {
            RequestFixture::preventAccessingMissingAttributes(false);
        }
        $this->assertSame([], $this->get('requests/data?paid_on_from=2026-03-02')->json('data'));
    }

    public function test_a_key_that_the_model_hides_is_said(): void
    {
        RequestFixture::makeTable();
        RequestFixture::$hides = ['id'];
        [$code, $said] = $this->make(model: 'Shree/AdminTables/Tests/Fixtures/Request');
        RequestFixture::$hides = [];

        $this->assertSame(1, $code);
        $this->assertStringContainsString('the model hides it', $said);
        $this->assertStringNotContainsString('migration', $said);
    }

    public function test_a_title_that_is_a_language_file_is_written_as_it_is(): void
    {
        app('translator')->addLines(['Title.x' => 'y'], 'en');
        $this->make();

        $this->assertStringContainsString('<th>Title</th>', File::get($this->view));
        $this->assertStringContainsString("<th>{{ __('Price') }}</th>", File::get($this->view));
    }

    public function test_it_says_what_it_left_out(): void
    {
        $said = $this->make()[1];

        foreach (['pin: it looks secret', 'api_token: it looks secret', 'internal_note: the model hides it', 'body: too long', 'options: too long', 'updated_at: seldom', 'deleted_at: seldom', "member_id: show a column of the relation instead, such as { data: 'member.name' }"] as $line) {
            $this->assertStringContainsString($line, $said);
        }
    }

    public function test_a_file_that_is_there_stays(): void
    {
        File::ensureDirectoryExists(dirname($this->view));
        File::put($this->view, 'mine');

        [$code, $said] = $this->make();
        $this->assertSame([1, 'mine', false], [$code, File::get($this->view), File::exists($this->controller)]);
        $this->assertStringContainsString('resources/views/admin/banners/index.blade.php', $said);

        $this->assertSame(0, $this->make(['--force' => true])[0]);
        $this->assertStringContainsString('tblList', File::get($this->view));
    }

    public function test_the_apps_own_stubs_are_used(): void
    {
        Artisan::call('vendor:publish', ['--tag' => 'admin-tables-stubs']);
        $own = base_path('stubs/admin-table.view.stub');
        $this->assertFileExists($own);
        File::put($own, "@extends('layouts.admin')\n".File::get($own));

        $this->make();
        $this->assertStringStartsWith("@extends('layouts.admin')", File::get($this->view));
    }

    public function test_exports_are_offered_only_where_they_are_allowed(): void
    {
        $this->make();
        $this->assertStringContainsString("adminTables.buttons(@js(__('Banners')))", File::get($this->view));

        config(['admin-tables.export' => false]);
        $this->make(['--force' => true]);
        $this->assertStringContainsString("adminTables.buttons(@js(__('Banners')), { export: false })", File::get($this->view));
    }

    public function test_what_cannot_be_made_is_said(): void
    {
        $this->assertStringContainsString('There is no model App\Models\Nothing', $this->make(model: 'Nothing')[1]);
        $this->assertStringContainsString('needs one key column', $this->make(model: 'Shree/AdminTables/Tests/Fixtures/Hit')[1]);
        Schema::drop('banners');
        [$code, $said] = $this->make();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Run its migration first', $said);
        $this->assertFileDoesNotExist($this->controller);
    }

    public function test_the_command_is_there(): void
    {
        $this->assertArrayHasKey('make:admin-table', $this->app->make(Kernel::class)->all());
    }
}
