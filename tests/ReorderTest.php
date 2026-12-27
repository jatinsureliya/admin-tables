<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Shree\AdminTables\ReordersRows;
use Shree\AdminTables\RunsBulkActions;
use Shree\AdminTables\Tests\Fixtures\Banner;
use Shree\AdminTables\Tests\Fixtures\Hit;
use Yajra\DataTables\Facades\DataTables;

class ReorderTest extends TestCase
{
    // Both in one controller, as an app may have them.
    use ReordersRows, RunsBulkActions;

    private const CHANGED = 'The list has changed. It was loaded again.';

    protected function setUp(): void
    {
        parent::setUp();
        Banner::makeTable();
    }

    /** @param  array<int, int|null>  $positions  by id */
    private function banners(array $positions, array $values = []): void
    {
        foreach ($positions as $id => $position) {
            Banner::forceCreate(['id' => $id, 'title' => "B$id", 'position' => $position] + $values);
        }
    }

    /** What the page shows, as the real list gives it. */
    private function shown(string $direction = 'asc', ?Builder $query = null, int $start = 0, int $length = 100): array
    {
        $this->app->instance('request', new Request([
            'draw' => 1, 'start' => $start, 'length' => $length, 'search' => ['value' => ''],
            'columns' => [['data' => 'position', 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']]],
            'order' => [['column' => 0, 'dir' => $direction]],
        ]));
        $this->app->forgetInstance('datatables.request');

        return array_column(DataTables::eloquent($query ?? Banner::query())->reorderable()->toArray()['data'], 'id');
    }

    private function save(array $before, array $after, string $direction = 'asc', ?Builder $query = null): JsonResponse
    {
        return $this->runReorder(new Request(['before' => json_encode($before), 'after' => json_encode($after), 'direction' => $direction]), $query ?? Banner::query());
    }

    private function assertChanged(JsonResponse $answer): void
    {
        $this->assertSame([422, false, self::CHANGED], [$answer->status(), $answer->getData()->success, $answer->getData()->message]);
    }

    /** @return array<string, array{array<int, int|null>, string}> */
    public static function positions(): array
    {
        $lists = [
            'one after another' => [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5],
            'with gaps, not by id' => [1 => 50, 2 => 10, 3 => 30, 4 => 20, 5 => 99],
            'zero everywhere' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
            'some empty' => [1 => null, 2 => 4, 3 => null, 4 => 4, 5 => 1],
            'below zero' => [1 => -3, 2 => 0, 3 => 7, 4 => -1, 5 => 2],
        ];
        $cases = [];
        foreach ($lists as $name => $list) {
            $cases["$name, up"] = [$list, 'asc'];
            $cases["$name, down"] = [$list, 'desc'];
        }

        return $cases;
    }

    #[DataProvider('positions')]
    public function test_the_list_shows_the_new_order_after_every_move(array $positions, string $direction): void
    {
        $this->banners($positions);

        foreach ([[0, 4], [4, 0], [1, 2], [3, 1]] as [$from, $to]) {
            $before = $after = $this->shown($direction);
            array_splice($after, $to, 0, array_splice($after, $from, 1));

            $this->assertSame(200, $this->save($before, $after, $direction)->status());
            $this->assertSame($after, $this->shown($direction));
        }
        $this->assertCount(5, array_unique(DB::table('banners')->pluck('position')->all()));
    }

    #[DataProvider('positions')]
    public function test_a_move_on_another_page_leaves_the_first_page_alone(array $positions, string $direction): void
    {
        $this->banners($positions);
        $first = $this->shown($direction, length: 2);
        $before = $this->shown($direction, start: 2, length: 2);

        $this->assertSame(200, $this->save($before, array_reverse($before), $direction)->status());
        $this->assertSame($first, $this->shown($direction, length: 2));
        $this->assertSame(array_reverse($before), $this->shown($direction, start: 2, length: 2));
    }

    public function test_rows_that_a_filter_hides_keep_their_position(): void
    {
        $this->banners([1 => 1, 2 => 2, 3 => 3, 4 => 4]);

        // Only 1, 3 and 4 were in view.
        $this->assertSame(200, $this->save([1, 3, 4], [4, 1, 3])->status());
        $this->assertSame([4, 2, 1, 3], $this->shown());
        $this->assertSame(2, Banner::find(2)->position);
    }

    public function test_an_old_page_cannot_undo_the_move_of_another_admin(): void
    {
        // With two rows, an old "up" looks like a present "down".
        $this->banners([1 => 1, 2 => 2]);

        $this->assertSame(200, $this->save([1, 2], [2, 1])->status());
        $this->assertChanged($this->save([1, 2], [2, 1]));
        $this->assertSame([2, 1], $this->shown());
        $this->assertChanged($this->save([2, 1], [1, 2], 'desc'));
        $this->assertSame([2, 1], $this->shown());
    }

    public function test_only_rows_of_the_query_change(): void
    {
        $this->banners([1 => 1, 2 => 2, 3 => 3], ['member_id' => 7]);
        $this->banners([4 => 1, 5 => 1], ['member_id' => 8]);
        $mine = Banner::query()->where('member_id', 7);

        $this->assertChanged($this->save([1, 2, 4], [4, 1, 2], query: $mine->clone()));
        $this->assertSame(200, $this->save([1, 2], [2, 1], query: $mine->clone())->status());
        $this->assertSame([1, 1], DB::table('banners')->where('member_id', 8)->pluck('position')->all());

        // The tick after "or" may not let others in.
        $this->assertChanged($this->save([2, 1, 4], [4, 1, 2], query: Banner::query()->where('id', 1)->orWhere('id', 2)));
    }

    public function test_deleted_rows_are_not_in_the_order(): void
    {
        $this->banners([1 => 1, 2 => 1, 3 => 1]);
        Banner::find(2)->delete();

        $this->assertChanged($this->save([1, 2, 3], [3, 2, 1]));
        $this->assertSame(200, $this->save([1, 3], [3, 1])->status());
        $this->assertSame(1, DB::table('banners')->where('id', 2)->value('position'));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function nonsense(): array
    {
        $good = ['before' => '[1,2]', 'after' => '[2,1]', 'direction' => 'asc'];

        return [
            'nothing' => [[]],
            'no list' => [['before' => 'x'] + $good],
            'an array' => [['before' => [1, 2]] + $good],
            'one row twice' => [['before' => '[1,1]', 'after' => '[1,1]'] + $good],
            'one row twice after' => [['after' => '[1,1]'] + $good],
            'another row after' => [['after' => '[1,3]'] + $good],
            'a row less' => [['after' => '[1]'] + $good],
            'a list in the list' => [['before' => '[[1],[2]]'] + $good],
            'no direction' => [['direction' => 'sideways'] + $good],
            'a row that is almost there' => [['before' => '["1x",2]', 'after' => '[2,"1x"]'] + $good],
        ];
    }

    #[DataProvider('nonsense')]
    public function test_a_strange_request_changes_nothing(array $request): void
    {
        $this->banners([1 => 1, 2 => 2, 3 => 3]);

        $this->assertChanged($this->runReorder(new Request($request), Banner::query()));
        $this->assertSame([1, 2, 3], $this->shown());
    }

    public function test_long_lists(): void
    {
        $rows = fn (int $from, int $to) => DB::table('banners')->insert(array_map(fn (int $id) => ['id' => $id, 'title' => "B$id", 'position' => 0], range($from, $to)));
        foreach ([1, 1001, 2001, 3001, 4001] as $from) {
            $rows($from, $from + 999);
        }
        $page = range(4501, 5000);
        $after = [5000, ...range(4501, 4999)];

        $this->assertSame(200, $this->save($page, $after)->status());
        $this->assertSame($after, Banner::query()->orderBy('position')->skip(4500)->limit(500)->pluck('id')->all());
        $this->assertSame(5000, DB::table('banners')->distinct()->count('position'));

        $this->assertSame('Show at most 500 rows on a page to change the order.', $this->save(range(1, 501), range(1, 501))->getData()->message);
        $rows(5001, 5001);
        $this->assertStringContainsString('more than 5000 rows', $this->save([1, 2], [2, 1])->getData()->message);
    }

    public function test_only_the_position_is_written_and_only_where_it_changed(): void
    {
        $this->banners([1 => 1, 2 => 2, 3 => 3], ['updated_at' => '2020-01-01 00:00:00']);
        $updates = [];
        DB::listen(function ($query) use (&$updates) {
            str_starts_with($query->sql, 'update') && $updates[] = $query;
        });

        $this->save([1, 2, 3], [2, 1, 3]);

        $this->assertCount(1, $updates);
        $this->assertCount(2, $updates[0]->bindings);
        $this->assertSame(['2020-01-01 00:00:00'], DB::table('banners')->distinct()->pluck('updated_at')->all());

        $this->save([2, 1, 3], [2, 1, 3]);
        $this->assertCount(1, $updates);
    }

    public function test_a_key_of_text(): void
    {
        Schema::dropIfExists('banners');
        Schema::create('banners', function ($table) {
            $table->string('code')->primary();
            $table->integer('position');
        });
        $model = new class extends Banner
        {
            protected $table = 'banners';

            protected $primaryKey = 'code';

            protected $keyType = 'string';

            public $incrementing = false;

            public $timestamps = false;

            public static function bootSoftDeletes(): void {}
        };
        foreach (["o'neil", 'a,"b"', '7'] as $i => $code) {
            $model->newQuery()->forceCreate(['code' => $code, 'position' => $i]);
        }

        $this->assertSame(200, $this->save(["o'neil", 'a,"b"', '7'], ['7', "o'neil", 'a,"b"'], query: $model->newQuery())->status());
        $this->assertSame(['7', "o'neil", 'a,"b"'], $model->newQuery()->orderBy('position')->pluck('code')->all());
    }

    public function test_the_second_admin_waits_and_hears_that_the_list_changed(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('SQLite in memory has one connection.');
        }
        $this->banners([1 => 1, 2 => 2, 3 => 3]);
        config(['database.connections.second' => config('database.connections.tables')]);
        DB::connection('second')->statement('set innodb_lock_wait_timeout = 1');
        $second = fn () => $this->save([1, 2, 3], [1, 3, 2], query: Banner::on('second'));

        DB::transaction(function () use ($second) {
            $this->assertSame(200, $this->save([1, 2, 3], [2, 1, 3])->status());
            try {
                $second();
                $this->fail('The second admin did not wait.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
            }
        });

        $this->assertChanged($second());
        $this->assertSame([2, 1, 3], $this->shown());
    }

    public function test_what_an_app_does_wrong_is_said(): void
    {
        $this->banners([1 => 1, 2 => 2]);
        $errors = [
            'runReorder() needs a plain query' => fn () => $this->save([1, 2], [2, 1], query: Banner::query()->join('members', 'members.id', '=', 'member_id')),
            'one key column' => fn () => $this->save([1, 2], [2, 1], query: Hit::query()),
            'needs a query without an order' => fn () => DataTables::eloquent(Banner::query()->latest())->reorderable(),
        ];

        foreach ($errors as $words => $wrong) {
            try {
                $wrong();
                $this->fail("No error for: $words");
            } catch (LogicException $e) {
                $this->assertStringContainsString($words, $e->getMessage());
            }
        }
    }

    public function test_the_handle_holds_the_key_as_text(): void
    {
        $this->banners([3 => 1]);
        $this->shown();
        $this->assertStringContainsString('needs the key of each row', DataTables::eloquent(Banner::query()->select('title'))->reorderable()->toArray()['error']);
        $html = DataTables::eloquent(Banner::query())->reorderable()->toArray()['data'][0]['reorder'];

        $this->assertStringContainsString('data-reorder-row="3"', $html);
        $this->assertStringContainsString('aria-label="Move this row"', $html);
    }
}
