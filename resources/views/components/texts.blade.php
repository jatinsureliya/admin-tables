{{-- What admin-tables.js needs from the server: its words in the admin's language, and the currency. Once, in the admin layout, before the admin script. --}}
@php
    // __('Search') is a whole file where the app has lang/en/search.php: then the English word is shown.
    $word = fn (string $text) => is_string($words = __($text)) ? $words : $text;
@endphp
<script>
    window.adminTablesText = {{ Js::from([
        'export' => $word('Export'),
        'print' => $word('Print'),
        'copy' => $word('Copy'),
        'failed' => $word('The list could not be loaded.'),
        'retry' => $word('Retry'),
        'fileFailed' => $word('The file could not be made. Please try again.'),
        'tooLong' => $word('This list has :rows rows. This file type holds at most :limit. Download it as CSV, or choose fewer rows with the filters.'),
        'tooLongNoCsv' => $word('This list has :rows rows. This file type holds at most :limit. Choose fewer rows with the filters.'),
        'downloadCsv' => $word('Download CSV'),
        'pdfLetters' => $word('PDF cannot show some letters in this list. Use Print and choose "Save as PDF".'),
        'pdfLettersNoPrint' => $word('PDF cannot show some letters in this list.'),
        'confirm' => $word('Confirm'),
        'cancel' => $word('Cancel'),
        'close' => $word('Close'),
        'success' => $word('Success'),
        'error' => $word('Error'),
        'required' => $word('This field is required.'),
        'actionFailed' => $word('Something went wrong. Please try again.'),
        'unsure' => $word('Please check'),
        'actionUnsure' => $word('The server did not say if it worked. Check the list before you try again.'),
        'columns' => $word('Columns'),
        'standardColumns' => $word('Show the standard columns'),
        'refresh' => $word('Refresh'),
        'selected' => $word(':count selected'),
        'selectPage' => $word('Select all rows on this page'),
        'clear' => $word('Clear'),
        'from' => $word('from :from'),
        'upTo' => $word('up to :to'),
        'fromTo' => $word(':from to :to'),
        'removeFilter' => $word('Remove the filter :name'),
        // DataTables' own words, for installAdminTables($, { defaults: true }).
        'table' => [
            'search' => $word('Search').':',
            'lengthMenu' => $word('Show _MENU_ rows'),
            'info' => $word('_START_ to _END_ of _TOTAL_'),
            'infoEmpty' => $word('No rows'),
            'infoFiltered' => $word('(from _MAX_)'),
            'loadingRecords' => $word('Loading...'),
            'emptyTable' => $word('No rows to show.'),
            'zeroRecords' => $word('No rows to show.'),
            'paginate' => ['first' => $word('First'), 'previous' => $word('Previous'), 'next' => $word('Next'), 'last' => $word('Last')],
        ],
    ]) }};
    window.adminTablesCurrency = {{ Js::from(trim((string) config('admin-tables.currency'))) }};
</script>
