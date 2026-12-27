<?php

namespace Shree\AdminTables;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;

/**
 * Writes the controller and the page of an admin list, from the columns of a model's table. It is a start to change by hand:
 * it changes no file that is there, so also not the routes.
 */
class MakeAdminTable extends Command
{
    protected $signature = 'make:admin-table {model : The model, such as Banner or Shop/Product} {--force : Write over the two files when they are there}';

    protected $description = 'Make the controller and the page of an admin table for a model';

    /** Never in a page: what these names hold is not for reading. */
    private const SECRET = '/password|passwd|token|secret|api_?key|recovery_code/i';

    private const LONG = ['text', 'tinytext', 'mediumtext', 'longtext', 'json', 'jsonb', 'blob', 'tinyblob', 'mediumblob', 'longblob', 'bytea', 'binary', 'varbinary', 'geometry', 'vector'];

    public function handle(): int
    {
        $model = $this->model();
        if ($model === null) {
            return self::FAILURE;
        }

        $columns = $left = [];
        $found = Schema::connection($model->getConnectionName())->getColumns($model->getTable());
        if (! in_array($model->getKeyName(), array_column($found, 'name'), true)) {
            $this->components->error("The table {$model->getTable()} is not there, or has no column {$model->getKeyName()}. Run its migration first.");

            return self::FAILURE;
        }
        foreach ($found as $column) {
            $kind = $this->kind($model, $column);
            str_starts_with($kind, 'left: ') ? $left[$column['name']] = substr($kind, 6) : $columns[$column['name']] = $kind;
        }
        if (isset($left[$model->getKeyName()])) {
            $this->components->error("A list needs the key {$model->getKeyName()} of each row, and it cannot be in the page: {$left[$model->getKeyName()]}.");

            return self::FAILURE;
        }
        $columns = [$model->getKeyName() => 'key'] + $columns;

        $class = class_basename($model);
        $names = Str::kebab(Str::pluralStudly($class));
        $files = [
            app_path("Http/Controllers/Admin/{$class}Controller.php") => $this->controller($model, $names, $columns),
            resource_path("views/admin/$names/index.blade.php") => $this->page($model, $names, $columns),
        ];

        // Both or none: half a list is no list.
        $there = array_filter(array_keys($files), File::exists(...));
        if ($there !== [] && ! $this->option('force')) {
            $this->components->error('Nothing was written, because this is there already: '.implode(' and ', array_map($this->short(...), $there)).'. --force writes over it. Look first: two models with one name, in different folders, use the same files.');

            return self::FAILURE;
        }

        foreach ($files as $path => $text) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $text);
            $this->components->info('Made '.$this->short($path));
        }

        if ($left !== []) {
            $this->line('  Left out, and not sent to the browser:');
            foreach ($left as $name => $why) {
                $this->line("    $name: $why");
            }
        }
        $this->components->warn('Check the columns: a private one can have any name. Every admin who may open the list reads them all.');
        $controller = '\\'.$this->laravel->getNamespace()."Http\\Controllers\\Admin\\{$class}Controller::class";
        $this->line('  Add these routes, inside your admin group with its sign-in. Leave "admin." out of the names when the group adds it:');
        $this->line('');
        $this->line("Route::get('$names', [$controller, 'index'])->name('admin.$names.index');");
        $this->line("Route::get('$names/data', [$controller, 'data'])->name('admin.$names.data');");
        $this->line('');

        return self::SUCCESS;
    }

    private function model(): ?Model
    {
        $name = str_replace('/', '\\', trim((string) $this->argument('model'), '/\\ '));
        $root = $this->laravel->getNamespace();

        foreach ([$name, $root.'Models\\'.$name, $root.$name] as $class) {
            if (str_contains($class, '\\') && class_exists($class) && is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $model = new $class;
                if (is_string($model->getKeyName())) {
                    return $model;
                }
                $this->components->error("$class needs one key column.");

                return null;
            }
        }
        $this->components->error("There is no model {$root}Models\\$name.");

        return null;
    }

    /** @param  array<string, mixed>  $column  from Schema::getColumns() */
    private function kind(Model $model, array $column): string
    {
        $name = $column['name'];
        $type = strtolower($column['type_name']);
        $cast = strtolower((string) ($model->getCasts()[$name] ?? ''));
        $visible = $model->getVisible();

        return match (true) {
            preg_match('/^[\pL_][\pL\pN_-]*$/u', $name) !== 1 => 'left: its name has signs that a page cannot use',
            in_array($name, $model->getHidden(), true), $visible !== [] && ! in_array($name, $visible, true) => 'left: the model hides it',
            preg_match(self::SECRET, $name) === 1, str_contains($cast, 'encrypt'), $cast === 'hashed' => 'left: it looks secret',
            $name === $model->getKeyName() => 'key',
            method_exists($model, 'get'.Str::studly($name).'All') => 'list',
            in_array($name, [$model->getUpdatedAtColumn(), 'deleted_at'], true) => 'left: seldom needed in a list',
            in_array($type, self::LONG, true), in_array($cast, ['array', 'json', 'object', 'collection'], true) => 'left: too long for a list',
            str_ends_with($name, '_id') => 'left: show a column of the relation instead, such as { data: \''.Str::camel(substr($name, 0, -3)).'.name\' } with ->with(\''.Str::camel(substr($name, 0, -3)).'\')',
            in_array($type, ['decimal', 'numeric'], true) => 'amount',
            $type === 'date' => 'day',
            in_array($type, ['datetime', 'timestamp', 'timestamptz', 'datetimetz'], true) => 'date',
            $column['type'] === 'tinyint(1)', in_array($type, ['bool', 'boolean', 'bit'], true) => 'yes-no',
            default => 'text',
        };
    }

    /** @param  array<string, string>  $columns  each one's kind */
    private function controller(Model $model, string $names, array $columns): string
    {
        $of = fn (string ...$kinds): array => array_keys(array_intersect($columns, $kinds));
        $list = fn (array $names): string => '['.implode(', ', array_map(fn (string $name) => "'$name'", $names)).']';
        $class = class_basename($model);

        $filters = [];
        if ($lists = $of('list')) {
            $filters[] = "\$this->filterLists(\$query, \$request, {$list($lists)});";
        }
        if ($answers = $of('yes-no')) {
            $filters[] = "\$this->filterYesNo(\$query, \$request, {$list($answers)});";
        }
        foreach ($this->dateNames($model, $columns) as $date => $name) {
            $filters[] = $name === 'date' && $date === 'created_at'
                ? '$this->filterDates($query, $request);'
                : "\$this->filterDates(\$query, \$request, '$date', '$name');";
        }

        $made = array_map(fn (string $name) => "->badge('$name')", $lists);
        if ($dates = $of('date')) {
            $made[] = '->date('.$list($dates).')';
        }
        if ($days = $of('day')) {
            $made[] = '->date('.$list($days).", format: 'Y-m-d')";
        }
        if ($amounts = $of('amount')) {
            $made[] = '->money('.$list($amounts).')';
        }
        // What the model itself adds could need a column that is left out.
        if ($model->getAppends() !== []) {
            $made[] = '->makeHidden('.$list($model->getAppends()).')';
        }
        $withs = (new ReflectionClass($model))->getProperty('with')->getDefaultValue() !== [];
        $taken = in_array(strtolower($class), ['request', 'filterstables', 'datatables'], true);

        return $this->fill('controller', [
            'namespace' => $this->laravel->getNamespace().'Http\Controllers\Admin',
            'model' => $model::class.($taken ? " as {$class}Model" : ''),
            'modelClass' => $taken ? $class.'Model' : $class,
            'class' => $class.'Controller',
            'view' => "admin.$names.index",
            'select' => $list(array_keys($columns)),
            'without' => $withs ? '->withoutEagerLoads()' : '',
            'filters' => implode('', array_map(fn (string $line) => "\n        $line", $filters)),
            'columns' => implode('', array_map(fn (string $line) => "\n            $line", $made)),
        ]);
    }

    /** @param  array<string, string>  $columns */
    private function page(Model $model, string $names, array $columns): string
    {
        $bar = $more = $headings = $lines = [];
        $dates = $this->dateNames($model, $columns);
        // __('Payment') is a whole file where the app has lang/en/payment.php.
        $isWord = fn (string $title) => is_string(__($title));

        foreach ($columns as $name => $kind) {
            $title = Str::headline($name);
            $headings[] = $kind === 'key' ? '<th>#</th>' : ($isWord($title) ? "<th>{{ __('$title') }}</th>" : "<th>$title</th>");
            // A badge, a date and yes or no have a filter: their search would look for the number in the database.
            $searched = in_array($kind, ['key', 'text', 'amount'], true) ? 'true' : 'false';
            $lines[] = "{ data: '$name', orderable: true, searchable: $searched },";

            match ($kind) {
                'list' => $bar[] = '<x-admin-tables::select name="'.$name.'" :model="'.$model::class.'::class" />',
                'yes-no' => $more[] = '<x-admin-tables::yes-no name="'.$name.'" />',
                'date', 'day' => $dates[$name] === 'date'
                    ? $bar[] = '<x-admin-tables::dates />'
                    : $more[] = '<x-admin-tables::dates name="'.$dates[$name].'" compact />',
                default => null,
            };
        }

        $indent = fn (array $lines, int $spaces) => implode('', array_map(fn (string $line) => "\n".str_repeat(' ', $spaces).$line, $lines));

        return $this->fill('view', [
            'filters' => $indent($bar, 4).($more === [] ? '' : "\n    <x-slot:more>".$indent($more, 8)."\n    </x-slot:more>"),
            'headings' => $indent($headings, 12),
            'columns' => $indent($lines, 12),
            'dataRoute' => "admin.$names.data",
            'title' => $isWord($title = Str::headline(Str::pluralStudly(class_basename($model)))) ? "__('$title')" : "'$title'",
            // The server refuses exports until the config or the table allows them.
            'buttonOptions' => config('admin-tables.export') ? '' : ', { export: false }',
        ]);
    }

    /**
     * What each date is called in the request: `date` for the day a row was made, "paid" for paid_at. Two dates never share a name.
     *
     * @param  array<string, string>  $columns
     * @return array<string, string>
     */
    private function dateNames(Model $model, array $columns): array
    {
        $names = [];
        foreach (array_keys(array_intersect($columns, ['date', 'day'])) as $column) {
            $short = $column === $model->getCreatedAtColumn() ? 'date' : preg_replace('/_(at|on|date)$/', '', $column);
            $free = array_diff([$short, $column, 'the_'.$column], $names, $column === $model->getCreatedAtColumn() ? [] : ['date']);
            $names[$column] = reset($free);
        }

        return $names;
    }

    /** @param  array<string, string>  $values */
    private function fill(string $stub, array $values): string
    {
        $own = $this->laravel->basePath("stubs/admin-table.$stub.stub");
        $text = File::get(File::exists($own) ? $own : __DIR__."/../stubs/admin-table.$stub.stub");

        return strtr($text, array_combine(array_map(fn (string $name) => '{{ '.$name.' }}', array_keys($values)), array_values($values)));
    }

    private function short(string $path): string
    {
        return ltrim(str_replace('\\', '/', Str::after($path, $this->laravel->basePath())), '/');
    }
}
