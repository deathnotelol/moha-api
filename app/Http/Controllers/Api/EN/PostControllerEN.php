<?php

namespace App\Http\Controllers\Api\EN;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostEN;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PostControllerEN extends Controller
{
    public function index(Request $request)
    {
        $query = PostEN::with('category')->latest();

        // 🔍 Search filter
        if ($request->filled('search')) {
            $query->where('title', 'like', '%' . $request->search . '%');
        }

        // 📂 Category filter
        if ($request->filled('category_id')) {
            $query->where('catid', $request->category_id);
        }

        // paginate (9 per page)
        $posts = $query->paginate(9);

        // 🖼 images + fulltext images handle
        foreach ($posts as $post) {
            $dbImages = $post->images ?? [];

            preg_match_all('/<img[^>]+src="([^">]+)"/i', $post->fulltext, $matches);
            $extraImages = [];
            if (!empty($matches[1])) {
                foreach ($matches[1] as $img) {
                    $extraImages[] = 'storage/uploads/' . ltrim($img, '/');
                }
            }

            $post->all_images = array_merge($dbImages, $extraImages);
        }

        return response()->json($posts);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'introtext' => 'nullable|string',
            'fulltext' => 'nullable|string',
            'catid' => 'nullable|integer|exists:categories,id',
            'images.*' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
            'mm_post_uuid' => 'nullable|string|exists:posts,uuid',  // Myanmar post link
        ]);

        // Handle uploaded images if any
        $imagePaths = [];
        if ($request->hasFile('images')) {
            $datePath = Carbon::now()->format('Y/m/d');
            foreach ($request->file('images') as $file) {
                $path = $file->store("uploads/posts/{$datePath}", 'public');
                $imagePaths[] = 'storage/' . $path;
            }
        }
        $validated['images'] = $imagePaths;

        $validated['state'] = 1;
        $validated['created_by'] = 1;
        $validated['published_at'] = now();
        $validated['uuid'] = (string) Str::uuid();

        $baseSlug = Str::slug(Str::limit($validated['title'] ?? 'post', 50, ''));
        $shortId = substr((string) Str::uuid(), 0, 8);
        $validated['alias'] = "{$baseSlug}-{$shortId}";

        // Insert into English posts table
        $postEN = PostEN::create($validated);

        return response()->json([
            'en_post' => $postEN
        ], 201);
    }

    public function show($uuid)
{
    // English post UUID ဖြင့် English post ရှာ
    $post = PostEN::where('uuid', $uuid)
        ->with('category')
        ->first();

    if (!$post) {
        return response()->json(['message' => 'EN Post not found'], 404);
    }

    // fulltext ထဲက <img> tag များ extract
    $fulltext = $post->fulltext ?? '';
    preg_match_all('/<img[^>]+src="([^">]+)"/i', $fulltext, $matches);

    $extraImages = [];
    if (!empty($matches[1])) {
        foreach ($matches[1] as $img) {
            $extraImages[] = 'storage/uploads/' . ltrim($img, '/');
        }
    }

    // database images + extracted images
    $post->all_images = array_merge($post->images ?? [], $extraImages);

    return response()->json($post);
}

    public function update(Request $request, $mm_uuid)
    {
        // Myanmar post UUID ဖြင့် English post ရှာ
        $postEN = PostEN::where('mm_post_uuid', $mm_uuid)->firstOrFail();

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'introtext' => 'nullable|string',
            'fulltext' => 'nullable|string',
            'catid' => 'nullable|integer|exists:categories,id',
            'images' => 'nullable|array',
            'images.*' => 'nullable|file|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
            'existing_images' => 'nullable|array',
            'existing_images.*' => 'nullable|string',
        ]);

        // အဟောင်းပုံတွေကို စစ်ထုတ်
        $oldImages = $postEN->images ?? [];
        $imagePaths = $request->existing_images ?? [];

        if ($request->hasFile('images')) {
            $datePath = Carbon::now()->format('Y/m/d');
            foreach ($request->file('images') as $file) {
                $path = $file->store("uploads/posts/{$datePath}", 'public');
                $imagePaths[] = 'storage/' . $path;
            }
        }

        // ဖျက်ရမည့် အဟောင်းပုံတွေ
        $toDelete = array_diff($oldImages, $imagePaths);
        foreach ($toDelete as $img) {
            $relativePath = str_replace('storage/', '', $img);
            if (Storage::disk('public')->exists($relativePath)) {
                Storage::disk('public')->delete($relativePath);
            }
        }

        $validated['images'] = $imagePaths;

        // Title ပြောင်းလဲမယ်ဆို alias ပြန် generate
        if (isset($validated['title'])) {
            $baseSlug = Str::slug(Str::limit($validated['title'], 50, ''));
            $shortId = substr((string) Str::uuid(), 0, 8);
            $validated['alias'] = "{$baseSlug}-{$shortId}";
        }

        $postEN->update($validated);

        return response()->json($postEN);
    }

    public function destroy(PostEN $post)
    {
        $post->delete();

        return response()->json(null, 204);
    }
}
