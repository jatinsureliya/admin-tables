# Moving existing tables to laravel-admin-tables

For an app that already has Yajra tables with its own filters, exports and confirm boxes. Install the package first:
see the [README](README.md#install). After that, pages can move one by one.

## 1. Check that nothing changed

Run the app's tests, and `assertAdminTablesAnswer()` from the README, on the same kind of database as your server. Open a
few lists.

## 2. Move a page

1. Controller: replace the `when(...)` filters with `filterExact`, `filterDates` and `filterAmount`.
2. View: replace the filter boxes with `<x-admin-tables::filters>`. Keep the request names.
3. Script: remove `ajax.data` and the `change` and `click` handlers of the old filters.
4. Script: replace the page's `buttons` with `adminTables.exportMenu('...')`, and allow exports for that table on the server.
5. Script: replace hand-made confirm boxes and `$.post` calls with `adminTables.rowAction`.
6. Compare with the old page: row count without filters, each filter, all together, a search, a sort, page 2, one export.

Start with one simple list. Leave lists that move money or change accounts until last, and have them reviewed.

## 3. Move your own Tag class

If the app has a `Tag` with `generateButton()`, `generateFilledBadge()` and so on, empty it and let it extend the package's:

```php
namespace App\Services;

class Tag extends \Shree\AdminTables\Tag {}
```

The HTML stays the same, but text is now escaped. Before you do this:

1. Search for calls that pass HTML as `name` or `title`, and wrap it: `new HtmlString('<b>...</b>')`.
2. Search for links to anything but a web address, `mailto:` or `tel:`, such as `javascript:void(0)` or `whatsapp:`. They get
   no `href`. Use a button, or add the scheme: `protected const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel', 'whatsapp'];`.
3. Keep the methods only your class has. If one is called `link`, `icon` or `badge` and takes other parameters, rename it. A
   method that replaces one of the package must be written the same way, `($data = [])`: no type, and with the default.
4. If your class makes small buttons (`btn-xs`), add `protected const BUTTON_SIZE = 'btn-xs';`.
5. Name the class in `config/admin-tables.php`: `'tag' => App\Services\Tag::class`.

## 4. Clean up

When no page uses them any more, delete your old filter components and export scripts.
