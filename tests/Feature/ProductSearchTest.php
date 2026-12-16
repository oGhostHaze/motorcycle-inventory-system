<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Isolate query tests from production data and unrelated application migrations.
        config(['database.connections.product_search_testing' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        Schema::connection('product_search_testing')->create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sku');
            $table->string('barcode')->nullable();
            $table->string('status');
            $table->integer('category_id');
        });

        DB::connection('product_search_testing')->table('products')->insert([
            ['id' => 1, 'name' => 'A RACER NMAX 2014-2020', 'sku' => 'AR-001', 'barcode' => '1234567890', 'status' => 'active', 'category_id' => 1],
            ['id' => 2, 'name' => 'A RACER AEROX 2014-2020', 'sku' => 'AR-002', 'barcode' => null, 'status' => 'active', 'category_id' => 1],
            ['id' => 3, 'name' => 'A RACER NMAX 2021-2025', 'sku' => 'AR-003', 'barcode' => null, 'status' => 'active', 'category_id' => 1],
            ['id' => 4, 'name' => 'A RACER NMAX 2014-2020', 'sku' => 'AR-004', 'barcode' => null, 'status' => 'inactive', 'category_id' => 2],
            ['id' => 5, 'name' => 'Replacement part', 'sku' => 'NMAX-RACER-2014', 'barcode' => null, 'status' => 'active', 'category_id' => 1],
            ['id' => 6, 'name' => 'NMAX spare part', 'sku' => 'RACER-006', 'barcode' => '2014000000', 'status' => 'active', 'category_id' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('product_search_testing');
        parent::tearDown();
    }

    private function products(): Builder
    {
        return Product::on('product_search_testing')->where('status', 'active')->where('category_id', 1);
    }

    public static function matchingTerms(): array
    {
        return [
            'reordered words and partial year range' => ['NMAX RACER 2014'],
            'another order' => ['2014 RACER NMAX'],
            'case insensitive' => ['nmax racer 2014'],
            'extra whitespace' => ["  NMAX\tRACER   2014  "],
            'repeated term' => ['NMAX RACER 2014 NMAX'],
        ];
    }

    #[DataProvider('matchingTerms')]
    public function test_all_terms_match_in_any_order_across_identifiers(string $search): void
    {
        $this->assertSame([1, 5, 6], $this->products()->searchTerms($search)->orderBy('id')->pluck('id')->all());
    }

    public function test_every_term_is_required(): void
    {
        $this->assertSame([], $this->products()->searchTerms('NMAX RACER 2014 missing')->pluck('id')->all());
    }

    public function test_name_and_identifier_matches_cannot_bypass_filters(): void
    {
        $this->assertSame([], $this->products()->searchTerms('AR-004')->pluck('id')->all());
        $this->assertSame([1], $this->products()->searchTerms('A RACER NMAX 2014-2020')->pluck('id')->all());
    }

    public function test_sku_and_barcode_searches_still_work(): void
    {
        $this->assertSame([1], $this->products()->searchTerms('AR-001')->pluck('id')->all());
        $this->assertSame([1], $this->products()->searchTerms('1234567890')->pluck('id')->all());
    }

    public function test_blank_search_does_not_filter_products(): void
    {
        foreach (['', " \t\n ", null] as $search) {
            $this->assertSame([1, 2, 3, 5, 6], $this->products()->searchTerms($search)->orderBy('id')->pluck('id')->all());
        }
    }
}
