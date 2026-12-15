<?php

namespace Tests\Unit;

use App\Support\Storage\LocalPublicImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicImageStoreTest extends TestCase
{
    public function test_local_store_put_exists_url_and_delete(): void
    {
        Storage::fake('public');
        $store = new LocalPublicImageStore;

        $tmpFile = UploadedFile::fake()->image('logo.png', 100, 100);
        $stored = $store->put($tmpFile->getRealPath(), 'image/png', 'abc.png', 'restaurants/5');

        $this->assertSame('restaurants/5/abc.png', $stored);
        $this->assertTrue($store->exists($stored));
        $this->assertStringEndsWith('/storage/restaurants/5/abc.png', (string) $store->url($stored));
        $this->assertTrue($store->delete($stored));
        $this->assertFalse($store->exists($stored));
    }
}
