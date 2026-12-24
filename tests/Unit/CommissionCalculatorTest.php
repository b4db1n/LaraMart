<?php

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Services\CommissionCalculator;
use Tests\TestCase;

uses(TestCase::class);

test('calculates category-based commission rates accurately for electronics 8% and clothing 15%', function () {
    $calculator = new CommissionCalculator;

    expect($calculator->calculateLineCommission(1000.00, 2, 8.00))->toBe(160.00);
    expect($calculator->calculateLineCommission(500.00, 3, 15.00))->toBe(225.00);
    expect($calculator->calculateNet(2000.00, 160.00))->toBe(1840.00);
    expect($calculator->calculateNet(1500.00, 225.00))->toBe(1275.00);
});

test('resolves seller override first, then category rate, then parent category rate, then default 10%', function () {
    $calculator = new CommissionCalculator;

    $parentCategory = new Category(['commission_rate' => 12.00]);
    $childCategory = new Category(['commission_rate' => null]);
    $childCategory->setRelation('parent', $parentCategory);

    $electronicsCategory = new Category(['commission_rate' => 8.00]);
    $sellerDefault = new Seller(['commission_rate' => null]);
    $sellerCustom = new Seller(['commission_rate' => 6.50]);

    expect($calculator->resolveRate($electronicsCategory, $sellerDefault))->toBe(8.00);
    expect($calculator->resolveRate($electronicsCategory, $sellerCustom))->toBe(6.50);
    expect($calculator->resolveRate($childCategory, $sellerDefault))->toBe(12.00);
    expect($calculator->resolveRate(null, null))->toBe(10.00);
});

test('calculates combined gross, commission and net totals for mixed-category cart items', function () {
    $calculator = new CommissionCalculator;

    $seller = new Seller(['commission_rate' => null]);

    $electronics = new Category(['commission_rate' => 8.00]);
    $clothing = new Category(['commission_rate' => 15.00]);

    $productA = new Product(['name' => 'Kulaklık']);
    $productA->setRelation('category', $electronics);
    $productA->setRelation('seller', $seller);
    $variantA = new ProductVariant(['price' => 1000.00, 'discount_price' => null]);
    $variantA->setRelation('product', $productA);
    $itemA = new CartItem(['quantity' => 1]);
    $itemA->setRelation('variant', $variantA);

    $productB = new Product(['name' => 'Ceket']);
    $productB->setRelation('category', $clothing);
    $productB->setRelation('seller', $seller);
    $variantB = new ProductVariant(['price' => 400.00, 'discount_price' => null]);
    $variantB->setRelation('product', $productB);
    $itemB = new CartItem(['quantity' => 2]);
    $itemB->setRelation('variant', $variantB);

    $result = $calculator->calculateForCartItems([$itemA, $itemB], $seller);

    // 1000 * 8% = 80.00 + 800 * 15% = 120.00 => toplam komisyon 200.00, net 1600.00
    expect($result['gross'])->toBe(1800.00);
    expect($result['commission'])->toBe(200.00);
    expect($result['net'])->toBe(1600.00);
});

test('clamps out-of-range commission rates safely between 0 and 100 percent', function () {
    $calculator = new CommissionCalculator;

    expect($calculator->calculateLineCommission(500.00, 1, -10.00))->toBe(0.00);
    expect($calculator->calculateLineCommission(500.00, 1, 150.00))->toBe(500.00);
    expect($calculator->calculateNet(100.00, 150.00))->toBe(0.00);
});
