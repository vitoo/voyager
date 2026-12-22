<?php

namespace TCG\Voyager\Tests;

use Illuminate\Support\Facades\Auth;
use TCG\Voyager\Database\Schema\SchemaManager;

/**
 * The BREAD builder reads the columns of a table through voyager.database.show,
 * the only part of the former Database Manager that is kept.
 */
class TableDescriptionTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Auth::loginUsingId(1);
    }

    public function testShowDescribesTheColumnsOfATable()
    {
        $response = $this->call('GET', route('voyager.database.show', 'users'));

        $this->assertEquals(200, $response->status());
        $columns = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('email', $columns);
        $this->assertEquals('email', $columns['email']['field']);
        $this->assertEquals('NO', $columns['email']['null']);
        $this->assertEquals('PRI', $columns['id']['key']);
        $this->assertEquals('auto_increment', $columns['id']['extra']);
    }

    public function testDatabaseManagerRoutesAreGone()
    {
        $this->assertFalse(\Route::has('voyager.database.store'));
        $this->assertFalse(\Route::has('voyager.database.destroy'));
        $this->assertFalse(\Route::has('voyager.database.index'));
    }

    public function testSchemaManagerListsTableNames()
    {
        $this->assertContains('users', SchemaManager::listTableNames());
    }
}
