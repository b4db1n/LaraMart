<?php

use App\Actions\Products\CreateSellerProductAction;
use App\Jobs\GenerateOrdersReportJob;
use App\Jobs\ProcessProductImageJob;
use App\Models\Address;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\User;
use App\Notifications\OrdersReportReadyNotification;
use App\Support\CatalogCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

function seedWeek9BaseData(): array
{
    $adminRole = Role::firstOrCreate(['name' => 'admin']);
    $sellerRole = Role::firstOrCreate(['name' => 'seller']);
    $customerRole = Role::firstOrCreate(['name' => 'customer']);

    $admin = User::factory()->create(['email' => 'admin-w9@laramart.test']);
    $admin->assignRole($adminRole);

    $sellerUser = User::factory()->create(['email' => 'seller-w9@laramart.test']);
    $sellerUser->assignRole($sellerRole);

    $seller = Seller::factory()->create([
        'user_id' => $sellerUser->id,
        'store_name' => 'TechZone W9',
        'slug' => 'techzone-w9',
        'status' => 'approved',
    ]);

    $customer = User::factory()->create([
        'email' => 'musteri-w9@laramart.test',
        'password' => bcrypt('password'),
    ]);
    $customer->assignRole($customerRole);

    $address = Address::factory()->create([
        'user_id' => $customer->id,
        'is_default' => true,
    ]);

    $rootCategory = Category::factory()->create([
        'name' => 'Elektronik',
        'slug' => 'elektronik-w9',
        'commission_rate' => 8.00,
        'sort' => 1,
    ]);

    $childCategory = Category::factory()->create([
        'parent_id' => $rootCategory->id,
        'name' => 'Telefon & Aksesuar',
        'slug' => 'telefon-aksesuar-w9',
        'commission_rate' => 8.00,
        'sort' => 2,
    ]);

    $brand = Brand::factory()->create([
        'name' => 'AeroSound',
        'slug' => 'aerosound-w9',
    ]);

    $product = Product::factory()->create([
        'seller_id' => $seller->id,
        'category_id' => $childCategory->id,
        'brand_id' => $brand->id,
        'name' => 'AeroSound Studio ANC Kablosuz Kulaklık',
        'slug' => 'aerosound-studio-anc-kulaklik-w9',
        'status' => 'active',
    ]);

    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'color' => 'Siyah',
        'price' => 2999.00,
        'discount_price' => 2499.00,
        'stock' => 10,
    ]);

    return compact('admin', 'sellerUser', 'seller', 'customer', 'address', 'rootCategory', 'childCategory', 'brand', 'product', 'variant');
}

it('completes full sanctum rest api flow: login, products, categories, cart, order creation and orders list', function () {
    $data = seedWeek9BaseData();

    // 1. Korumalı uç nokta token olmadan 401 standart hata formatı döner
    $this->getJson('/api/v1/orders')
        ->assertUnauthorized()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    // 2. Yanlış şifre standart 422 hata formatı döner
    $this->postJson('/api/v1/auth/login', [
        'email' => $data['customer']->email,
        'password' => 'yanlis-sifre',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    // 3. Doğru giriş -> Sanctum Bearer token üretir
    $loginResponse = $this->postJson('/api/v1/auth/login', [
        'email' => $data['customer']->email,
        'password' => 'password',
        'device_name' => 'postman-test',
    ]);

    $loginResponse->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.email', $data['customer']->email);

    $token = (string) $loginResponse->json('data.token');
    expect($token)->not->toBeEmpty();

    // 4. Herkese açık katalog ve rate limit başlıkları
    $this->getJson('/api/v1/products?per_page=10')
        ->assertOk()
        ->assertHeader('X-RateLimit-Limit')
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.0.slug', $data['product']->slug);

    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.0.slug', $data['rootCategory']->slug);

    // 5. Token ile sepete ürün ekleme ve sepeti görüntüleme
    $this->withToken($token)
        ->postJson('/api/v1/cart', [
            'variant_id' => $data['variant']->id,
            'quantity' => 2,
        ])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.item_count', 2)
        ->assertJsonPath('data.subtotal', 4998);

    // Stok üstü ekleme standart DOMAIN_ERROR (422) döner
    $this->withToken($token)
        ->postJson('/api/v1/cart', [
            'variant_id' => $data['variant']->id,
            'quantity' => 50,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'DOMAIN_ERROR');

    // 6. Token ile sepetten sipariş oluşturma ve sipariş listesini çekme
    $createOrderResponse = $this->withToken($token)
        ->postJson('/api/v1/orders', [
            'address_id' => $data['address']->id,
            'idempotency_key' => 'api-test-key-1',
        ]);

    $createOrderResponse->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.payment_status', 'paid');

    $orderId = (int) $createOrderResponse->json('data.id');

    $this->withToken($token)
        ->getJson('/api/v1/orders')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.0.id', $orderId);

    // Başka kullanıcı bu siparişin detayına erişemez (403 FORBIDDEN)
    $otherCustomer = User::factory()->create();
    $otherToken = $otherCustomer->createToken('other')->plainTextToken;

    auth()->forgetGuards();

    $this->withToken($otherToken)
        ->getJson("/api/v1/orders/{$orderId}")
        ->assertForbidden()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'FORBIDDEN');

    // Olmayan ürün standart 404 NOT_FOUND döner
    $this->getJson('/api/v1/products/olmayan-urun-xyz')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'NOT_FOUND');

    // 7. Logout token'ı iptal eder
    auth()->forgetGuards();

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJsonPath('success', true);

    expect($data['customer']->tokens()->count())->toBe(0);
});

it('finds products using scout and typo-tolerant fuzzy search on both api and web', function () {
    $data = seedWeek9BaseData();

    // Yazım hatalı sorgu ("kulaklk" -> "kulaklık")
    $apiResponse = $this->getJson('/api/v1/products?q=kulaklk');

    $apiResponse->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.0.id', $data['product']->id);

    expect($apiResponse->json('search.did_you_mean'))->not->toBeNull();

    $this->get('/arama?q=kulaklk')
        ->assertOk()
        ->assertSee($data['product']->name)
        ->assertSee('bunu mu demek istediniz?');
});

it('loads homepage with fewer than 15 queries on a 1,000-product database and invalidates cache on product change', function () {
    $data = seedWeek9BaseData();

    Banner::factory()->create(['is_active' => true, 'sort' => 1]);

    // 1.000 ürün + 1.000 varyant hızlı toplu ekleme (kabul kriteri doğrulaması)
    $now = now()->toDateTimeString();
    $productsBatch = [];
    for ($i = 1; $i <= 1000; $i++) {
        $productsBatch[] = [
            'seller_id' => $data['seller']->id,
            'category_id' => $data['childCategory']->id,
            'brand_id' => $data['brand']->id,
            'name' => "Performans Test Ürünü {$i}",
            'slug' => "performans-test-urunu-{$i}-".Str::lower(Str::random(4)),
            'image_key' => 'kulaklik',
            'description' => '1.000 ürün performans testi açıklaması.',
            'attributes' => null,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    foreach (array_chunk($productsBatch, 250) as $chunk) {
        DB::table('products')->insert($chunk);
    }

    $productIds = DB::table('products')->where('name', 'like', 'Performans Test Ürünü %')->pluck('id')->all();
    $variantsBatch = [];
    foreach ($productIds as $idx => $pid) {
        $variantsBatch[] = [
            'product_id' => $pid,
            'sku' => 'PERF-SKU-'.($idx + 1),
            'color' => 'Siyah',
            'size' => null,
            'image_path' => null,
            'price' => 499.90,
            'discount_price' => 399.90,
            'stock' => 25,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    foreach (array_chunk($variantsBatch, 250) as $chunk) {
        DB::table('product_variants')->insert($chunk);
    }

    expect(Product::query()->active()->count())->toBeGreaterThanOrEqual(1000);

    Cache::flush();

    // Soğuk önbellek (ilk ziyaret) bile < 15 sorgu olmalı
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get('/')->assertOk();
    $coldQueryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($coldQueryCount)->toBeLessThan(15);

    // Sıcak önbellek (ikinci ziyaret) neredeyse 0 sorgu
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get('/')->assertOk();
    $warmQueryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($warmQueryCount)->toBeLessThan(5);

    // Ürün güncellenince CatalogCache sürümü otomatik artar (önbellek temizlenir)
    $versionBefore = CatalogCache::version();
    $data['product']->update(['name' => 'Güncellenmiş ANC Kulaklık']);
    expect(CatalogCache::version())->toBeGreaterThan($versionBefore);
});

it('queues heavy product image processing and asynchronous admin order report generation', function () {
    $data = seedWeek9BaseData();

    // 1. Görsel yükleme -> ProcessProductImageJob kuyruğa atılır
    Queue::fake();

    $action = app(CreateSellerProductAction::class);
    $image = UploadedFile::fake()->image('kulaklik.jpg', 400, 400);

    $created = $action->execute($data['seller'], [
        'category_id' => $data['childCategory']->id,
        'brand_id' => $data['brand']->id,
        'name' => 'Kuyruklu Görselli Ürün',
        'description' => 'Test ürün açıklaması',
        'status' => 'active',
        'sku' => 'IMG-JOB-001',
        'price' => 999.00,
        'stock' => 5,
    ], [$image]);

    Queue::assertPushed(ProcessProductImageJob::class, fn (ProcessProductImageJob $job): bool => $job->productId === $created->id);

    // 2. Admin "Kuyrukta Rapor Üret" isteği -> GenerateOrdersReportJob kuyruğa atılır
    $this->actingAs($data['admin'])
        ->post(route('admin.orders.reports.queue'), ['odeme' => 'paid'])
        ->assertRedirect(route('admin.orders.index', ['odeme' => 'paid']));

    Queue::assertPushed(GenerateOrdersReportJob::class, fn (GenerateOrdersReportJob $job): bool => $job->requestedByUserId === $data['admin']->id);

    // 3. GenerateOrdersReportJob çalıştırıldığında CSV dosyası oluşur ve admine bildirim gider
    Storage::fake('local');
    Notification::fake();

    Order::create([
        'user_id' => $data['customer']->id,
        'order_number' => 'LM-RPT-0001',
        'idempotency_key' => 'rpt-key-1',
        'address' => ['city' => 'İstanbul', 'district' => 'Kadıköy'],
        'subtotal' => 1000.00,
        'discount' => 0.00,
        'shipping' => 0.00,
        'total' => 1000.00,
        'payment_status' => 'paid',
    ]);

    $job = new GenerateOrdersReportJob(
        requestedByUserId: $data['admin']->id,
        paymentStatus: 'paid',
        filename: 'test-rapor.csv',
    );
    $job->handle();

    Storage::disk('local')->assertExists('reports/test-rapor.csv');
    expect(Storage::disk('local')->get('reports/test-rapor.csv'))->toContain('LM-RPT-0001');

    Notification::assertSentTo($data['admin'], OrdersReportReadyNotification::class);

    // Admin raporu indirebilir, müşteri 403 alır
    $this->actingAs($data['admin'])
        ->get(route('admin.orders.reports.download', 'test-rapor.csv'))
        ->assertOk();

    $this->actingAs($data['customer'])
        ->get(route('admin.orders.reports.download', 'test-rapor.csv'))
        ->assertForbidden();
});
