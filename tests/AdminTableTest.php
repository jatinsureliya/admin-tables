<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use Shree\AdminTables\AdminTable;
use Shree\AdminTables\FiltersTables;
use Shree\AdminTables\Testing\AsksAdminTables;
use Shree\AdminTables\Tests\Fixtures\Hit;
use Shree\AdminTables\Tests\Fixtures\Member;
use Shree\AdminTables\Tests\Fixtures\Payment;
use Shree\AdminTables\Tests\Fixtures\PaymentController;
use Yajra\DataTables\Facades\DataTables;

class AdminTableTest extends TestCase
{
    use AsksAdminTables;

    private const TABLE = 'admin.payments.data';

    protected function setUp(): void
    {
        parent::setUp();
        Route::get('admin/payments/data', [PaymentController::class, 'data'])->name(self::TABLE);
        Route::getRoutes()->refreshNameLookups();
    }

    private string $views = 'admin';

    /** Views a test wrote itself. */
    private ?string $folder = null;

    protected function adminViewsPath(): string
    {
        return $this->folder ?? __DIR__."/Fixtures/views/$this->views";
    }

    /** The page in `admin` marks what sorts and searches with `true`, the one in `plain` what does not with `false`. */
    protected function columnsAreOnByDefault(): bool
    {
        return $this->folder !== null || $this->views === 'plain';
    }

    private function csv(array $parameters = [], ?string $sortBy = null, string $columns = '1,2,3,4'): string
    {
        return $this->askTable(self::TABLE, $parameters + ['export' => 'csv', 'export_columns' => $columns], '', $sortBy)->assertOk()->streamedContent();
    }

    public function test_the_package_answers_eloquent_tables(): void
    {
        $this->assertInstanceOf(AdminTable::class, DataTables::eloquent(Payment::query()));
        $this->assertInstanceOf(AdminTable::class, DataTables::of(Payment::query()));
    }

    public function test_sorting_by_a_relation_keeps_the_rows_own_id_and_date(): void
    {
        $payment = $this->payment();

        $row = $this->askTable(self::TABLE, [], '', 'member.name')->assertOk()->json('data.0');

        $this->assertSame($payment->id, $row['id']);
        $this->assertStringStartsWith('2026-12-10', $row['created_at']);
    }

    public function test_a_query_with_its_own_select_or_join_is_left_alone(): void
    {
        $this->payment();
        $join = DataTables::eloquent(Payment::query()->join('members', 'members.id', '=', 'payments.member_id'))->toJson()->getData(true);
        $select = DataTables::eloquent(Payment::query()->select('payments.id'))->toJson()->getData(true);

        $this->assertSame('Asha', $join['data'][0]['name']);
        $this->assertSame(['id'], array_keys($select['data'][0]));
    }

    public function test_joins_an_app_adds_later_keep_their_columns(): void
    {
        $this->payment();
        $order = DataTables::eloquent(Payment::query())->order(fn ($query) => $query->join('members', 'members.id', '=', 'payments.member_id')->orderBy('members.name'));

        $this->assertSame('Asha', $order->toJson()->getData(true)['data'][0]['name']);
    }

    public function test_sorting_by_a_many_to_many_relation_keeps_the_rows_own_name(): void
    {
        $this->payment(['note' => 'x']);
        Route::get('members', fn () => DataTables::eloquent(Member::query()->with('friends'))->toJson());
        $this->member('Bina');
        DB::table('people')->insert(['id' => 1, 'name' => 'Zed']);
        DB::table('friends')->insert(['member_id' => 9000, 'friend_id' => 1]);

        $columns = [['data' => 'name', 'name' => 'friends.name', 'orderable' => 'true', 'searchable' => 'false', 'search' => ['value' => '']]];
        $names = array_column($this->getJson('members?'.http_build_query(['draw' => 1, 'columns' => $columns, 'order' => [['column' => 0, 'dir' => 'asc']]]))->assertOk()->json('data'), 'name');

        $this->assertEqualsCanonicalizing(['Asha', 'Bina'], $names);
    }

    public function test_the_total_counts_each_row_once_when_a_sort_repeats_rows(): void
    {
        $member = $this->member();
        $this->payment(['note' => 'a']);
        $this->payment(['note' => 'b']);
        $total = (new class
        {
            use FiltersTables {
                totalOf as public;
            }
        })->totalOf('id', 0);

        $this->assertSame('9,000', $total(Member::query()));
        $this->assertSame('9,000', $total(Member::query()->leftJoin('payments', 'payments.member_id', '=', 'members.id')));
        $this->assertSame(1, $member->count());
    }

    /** @return array<string, array{0: array<string, string>, 1: array<int, string>}> */
    public static function dates(): array
    {
        return [
            'from only' => [['date_from' => '2026-12-10'], ['middle', 'late']],
            'to only' => [['date_to' => '2026-12-10'], ['early', 'middle']],
            'both, one day' => [['date_from' => '2026-12-10', 'date_to' => '2026-12-10'], ['middle']],
            'no such day, and the last day there is' => [['date_from' => '2026-02-31', 'date_to' => '9999-12-31'], ['early', 'middle', 'late']],
            'unreadable' => [['date_from' => 'x', 'date_to' => '2026-13-45'], ['early', 'middle', 'late']],
        ];
    }

    #[DataProvider('dates')]
    public function test_either_date_works_alone(array $filter, array $expected): void
    {
        $this->payment(['note' => 'early', 'created_at' => '2026-12-09 23:59:59']);
        $this->payment(['note' => 'middle', 'created_at' => '2026-12-10 23:59:59']);
        $this->payment(['note' => 'late', 'created_at' => '2026-12-11 00:00:00']);

        // Sorted by member: `created_at` exists in both tables, so an unqualified filter would fail.
        $notes = array_column($this->askTable(self::TABLE, $filter, '', 'member.name')->assertOk()->json('data'), 'note');

        $this->assertEqualsCanonicalizing($expected, $notes);
    }

    public function test_exact_and_amount_filters(): void
    {
        $this->payment(['note' => 'open', 'amount' => 5]);
        $this->payment(['note' => 'paid', 'amount' => 50, 'status' => 1]);
        $notes = fn (array $filter) => array_column($this->askTable(self::TABLE, $filter)->json('data'), 'note');

        $this->assertSame(['open'], $notes(['status' => '0']));
        $this->assertCount(2, $notes(['status' => '']));
        $this->assertSame(['paid'], $notes(['status' => ['1']]));
        $this->assertCount(2, $notes(['status' => ['0', '1']]));
        $this->assertCount(2, $notes(['status' => ['', ['1']]]));
        $this->assertSame(['paid'], $notes(['amount_from' => '50']));
        $this->assertSame(['open'], $notes(['amount_to' => '5']));
        $this->assertCount(0, $notes(['member' => '1']));
    }

    public function test_a_percent_sign_does_not_match_everything(): void
    {
        $this->payment(['note' => 'abc']);
        $this->payment(['note' => 'xyz']);

        $this->assertSame(['abc'], array_column($this->askTable(self::TABLE, [], 'b%')->json('data'), 'note'));
    }

    public function test_the_total_covers_all_pages_and_follows_filters_and_search(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->payment(['amount' => 100.25, 'note' => $i < 3 ? 'first' : 'rest']);
        }

        $this->assertSame('3,007.50', $this->askTable(self::TABLE)->json('total'));
        $this->assertSame('3,007.50', $this->askTable(self::TABLE, ['start' => 25], '', 'member.name')->json('total'));
        $this->assertSame('300.75', $this->askTable(self::TABLE, [], 'first')->json('total'));
        $this->assertSame('0.00', $this->askTable(self::TABLE, ['status' => '1'])->json('total'));
    }

    /** @return array<string, array{callable}> */
    public static function sortings(): array
    {
        $sorted = fn (string $column, string $direction) => ['columns' => [['data' => $column, 'name' => $column, 'orderable' => 'true', 'searchable' => 'false', 'search' => ['value' => '']]], 'order' => [['column' => 0, 'dir' => $direction]]];

        return [
            'up' => [fn () => DataTables::eloquent(Payment::query()), $sorted('status', 'asc'), 'asc'],
            'down' => [fn () => DataTables::eloquent(Payment::query()), $sorted('status', 'desc'), 'desc'],
            'by a relation' => [fn () => DataTables::eloquent(Payment::query()->with('member')), $sorted('member.name', 'desc'), 'desc'],
            'nulls last' => [fn () => DataTables::eloquent(Payment::query())->orderColumn('note', 'note is null $1'), $sorted('note', 'desc'), 'desc'],
            'the list\'s own order' => [fn () => DataTables::eloquent(Payment::query()->latest()), [], 'desc'],
            'the list\'s own order before the asked one' => [fn () => DataTables::eloquent(Payment::query()->latest()), $sorted('status', 'asc'), 'desc'],
            'its own sorting' => [fn () => DataTables::eloquent(Payment::query())->order(fn ($query) => $query->orderBy('status', 'desc')), $sorted('status', 'asc'), 'desc'],
            'no order at all' => [fn () => DataTables::eloquent(Payment::query()), [], 'asc'],
            'by the key itself' => [fn () => DataTables::eloquent(Payment::query()), $sorted('id', 'desc'), 'desc'],
        ];
    }

    #[DataProvider('sortings')]
    public function test_every_row_is_on_one_page_when_all_sort_alike(callable $list, array $asked, string $direction): void
    {
        $member = $this->member();
        DB::table('payments')->insert(array_fill(0, 60, ['member_id' => $member->id, 'amount' => 1, 'created_at' => '2026-12-10']));
        Route::get('admin/alike', fn () => $list()->withQuery('amount', fn ($query) => $query->sum('amount'))->toJson());

        $ids = [];
        for ($start = 0; $start < 60; $start += 7) {
            $answer = $this->getJson('admin/alike?'.http_build_query($asked + ['draw' => 1, 'start' => $start, 'length' => 7]))->assertOk();
            array_push($ids, ...array_column($answer->json('data'), 'id'));
        }

        $all = DB::table('payments')->orderBy('id', $direction)->pluck('id')->all();
        $this->assertSame($all, $ids);

        // The file has the order of the page.
        $csv = $this->get('admin/alike?'.http_build_query(['export' => 'csv', 'export_columns' => '1', 'columns' => ($asked['columns'] ?? [['data' => 'status']]) + [1 => ['data' => 'id']]] + $asked))->assertOk()->streamedContent();
        $this->assertSame([...array_map('strval', $all), '#complete'], explode("\n", trim($csv)));
    }

    public function test_lists_that_cannot_sort_by_a_key_still_load(): void
    {
        $member = $this->member();
        $this->payment(['member_id' => $member->id]);
        Hit::create(['member_id' => 1, 'friend_id' => 2]);
        $twoKeys = new class extends Hit
        {
            protected $primaryKey = ['member_id', 'friend_id'];
        };

        foreach ([
            'grouped' => fn () => Payment::query()->selectRaw('member_id, count(*) as n')->groupBy('member_id'),
            'distinct' => fn () => Payment::query()->select('member_id')->distinct(),
            'distinct written by hand' => fn () => Payment::query()->selectRaw('distinct member_id'),
            'united' => fn () => Payment::query()->select('member_id')->union(Payment::query()->select('member_id')->getQuery()),
            'an alias' => fn () => Payment::query()->from('payments as p')->select('p.member_id'),
            'no key' => fn () => Hit::query(),
            'a key of two columns' => fn () => $twoKeys->newQuery(),
        ] as $what => $query) {
            Route::get('admin/keyless', fn () => DataTables::eloquent($query())->toJson());
            // SQLite forgives such an order, MySQL does not.
            $table = DataTables::eloquent($query());
            $table->ordering();
            $this->assertStringNotContainsString('order by', $table->getQuery()->toSql(), $what);
            foreach (['', '&export=csv&export_columns=0'] as $export) {
                $answer = $this->get('admin/keyless?columns[0][data]=member_id'.$export)->assertOk();
                $export === '' ? $this->assertCount(1, $answer->json('data'), $what) : $this->assertStringEndsWith("#complete\n", $answer->streamedContent(), $what);
            }
        }
    }

    public function test_the_csv_holds_every_filtered_row_once_and_in_order(): void
    {
        $member = $this->member();
        $rows = [];
        for ($i = 1; $i <= 2300; $i++) {
            $rows[] = ['member_id' => $member->id, 'amount' => 1234.5, 'note' => "n$i", 'status' => $i % 23 === 0 ? 1 : 0, 'created_at' => '2026-12-10'];
        }
        foreach (array_chunk($rows, 500) as $part) {
            DB::table('payments')->insert($part);
        }

        // Every row sorts alike, so only the key keeps the parts apart.
        $lines = explode("\n", trim($this->csv(['status' => '0', 'start' => 25], 'member.name')));

        $this->assertSame('#complete', array_pop($lines));
        $this->assertCount(2200, $lines);
        $this->assertCount(2200, array_unique($lines));
        $this->assertSame('Asha,1234.50,n1,"Open, now"', $lines[0]);
    }

    public function test_an_export_gets_every_row_where_yajra_caps_a_page(): void
    {
        config(['datatables.max_length' => 100]);
        $member = $this->member();
        $insert = fn (int $rows) => DB::table('payments')->insert(array_fill(0, $rows, ['member_id' => $member->id, 'amount' => 1]));
        $insert(130);

        $this->assertCount(130, $this->askTable(self::TABLE, ['export' => 'rows', 'start' => 25, 'length' => -1])->json('data'));
        $this->assertCount(100, $this->askTable(self::TABLE, ['length' => -1])->json('data'));
        $this->assertCount(131, explode("\n", trim($this->csv())));

        // The page offers CSV above 5,000 rows, and the server does not send more than that either.
        foreach (range(1, 10) as $part) {
            $insert(500);
        }
        $this->assertCount(5000, $this->askTable(self::TABLE, ['export' => 'rows', 'length' => -1])->json('data'));
    }

    public function test_exports_are_off_until_the_config_or_the_table_allows_them(): void
    {
        $this->payment(['note' => 'a']);
        Route::get('admin/allowed', fn () => DataTables::eloquent(Payment::query())->allowExport()->toJson());
        Route::get('admin/refused', fn () => DataTables::eloquent(Payment::query())->allowExport(false)->toJson());
        $ask = fn (string $page, string $export) => $this->getJson("admin/$page?export=$export&export_columns=0&columns[0][data]=note");

        config(['admin-tables.export' => (require __DIR__.'/../config/admin-tables.php')['export']]);
        foreach (['csv', 'rows'] as $export) {
            $this->askTable(self::TABLE, ['export' => $export, 'export_columns' => '3'])->assertForbidden()->assertJsonMissingPath('data');
            $ask('allowed', $export)->assertOk();
        }
        $this->askTable(self::TABLE)->assertOk()->assertJsonCount(1, 'data');
        $this->askTable(self::TABLE, ['export' => 'something else'])->assertOk();

        config(['admin-tables.export' => true]);
        foreach (['csv', 'rows'] as $export) {
            $this->askTable(self::TABLE, ['export' => $export, 'export_columns' => '3'])->assertOk();
            $ask('refused', $export)->assertForbidden();
        }
    }

    public function test_the_csv_leaves_out_the_currency_the_app_chose(): void
    {
        $this->payment();
        Route::get('admin/prices', fn () => DataTables::eloquent(Payment::query())->addColumn('price', fn () => 'S$1,250.50')->toJson());
        $csv = fn () => $this->get('admin/prices?export=csv&export_columns=0&columns[0][data]=price')->assertOk()->streamedContent();

        $this->assertSame("\"S$1,250.50\"\n#complete\n", $csv());
        config(['admin-tables.currency' => 'S$']);
        $this->assertSame("1250.50\n#complete\n", $csv());
        $this->assertStringContainsString('window.adminTablesCurrency = \'S$\'', Blade::render('<x-admin-tables::texts />'));
    }

    public function test_the_csv_numbers_its_rows_across_parts(): void
    {
        $member = $this->member();
        DB::table('payments')->insert(array_fill(0, 400, ['member_id' => $member->id, 'amount' => 1]));
        DB::table('payments')->insert(array_fill(0, 700, ['member_id' => $member->id, 'amount' => 1]));

        $lines = explode("\n", trim($this->csv([], null, '0')));

        $this->assertSame([...array_map('strval', range(1, 1100)), '#complete'], $lines);
    }

    public function test_the_csv_refuses_unknown_columns(): void
    {
        foreach (['', '99', 'x', '1,,2'] as $columns) {
            $this->askTable(self::TABLE, ['export' => 'csv', 'export_columns' => $columns])->assertStatus(422);
        }
    }

    public function test_a_csv_that_breaks_half_way_has_no_last_line(): void
    {
        $this->payment();
        Route::get('admin/broken', fn () => DataTables::eloquent(Payment::query())->addColumn('bad', fn () => throw new \RuntimeException('broken'))->toJson());

        $body = $this->get('admin/broken?export=csv&export_columns=0&columns[0][data]=bad')->assertOk()->streamedContent();

        $this->assertStringNotContainsString('#complete', $body);
    }

    public function test_the_csv_cannot_reach_what_the_json_hides(): void
    {
        $this->payment(['note' => 'private']);
        Route::get('admin/leak', fn () => DataTables::eloquent(Payment::query())->addColumn('owner', fn (Payment $payment) => $payment->member->makeHidden('name'))->toJson());
        $ask = fn (string $data) => $this->get('admin/leak?export=csv&export_columns=0&columns[0][data]='.$data)->assertOk()->streamedContent();

        $this->assertSame("private\n#complete\n", $ask('note'));
        $this->assertSame("\n#complete\n", $ask('owner.name'));
        $this->assertSame("\n#complete\n", $ask('owner.payments.0.note'));
    }

    public function test_the_csv_works_without_a_key_to_sort_by(): void
    {
        $this->payment(['note' => 'a']);
        $this->payment(['note' => 'b']);
        $queries = [
            fn () => Payment::query()->from('payments as p')->select('p.note'),
            fn () => Payment::query()->select('note')->union(Payment::query()->select('note')),
            fn () => Payment::query()->fromSub(Payment::query()->select('note'), 'sub'),
            fn () => Payment::query()->select('note')->groupBy('note'),
        ];

        foreach ($queries as $i => $query) {
            Route::get("admin/odd/$i", fn () => DataTables::eloquent($query())->toJson());
            $body = $this->get("admin/odd/$i?export=csv&export_columns=0&columns[0][data]=note&start=0&length=1")->assertOk()->streamedContent();
            $this->assertEqualsCanonicalizing(['a', 'b', '#complete', ''], explode("\n", $body), "query $i");
        }
    }

    /** @return array<int, array{0: mixed, 1: string}> */
    public static function cells(): array
    {
        return [
            ['<b>A &amp; B</b><br>next', 'A & B, next'],
            ['<script>x()</script>ok', 'ok'],
            ['1,234.50', '1234.50'],
            ['-1,234.50', '-1234.50'],
            ['S$1,250.50', '1250.50'],
            ['S$41.50', '41.50'],
            ['S$-1,250.50', '-1250.50'],
            ['-S$1,250.50', '-1250.50'],
            ['S$ 41.50', '41.50'],
            ['-S$cmd', "'-S\$cmd"],
            ['S$5 off', 'S$5 off'],
            ['RM 12.00', 'RM 12.00'],
            ['-5.00', '-5.00'],
            ['+91 98765 43210', '+91 98765 43210'],
            ['=1+1', "'=1+1"],
            ['+cmd|x', "'+cmd|x"],
            ['-2+3', "'-2+3"],
            ['@SUM(A1)', "'@SUM(A1)"],
            // Some spreadsheets read the wide signs of Chinese and Japanese keyboards the same way.
            ['＝1+1', "'＝1+1"],
            ['＋1+cmd', "'＋1+cmd"],
            ['－1+cmd', "'－1+cmd"],
            ['＠SUM(A1)', "'＠SUM(A1)"],
            [' &#61;1+1', "'=1+1"],
            ['1,2,3', '1,2,3'],
            ['-', '-'],
            ['આશા', 'આશા'],
            [null, ''],
            [['en' => 'આ'], '{"en":"આ"}'],
            [true, 'true'],
            [0, '0'],
        ];
    }

    #[DataProvider('cells')]
    public function test_csv_cells_are_plain_and_safe(mixed $value, string $expected): void
    {
        $this->assertSame($expected, AdminTable::csvCell($value, 'S$'));
    }

    public function test_the_helper_finds_the_tables_and_asks_them_all(): void
    {
        $this->payment(['note' => 'a']);

        $this->assertCount(7, $this->adminTables()[self::TABLE]);
        $this->assertSame('created_at', $this->adminTables()[self::TABLE][5]['data']);
        $this->assertSame([], $this->assertAdminTablesAnswer());
    }

    public function test_the_helper_asks_tables_that_use_datatables_own_defaults(): void
    {
        $this->views = 'plain';
        $this->payment(['note' => 'b']);
        $this->payment(['note' => 'a']);

        // The checkbox column holds the same data as the ID column.
        $this->assertSame([2, 1], array_column($this->askTable(self::TABLE, [], '', 'id', 'desc')->assertOk()->json('data'), 'id'));
        $this->assertSame([], $this->assertAdminTablesAnswer());
    }

    /** @param  array<string, string>  $views  file name => text */
    private function views(array $views): void
    {
        $this->folder = sys_get_temp_dir().'/admin-tables-views-'.bin2hex(random_bytes(6));
        foreach ($views as $name => $text) {
            File::ensureDirectoryExists(dirname("$this->folder/$name"));
            File::put("$this->folder/$name.blade.php", $text);
        }
    }

    protected function tearDown(): void
    {
        if ($this->folder !== null) {
            File::deleteDirectory($this->folder);
        }
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function scripts(): array
    {
        $ajax = 'ajax: "{{ route(\'admin.payments.data\') }}"';

        return [
            'on one line' => ["$('#t').DataTable({ $ajax, columns: [{ data: 'id' }, { data: 'note' }] });"],
            'new DataTable' => ["const t = new DataTable('#t', {\n $ajax,\n columns: [\n { data: 'id' },\n { data: 'note' },\n ],\n});"],
            'a small d' => ["$('#t').dataTable({ $ajax, columns: [{ data: 'id' }, { data: 'note' }] });"],
            'options before it' => ["$('#t').on('x', f).DataTable( {order: [[0, 'desc']], columns: [{data: 'id'}, {data: 'note'}], $ajax} );"],
            'quoted names' => ["$('#t').DataTable({ \"ajax\": { \"url\": \"{{ route('admin.payments.data') }}\" }, \"columns\": [{ \"data\": \"id\" }, { \"data\": \"note\" }] });"],
            'brackets, quotes and comments in it' => [<<<JS
                $('#t').DataTable({
                    // the member's list ]
                    $ajax, /* columns: [ */
                    columns: [
                        { data: 'id', render: (d) => d.replace(/['"\]}]/g, '') + ' ]}' + d / 2 / 3 },
                        {{-- don't { --}}
                        { data: 'note', render: function (d) { return { a: { b: [d] } } && `\${d} }`; } },
                    ],
                });
                JS],
        ];
    }

    #[DataProvider('scripts')]
    public function test_the_helper_reads_a_table_however_it_is_written(string $script): void
    {
        $this->payment();
        $this->views(['list' => "<p>Don't</p><script>\n$script\n</script>"]);

        $this->assertSame(['id', 'note'], array_column($this->adminTables()[self::TABLE] ?? [], 'data'));
        $this->askTable(self::TABLE)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_helper_fails_on_a_route_that_does_not_exist(): void
    {
        $this->views(['members/list' => "$('#t').DataTable({ ajax: '{{ route('renamed') }}', columns: [{ data: 'id' }] });"]);

        try {
            $this->assertAdminTablesAnswer();
        } catch (ExpectationFailedException $e) {
            $this->assertStringContainsString('members/list.blade.php: there is no route renamed', $e->getMessage());

            return;
        }
        $this->fail('The table was left out.');
    }

    public function test_the_helper_says_which_tables_it_could_not_read(): void
    {
        $this->payment();
        $this->views([
            'a' => "$('#t').DataTable({ ajax: '{{ route('admin.payments.data') }}', columns: [{ data: 'id' }] });",
            'b' => "$('#t').DataTable({ ajax: '/admin/list', columns: [{ data: 'id' }] });",
            'c' => "$('#t').DataTable({ ajax: '{{ route('admin.payments.data') }}', columns: columns });",
            'd' => "$('#t').DataTable(options);",
            'e' => "$('#t').DataTable().draw(); $('#t').DataTable({ paging: false });\n// $('#t').DataTable({ ajax: '/old' });",
            'f' => "$('#t').DataTable({ ajax: '{{ route('admin.payments.data') }}', columns: [...columns] });",
            'g' => "$('#t').DataTable({ ajax: '{{ route('admin.payments.data') }}', columns: [{ data: 'id' }]",
        ]);

        $this->assertSame([
            'b.blade.php: its ajax does not use route()',
            'c.blade.php: it has no columns list',
            'd.blade.php: the options are not written inside DataTable(...)',
            'f.blade.php: its columns are not written in the list',
            'g.blade.php: the options are not written inside DataTable(...)',
        ], $this->assertAdminTablesAnswer());
        $this->askTable(self::TABLE)->assertOk();
    }

    public function test_the_helper_asks_every_table_of_a_route(): void
    {
        $this->payment();
        $table = fn (string $column) => "$('#t').DataTable({ ajax: '{{ route('admin.payments.data') }}', columns: [{ data: '$column' }] });";
        $this->views(['a' => $table('no_such_column'), 'b' => $table('id')]);

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('a.blade.php: '.self::TABLE);
        $this->assertAdminTablesAnswer();
    }

    public function test_the_helper_posts_to_tables_that_load_by_post(): void
    {
        $this->payment(['note' => 'a']);
        $this->payment(['note' => 'b', 'status' => 1]);
        Route::post('members/{member}/payments', fn (string $member) => DataTables::eloquent(Payment::query()->where('member_id', $member)->where('status', request('status', 0)))->toJson())->name('posted');
        Route::getRoutes()->refreshNameLookups();
        $this->views(['a' => "$('#t').DataTable({ ajax: { url: '{{ route('posted', \$member) }}', type: 'post' }, columns: [{ data: 'note' }] });"]);

        $this->assertSame(['posted'], $this->assertAdminTablesAnswer());
        $this->assertSame(['b'], array_column($this->askTable('posted', ['member' => 9000, 'status' => 1], '', 'note')->assertOk()->json('data'), 'note'));
    }

    public function test_the_helper_can_read_columns_the_way_datatables_does(): void
    {
        $columns = fn (bool $on) => (new class($on)
        {
            use AsksAdminTables;

            public function __construct(private bool $on) {}

            protected function columnsAreOnByDefault(): bool
            {
                return $this->on;
            }

            public function read(): array
            {
                return array_map(fn (array $column) => $column['orderable'].' '.$column['searchable'], $this->tableColumns("{ data: 'a' }, { data: 'b', orderable: false }, { data: 'c', searchable: true }]"));
            }
        })->read();

        $this->assertSame(['true true', 'false true', 'true true'], $columns(true));
        $this->assertSame(['false false', 'false false', 'false true'], $columns(false));
    }

    public function test_the_page_renders_with_escaped_labels(): void
    {
        $html = view()->file(__DIR__.'/Fixtures/views/admin/payments.blade.php')->render();

        $this->assertStringContainsString('Paid &lt;b&gt;', $html);
        $this->assertMatchesRegularExpression('/<option value="0"\s+selected/', $html);
        $this->assertStringContainsString('data-table-filter="date_from"', $html);
    }

    public function test_the_layout_sends_datatables_own_words(): void
    {
        app('translator')->addLines(['*.No rows' => 'Keine "Zeilen"'], 'en');
        preg_match('/adminTablesText = (.*);\n/', Blade::render('<x-admin-tables::texts />'), $script);

        $this->assertStringContainsString('_START_ to _END_ of _TOTAL_', $script[1]);
        $this->assertStringContainsString('Keine', $script[1]);
        $this->assertStringContainsString('paginate', $script[1]);
    }

    public function test_the_filter_bar_has_room_for_the_pages_own_buttons(): void
    {
        $with = Blade::render('<x-admin-tables::filters>x<x-slot:actions><a href="/add">Add</a></x-slot:actions></x-admin-tables::filters>');
        $without = Blade::render('<x-admin-tables::filters>x</x-admin-tables::filters>');

        $this->assertMatchesRegularExpression('/data-filters-reset.*<div class="ms-auto"><a href="\/add">Add<\/a><\/div>/s', $with);
        $this->assertStringNotContainsString('ms-auto', $without);
    }
}
