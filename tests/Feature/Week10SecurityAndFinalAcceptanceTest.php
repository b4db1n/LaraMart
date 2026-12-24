<?php

use App\Enums\SubOrderStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\User;
use App\Services\AdminAnalyticsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

it('completes the full Week 10 final acceptance journey: register customer, buy from 2 sellers, ship as seller, view admin report', function () {
    Mail::fake();
    Notification::fake();

    $adminRole = Role::firstOrCreate(['name' => 'admin']);
    $sellerRole = Role::firstOrCreate(['name' => 'seller']);
    Role::firstOrCreate(['name' => 'customer']);

    $admin = User::factory()->create(['email' => 'final-admin@laramart.test']);
    $admin->assignRole($adminRole);

    $sellerUserA = User::factory()->create(['email' => 'final-seller-a@laramart.test']);
    $sellerUserA->assignRole($sellerRole);
    $sellerA = Seller::factory()->create([
        'user_id' => $sellerUserA->id,
        'store_name' => 'Final Elektronik',
        'slug' => 'final-elektronik',
        'status' => 'approved',
    ]);

    $sellerUserB = User::factory()->create(['email' => 'final-seller-b@laramart.test']);
    $sellerUserB->assignRole($sellerRole);
    $sellerB = Seller::factory()->create([
        'user_id' => $sellerUserB->id,
        'store_name' => 'Final Moda',
        'slug' => 'final-moda',
        'status' => 'approved',
    ]);

    $catTech = Category::factory()->create(['name' => 'Elektronik', 'slug' => 'final-tech', 'commission_rate' => 8.00]);
    $catModa = Category::factory()->create(['name' => 'Giyim', 'slug' => 'final-moda-cat', 'commission_rate' => 15.00]);
    $brand = Brand::factory()->create(['name' => 'FinalBrand', 'slug' => 'final-brand']);

    $productA = Product::factory()->create([
        'seller_id' => $sellerA->id,
        'category_id' => $catTech->id,
        'brand_id' => $brand->id,
        'name' => 'Final Bluetooth Kulaklık',
        'slug' => 'final-bluetooth-kulaklik',
        'status' => 'active',
    ]);
    $variantA = ProductVariant::factory()->create([
        'product_id' => $productA->id,
        'price' => 1000.00,
        'discount_price' => null,
        'stock' => 5,
    ]);

    $productB = Product::factory()->create([
        'seller_id' => $sellerB->id,
        'category_id' => $catModa->id,
        'brand_id' => $brand->id,
        'name' => 'Final Mevsimlik Ceket',
        'slug' => 'final-mevsimlik-ceket',
        'status' => 'active',
    ]);
    $variantB = ProductVariant::factory()->create([
        'product_id' => $productB->id,
        'price' => 500.00,
        'discount_price' => null,
        'stock' => 4,
    ]);

    // 1. Yeni müşteri kayıt olur
    Volt::test('auth.register')
        ->set('name', 'Final Demo Müşteri')
        ->set('email', 'final-demo@laramart.test')
        ->set('password', 'Password123!')
        ->set('password_confirmation', 'Password123!')
        ->call('register')
        ->assertHasNoErrors();

    /** @var User $customer */
    $customer = User::query()->where('email', 'final-demo@laramart.test')->firstOrFail();
    $customer->markEmailAsVerified();

    // 2. Müşteri adres ekler ve 2 farklı satıcıdan sepete ürün ekler
    $this->actingAs($customer)
        ->post(route('customer.addresses.store'), [
            'title' => 'Ev',
            'city' => 'İstanbul',
            'district' => 'Kadıköy',
            'full_address' => 'Final Demo Cad. No:10',
            'is_default' => true,
        ])
        ->assertRedirect();

    $address = $customer->addresses()->firstOrFail();

    $this->actingAs($customer)->post(route('cart.store'), ['variant_id' => $variantA->id, 'quantity' => 1])->assertRedirect();
    $this->actingAs($customer)->post(route('cart.store'), ['variant_id' => $variantB->id, 'quantity' => 1])->assertRedirect();

    // 3. Müşteri ödeme başlatır ve 3D Secure başarılı dönüşle siparişi tamamlar
    $checkoutStart = $this->actingAs($customer)->post(route('checkout.start'), [
        'address_id' => $address->id,
        'distance_sales_agreement' => '1',
        'idempotency_key' => 'final-acceptance-order-1',
        'card_holder' => $customer->name,
        'card_number' => '5528790000000008',
        'expire_month' => '12',
        'expire_year' => '2030',
        'cvc' => '123',
    ]);
    $checkoutStart->assertRedirect();

    $location = (string) $checkoutStart->headers->get('Location');
    $token = basename((string) parse_url($location, PHP_URL_PATH));

    $this->actingAs($customer)->post(route('checkout.iyzico.callback'), [
        'token' => $token,
        'status' => 'success',
        'mdStatus' => '1',
        'paymentId' => $token,
        'sms_code' => '123456',
        'action' => 'approve',
    ])->assertRedirect();

    /** @var Order $order */
    $order = Order::query()->with('subOrders')->where('user_id', $customer->id)->firstOrFail();
    expect($order->payment_status)->toBe('paid');
    expect($order->subOrders)->toHaveCount(2);
    expect($variantA->fresh()->stock)->toBe(4);
    expect($variantB->fresh()->stock)->toBe(3);

    // 4. Satıcı A alt siparişini Hazırlanıyor -> Kargoya Verildi -> Teslim Edildi yapar
    $subOrderA = $order->subOrders->firstWhere('seller_id', $sellerA->id);
    expect($subOrderA)->not->toBeNull();

    $this->actingAs($sellerUserA)
        ->patch(route('seller.orders.update-status', $subOrderA), ['status' => SubOrderStatus::Preparing->value])
        ->assertRedirect();

    $this->actingAs($sellerUserA)
        ->patch(route('seller.orders.update-status', $subOrderA), [
            'status' => SubOrderStatus::Shipped->value,
            'cargo_company' => 'Yurtiçi Kargo',
            'tracking_number' => 'YKFINAL998877',
        ])
        ->assertRedirect();

    $this->actingAs($sellerUserA)
        ->patch(route('seller.orders.update-status', $subOrderA), ['status' => SubOrderStatus::Delivered->value])
        ->assertRedirect();

    expect($subOrderA->fresh()->status)->toBe(SubOrderStatus::Delivered);

    // 5. Admin raporu görür ve toplam ödenmiş ciro DB ile birebir eşleşir
    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('1.500,00 TL');

    $analytics = app(AdminAnalyticsService::class)->summary();
    expect($analytics['total_revenue'])->toBe(1500.0);
    expect($analytics['total_commission'])->toBe(155.0); // 1000*8% (80) + 500*15% (75)
});

it('enforces security headers, XSS escaping, SQL injection safety, mass assignment protection, file upload validation and login rate limiting', function () {
    $sellerRole = Role::firstOrCreate(['name' => 'seller']);
    $sellerUser = User::factory()->create(['email' => 'sec-seller@laramart.test']);
    $sellerUser->assignRole($sellerRole);

    $seller = Seller::factory()->create([
        'user_id' => $sellerUser->id,
        'store_name' => 'Güvenli Mağaza',
        'slug' => 'guvenli-magaza',
        'status' => 'approved',
    ]);

    $category = Category::factory()->create(['name' => 'Elektronik', 'slug' => 'sec-elektronik']);
    $brand = Brand::factory()->create(['name' => 'SecBrand', 'slug' => 'sec-brand']);

    // 1. Güvenlik HTTP başlıkları
    $this->get('/')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

    // 2. XSS kaçışı: Blade {{ }} zararlı <script> etiketini ham çalıştırmaz
    $xssProduct = Product::factory()->create([
        'seller_id' => $seller->id,
        'category_id' => $category->id,
        'brand_id' => $brand->id,
        'name' => '<script>alert("xss")</script> Güvenli Ürün',
        'slug' => 'xss-test-urun',
        'status' => 'active',
    ]);
    ProductVariant::factory()->create(['product_id' => $xssProduct->id, 'price' => 250.00, 'stock' => 5]);

    $productPage = $this->get(route('products.show', $xssProduct));
    $productPage->assertOk();
    expect($productPage->getContent())->not->toContain('<script>alert("xss")</script>');
    expect($productPage->getContent())->toContain('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;');

    // 3. SQL Injection koruması: zararlı sorgu güvenli şekilde işlenir
    $this->get("/arama?q=' OR 1=1 --")
        ->assertOk();

    // 4. Mass Assignment koruması: $fillable dışındaki hassas sütunlar yok sayılır
    $user = new User;
    $user->fill([
        'name' => 'Test',
        'email' => 'mass@laramart.test',
        'email_verified_at' => now(),
        'remember_token' => 'forged-token',
    ]);
    expect($user->email_verified_at)->toBeNull();
    expect($user->remember_token)->toBeNull();

    // 5. Dosya yükleme tür/boyut doğrulaması: .php dosyası ve >2MB görsel reddedilir
    $fakePhpFile = UploadedFile::fake()->create('exploit.php', 10, 'application/x-httpd-php');
    $oversizedImage = UploadedFile::fake()->image('huge.jpg', 500, 500)->size(3072);

    $this->actingAs($sellerUser)
        ->post(route('seller.products.store'), [
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Zararlı Dosya Test',
            'status' => 'active',
            'sku' => 'SEC-SKU-1',
            'price' => 100,
            'stock' => 5,
            'images' => [$fakePhpFile],
        ])
        ->assertSessionHasErrors('images.0');

    $this->actingAs($sellerUser)
        ->post(route('seller.products.store'), [
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Büyük Dosya Test',
            'status' => 'active',
            'sku' => 'SEC-SKU-2',
            'price' => 100,
            'stock' => 5,
            'images' => [$oversizedImage],
        ])
        ->assertSessionHasErrors('images.0');

    // 6. Login Rate Limit (API login 10 istek/dk sonrası 429 RATE_LIMITED döner)
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'rate-limit@laramart.test',
            'password' => 'yanlis',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => 'rate-limit@laramart.test',
        'password' => 'yanlis',
    ])
        ->assertTooManyRequests()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'RATE_LIMITED');
});
