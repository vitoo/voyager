<?php

namespace TCG\Voyager\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class MediaManagerTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Auth::loginUsingId(1);
        Storage::fake('public');
        $this->app['config']->set('voyager.storage.disk', 'public');
        $this->app['config']->set('voyager.media.allowed_mimetypes', '*');
    }

    private function post_json($route, array $data)
    {
        return $this->json('POST', route($route), $data)->response;
    }

    private function names(array $files)
    {
        return array_column($files, 'name');
    }

    public function testIndexRendersTheMediaManager()
    {
        $this->visit(route('voyager.media.index'))->seeStatusCode(200);
    }

    public function testFilesListsFoldersAndFiles()
    {
        Storage::disk('public')->put('docs/readme.txt', 'hello');
        Storage::disk('public')->put('root.txt', 'root');

        $root = json_decode($this->post_json('voyager.media.files', ['folder' => '/'])->getContent(), true);
        $this->assertContains('docs', $this->names($root));
        $this->assertContains('root.txt', $this->names($root));

        $docs = json_decode($this->post_json('voyager.media.files', ['folder' => '/docs'])->getContent(), true);
        $this->assertEquals(['readme.txt'], $this->names($docs));
        $this->assertEquals(5, $docs[0]['size']);
    }

    public function testFilesGroupsThumbnailsWithTheirImage()
    {
        Storage::disk('public')->put('pics/photo.png', 'x');
        Storage::disk('public')->put('pics/photo-small.png', 'x');

        $files = json_decode($this->post_json('voyager.media.files', [
            'folder' => '/pics',
            'details' => ['thumbnails' => [['name' => 'small']]],
        ])->getContent(), true);

        $this->assertEquals(['photo.png'], $this->names($files));
        $this->assertCount(1, $files[0]['thumbnails']);
    }

    public function testNewFolderCreatesAFolderOnce()
    {
        $first = json_decode($this->post_json('voyager.media.new_folder', ['new_folder' => 'archive'])->getContent(), true);
        $this->assertTrue($first['success']);
        Storage::disk('public')->assertExists('archive');

        $second = json_decode($this->post_json('voyager.media.new_folder', ['new_folder' => 'archive'])->getContent(), true);
        $this->assertFalse($second['success']);
        $this->assertNotEmpty($second['error']);
    }

    public function testRenameKeepsTheExtensionAndRefusesExistingNames()
    {
        Storage::disk('public')->put('a.txt', 'a');
        Storage::disk('public')->put('b.txt', 'b');

        $ok = json_decode($this->post_json('voyager.media.rename', [
            'folder_location' => [], 'filename' => 'a.txt', 'new_filename' => 'c.txt',
        ])->getContent(), true);
        $this->assertTrue($ok['success']);
        Storage::disk('public')->assertExists('c.txt');
        Storage::disk('public')->assertMissing('a.txt');

        $ext = json_decode($this->post_json('voyager.media.rename', [
            'folder_location' => [], 'filename' => 'c.txt', 'new_filename' => 'c.md',
        ])->getContent(), true);
        $this->assertFalse($ext['success']);

        $exists = json_decode($this->post_json('voyager.media.rename', [
            'folder_location' => [], 'filename' => 'c.txt', 'new_filename' => 'b.txt',
        ])->getContent(), true);
        $this->assertFalse($exists['success']);
    }

    public function testMoveAFileToAnotherFolder()
    {
        Storage::disk('public')->put('from/a.txt', 'a');
        Storage::disk('public')->makeDirectory('to');

        $result = json_decode($this->post_json('voyager.media.move', [
            'path' => 'from', 'destination' => 'to', 'files' => [['name' => 'a.txt']],
        ])->getContent(), true);

        $this->assertTrue($result['success']);
        Storage::disk('public')->assertExists('to/a.txt');
        Storage::disk('public')->assertMissing('from/a.txt');
    }

    public function testMoveToParentFolder()
    {
        Storage::disk('public')->put('parent/child/a.txt', 'a');

        $result = json_decode($this->post_json('voyager.media.move', [
            'path' => 'parent/child', 'destination' => 'parent/child/../', 'files' => [['name' => 'a.txt']],
        ])->getContent(), true);

        $this->assertTrue($result['success']);
        Storage::disk('public')->assertExists('parent/a.txt');
    }

    public function testDeleteRemovesFilesAndFolders()
    {
        Storage::disk('public')->put('trash/a.txt', 'a');
        Storage::disk('public')->put('trash/sub/b.txt', 'b');

        $result = json_decode($this->post_json('voyager.media.delete', [
            'path' => 'trash', 'files' => [['name' => 'a.txt', 'type' => 'file'], ['name' => 'sub', 'type' => 'folder']],
        ])->getContent(), true);

        $this->assertTrue($result['success']);
        Storage::disk('public')->assertMissing('trash/a.txt');
        Storage::disk('public')->assertMissing('trash/sub');
    }

    public function testUploadRefusesMimeTypesOutsideTheAllowedList()
    {
        $this->app['config']->set('voyager.media.allowed_mimetypes', ['image/png']);

        $result = $this->json('POST', route('voyager.media.upload'), [
            'file' => UploadedFile::fake()->createWithContent('note.txt', 'hello'),
            'upload_path' => '/',
        ])->response->getContent();

        $this->assertFalse(json_decode($result, true)['success']);
    }

    public function testUploadAvoidsOverwritingAnExistingFile()
    {
        Storage::disk('public')->put('note.txt', 'old');

        $this->json('POST', route('voyager.media.upload'), [
            'file' => UploadedFile::fake()->createWithContent('note.txt', 'new'),
            'upload_path' => '/',
        ]);

        $this->assertCount(2, Storage::disk('public')->allFiles());
    }

    public function testUploadWithCustomFileNamePlaceholders()
    {
        $result = json_decode($this->json('POST', route('voyager.media.upload'), [
            'file' => UploadedFile::fake()->createWithContent('note.txt', 'hello'),
            'upload_path' => '/',
            'filename' => 'user-{uid}-{date:Y}-{random:6}',
        ])->response->getContent(), true);

        $this->assertTrue($result['success']);
        $this->assertMatchesRegularExpression('/^user-1-\d{4}-[A-Za-z0-9]{6}\.txt$/', $result['path']);
    }

    public function testUploadImageGeneratesThumbnailsAndWatermark()
    {
        Storage::disk('public')->put('mark.png', UploadedFile::fake()->image('mark.png', 10, 10)->getContent());

        $details = json_encode([
            'quality' => 80,
            'thumbnails' => [
                ['type' => 'fit', 'name' => 'fit', 'width' => 20, 'height' => 20, 'watermark' => true],
                ['type' => 'crop', 'name' => 'crop', 'width' => 20, 'height' => 20],
                ['type' => 'resize', 'name' => 'resize', 'width' => 30],
            ],
            'watermark' => ['source' => 'mark.png', 'position' => 'center', 'size' => 20],
        ]);

        $result = json_decode($this->json('POST', route('voyager.media.upload'), [
            'file' => UploadedFile::fake()->image('photo.png', 100, 80),
            'upload_path' => 'gallery/',
            'details' => $details,
        ])->response->getContent(), true);

        $this->assertTrue($result['success'], $result['message']);
        Storage::disk('public')->assertExists('gallery/photo.png');
        foreach (['fit', 'crop', 'resize'] as $name) {
            Storage::disk('public')->assertExists("gallery/photo-{$name}.png");
        }
    }

    public function testUploadKeepsAnimatedGifUntouched()
    {
        $result = json_decode($this->json('POST', route('voyager.media.upload'), [
            'file' => UploadedFile::fake()->image('anim.gif', 10, 10),
            'upload_path' => '/',
        ])->response->getContent(), true);

        $this->assertTrue($result['success'], $result['message']);
        Storage::disk('public')->assertExists('anim.gif');
    }

    public function testCropOverridesOrCreatesAnImage()
    {
        Storage::disk('public')->put('crop/photo.png', UploadedFile::fake()->image('photo.png', 100, 100)->getContent());

        $override = json_decode($this->post_json('voyager.media.crop', [
            'upload_path' => 'crop', 'originImageName' => 'photo.png', 'createMode' => 'false',
            'x' => 0, 'y' => 0, 'width' => 50, 'height' => 50,
        ])->getContent(), true);
        $this->assertTrue($override['success'], $override['message']);

        $create = json_decode($this->post_json('voyager.media.crop', [
            'upload_path' => 'crop', 'originImageName' => 'photo.png', 'createMode' => 'true',
            'x' => 0, 'y' => 0, 'width' => 20, 'height' => 20,
        ])->getContent(), true);
        $this->assertTrue($create['success'], $create['message']);
        $this->assertCount(2, Storage::disk('public')->files('crop'));
    }

    public function testCropReportsAMissingImage()
    {
        $result = json_decode($this->post_json('voyager.media.crop', [
            'upload_path' => 'crop', 'originImageName' => 'missing.png', 'createMode' => 'false',
            'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10,
        ])->getContent(), true);

        $this->assertFalse($result['success']);
    }
}
