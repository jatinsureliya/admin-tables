<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\ViewException;
use Shree\AdminTables\Tests\Fixtures\Banner;

/** The parts of the filter bar that came with 0.8. What they do in a page is in page.test.mjs. */
class ComponentsTest extends TestCase
{
    private const MODEL = Banner::class;

    public function test_tabs_open_on_all_or_on_the_chosen_one(): void
    {
        $open = fn (string $html) => preg_match_all('/aria-pressed="true" data-tab="(.*?)"/', $html, $found) ? $found[1] : [];

        $html = Blade::render('<x-admin-tables::tabs name="status" :model="'.self::MODEL.'::class" />');
        $this->assertSame([''], $open($html));
        $this->assertSame(4, substr_count($html, 'data-tab='));
        $this->assertStringContainsString('aria-label="Status"', $html);

        // 0 is a value, not "nothing".
        $this->assertSame(['0'], $open(Blade::render('<x-admin-tables::tabs name="status" :model="'.self::MODEL.'::class" :selected="0" />')));
        $html = Blade::render('<x-admin-tables::tabs name="kind" list="status" :model="'.self::MODEL.'::class" :all="false" />');
        $this->assertSame(['0'], $open($html));
        $this->assertStringNotContainsString('data-tab=""', $html);
    }

    public function test_a_select_that_searches(): void
    {
        $html = Blade::render('<x-admin-tables::filters table="#tblOrders"><x-admin-tables::select name="user" search="/find?a=1&b=2" selected="55" /></x-admin-tables::filters>');

        $this->assertStringContainsString('data-table-search="/find?a=1&amp;b=2"', $html);
        $this->assertStringContainsString('aria-controls="filter_user_tblOrders_list"', $html);
        $this->assertStringContainsString('<option value="55" selected>#55</option>', $html);
        $this->assertStringNotContainsString('data-all', Blade::render('<x-admin-tables::select name="user" search="/find" :all="false" />'));

        // Without "All" there is always a choice, once there is one.
        $this->assertStringNotContainsString('<option value=""', Blade::render('<x-admin-tables::select name="user" search="/find" :all="false" selected="55" />'));
        $this->assertStringContainsString('<option value=""', Blade::render('<x-admin-tables::select name="user" search="/find" :all="false" selected="" />'));

        $this->expectException(ViewException::class);
        Blade::render('<x-admin-tables::select name="user" search="/find" multiple />');
    }

    public function test_saved_filters_need_someone_to_save_them_for(): void
    {
        $bar = fn (mixed $saved) => Blade::render('<x-admin-tables::filters :saved="$saved" />', ['saved' => $saved]);

        foreach ([null, '', false] as $nobody) {
            $this->assertStringNotContainsString('data-filters-saved', $bar($nobody));
        }
        $this->assertStringContainsString('data-filters-saved="7./.#tblList"', $bar(7));

        // One list for all members, not one for each.
        Route::get('members/{id}/orders', fn () => $bar(7))->name('members.orders');
        $this->get('members/5/orders')->assertSee('data-filters-saved="7.members.orders.#tblList"', false);
    }
}
