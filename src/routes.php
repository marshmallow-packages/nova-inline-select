<?php

use Illuminate\Http\Resources\MergeValue;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Nova;
use Marshmallow\NovaInlineSelect\NovaInlineSelect;

Route::put('/{resourceName}/{resourceId}', function ($resourceName, $resourceId, NovaRequest $request) {

    $resourceClass = Nova::resourceForKey($resourceName);
    abort_if(is_null($resourceClass), 404);

    $model = $resourceClass::newModel()->findOrFail($resourceId);
    $resource = new $resourceClass($model);
    $resource->authorizeToUpdate($request);

    // Only an attribute that is an inline select field on the resource can
    // be changed. Fields can be wrapped in panels, which are merge values.
    $flatten = function ($fields) use (&$flatten) {
        $flattened = [];
        foreach ($fields as $field) {
            if ($field instanceof MergeValue) {
                $flattened = array_merge($flattened, $flatten($field->data));
            } else {
                $flattened[] = $field;
            }
        }

        return $flattened;
    };

    $fields = [];
    foreach (['fields', 'fieldsForIndex', 'fieldsForDetail'] as $method) {
        if (method_exists($resource, $method)) {
            $fields = array_merge($fields, $flatten($resource->{$method}($request)));
        }
    }

    $attribute = $request->input('attribute');
    $field = collect($fields)->first(function ($field) use ($attribute, $request) {
        return $field instanceof NovaInlineSelect
            && $field->attribute === $attribute
            && $field->authorize($request);
    });

    abort_if(is_null($field), 403);

    $model->{$field->attribute} = Arr::get($request, $field->attribute);
    $model->save();

    return response()->json([
        'saved' => true,
        'data' => $model->fresh()->toArray(),
    ]);
});
