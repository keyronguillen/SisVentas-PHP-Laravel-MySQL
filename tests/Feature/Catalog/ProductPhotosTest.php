<?php

namespace Tests\Feature\Catalog;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPhoto;
use App\Models\User;
use App\Support\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ProductPhotosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function page(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => Role::Warehouse]))->test('pages::products.index');
    }

    private function productWithPhoto(string $color = 'red'): Product
    {
        $product = Product::factory()->create();
        ProductPhoto::create(['product_id' => $product->id, 'hash' => str_pad($color, 16, '0'), 'data' => $color]);

        return $product;
    }

    /**
     * Imagen con ruido, que casi no se comprime.
     */
    private function noise(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);

        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                imagesetpixel($image, $x, $y, random_int(0, 0xFFFFFF));
            }
        }

        ob_start();
        imagejpeg($image, null, 95);

        return (string) ob_get_clean();
    }

    public function test_a_new_product_can_have_a_photo_that_every_role_sees(): void
    {
        $this->page()
            ->call('create')
            ->set('category_id', (string) Category::factory()->create()->id)
            ->set('code', 'CAF-1')->set('name', 'Café')->set('price', '5')
            ->set('photo', UploadedFile::fake()->image('cafe.jpg', 1200, 800))
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('photo', null)
            ->assertSeeHtml('/foto?v=');

        $photo = Product::sole()->photo;
        $this->assertNotNull($photo);

        foreach (Role::cases() as $role) {
            $response = $this->actingAs(User::factory()->create(['role' => $role]))->get($photo->url())->assertOk()->assertHeader('Content-Type', 'image/webp');
        }

        $size = getimagesizefromstring($response->getContent());
        $this->assertSame([600, 400, IMAGETYPE_WEBP], array_slice((array) $size, 0, 3));
        $this->assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_photo_over_64_kb_is_stored_whole(): void
    {
        $product = Product::factory()->create();
        $file = UploadedFile::fake()->createWithContent('ruido.jpg', $this->noise(600, 600));

        $this->page()->call('edit', $product->id)->set('photo', $file)->call('save')->assertHasNoErrors();

        $data = ProductPhoto::sole()->data;
        $this->assertGreaterThan(65535, strlen($data));
        $this->assertSame(substr(hash('sha256', $data), 0, 16), $product->photo?->hash);
        $this->assertNotFalse(imagecreatefromstring($data));
    }

    public function test_a_photo_is_replaced_kept_or_removed(): void
    {
        $product = $this->productWithPhoto();
        $old = $product->photo?->url();

        $this->page()->call('edit', $product->id)->assertSet('currentPhoto', $old)->set('price', '9')->call('save')->assertHasNoErrors();
        $this->assertSame($old, $product->refresh()->photo?->url());

        $this->page()->call('edit', $product->id)->set('photo', UploadedFile::fake()->image('nueva.png', 50, 50))->call('save')->assertHasNoErrors();
        $this->assertNotSame($old, $product->refresh()->photo?->url());

        $this->page()->call('edit', $product->id)->set('removePhoto', true)->call('save')->assertHasNoErrors();
        $this->assertSame(0, ProductPhoto::count());
    }

    public function test_opening_another_product_forgets_an_unsaved_photo(): void
    {
        $product = $this->productWithPhoto();

        $this->page()
            ->call('create')->set('photo', UploadedFile::fake()->image('otra.jpg'))->set('removePhoto', true)
            ->call('edit', $product->id)
            ->assertSet('photo', null)->assertSet('removePhoto', false);
    }

    public function test_files_that_are_not_photos_are_rejected(): void
    {
        $product = $this->productWithPhoto();
        $truncated = substr($this->noise(50, 50), 0, 200);
        $files = [
            UploadedFile::fake()->createWithContent('foto.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('foto.jpg', $truncated),
            UploadedFile::fake()->image('enorme.jpg', 2001, 10),
        ];

        foreach ($files as $file) {
            $this->page()->call('edit', $product->id)->set('photo', $file)->set('price', '77')->call('save')->assertHasErrors('photo');
        }

        $this->assertSame('red', ProductPhoto::sole()->data);
        $this->assertNotSame('77.00', $product->refresh()->price);
    }

    public function test_only_the_image_itself_is_kept(): void
    {
        // Comentario JPEG, donde los móviles podrían guardar datos.
        $jpeg = $this->noise(20, 20);
        $jpeg = substr($jpeg, 0, 2)."\xFF\xFE\x00\x12ubicacion secreta".substr($jpeg, 2);

        $webp = Photo::toWebp($jpeg);
        $this->assertNotNull($webp);
        $this->assertStringNotContainsString('secreta', $webp);
    }

    public function test_guests_and_missing_photos(): void
    {
        $url = $this->productWithPhoto()->photo?->url();
        $this->get((string) $url)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('products.photo', Product::factory()->create()->id))->assertNotFound();
    }

    public function test_lists_never_load_the_images(): void
    {
        $product = $this->productWithPhoto();
        DB::enableQueryLog();

        $this->page()->assertSeeHtml('/foto?v=');
        Livewire::actingAs(User::factory()->create())->test('pages::sales.create')
            ->set('productSearch', $product->code)->assertSeeHtml('/foto?v=')
            ->call('addProduct', $product->id)->assertSeeHtml('/foto?v=');

        $queries = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'product_photos'));
        $this->assertNotEmpty($queries);

        foreach ($queries as $query) {
            $this->assertStringNotContainsString('*', $query);
            $this->assertStringNotContainsString('data', $query);
        }
    }
}
