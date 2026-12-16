# Responsive view verification

Build assets with `npm run build`, then run `php -S 127.0.0.1:8099 tests/Browser/router.php` and open `http://127.0.0.1:8099`.

This test server uses a synthetic admin, an in-memory database connection, and a separate preview session cookie. It does not require credentials or change inventory data. Stop it after testing; do not deploy this router or expose it on a public interface.

## Checks

- At 320, 390 and 640px: operational rows are cards; search remains visible while filters collapse; Actions reveals secondary controls.
- At 768, 820 and 1023px: operational lists are tables and navigation remains at the bottom.
- At 1024, 1280 and 1440px: desktop sidebar and spacing apply; bottom navigation is hidden.
- Reports scroll inside their own region; phone/tablet pages do not scroll horizontally.
- Open More and Inventory; check Escape, focus return, scroll containment, and navigation access.
- Search for `missing`, then clear it; confirm the empty state and restored card labels after Livewire updates.
- Open Add Product; verify narrow dialog sizing, validation, Save/Cancel, and reachable fields/actions.
- Focus the Product column header and press Enter or Space; `aria-sort` should change after the Livewire update.
- Check phone/tablet landscape, theme switching, and a long product name/SKU.

## Validation recorded

The synthetic preview was checked across the widths above and at 900×390 landscape with no phone/tablet page overflow or browser console errors. Dialogs, filters, navigation and Livewire empty-state updates were exercised. Desktop navigation, sidebar, filter and table geometry matched the original built stylesheet at 1024px and 1440px; the original desktop overflow was also reproduced.

`ResponsiveNavigationTest` covers role visibility, unique navigation IDs, search availability and active filter counts without database migrations. The full existing suite currently fails during the SQLite migration that drops `product_brand_id` while its index still references the column.

Real iOS/Android/tablet hardware and full authenticated business workflows still require a release check, especially software-keyboard behavior, camera scanning and receipt printing.
