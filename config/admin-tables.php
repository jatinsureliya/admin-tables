<?php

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

];
