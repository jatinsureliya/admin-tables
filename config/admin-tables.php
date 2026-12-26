<?php

use Shree\AdminTables\Tag;

return [

    /*
     * May the browser ask an Eloquent table for every filtered row at once (?export=rows and ?export=csv)?
     * It goes past `max_length` in config/datatables.php. true turns it on for every table in the app, also those outside
     * the admin area. Turn it on for one table with DataTables::eloquent($query)->allowExport().
     */
    'export' => false,

    /*
     * A sign in front of amounts, such as '$', that Excel and CSV files leave out, so a spreadsheet can add them up.
     * null leaves every amount as the page shows it. Choose a sign only if all your amounts have the same currency.
     */
    'currency' => null,

    /*
     * How ->date() and ->money() show a value. Give a table its own with ->date('created_at', format: 'd/m/Y') and
     * ->money('amount', decimals: 4).
     */
    'date_format' => 'Y-m-d H:i:s',
    'decimals' => 2,

    /*
     * The class that makes the badges and images of a table. An app that extends it to change how they look names its own
     * here: App\Services\Tag::class.
     */
    'tag' => Tag::class,

];
