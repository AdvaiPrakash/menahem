<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class Phase1ProductAndCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_creation_with_minimal_and_optional_empty_fields_succeeds(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Minimal Test Bedsheet',
            'sku' => '',
            'barcode' => '',
            'hsn_code' => '',
            'gst_rate' => '',
            'numeric_price' => '',
            'cost_price' => '',
            'stock_quantity' => '',
            'low_stock_threshold' => '',
            'material' => '',
            'desc' => '',
        ]);

        $response->assertRedirect(route('admin.products.index'));
        $response->assertSessionHasNoErrors();

        $product = Product::where('name', 'Minimal Test Bedsheet')->first();
        $this->assertNotNull($product);
        $this->assertSame('6304', $product->hsn_code);
        $this->assertSame(0, $product->numeric_price);
        $this->assertSame(0, $product->stock_quantity);
        $this->assertNotEmpty($product->sku);
    }

    public function test_duplicate_sku_returns_validation_error_instead_of_query_error(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        Product::create([
            'name' => 'Existing Product',
            'slug' => 'existing-product',
            'sku' => 'MNH-DUP-001',
            'category' => 'Uncategorized',
            'category_slug' => 'uncategorized',
            'price' => '₹500',
            'numeric_price' => 500,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Second Product',
            'sku' => 'MNH-DUP-001',
            'numeric_price' => 600,
        ]);

        $response->assertSessionHasErrors('sku');
    }

    public function test_multiple_image_upload_supports_1_to_5_images_and_blocks_6(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $createdPaths = [];

        try {
            foreach ([1, 2, 3, 4, 5] as $count) {
                $files = [];
                for ($i = 1; $i <= $count; $i++) {
                    $files[] = UploadedFile::fake()->image("photo-{$count}-{$i}.png", 200, 200);
                }

                $response = $this->actingAs($admin)->post(route('admin.products.store'), [
                    'name' => "Gallery Product {$count}",
                    'numeric_price' => 1000 + $count,
                    'stock_quantity' => 5,
                    'in_stock' => '1',
                    'is_active' => '1',
                    'gallery_files' => $files,
                ]);

                $response->assertRedirect(route('admin.products.index'));
                $response->assertSessionHasNoErrors();

                $product = Product::where('name', "Gallery Product {$count}")->firstOrFail();
                $allImages = $product->allImages();
                $this->assertCount($count, $allImages);
                $this->assertNotNull($product->image);

                foreach ($allImages as $img) {
                    $createdPaths[] = public_path(ltrim($img, '/'));
                }

                // Verify public product page displays the gallery
                $this->get(route('products.show', $product->id))
                    ->assertOk()
                    ->assertSee($product->image);
            }

            // 6 images must be rejected
            $sixFiles = [];
            for ($i = 1; $i <= 6; $i++) {
                $sixFiles[] = UploadedFile::fake()->image("too-many-{$i}.png", 200, 200);
            }

            $this->actingAs($admin)->post(route('admin.products.store'), [
                'name' => 'Gallery Product 6',
                'numeric_price' => 1200,
                'gallery_files' => $sixFiles,
            ])->assertSessionHasErrors('gallery_files');

            $this->assertNull(Product::where('name', 'Gallery Product 6')->first());
        } finally {
            foreach ($createdPaths as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    public function test_multilevel_category_hierarchy_selection_and_validation(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $root = Category::create(['name' => 'Bedding', 'slug' => 'bedding', 'path' => 'bedding']);
        $sub = Category::create(['name' => 'Bedsheets', 'slug' => 'bedsheets', 'parent_id' => $root->id, 'parent_slug' => 'bedding', 'path' => 'bedding/bedsheets']);
        $subSub = Category::create(['name' => 'Cotton', 'slug' => 'cotton', 'parent_id' => $sub->id, 'parent_slug' => 'bedsheets', 'path' => 'bedding/bedsheets/cotton']);
        $leaf = Category::create(['name' => 'King Size', 'slug' => 'king-size', 'parent_id' => $subSub->id, 'parent_slug' => 'cotton', 'path' => 'bedding/bedsheets/cotton/king-size']);

        // Invalid parent-child combination (skipping levels) must be rejected
        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Invalid Chain Product',
            'category_id' => $leaf->id,
            'category_levels' => [$root->id, $leaf->id],
        ])->assertStatus(422);

        // Valid 4-level chain
        $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'King Cotton Sheet',
            'category_id' => $leaf->id,
            'category_levels' => [$root->id, $sub->id, $subSub->id, $leaf->id],
            'numeric_price' => 2499,
            'stock_quantity' => 10,
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::where('name', 'King Cotton Sheet')->firstOrFail();
        $this->assertSame($leaf->id, $product->category_id);
        $this->assertSame('king-size', $product->category_slug);
        $this->assertEquals(['bedding', 'bedsheets', 'cotton', 'king-size'], $product->category_slugs);

        // Edit page pre-populates the 4-level hierarchy
        $this->actingAs($admin)->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee((string) $root->id)
            ->assertSee((string) $leaf->id);

        // Admin product catalogue filter by root category matches leaf product
        $this->actingAs($admin)->get(route('admin.products.index', ['category' => 'bedding']))
            ->assertOk()
            ->assertSee('King Cotton Sheet');
    }
}
