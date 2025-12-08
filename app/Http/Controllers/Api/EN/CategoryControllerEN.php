<?php

namespace App\Http\Controllers\Api\EN;

use App\Http\Controllers\Controller;
use App\Models\CategoryEN;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryControllerEN extends Controller
{
    public function index()
    {
        return response()->json(CategoryEN::all());
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'=>'required|string|max:255',
        ]);

        $data = $request->all();

        if(empty($data['alias'])){
            $data['alias']=Str::slug($data['title']);
        }

        $category = CategoryEN::create($data);
        return response()->json($category,201);
    }

    public function show(CategoryEN $category)
    {
        return response()->json($category);
    }

    public function update(Request $request, CategoryEN $category)
    {
        $request->validate([
            'title'=>'required|string|max:255',
        ]);

        $category->update($request->all());
        return response()->json($category);
    }

    public function destroy(CategoryEN $category)
    {
        $category->delete();
        return response()->json(null,204);
    }
}
