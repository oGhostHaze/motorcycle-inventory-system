<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResponsiveNavigationTest extends TestCase
{
    public static function roles(): array
    {
        return [
            'administrator' => ['admin', true, true, true, true],
            'manager' => ['manager', true, true, true, false],
            'cashier' => ['cashier', false, true, false, false],
            'warehouse staff' => ['warehouse_staff', true, false, false, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_mobile_navigation_matches_role_visibility(string $role, bool $inventory, bool $sales, bool $reports, bool $admin): void
    {
        // No database or live account is needed to verify view permissions.
        $this->actingAs((new User)->forceFill([
            'id' => 900, 'name' => 'Responsive Tester', 'email' => 'responsive@example.test', 'role' => $role,
        ]));

        $html = Blade::render('<x-mobile-bottom-nav />');

        foreach ([
            'inventory.products' => $inventory,
            'purchasing.purchase-orders' => $inventory,
            'sales.pos' => $sales,
            'reports.sales' => $reports,
            'admin.users' => $admin,
        ] as $route => $visible) {
            $link = 'href="'.route($route).'"';
            $visible ? $this->assertStringContainsString($link, $html) : $this->assertStringNotContainsString($link, $html);
        }

        $this->assertStringContainsString('href="'.route('profile.show').'"', $html);
        $this->assertStringContainsString('href="'.route('user-manual').'"', $html);
        $this->assertStringContainsString('aria-controls="mobile-more-panel"', $html);
        $this->assertStringNotContainsString('onclick=', $html);

        preg_match_all('/\bid="([^"]+)"/', $html, $matches);
        $this->assertSame($matches[1], array_values(array_unique($matches[1])), 'Navigation IDs must be unique.');
    }

    public function test_filters_keep_search_available_and_show_active_filter_count(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-responsive-filters id="inventory-filters" :active="2" class="grid grid-cols-1 md:grid-cols-2">
                <x-slot:search><input aria-label="Search" /></x-slot:search>
                <select aria-label="Status"><option>Active</option></select>
            </x-responsive-filters>
            BLADE);

        $this->assertStringContainsString('2 active', $html);
        $this->assertStringContainsString('aria-controls="inventory-filters-fields"', $html);
        $this->assertLessThan(strpos($html, 'id="inventory-filters-fields"'), strpos($html, 'aria-label="Search"'));
        $this->assertSame(1, substr_count($html, 'aria-label="Search"'));
        $this->assertSame(1, substr_count($html, 'aria-label="Status"'));
    }
}
