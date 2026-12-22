<?php

namespace TCG\Voyager\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use TCG\Voyager\Actions\DeleteAction;
use TCG\Voyager\Facades\Voyager;
use TCG\Voyager\Models\Category;
use TCG\Voyager\Models\Post;
use TCG\Voyager\Models\User;

/**
 * BREAD screens driven by the generic VoyagerBaseController (users, roles, menus, categories, posts, pages).
 */
class MassDeleteAction extends DeleteAction
{
    public function massAction($ids, $comingFrom)
    {
        Category::whereIn('id', $ids)->delete();

        return redirect($comingFrom ?: route('voyager.categories.index'));
    }
}

class BreadCrudTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Auth::loginUsingId(1);
        Storage::fake('public');
        $this->app['config']->set('voyager.storage.disk', 'public');
    }

    private function breadConfig($slug, array $attributes)
    {
        Voyager::model('DataType')->where('slug', $slug)->update($attributes);
    }

    private function breadDetails($slug, array $details)
    {
        $dataType = Voyager::model('DataType')->where('slug', $slug)->first();
        $dataType->details = $details;
        $dataType->save();
    }

    public function testBrowseListsRecordsAndTheirRelationships()
    {
        $this->visit(route('voyager.users.index'))->see('Admin')->seeStatusCode(200);
        $this->visit(route('voyager.posts.index'))->see('Lorem Ipsum Post');
    }

    public function testBrowseSearchSortAndFilter()
    {
        $this->visit(route('voyager.users.index').'?key=name&filter=contains&s=Adm&order_by=name&sort_order=desc')
            ->see('Admin');
        $this->visit(route('voyager.users.index').'?key=name&filter=equals&s=Nobody')->seeStatusCode(200);
        $this->visit(route('voyager.posts.index').'?order_by=title&sort_order=asc')->seeStatusCode(200);
    }

    public function testBrowseWithServerSidePagination()
    {
        $this->breadConfig('posts', ['server_side' => 1]);

        $this->visit(route('voyager.posts.index').'?key=title&filter=contains&s=Post&order_by=title&sort_order=desc')
            ->seeStatusCode(200);
        $this->visit(route('voyager.users.index').'?showSoftDeleted=1')->seeStatusCode(200);
    }

    public function testReadEditAndCreateScreens()
    {
        $this->visit(route('voyager.users.show', 1))->see('Admin');
        $this->visit(route('voyager.users.edit', 1))->seeStatusCode(200);
        $this->visit(route('voyager.users.create'))->seeStatusCode(200);
        $this->visit(route('voyager.posts.edit', 1))->seeStatusCode(200);
        $this->visit(route('voyager.pages.show', 1))->seeStatusCode(200);
    }

    public function testStoreValidatesAndCreatesARecord()
    {
        $response = $this->call('POST', route('voyager.categories.store'), ['name' => 'News', 'slug' => 'news', 'order' => 1]);
        $this->assertEquals(302, $response->status());
        $this->assertNotNull(Category::where('slug', 'news')->first());

        $json = $this->json('POST', route('voyager.categories.store'), ['name' => 'Json', 'slug' => 'json', 'order' => 2, '_tagging' => 1], ['Accept' => 'application/json']);
        $json->seeStatusCode(200);
    }

    public function testUpdateChangesARecord()
    {
        $post = Post::first();

        $this->call('PUT', route('voyager.posts.update', $post->id), [
            'title' => 'Renamed', 'slug' => $post->slug, 'author_id' => $post->author_id,
            'category_id' => $post->category_id, 'status' => 'PUBLISHED', 'excerpt' => 'e', 'body' => 'b',
        ]);

        $this->assertEquals('Renamed', $post->fresh()->title);
    }

    public function testDestroyDeletesOneOrSeveralRecords()
    {
        $one = Category::create(['name' => 'Tmp1', 'slug' => 'tmp1', 'order' => 1]);
        $two = Category::create(['name' => 'Tmp2', 'slug' => 'tmp2', 'order' => 1]);
        $three = Category::create(['name' => 'Tmp3', 'slug' => 'tmp3', 'order' => 1]);

        $this->call('DELETE', route('voyager.categories.destroy', $one->id));
        $this->assertNull(Category::find($one->id));

        $this->call('DELETE', route('voyager.categories.destroy', 0), ['ids' => $two->id.','.$three->id]);
        $this->assertNull(Category::find($two->id));
        $this->assertNull(Category::find($three->id));
    }

    public function testMassActionRunsTheGivenAction()
    {
        $category = Category::create(['name' => 'Mass', 'slug' => 'mass', 'order' => 1]);

        $this->call('POST', route('voyager.categories.action'), [
            'action' => MassDeleteAction::class, 'ids' => (string) $category->id,
        ]);

        $this->assertNull(Category::find($category->id));
    }

    public function testMassActionRejectsAnUnknownAction()
    {
        $this->disableExceptionHandling();
        $this->expectExceptionMessage("doesn't exist");

        $this->call('POST', route('voyager.categories.action'), ['action' => 'Nope\\Action', 'ids' => '1']);
    }

    public function testRelationReturnsSelectableRecords()
    {
        $response = $this->call('GET', route('voyager.users.relation'), [
            'method' => 'edit', 'id' => 1, 'type' => 'user_belongsto_role_relationship', 'page' => 1,
        ]);

        $this->assertEquals(200, $response->status());
        $results = json_decode($response->getContent(), true);
        $this->assertNotEmpty($results['results']);

        $search = $this->call('GET', route('voyager.users.relation'), [
            'method' => 'edit', 'id' => 1, 'type' => 'user_belongsto_role_relationship', 'page' => 1, 'search' => 'Admin',
        ]);
        $this->assertEquals(200, $search->status());
    }

    public function testOrderScreenRequiresAnOrderColumn()
    {
        $response = $this->call('GET', route('voyager.categories.order'));
        $this->assertEquals(302, $response->status());
        $this->assertEquals('error', session('alert-type'));
    }

    public function testOrderScreenAndOrderUpdate()
    {
        $this->breadDetails('categories', ['order_column' => 'order', 'order_display_column' => 'name', 'order_direction' => 'asc']);
        $a = Category::create(['name' => 'A', 'slug' => 'a', 'order' => 1]);
        $b = Category::create(['name' => 'B', 'slug' => 'b', 'order' => 2]);

        $this->visit(route('voyager.categories.order'))->seeStatusCode(200);

        $this->call('POST', route('voyager.categories.update_order'), [
            'order' => json_encode([['id' => $b->id], ['id' => $a->id]]),
        ]);

        $this->assertEquals(1, $b->fresh()->order);
        $this->assertEquals(2, $a->fresh()->order);
    }

    public function testRemoveMediaDeletesTheFileAndEmptiesTheField()
    {
        Storage::disk('public')->put('posts/old.jpg', 'x');
        $post = Post::first();
        $post->image = 'posts/old.jpg';
        $post->save();

        $response = $this->call('POST', route('voyager.posts.media.remove'), [
            'slug' => 'posts', 'id' => $post->id, 'field' => 'image', 'filename' => 'posts/old.jpg', 'multi' => 'false',
        ]);

        $this->assertTrue(json_decode($response->getContent(), true)['data']['status'] == 200);
        Storage::disk('public')->assertMissing('posts/old.jpg');
        $this->assertNull($post->fresh()->image);
    }

    public function testRemoveMediaFromAMultipleImagesField()
    {
        Storage::disk('public')->put('posts/a.jpg', 'x');
        Storage::disk('public')->put('posts/b.jpg', 'x');
        $row = Voyager::model('DataRow')->where('data_type_id', 5)->where('field', 'image')->first();
        $row->type = 'multiple_images';
        $row->save();
        $post = Post::first();
        $post->image = json_encode(['posts/a.jpg', 'posts/b.jpg']);
        $post->save();

        $this->call('POST', route('voyager.posts.media.remove'), [
            'slug' => 'posts', 'id' => $post->id, 'field' => 'image', 'filename' => 'posts/a.jpg', 'multi' => 'true',
        ]);

        Storage::disk('public')->assertMissing('posts/a.jpg');
        Storage::disk('public')->assertExists('posts/b.jpg');
        $this->assertEquals(['posts/b.jpg'], json_decode($post->fresh()->image, true));
    }

    public function testRemoveMediaRefusesAnUnknownField()
    {
        $post = Post::first();

        $response = $this->call('POST', route('voyager.posts.media.remove'), [
            'slug' => 'posts', 'id' => $post->id, 'field' => 'nope', 'filename' => 'x', 'multi' => 'false',
        ]);

        $this->assertNotEquals(200, json_decode($response->getContent(), true)['data']['status']);
    }

    public function testUploadImageFromTheRichTextEditor()
    {
        $response = $this->call('POST', route('voyager.upload'), [
            'type_slug' => 'posts',
        ], [], ['image' => UploadedFile::fake()->image('inline.png', 50, 50)]);

        $this->assertEquals(200, $response->status());
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function testUploadIsForbiddenWithoutPermission()
    {
        $role = Voyager::model('Role')->create(['name' => 'nobody', 'display_name' => 'Nobody']);
        $user = User::factory()->create(['role_id' => $role->id]);
        Auth::login($user);

        $response = $this->call('POST', route('voyager.upload'), [
            'type_slug' => 'posts',
        ], [], ['image' => UploadedFile::fake()->image('inline.png', 50, 50)]);

        $this->assertContains($response->status(), [302, 403]);
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    public function testUploadRefusesANonImageFile()
    {
        $response = $this->call('POST', route('voyager.upload'), [
            'type_slug' => 'posts',
        ], [], ['image' => UploadedFile::fake()->createWithContent('note.txt', 'hello')]);

        $this->assertCount(0, Storage::disk('public')->allFiles());
    }
}
