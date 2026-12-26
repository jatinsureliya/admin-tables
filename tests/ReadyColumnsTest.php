<?php

namespace Shree\AdminTables\Tests;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\HtmlString;
use LogicException;
use Shree\AdminTables\AdminTable;
use Shree\AdminTables\Tag;
use Shree\AdminTables\Tests\Fixtures\Invoice;
use Yajra\DataTables\Facades\DataTables;

class ReadyColumnsTest extends TestCase
{
    private const EVIL = '<script>alert(1)</script>';

    /** @return array<string, mixed> the first row, as the browser gets it */
    private function row(Closure $columns): array
    {
        $table = DataTables::eloquent(Invoice::query());
        $columns($table);

        return $table->toJson()->getData(true)['data'][0];
    }

    public function test_a_badge_shows_the_name_and_colour_of_the_list(): void
    {
        $this->payment(['status' => 1, 'note' => 'bank']);
        $paid = '<span  class="badge bg-success">&nbsp;Paid &amp; &lt;b&gt;done&lt;/b&gt;</span>';

        $row = $this->row(fn (AdminTable $table) => $table->badge('status')->badge('note', list: 'pay_method'));

        $this->assertSame($paid, $row['status']);
        $this->assertSame('<span  class="badge bg-primary">&nbsp;Bank</span>', $row['note']);

        $kept = $this->row(fn (AdminTable $table) => $table->badge('status', as: 'status_tag'));
        $this->assertSame([1, $paid], [$kept['status'], $kept['status_tag']]);
    }

    public function test_a_badge_for_a_value_outside_the_list(): void
    {
        $this->payment(['status' => 9]);

        $this->assertSame('<span  class="badge bg-danger">&nbsp;-</span>', $this->row(fn (AdminTable $table) => $table->badge('status'))['status']);
    }

    public function test_a_badge_from_a_function(): void
    {
        $this->payment(['note' => self::EVIL]);

        $row = $this->row(fn (AdminTable $table) => $table->badge('note', fn (Invoice $invoice) => ['name' => $invoice->note, 'class' => 'info']));

        $this->assertSame('<span  class="badge bg-info">&nbsp;&lt;script&gt;alert(1)&lt;/script&gt;</span>', $row['note']);
    }

    public function test_a_badge_without_a_list_says_which_method_to_write(): void
    {
        $this->payment();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('getAmountAll()');

        config(['app.debug' => false, 'datatables.error' => null]);
        $this->withoutExceptionHandling();
        $this->row(fn (AdminTable $table) => $table->badge('amount'));
    }

    public function test_dates_and_amounts(): void
    {
        $this->payment(['amount' => 1234567.5, 'created_at' => '2026-12-10 09:05:00', 'updated_at' => null]);
        Invoice::query()->update(['updated_at' => null]);

        $row = $this->row(fn (AdminTable $table) => $table->date(['created_at', 'updated_at'])->money('amount')
            ->date('created_at', format: 'd/m/Y', as: 'day')->date('updated_at', empty: 'N/A', as: 'never')->money('amount', decimals: 4, as: 'exact')->money('note', as: 'nothing'));

        $this->assertSame(
            ['2026-12-10 09:05:00', '-', '1,234,567.50', '10/12/2026', 'N/A', '1,234,567.5000', '-'],
            [$row['created_at'], $row['updated_at'], $row['amount'], $row['day'], $row['never'], $row['exact'], $row['nothing']],
        );

        config(['admin-tables.date_format' => 'd M Y', 'admin-tables.decimals' => 0]);
        $row = $this->row(fn (AdminTable $table) => $table->date('created_at')->money('amount'));
        $this->assertSame(['10 Dec 2026', '1,234,568'], [$row['created_at'], $row['amount']]);
    }

    public function test_an_amount_that_is_text_stays_text(): void
    {
        $this->payment(['note' => self::EVIL]);

        $this->assertSame(e(self::EVIL), $this->row(fn (AdminTable $table) => $table->money('note'))['note']);
    }

    public function test_images(): void
    {
        $this->payment(['note' => '/a.jpg"'.self::EVIL]);

        $row = $this->row(fn (AdminTable $table) => $table->image('note')
            ->image('photo', fn (Invoice $invoice) => "/photo/$invoice->id", alt: 'Photo')->image('none', fn () => null));

        $this->assertSame('<img src="/a.jpg&quot;&lt;script&gt;alert(1)&lt;/script&gt;" alt="" class="img-small img-fluid" style="max-height: 3rem">', $row['note']);
        $this->assertStringContainsString('alt="Photo"', $row['photo']);
        $this->assertSame('-', $row['none']);
    }

    public function test_actions_leave_out_empty_buttons(): void
    {
        $this->payment(['note' => self::EVIL]);
        $buttons = fn (Invoice $invoice) => [Tag::button(['title' => $invoice->note]), $invoice->status ? Tag::button(['title' => 'Undo']) : null, '', Tag::link(['url' => '/x', 'title' => 'See'])];

        $row = $this->row(fn (AdminTable $table) => $table->actions($buttons)->actions(fn () => [], 'more')->actions(fn () => Tag::button(['title' => 'One']), 'one'));

        $this->assertSame('&nbsp;'.Tag::button(['title' => self::EVIL]).'&nbsp;'.Tag::link(['url' => '/x', 'title' => 'See']), $row['action']);
        $this->assertSame('', $row['more']);
        $this->assertSame('&nbsp;'.Tag::button(['title' => 'One']), $row['one']);
    }

    public function test_only_the_packages_own_html_is_let_through(): void
    {
        $this->payment(['note' => self::EVIL]);
        $columns = fn (AdminTable $table) => $table->badge('status')->actions(fn () => [Tag::button(['title' => 'Go'])])
            ->addColumn('html', fn () => new HtmlString('<b>x</b>'))->addColumn('mine', fn () => '<i>mine</i>');

        foreach ([
            'nothing listed' => fn (AdminTable $table) => $columns($table),
            'others listed after' => fn (AdminTable $table) => $columns($table)->rawColumns(['mine']),
            'others listed before' => fn (AdminTable $table) => $columns($table->rawColumns(['mine'])),
            'the same listed' => fn (AdminTable $table) => $columns($table)->rawColumns(['status', 'action', 'html', 'mine']),
            'only some columns' => fn (AdminTable $table) => $columns($table)->only(['status', 'action', 'html', 'mine', 'note']),
        ] as $case => $table) {
            $row = $this->row($table);
            $this->assertSame('<span  class="badge bg-warning">&nbsp;Open</span>', $row['status'], $case);
            $this->assertSame('&nbsp;'.Tag::button(['title' => 'Go']), $row['action'], $case);
            $this->assertSame('<b>x</b>', $row['html'], $case);
            $this->assertSame(str_contains($case, 'others') || $case === 'the same listed' ? '<i>mine</i>' : e('<i>mine</i>'), $row['mine'], $case);
            $this->assertSame(e(self::EVIL), $row['note'], $case);
        }
    }

    public function test_exports_hold_the_text(): void
    {
        $this->payment(['status' => 1, 'amount' => 1234.5]);
        request()->merge(['export' => 'csv', 'export_columns' => '0,1,2', 'columns' => [['data' => 'status'], ['data' => 'amount'], ['data' => 'created_at']]]);

        ob_start();
        try {
            DataTables::eloquent(Invoice::query())->badge('status')->money('amount')->date('created_at')->toJson();
        } catch (HttpResponseException $e) {
            $e->getResponse()->sendContent();
        }

        $this->assertSame("\"Paid & <b>done</b>\",1234.50,\"2026-12-10 12:00:00\"\n#complete\n", ob_get_clean());
    }

    public function test_an_apps_own_tag_class_makes_the_badges(): void
    {
        $this->payment();
        config(['admin-tables.tag' => (new class extends Tag
        {
            public static function generateFilledBadge($data = [])
            {
                return '<em>'.$data['name'].'</em>';
            }
        })::class]);

        $this->assertSame('<em>Open</em>', $this->row(fn (AdminTable $table) => $table->badge('status'))['status']);
    }

    /**
     * What DataTables sends for a page that turns sorting and searching on for every column.
     *
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function ask(array $names, int $sortBy, string $search = '', array $more = []): array
    {
        $columns = array_map(fn (string $name) => ['data' => $name, 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']], $names);

        return $more + ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $columns, 'order' => [['column' => $sortBy, 'dir' => 'desc']], 'search' => ['value' => $search, 'regex' => 'false']];
    }

    public function test_sorting_and_searching_use_the_database_column(): void
    {
        $this->payment(['status' => 1, 'amount' => 9, 'note' => 'bank']);
        $this->payment(['status' => 0, 'amount' => 100, 'note' => 'cash']);
        $table = fn () => DataTables::eloquent(Invoice::query())->badge('status')->money('amount')->badge('note', list: 'pay_method')->toJson()->getData(true);

        request()->merge($this->ask(['status', 'amount', 'note'], 1));
        $this->assertSame(['100.00', '9.00'], array_column($table()['data'], 'amount'));

        request()->merge($this->ask(['status', 'amount', 'note'], 1, 'bank'));
        $this->assertSame(['9.00'], array_column($table()['data'], 'amount'));
    }

    public function test_a_column_made_by_a_function_does_not_break_sorting_and_searching(): void
    {
        $this->payment(['note' => 'cash']);

        foreach ([0, 1, 2, 3] as $sortBy) {
            request()->merge($this->ask(['photo', 'mark', 'action', 'note'], $sortBy, 'cash'));
            $answer = DataTables::eloquent(Invoice::query())->image('photo', fn () => '/p.jpg')->badge('mark', fn () => ['name' => 'New', 'class' => 'info'])->actions(fn () => null)->toJson()->getData(true);

            $this->assertArrayNotHasKey('error', $answer);
            $this->assertCount(1, $answer['data']);
        }
    }

    public function test_excel_pdf_and_print_get_the_same_columns(): void
    {
        $this->payment(['status' => 1]);
        request()->merge($this->ask(['status', 'amount'], 1, '', ['export' => 'rows']));

        $row = DataTables::eloquent(Invoice::query())->badge('status')->money('amount')->toJson()->getData(true)['data'][0];

        $this->assertSame(['<span  class="badge bg-success">&nbsp;Paid &amp; &lt;b&gt;done&lt;/b&gt;</span>', '10.00'], [$row['status'], $row['amount']]);
    }

    public function test_a_value_that_is_not_a_date(): void
    {
        foreach (['N/A' => 'N/A', '31/12/2026' => '31/12/2026', '1700000000' => '1700000000', '0000-00-00 00:00:00' => '-', self::EVIL => e(self::EVIL)] as $value => $shown) {
            Invoice::query()->delete();
            $this->payment(['note' => (string) $value]);
            $this->assertSame($shown, $this->row(fn (AdminTable $table) => $table->date('note'))['note']);
        }
    }

    public function test_buttons_in_a_collection_and_other_empty_ones(): void
    {
        $this->payment();
        $row = $this->row(fn (AdminTable $table) => $table->actions(fn () => collect([false, null, '', new HtmlString(''), new HtmlString('<b>x</b>')]))->actions(fn () => false, 'none'));

        $this->assertSame(['&nbsp;<b>x</b>', ''], [$row['action'], $row['none']]);
    }

    public function test_mistakes_are_named(): void
    {
        foreach ([
            "shown as 'x'" => fn (AdminTable $table) => $table->date(['created_at', 'updated_at'], as: 'x'),
            'about another model' => fn (AdminTable $table) => $table->badge('member.status'),
        ] as $message => $mistake) {
            try {
                $mistake(DataTables::eloquent(Invoice::query()));
                $this->fail("No error for: $message");
            } catch (LogicException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_an_app_whose_cached_config_is_older_than_the_package(): void
    {
        $this->payment(['status' => 0, 'amount' => 5]);
        config(['admin-tables' => ['export' => true, 'currency' => null]]);

        $row = $this->row(fn (AdminTable $table) => $table->badge('status')->date('created_at')->money('amount'));

        $this->assertSame(['<span  class="badge bg-warning">&nbsp;Open</span>', '2026-12-10 12:00:00', '5.00'], [$row['status'], $row['created_at'], $row['amount']]);
    }
}
