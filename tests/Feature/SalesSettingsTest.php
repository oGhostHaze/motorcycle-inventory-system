<?php

namespace Tests\Feature;

use App\Livewire\Sales\PointOfSale;
use App\Models\Sale;
use App\Models\SalesShift;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function taxDefault(float $rate): void
    {
        app(Settings::class)->saveSection('sales', ['pos_tax_percent' => $rate, 'receipt_heading' => 'Parts & service', 'receipt_footer' => 'Thank you, rider.']);
    }

    public function test_new_sale_uses_the_configured_percentage_and_calculation_order(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->taxDefault(12);
        $pos = new PointOfSale;
        $pos->mount();
        $pos->cartItems = [['subtotal' => 100]];
        $pos->discountAmount = 5;
        $pos->updateCartTotals();
        $this->assertEquals(12, $pos->taxRate);
        $this->assertEquals(12, $pos->taxAmount);
        $this->assertEquals(107, $pos->totalAmount);
    }

    public function test_held_sales_keep_their_saved_or_legacy_inferred_tax_rate(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);
        $warehouse = Warehouse::create(['name' => 'Test Warehouse', 'code' => 'TAX-WH']);
        $this->taxDefault(12);
        foreach ([6.0, null] as $savedRate) {
            $draft = Sale::create(['warehouse_id' => $warehouse->id, 'user_id' => $user->id,
                'subtotal' => 100, 'tax_amount' => 6, 'tax_rate' => $savedRate,
                'total_amount' => 106, 'status' => 'draft', 'payment_method' => 'cash', 'notes' => 'HELD SALE: test']);
            $pos = new PointOfSale;
            $pos->currentShift = new SalesShift;
            $pos->retrieveHeldSale($draft->id);
            $this->assertEquals(6, $pos->taxRate);
        }
    }

    public function test_invoice_uses_settings_without_recalculating_completed_totals(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);
        $warehouse = Warehouse::create(['name' => 'Invoice Warehouse', 'code' => 'INV-WH']);
        $sale = Sale::create(['warehouse_id' => $warehouse->id, 'user_id' => $user->id,
            'subtotal' => 100, 'tax_amount' => 6, 'tax_rate' => 6, 'total_amount' => 106,
            'paid_amount' => 106, 'change_amount' => 0, 'status' => 'completed', 'payment_method' => 'cash']);
        app(Settings::class)->saveSection('business', ['business_name' => 'Invoice Test Shop',
            'business_email' => 'invoices@example.test', 'business_phone' => '12345', 'business_address' => 'Test Address']);
        $this->taxDefault(12);
        $this->get(route('invoice.preview', $sale))->assertOk()->assertSee('Invoice Test Shop')
            ->assertSee('Test Address')->assertSee('Thank you, rider.')->assertSee('106.00');
        $this->assertEquals(106, $sale->fresh()->total_amount);
        $this->assertEquals(6, $sale->fresh()->tax_amount);
        $this->get(route('invoice.download', $sale))->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
