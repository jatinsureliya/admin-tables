<?php

namespace Shree\AdminTables\Tests;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Shree\AdminTables\RunsBulkActions;
use Shree\AdminTables\Tests\Fixtures\Payment;
use Yajra\DataTables\Facades\DataTables;

class BulkActionsTest extends TestCase
{
    use RunsBulkActions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1, 2, 3, 4] as $id) {
            $this->payment(['id' => $id, 'note' => "P-$id", 'status' => $id === 4 ? 1 : 0]);
        }
    }

    /** Pays the rows that are open. */
    private function pay(mixed $ids, mixed $action = 'pay', ?Builder $query = null, ?Closure $pay = null, mixed ...$more): JsonResponse
    {
        return $this->runBulk(new Request(['ids' => $ids, 'action' => $action]), $query ?? Payment::query(), [
            'pay' => $pay ?? fn (Payment $row) => $row->status ? $this->refuse('Already paid.') : $row->forceFill(['status' => 1])->save(),
        ], ...$more);
    }

    /** @return array<int, int> */
    private function paid(): array
    {
        return DB::table('payments')->where('status', 1)->orderBy('id')->pluck('id')->all();
    }

    private function assertRefused(JsonResponse $answer, string $message): void
    {
        $this->assertSame([422, false, $message], [$answer->status(), $answer->getData()->success, $answer->getData()->message]);
        $this->assertSame([4], $this->paid());
    }

    public function test_every_ticked_row_changes_and_no_other(): void
    {
        $answer = $this->pay(['1', 3]);

        $this->assertSame([200, true, 'Rows changed: 2'], [$answer->status(), $answer->getData()->success, $answer->getData()->message]);
        $this->assertSame([1, 3, 4], $this->paid());
        $this->assertSame('Paid 1.', $this->pay(['2'], message: 'Paid :count.')->getData()->message);
    }

    public function test_one_refused_row_stops_them_all_and_is_named(): void
    {
        $this->assertRefused($this->pay(['1', '4', '2']), 'Nothing was changed. ID 4: Already paid.');
        $this->assertRefused($this->pay(['1', '4'], name: fn (Payment $row) => $row->note), 'Nothing was changed. P-4: Already paid.');
    }

    public function test_false_is_a_no(): void
    {
        $this->assertRefused($this->pay(['1', '2'], pay: function (Payment $row) {
            $row->forceFill(['status' => 1])->save();

            return $row->id !== 2;
        }), 'Nothing was changed. ID 2: This row cannot be changed.');
    }

    public function test_a_row_that_an_earlier_row_changed_is_seen_as_it_is_now(): void
    {
        $payAndCloseTheNext = function (Payment $row) {
            $row->status === 0 || $this->refuse('Already closed');
            DB::table('payments')->where('id', $row->id + 1)->update(['status' => 2]);

            return $row->forceFill(['status' => 1])->save();
        };

        $this->assertRefused($this->pay(['1', '2'], pay: $payAndCloseTheNext), 'Nothing was changed. ID 2: Already closed.');
        $this->assertRefused($this->pay(['1', '2'], query: Payment::query()->where('status', 0), pay: $payAndCloseTheNext), 'Nothing was changed. ID 2: This row cannot be changed.');
    }

    public function test_a_refusal_takes_back_only_its_own_work(): void
    {
        DB::transaction(function () {
            DB::table('payments')->where('id', 3)->update(['note' => 'kept']);
            $this->assertRefused($this->pay(['1', '4']), 'Nothing was changed. ID 4: Already paid.');
        });

        $this->assertSame('kept', DB::table('payments')->where('id', 3)->value('note'));
    }

    public function test_a_long_list_of_refusals_is_cut(): void
    {
        for ($id = 5; $id <= 16; $id++) {
            $this->payment(['id' => $id]);
        }

        $message = $this->pay(range(5, 16), pay: fn () => $this->refuse('No'))->getData()->message;

        $this->assertStringEndsWith('ID 14: No. And 2 more.', $message);
        $this->assertStringNotContainsString('ID 15', $message);
    }

    public function test_a_response_is_a_mistake_and_never_a_yes(): void
    {
        foreach ([response()->json([], 422), redirect('/'), ['error' => 'Already paid']] as $answer) {
            try {
                $this->pay(['1'], pay: function (Payment $row) use ($answer) {
                    $row->forceFill(['status' => 1])->save();

                    return $answer;
                });
                $this->fail('It was taken for a yes.');
            } catch (LogicException $e) {
                $this->assertStringContainsString('refuse(', $e->getMessage());
            }
        }
        $this->assertSame([4], $this->paid());
    }

    public function test_an_error_half_way_takes_everything_back(): void
    {
        try {
            $this->pay(['1', '2'], pay: function (Payment $row) {
                $row->id === 2 ? throw new RuntimeException('Bank is down') : $row->forceFill(['status' => 1])->save();
            });
            $this->fail('The error was hidden.');
        } catch (RuntimeException $e) {
            $this->assertSame('Bank is down', $e->getMessage());
        }
        $this->assertSame([4], $this->paid());
    }

    public static function badRequests(): array
    {
        return [
            'no rows' => [[], 'pay', 'Choose at least one row.'],
            'not a list' => ['1', 'pay', 'Choose at least one row.'],
            'nothing' => [null, 'pay', 'Choose at least one row.'],
            'a list in a list' => [[['1']], 'pay', 'Choose at least one row.'],
            'an empty id' => [['1', ''], 'pay', 'Choose at least one row.'],
            'yes instead of an id' => [[true], 'pay', 'Choose at least one row.'],
            'too many' => [range(1, 501), 'pay', 'Choose at most 500 rows.'],
            'an unknown action' => [['1'], 'delete', 'This action is not available.'],
            'no action' => [['1'], null, 'This action is not available.'],
            'a list of actions' => [['1'], ['pay'], 'This action is not available.'],
            'a number for the first action' => [['1'], '0', 'This action is not available.'],
            'a row that is gone' => [['1', '99'], 'pay', 'Nothing was changed. Some of the rows are not there any more. Refresh the list and try again.'],
            'words after a number' => [['1abc'], 'pay', 'Nothing was changed. Some of the rows are not there any more. Refresh the list and try again.'],
            'a zero in front' => [['01'], 'pay', 'Nothing was changed. Some of the rows are not there any more. Refresh the list and try again.'],
        ];
    }

    #[DataProvider('badRequests')]
    public function test_a_bad_request_changes_nothing(mixed $ids, mixed $action, string $message): void
    {
        $this->assertRefused($this->pay($ids, $action), $message);
    }

    public function test_five_hundred_rows_are_allowed_and_a_double_counts_once(): void
    {
        DB::table('payments')->insert(array_map(fn (int $id) => ['id' => $id, 'member_id' => 9000, 'amount' => 1], range(1001, 1500)));
        $this->assertSame('Rows changed: 500', $this->pay(array_map(strval(...), range(1001, 1500)))->getData()->message);

        $times = 0;
        $this->assertSame('Rows changed: 1', $this->pay(['1', 1, '1'], pay: function () use (&$times) {
            $times++;
        })->getData()->message);
        $this->assertSame(1, $times);
    }

    public function test_the_query_decides_which_rows_may_change(): void
    {
        $this->assertRefused($this->pay(['1', '3'], query: Payment::query()->where('id', '<', 3)), 'Nothing was changed. Some of the rows are not there any more. Refresh the list and try again.');
        $this->assertSame('Rows changed: 1', $this->pay(['1'], query: Payment::query()->where('id', '<', 3))->getData()->message);
    }

    public function test_an_or_in_the_query_brings_no_rows_that_nobody_ticked(): void
    {
        $query = Payment::query()->where('id', 1)->orWhere('note', 'P-2');

        $this->assertSame('Rows changed: 1', $this->pay(['2'], query: $query)->getData()->message);
        $this->assertSame([2, 4], $this->paid());
    }

    public function test_a_select_and_an_order_of_the_query_do_not_matter(): void
    {
        $seen = [];
        $this->pay(['2', '1'], query: Payment::query()->select('note')->with('member')->latest('id'), pay: function (Payment $row) use (&$seen) {
            $seen[] = [$row->id, $row->status, $row->relationLoaded('member')];
        });

        $this->assertEquals([[1, 0, true], [2, 0, true]], $seen);
    }

    /** @return array<string, array{Closure}> */
    public static function otherQueries(): array
    {
        return [
            'a join' => [fn (Builder $query) => $query->join('members', 'members.id', '=', 'payments.member_id')],
            'a group' => [fn (Builder $query) => $query->groupBy('member_id')],
            'distinct' => [fn (Builder $query) => $query->distinct()],
            'a limit' => [fn (Builder $query) => $query->limit(1)],
            'a union' => [fn (Builder $query) => $query->union(Payment::query())],
            'another name for the table' => [fn (Builder $query) => $query->from('payments', 'p')],
        ];
    }

    #[DataProvider('otherQueries')]
    public function test_a_query_that_is_not_plain_is_refused(Closure $change): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('plain query');
        $this->pay(['1'], query: $change(Payment::query()));
    }

    public function test_a_deleted_row_is_not_there_any_more(): void
    {
        Schema::table('payments', fn ($table) => $table->softDeletes());
        $model = new class extends Payment
        {
            use SoftDeletes;

            protected $table = 'payments';
        };
        DB::table('payments')->where('id', 1)->update(['deleted_at' => now()]);

        $this->assertRefused($this->pay(['1', '2'], query: $model->newQuery()), 'Nothing was changed. Some of the rows are not there any more. Refresh the list and try again.');
        $this->assertSame('Rows changed: 1', $this->pay(['1'], query: $model->newQuery()->withTrashed())->getData()->message);
    }

    public function test_the_transaction_is_on_the_connection_of_the_query(): void
    {
        config(['database.connections.other' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::connection('other')->create('payments', function ($table) {
            $table->uuid('id')->primary();
            $table->integer('status')->default(0);
            $table->timestamps();
        });
        DB::connection('other')->table('payments')->insert([['id' => 'aa-1'], ['id' => 'bb-2']]);
        $model = new class extends Payment
        {
            protected $connection = 'other';

            protected $table = 'payments';

            protected $keyType = 'string';

            public $incrementing = false;
        };

        $levels = [];
        $answer = $this->pay(['aa-1', 'bb-2'], query: $model->newQuery(), pay: function (Payment $row) use (&$levels) {
            $levels = [DB::transactionLevel(), DB::connection('other')->transactionLevel()];
            $row->forceFill(['status' => 1])->save();

            return $row->getKey() === 'aa-1';
        });

        $this->assertSame([0, 1], $levels);
        $this->assertSame('Nothing was changed. ID bb-2: This row cannot be changed.', $answer->getData()->message);
        $this->assertSame(0, DB::connection('other')->table('payments')->where('status', 1)->count());
        $this->assertSame('Rows changed: 1', $this->pay(['bb-2'], query: $model->newQuery())->getData()->message);
    }

    public function test_the_rows_are_locked(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $this->pay(['1', '2']);

        $this->assertStringStartsWith('select * from', $queries[0]);
        if (DB::getDriverName() === 'mysql') {
            $this->assertStringEndsWith('for update', $queries[0]);
        }
    }

    public function test_the_second_admin_waits_and_is_refused(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('SQLite in memory has one connection.');
        }
        config(['database.connections.second' => config('database.connections.tables')]);
        DB::connection('second')->statement('set innodb_lock_wait_timeout = 1');
        $second = fn () => $this->pay(['1'], query: Payment::on('second'));

        $first = $this->pay(['1'], pay: function (Payment $row) use ($second) {
            try {
                $second();
                $this->fail('The second admin did not wait.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
            }
            $row->forceFill(['status' => 1])->save();
        });

        $this->assertSame(200, $first->status());
        $this->assertSame('Nothing was changed. ID 1: Already paid.', $second()->getData()->message);
    }

    public function test_tick_boxes_only_for_rows_that_may_change(): void
    {
        $rows = DataTables::eloquent(Payment::query()->orderBy('id'))->selectable(fn (Payment $row) => ! $row->status)->toJson()->getData(true)['data'];

        $this->assertStringContainsString('<input type="checkbox"', $rows[0]['select']);
        $this->assertStringContainsString('data-select-row value="1"', $rows[0]['select']);
        $this->assertSame('', $rows[3]['select']);
        $this->assertStringContainsString('value="4"', DataTables::eloquent(Payment::query()->whereKey(4))->selectable()->toJson()->getData(true)['data'][0]['select']);
    }
}
