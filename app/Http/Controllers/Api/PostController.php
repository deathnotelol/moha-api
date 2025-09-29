<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PostController extends Controller
{
    public function index(Request $request)
    {
        $query = Post::with('category')->latest();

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
            'title' => 'required|string|max:255',
            'introtext' => 'nullable|string',
            'fulltext' => 'nullable|string',
            'catid' => 'nullable|integer|exists:categories,id',
            'images.*' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
        ]);

        $imagePaths = [];

        if ($request->hasFile('images')) {
            // ယနေ့ရက်စွဲအရ dynamic path ဖန်တီး
            $datePath = Carbon::now()->format('Y/m/d');  // eg. 2025/09/11
            foreach ($request->file('images') as $file) {
                // public/uploads/posts/2025/09/11 ထဲသို့ သိမ်း
                $path = $file->store("uploads/posts/{$datePath}", 'public');
                $imagePaths[] = 'storage/' . $path;
            }
        }

        $validated['images'] = $imagePaths;
        $validated['state'] = 1;
        $validated['created_by'] = 1;
        $validated['published_at'] = now();

        $title = $validated['title'];

        // Title slug trim  (ဥပမာ: 50 chars)
        $baseSlug = Str::slug(Str::limit($title, 50, ''));

        // Short UUID (8 chars) သုံး
        $shortId = substr((string) Str::uuid(), 0, 8);

        $validated['alias'] = "{$baseSlug}-{$shortId}";

        // $validated['alias'] = Str::slug($validated['title']);
        $post = Post::create($validated);

        return response()->json($post, 201);
    }

    public function show($id)
    {
        $post = Post::with('category')->findOrFail($id);

        preg_match_all('/<img[^>]+src="([^">]+)"/i', $post->fulltext, $matches);
        $extraImages = [];
        if (!empty($matches[1])) {
            foreach ($matches[1] as $img) {
                $extraImages[] = 'storage/uploads/' . ltrim($img, '/');
            }
        }

        $post->all_images = array_merge($post->images ?? [], $extraImages);

        return response()->json($post);
    }

    public function update(Request $request, Post $post)
    {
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

        // အသစ်မထည့်မီ DB ထဲက images ကိုယူထား
        $oldImages = $post->images ?? [];

        // နေရာချထားမည့် array
        $imagePaths = $request->existing_images ?? [];

        // အသစ်တင်ထားတဲ့ ပုံများကို dynamic path နဲ့သိမ်း
        if ($request->hasFile('images')) {
            $datePath = Carbon::now()->format('Y/m/d');
            foreach ($request->file('images') as $file) {
                $path = $file->store("uploads/posts/{$datePath}", 'public');
                $imagePaths[] = 'storage/' . $path;
            }
        }

        // ❗ ဖျက်သင့်တဲ့ အဟောင်းပုံတွေကို စစ်ထုတ်
        $toDelete = array_diff($oldImages, $imagePaths);
        foreach ($toDelete as $img) {
            // 'storage/uploads/...' → 'uploads/...'
            $relativePath = str_replace('storage/', '', $img);
            if (Storage::disk('public')->exists($relativePath)) {
                Storage::disk('public')->delete($relativePath);
            }
        }

        $validated['images'] = $imagePaths;

        // Title ပြောင်းရင် alias generate
        if (isset($validated['title'])) {
            $baseSlug = Str::slug(Str::limit($validated['title'], 50, ''));
            $shortId = substr((string) Str::uuid(), 0, 8);
            $validated['alias'] = "{$baseSlug}-{$shortId}";
        }

        $post->update($validated);

        return response()->json($post);
    }

    public function destroy(Post $post)
    {
        $post->delete();

        return response()->json(null, 204);
    }
}
