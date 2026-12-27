<?php

namespace Shree\AdminTables\Tests;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Shree\AdminTables\FiltersTables;
use Shree\AdminTables\Tests\Fixtures\Banner;
use Yajra\DataTables\Facades\DataTables;

class TabsTest extends TestCase
{
    use FiltersTables;

    protected function setUp(): void
    {
        parent::setUp();
        Banner::makeTable();
        $asha = $this->member('Asha')->id;
        $ravi = $this->member('Ravi')->id;
        // Hidden 2, Shown 3, Planned 0, and one with a status that is in no list.
        foreach ([[0, 10, $asha], [0, 20, $ravi], [1, 30, $asha], [1, 40, $asha], [1, 50, $ravi], [9, 60, $asha]] as $i => [$status, $price, $member]) {
            Banner::forceCreate(['id' => $i + 1, 'title' => 'Banner '.($i + 1), 'status' => $status, 'price' => $price, 'member_id' => $member, 'position' => $i]);
        }
    }

    private function ask(array $parameters = [], ?Closure $table = null, ?Closure $query = null): TestResponse
    {
        Route::get('banners', function () use ($table, $query) {
            $made = DataTables::eloquent($this->filterRange($query ? $query() : Banner::query(), request(), ['price']))->tabs('status');

            return ($table ? $table($made) : $made)->toJson();
        });

        return $this->getJson('banners?'.http_build_query($parameters + [
            'draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => ''],
            'columns' => [
                ['data' => 'id', 'name' => '', 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '']],
                ['data' => 'title', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
            ],
        ]));
    }

    private function assertAnswer(array $ids, array $counts, TestResponse $answer): void
    {
        $answer->assertOk()->assertJsonMissingPath('error');
        $this->assertSame($ids, collect($answer->json('data'))->pluck('id')->sort()->values()->all());
        $this->assertEquals($counts, $answer->json('tabs.status'));
    }

    public function test_the_open_tab_is_listed_and_every_tab_is_counted(): void
    {
        $all = ['' => 6, 0 => 2, 1 => 3, 2 => 0];

        $this->assertAnswer([1, 2, 3, 4, 5, 6], $all, $this->ask());
        $this->assertAnswer([1, 2, 3, 4, 5, 6], $all, $this->ask(['status' => '']));
        $this->assertAnswer([1, 2], $all, $this->ask(['status' => '0']));
        $this->assertAnswer([3, 4, 5], $all, $this->ask(['status' => '1'])->assertJson(['recordsTotal' => 6, 'recordsFiltered' => 3]));
        $this->assertAnswer([], $all, $this->ask(['status' => '2']));
    }

    /** MySQL reads "abc" as 0. */
    #[DataProvider('unknown')]
    public function test_a_value_that_is_not_in_the_list_finds_nothing(mixed $value): void
    {
        $this->assertAnswer([], ['' => 6, 0 => 2, 1 => 3, 2 => 0], $this->ask(['status' => $value]));
    }

    public static function unknown(): array
    {
        return [['abc'], ['9'], ['1x'], [['abc']]];
    }

    public function test_the_counts_know_the_other_filters_and_the_search(): void
    {
        $this->assertAnswer([3, 4], ['' => 3, 0 => 1, 1 => 2, 2 => 0], $this->ask(['status' => '1', 'price_from' => '15', 'price_to' => '45']));
        // One with "or" in it.
        $this->assertAnswer([3, 5], ['' => 3, 0 => 1, 1 => 2, 2 => 0], $this->ask(['status' => '1'], query: fn () => Banner::query()->where(fn ($q) => $q->where('id', 1)->orWhereIn('id', [3, 5]))));
    }

    public function test_the_search(): void
    {
        $this->assertAnswer([3], ['' => 1, 0 => 0, 1 => 1, 2 => 0], $this->ask(['status' => '1', 'search' => ['value' => 'Banner 3']]));
        $this->assertAnswer([], ['' => 1, 0 => 1, 1 => 0, 2 => 0], $this->ask(['status' => '1', 'search' => ['value' => 'Banner 2']]));
    }

    public function test_totals_and_pages_go_with_the_open_tab(): void
    {
        $answer = $this->ask(['status' => '1', 'start' => 2, 'length' => 2], fn ($table) => $table->totals('price'));

        $answer->assertJson(['totals' => ['price' => '120.00'], 'recordsFiltered' => 3]);
        $this->assertCount(1, $answer->json('data'));
        $this->assertEquals(['' => 6, 0 => 2, 1 => 3, 2 => 0], $answer->json('tabs.status'));
    }

    public function test_files_hold_the_open_tab_and_do_not_count(): void
    {
        $counting = 0;
        DB::listen(function ($query) use (&$counting) {
            $counting += str_contains($query->sql, 'tab_rows') ? 1 : 0;
        });

        $this->ask(['status' => '0', 'export' => 'rows'])->assertJsonCount(2, 'data')->assertJsonMissingPath('tabs');
        $this->assertSame("\"Banner 2\"\n\"Banner 1\"\n#complete\n", $this->ask(['status' => '0', 'export' => 'csv', 'export_columns' => '1', 'order' => [['column' => 0, 'dir' => 'desc']]])->streamedContent());
        $this->assertSame(0, $counting);
    }

    public function test_two_sets_of_tabs_count_each_other(): void
    {
        $answer = $this->ask(['status' => '1', 'kind' => '0'], fn ($table) => $table->tabs('kind', column: 'status', list: 'status'));

        $this->assertSame([], $answer->json('data'));
        // Of kind 0 there is none in any other status, and the other way round.
        $this->assertEquals(['' => 2, 0 => 2, 1 => 0, 2 => 0], $answer->json('tabs.status'));
        $this->assertEquals(['' => 3, 0 => 0, 1 => 3, 2 => 0], $answer->json('tabs.kind'));
    }

    public function test_deleted_rows_and_an_order_of_the_query(): void
    {
        Banner::find(3)->delete();

        $this->assertAnswer([4, 5], ['' => 5, 0 => 2, 1 => 2, 2 => 0], $this->ask(['status' => '1'], query: fn () => Banner::query()->select('banners.*')->selectRaw('? as extra', ['x'])->latest('id')));
    }

    public function test_what_cannot_be_counted_is_said(): void
    {
        foreach ([fn (Builder $q) => $q->groupBy('status'), fn (Builder $q) => $q->distinct(), fn (Builder $q) => $q->union(Banner::query())] as $change) {
            try {
                DataTables::eloquent($change(Banner::query()))->tabs('status');
                $this->fail('No error.');
            } catch (LogicException $e) {
                $this->assertStringContainsString('tabs() cannot count', $e->getMessage());
            }
        }
        $this->assertStringContainsString('getColourAll()', $this->ask(table: fn ($table) => $table->tabs('colour'))->json('error'));
    }
}
