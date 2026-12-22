<?php

namespace TCG\Voyager\Tests;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use TCG\Voyager\Facades\Voyager;
use TCG\Voyager\Http\Controllers\ContentTypes\Image;
use TCG\Voyager\Http\Controllers\ContentTypes\MultipleImage;

class ContentTypesTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->app['config']->set('voyager.storage.disk', 'public');
    }

    private function row($field = 'image')
    {
        return Voyager::model('DataRow')->where('field', $field)->first();
    }

    private function image($options, array $files = null)
    {
        $files = $files ?? ['image' => UploadedFile::fake()->image('photo.png', 200, 100)];
        $request = Request::create('/', 'POST', [], [], $files);

        return (new Image($request, 'posts', $this->row(), (object) $options))->handle();
    }

    public function testImageIsStoredWithAGeneratedName()
    {
        $path = $this->image([]);

        $this->assertStringStartsWith('posts/', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function testImageKeepsItsOriginalNameAndAvoidsCollisions()
    {
        $first = $this->image(['preserveFileUploadName' => true]);
        $second = $this->image(['preserveFileUploadName' => true]);

        $this->assertStringEndsWith('photo.png', $first);
        $this->assertStringEndsWith('photo1.png', $second);
    }

    public function testImageIsResizedWithQualityAndUpsizeOptions()
    {
        $path = $this->image(['resize' => (object) ['width' => '50', 'height' => null], 'quality' => '60', 'upsize' => false]);

        $size = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertEquals(50, $size[0]);
        $this->assertEquals(25, $size[1]);
    }

    public function testImageThumbnailsByScaleAndByCrop()
    {
        $path = $this->image(['thumbnails' => [
            (object) ['name' => 'half', 'scale' => '50%'],
            (object) ['name' => 'square', 'crop' => (object) ['width' => '40', 'height' => '40']],
            (object) ['name' => 'ignored'],
        ]]);

        $base = substr($path, 0, -4);
        $half = getimagesizefromstring(Storage::disk('public')->get($base.'-half.png'));
        $this->assertEquals(100, $half[0]);
        $square = getimagesizefromstring(Storage::disk('public')->get($base.'-square.png'));
        $this->assertEquals([40, 40], [$square[0], $square[1]]);
    }

    public function testImageWithoutUploadReturnsNothing()
    {
        $this->assertNull($this->image([], []));
    }

    public function testImageRefusesNonImageFiles()
    {
        $this->expectException(\Intervention\Image\Exception\NotReadableException::class);

        $this->image([], ['image' => UploadedFile::fake()->createWithContent('a.txt', 'x')]);
    }

    public function testMultipleImagesAreStoredAsAJsonList()
    {
        $request = Request::create('/', 'POST', [], [], ['image' => [
            UploadedFile::fake()->image('a.png', 100, 100),
            UploadedFile::fake()->image('b.png', 100, 100),
        ]]);

        $result = (new MultipleImage($request, 'posts', $this->row(), (object) [
            'resize' => (object) ['width' => '30', 'height' => '30'],
            'quality' => '70',
            'upsize' => false,
            'thumbnails' => [(object) ['name' => 'tiny', 'scale' => '50%']],
        ]))->handle();

        $paths = json_decode($result, true);
        $this->assertCount(2, $paths);
        foreach ($paths as $path) {
            Storage::disk('public')->assertExists($path);
            Storage::disk('public')->assertExists(substr($path, 0, -4).'-tiny.png');
        }
    }

    public function testMultipleImagesWithoutUploadReturnNothing()
    {
        $request = Request::create('/', 'POST');

        $this->assertNull((new MultipleImage($request, 'posts', $this->row(), (object) []))->handle());
    }
}
