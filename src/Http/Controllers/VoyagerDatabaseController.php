<?php

namespace TCG\Voyager\Http\Controllers;

use TCG\Voyager\Database\Schema\SchemaManager;
use TCG\Voyager\Facades\Voyager;

/**
 * Describes a table for the BREAD builder. The Database Manager (create, edit and drop tables)
 * was removed together with Doctrine DBAL: use Laravel migrations instead.
 */
class VoyagerDatabaseController extends Controller
{
    /**
     * Show table.
     *
     * @param string $table
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($table)
    {
        $this->authorize('browse_database');

        $additional_attributes = [];
        $model_name = Voyager::model('DataType')->where('name', $table)->pluck('model_name')->first();
        if (isset($model_name)) {
            $model = app($model_name);
            if (isset($model->additional_attributes)) {
                foreach ($model->additional_attributes as $attribute) {
                    $additional_attributes[$attribute] = [];
                }
            }
        }

        return response()->json(collect(SchemaManager::describeTable($table))->merge($additional_attributes));
    }
}
