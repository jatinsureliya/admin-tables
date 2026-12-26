{{-- What admin-tables.js needs from the server: its words in the admin's language, and the currency. Once, in the admin layout, before the admin script. --}}
<script>
    window.adminTablesText = {{ Js::from([
        'export' => __('Export'),
        'print' => __('Print'),
        'copy' => __('Copy'),
        'failed' => __('The list could not be loaded.'),
        'retry' => __('Retry'),
        'fileFailed' => __('The file could not be made. Please try again.'),
        'tooLong' => __('This list has :rows rows. This file type holds at most :limit. Download it as CSV, or choose fewer rows with the filters.'),
        'tooLongNoCsv' => __('This list has :rows rows. This file type holds at most :limit. Choose fewer rows with the filters.'),
        'downloadCsv' => __('Download CSV'),
        'pdfLetters' => __('PDF cannot show some letters in this list. Use Print and choose "Save as PDF".'),
        'pdfLettersNoPrint' => __('PDF cannot show some letters in this list.'),
        'confirm' => __('Confirm'),
        'cancel' => __('Cancel'),
        'close' => __('Close'),
        'success' => __('Success'),
        'error' => __('Error'),
        'required' => __('This field is required.'),
        'actionFailed' => __('Something went wrong. Please try again.'),
        'unsure' => __('Please check'),
        'actionUnsure' => __('The server did not say if it worked. Check the list before you try again.'),
    ]) }};
    window.adminTablesCurrency = {{ Js::from(trim((string) config('admin-tables.currency'))) }};
</script>
