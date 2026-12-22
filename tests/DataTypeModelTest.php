<?php

namespace TCG\Voyager\Tests;

use TCG\Voyager\Facades\Voyager;

class DataTypeModelTest extends TestCase
{
    private function dataType($slug)
    {
        return Voyager::model('DataType')->where('slug', $slug)->first();
    }

    public function testFieldsListsTheColumnsOfTheTable()
    {
        $fields = $this->dataType('categories')->fields();

        $this->assertContains('name', $fields);
        $this->assertContains('slug', $fields);
        $this->assertContains('order', $fields);
    }

    public function testFieldOptionsDescribesTheOrderedBreadFields()
    {
        $options = $this->dataType('categories')->fieldOptions();

        $this->assertArrayHasKey('name', $options->toArray());
        $this->assertEquals('YES', $options['parent_id']['null']);
    }

    public function testDetailsAreStoredAsJsonAndDecodedAsAnObject()
    {
        $dataType = $this->dataType('posts');
        $dataType->details = ['order_column' => 'created_at', 'order_display_column' => 'title', 'order_direction' => 'desc', 'scope' => 'published'];
        $dataType->save();

        $fresh = $this->dataType('posts');
        $this->assertEquals('created_at', $fresh->order_column);
        $this->assertEquals('title', $fresh->order_display_column);
        $this->assertEquals('desc', $fresh->order_direction);
        $this->assertEquals('published', $fresh->scope);
    }

    public function testOrderDirectionDefaultsToDescending()
    {
        $this->assertEquals('desc', $this->dataType('pages')->order_direction);
    }

    public function testRowsAreGroupedByTheScreenWhereTheyAreVisible()
    {
        $dataType = $this->dataType('posts');

        $this->assertNotEmpty($dataType->browseRows);
        $this->assertNotEmpty($dataType->readRows);
        $this->assertNotEmpty($dataType->editRows);
        $this->assertNotEmpty($dataType->addRows);
        $this->assertNotNull($dataType->lastRow());
    }

    public function testGetRelationshipsPushesTheRelationshipFieldsAndMergesTheirDetails()
    {
        $fields = ['title'];
        $requestData = [
            'relationships' => ['post_belongsto_category_relationship', 'post_hasmany_comment_relationship'],
            'relationship_column_belongs_to_post_belongsto_category_relationship' => 'category_id',
            'relationship_type_post_belongsto_category_relationship' => 'belongsTo',
            'relationship_model_post_belongsto_category_relationship' => 'App\\Category',
            'relationship_table_post_belongsto_category_relationship' => 'categories',
            'relationship_key_post_belongsto_category_relationship' => 'id',
            'relationship_label_post_belongsto_category_relationship' => 'name',
            'relationship_pivot_table_post_belongsto_category_relationship' => 'categories',
            'field_details_post_belongsto_category_relationship' => '{"extra":"kept"}',
            'relationship_column_belongs_to_post_hasmany_comment_relationship' => 'ignored',
            'relationship_column_post_hasmany_comment_relationship' => 'post_id',
            'relationship_type_post_hasmany_comment_relationship' => 'hasMany',
            'relationship_model_post_hasmany_comment_relationship' => 'App\\Comment',
            'relationship_table_post_hasmany_comment_relationship' => 'comments',
            'relationship_key_post_hasmany_comment_relationship' => 'id',
            'relationship_label_post_hasmany_comment_relationship' => 'body',
            'relationship_pivot_table_post_hasmany_comment_relationship' => 'comments',
            'relationship_taggable_post_hasmany_comment_relationship' => '1',
            'field_details_post_hasmany_comment_relationship' => '{}',
        ];

        $result = $this->dataType('posts')->getRelationships($requestData, $fields);

        $this->assertEquals(['title', 'post_belongsto_category_relationship', 'post_hasmany_comment_relationship'], $fields);
        $belongsTo = json_decode($result['field_details_post_belongsto_category_relationship'], true);
        $this->assertEquals('kept', $belongsTo['extra']);
        $this->assertEquals('category_id', $belongsTo['column']);
        $this->assertEquals('0', $belongsTo['pivot']);
        $hasMany = json_decode($result['field_details_post_hasmany_comment_relationship'], true);
        $this->assertEquals('post_id', $hasMany['column']);
        $this->assertEquals('1', $hasMany['taggable']);
    }

    public function testGetRelationshipsWithoutRelationshipsReturnsTheRequestUntouched()
    {
        $fields = [];
        $requestData = ['title' => 'x'];

        $this->assertSame($requestData, $this->dataType('posts')->getRelationships($requestData, $fields));
        $this->assertSame([], $fields);
    }
}
