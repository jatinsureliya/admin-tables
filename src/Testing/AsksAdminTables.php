<?php

namespace Shree\AdminTables\Testing;

use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/**
 * For the app's feature tests: asks its tables for rows the way their pages do, with the columns read out of the views.
 * Sign in as an admin first.
 */
trait AsksAdminTables
{
    /** @param  array<string, mixed>  $parameters  filters, and the route's own parameters */
    protected function askTable(string $route, array $parameters = [], string $search = '', ?string $sortBy = null, string $direction = 'asc'): TestResponse
    {
        $readable = array_filter($this->tablesInViews(), fn (array $table) => $table['columns'] !== null);
        $table = array_column($readable, null, 'route')[$route] ?? null;
        $this->assertNotNull($table, "No view has a table for $route.");

        return $this->askFoundTable($table, $parameters, $search, $sortBy, $direction);
    }

    /**
     * @param  array<string, mixed>  $table  one of tablesInViews()
     * @param  array<string, mixed>  $parameters
     */
    private function askFoundTable(array $table, array $parameters, string $search, ?string $sortBy, string $direction): TestResponse
    {
        ['route' => $route, 'columns' => $columns] = $table;
        $order = [];

        if ($sortBy !== null) {
            // A checkbox column can hold the same data as the column that sorts.
            $named = array_filter($columns, fn (array $column) => $column['data'] === $sortBy);
            $this->assertNotEmpty($named, "$route has no column $sortBy.");
            $index = array_key_first(array_filter($named, fn (array $column) => $column['orderable'] === 'true'));
            $this->assertNotNull($index, "$route cannot be sorted by $sortBy.");
            $order = ['order' => [['column' => $index, 'dir' => $direction]]];
        }

        $request = $parameters + $order + [
            'draw' => 1,
            'start' => 0,
            'length' => 25,
            'search' => ['value' => $search, 'regex' => 'false'],
            'columns' => $columns,
        ];

        if ($table['method'] === 'GET') {
            return $this->getJson(route($route, $request));
        }

        // Only the route's own parameters go in the address.
        $address = array_intersect_key($parameters, array_flip(Route::getRoutes()->getByName($route)->parameterNames()));

        return $this->json($table['method'], route($route, $address), array_diff_key($request, $address));
    }

    /**
     * Loads, searches and sorts every table found in the views, and fails with the list of requests that broke. A table
     * whose route does not exist counts as broken.
     *
     * @return array<int, string> tables that were not asked: a route that needs parameters (a member's id, for example), or
     *                            the view and the reason why its table could not be read
     */
    protected function assertAdminTablesAnswer(): array
    {
        $skipped = $broken = [];
        $tables = $this->tablesInViews();
        $this->assertNotEmpty($tables, 'No tables were found in the views.');

        foreach ($tables as $table) {
            ['route' => $route, 'columns' => $columns, 'view' => $view] = $table;

            if ($columns === null) {
                $skipped[] = "$view: {$table['problem']}";

                continue;
            }
            if (! Route::has($route)) {
                $broken[] = "$view: there is no route $route";

                continue;
            }

            $requests = [['', null, 'asc'], ['a', null, 'asc']];
            foreach ($columns as $column) {
                if ($column['orderable'] === 'true') {
                    array_push($requests, ['', $column['data'], 'asc'], ['a', $column['data'], 'desc']);
                }
            }

            foreach ($requests as [$search, $sortBy, $direction]) {
                try {
                    $response = $this->askFoundTable($table, ['date_from' => '2020-01-01', 'date_to' => '2030-01-01'], $search, $sortBy, $direction);
                } catch (UrlGenerationException) {
                    $skipped[] = $route;

                    continue 2;
                }

                if ($response->status() !== 200 || $response->json('error') !== null || ! is_array($response->json('data'))) {
                    $broken[] = trim("$view: $route search='$search' sort=$sortBy $direction: {$response->status()} ".strtok((string) $response->json('error', $response->json('message')), "\n"));
                }
            }
        }

        $this->assertSame([], $broken, "Tables that broke:\n".implode("\n", $broken));

        return array_values(array_unique($skipped));
    }

    /**
     * Every table in the admin views that can be asked.
     *
     * @return array<string, array<int, array<string, mixed>>> route name => columns
     */
    protected function adminTables(): array
    {
        $tables = array_filter($this->tablesInViews(), fn (array $table) => $table['columns'] !== null && Route::has($table['route']));

        return array_column($tables, 'columns', 'route');
    }

    /**
     * Every server-side table in the admin views. One that could not be read has no columns, and says why.
     *
     * @return array<int, array{view: string, route: ?string, method: string, columns: ?array<int, array<string, mixed>>, problem: ?string}>
     */
    private function tablesInViews(): array
    {
        $tables = [];

        foreach (File::allFiles($this->adminViewsPath()) as $file) {
            foreach (PageScript::tables($file->getContents()) as $options) {
                $table = ['view' => str_replace('\\', '/', $file->getRelativePathname()), 'route' => null, 'method' => 'GET', 'columns' => null, 'problem' => null];

                if ($options === null) {
                    $tables[] = ['problem' => 'the options are not written inside DataTable(...)'] + $table;

                    continue;
                }

                $ajax = PageScript::option($options, 'ajax');
                if ($ajax === null) {
                    continue; // its rows are in the page
                }

                $columns = PageScript::option($options, 'columns') ?? '';
                if (preg_match('/\broute\(\s*([\'"])(.+?)\1/', $ajax, $route)) {
                    $table['route'] = $route[2];
                }
                if ($ajax[0] === '{') {
                    $method = PageScript::text(PageScript::option($ajax, 'type') ?? PageScript::option($ajax, 'method'));
                    $table['method'] = strtoupper($method ?? 'GET');
                }

                $table['problem'] = match (true) {
                    $table['route'] === null => 'its ajax does not use route()',
                    ! str_starts_with($columns, '[') => 'it has no columns list',
                    default => null,
                };
                if ($table['problem'] === null) {
                    $table['columns'] = $this->tableColumns(substr($columns, 1)) ?: null;
                    $table['problem'] = $table['columns'] === null ? 'its columns are not written in the list' : null;
                }
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /** The folder with the pages that hold the tables. */
    protected function adminViewsPath(): string
    {
        return resource_path('views/admin');
    }

    /**
     * DataTables sorts and searches a column unless the page says `false`. Return false here when your app's DataTables
     * defaults turn both off, so that only columns with `orderable: true` or `searchable: true` count.
     */
    protected function columnsAreOnByDefault(): bool
    {
        return true;
    }

    /**
     * @param  string  $list  what follows the `[` of the columns list
     * @return array<int, array<string, mixed>>
     */
    private function tableColumns(string $list): array
    {
        $isOn = fn (string $option, string $object): string => match (PageScript::option($object, $option)) {
            'true' => 'true',
            'false' => 'false',
            default => $this->columnsAreOnByDefault() ? 'true' : 'false',
        };

        // DataTables counts every column, also one without data.
        return array_map(fn (string $object): array => [
            'data' => PageScript::text(PageScript::option($object, 'data')) ?? '',
            'name' => PageScript::text(PageScript::option($object, 'name')) ?? '',
            'searchable' => $isOn('searchable', $object),
            'orderable' => $isOn('orderable', $object),
            'search' => ['value' => '', 'regex' => 'false'],
        ], array_values(array_filter(PageScript::parts($list), fn (string $part) => $part[0] === '{')));
    }
}
