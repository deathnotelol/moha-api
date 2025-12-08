<?php


namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostEN;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PostController extends Controller
{
    public function index(Request $request)
    {
        $query = Post::with('category')->latest();

        if ($request->filled('search')) {
            $query->where('title', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('category_id')) {
            $query->where('catid', $request->category_id);
        }

        $posts = $query->paginate(9);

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

    public function show($uuid)
    {
        // Get Myanmar post
        $mm = Post::with('category')
            ->where('uuid', $uuid)
            ->first();

        if (!$mm) {
            return response()->json(['message' => 'Post not found'], 404);
        }

        // Get English post
        $en = PostEN::with('category')
            ->where('mm_post_uuid', $uuid)
            ->first();

        // Safe fulltext extraction
        $mmFulltext = $mm->fulltext ?? '';
        $enFulltext = $en->fulltext ?? '';

        // Extract MM images
        preg_match_all('/<img[^>]+src="([^">]+)"/i', $mmFulltext, $matchesMm);

        $extraImagesMm = [];
        if (!empty($matchesMm[1])) {
            foreach ($matchesMm[1] as $img) {
                // Skip external images
                if (str_starts_with($img, 'http')) {
                    $extraImagesMm[] = $img;
                } else {
                    $extraImagesMm[] = 'storage/uploads/' . ltrim($img, '/');
                }
            }
        }

        $mm->all_images = array_merge($mm->images ?? [], $extraImagesMm);

        // Extract EN images
        if ($en) {
            preg_match_all('/<img[^>]+src="([^">]+)"/i', $enFulltext, $matchesEn);

            $extraImagesEn = [];
            if (!empty($matchesEn[1])) {
                foreach ($matchesEn[1] as $img) {
                    if (str_starts_with($img, 'http')) {
                        $extraImagesEn[] = $img;
                    } else {
                        $extraImagesEn[] = 'storage/uploads/' . ltrim($img, '/');
                    }
                }
            }

            $en->all_images = array_merge($en->images ?? [], $extraImagesEn);
        }

        return response()->json([
            'mm' => $mm,
            'en' => $en,
        ]);
    }

    public function store(Request $request)
    {
        try {
            // -------------------------
            // 0) Validate Input
            // -------------------------
            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'introtext' => 'nullable|string',
                'fulltext' => 'nullable|string',
                // EN fields are optional
                'title_en' => 'nullable|string|max:255',
                'introtext_en' => 'nullable|string',
                'fulltext_en' => 'nullable|string',
                'catid' => 'nullable|integer|exists:categories,id',
                'images.*' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
            ]);

            // -------------------------
            // 1) Upload Images
            // -------------------------
            $imagePaths = [];

            if ($request->hasFile('images')) {
                $datePath = Carbon::now()->format('Y/m/d');

                foreach ($request->file('images') as $file) {
                    $path = $file->store("uploads/posts/{$datePath}", 'public');
                    $imagePaths[] = 'storage/' . $path;
                }
            }

            // -------------------------
            // 2) Slugs
            // -------------------------
            $titleMM = $request->title;
            $slugMM = Str::slug(Str::limit($titleMM, 50, ''), '-') . '-' . substr((string) Str::uuid(), 0, 8);

            // EN slug if EN title exists
            $titleEN = $request->title_en;
            $slugEN = $titleEN
                ? Str::slug(Str::limit($titleEN, 50, ''), '-') . '-' . substr((string) Str::uuid(), 0, 8)
                : null;

            // -------------------------
            // 3) DB Transactions
            // -------------------------
            DB::connection('mysql')->beginTransaction();
            DB::connection('mysql_en')->beginTransaction();

            // -------------------------
            // 4) Create Myanmar Post
            // -------------------------
            $mmUUID = (string) Str::uuid();

            $postMM = Post::create([
                'uuid' => $mmUUID,
                'title' => $titleMM,
                'introtext' => $request->introtext,
                'fulltext' => $request->fulltext,
                'catid' => $request->catid,
                'images' => $imagePaths,
                'state' => 1,
                'created_by' => 1,
                'published_at' => now(),
                'alias' => $slugMM
            ]);

            // -------------------------
            // 5) Create EN Post (ONLY IF EN FIELDS EXIST)
            // -------------------------
            $postEN = null;

            $hasEN =
                filled($request->title_en) ||
                filled($request->introtext_en) ||
                filled($request->fulltext_en);

            if ($hasEN) {
                $postEN = PostEN::on('mysql_en')->create([
                    'uuid' => (string) Str::uuid(),
                    'mm_post_uuid' => $mmUUID,  // link to MM post
                    'title' => $request->title_en ?? $titleMM,
                    'introtext' => $request->introtext_en,
                    'fulltext' => $request->fulltext_en,
                    'catid' => $request->catid,
                    'images' => $imagePaths,
                    'state' => 1,
                    'created_by' => 1,
                    'published_at' => now(),
                    'alias' => $slugEN
                ]);
            }

            // -------------------------
            // 6) Commit DB
            // -------------------------
            DB::connection('mysql')->commit();
            DB::connection('mysql_en')->commit();

            return response()->json([
                'success' => true,
                'message' => $hasEN
                    ? 'Myanmar + English post created'
                    : 'Myanmar post created (EN skipped)',
                'mm_uuid' => $postMM->uuid,
                'en_uuid' => $postEN->uuid ?? null,
            ], 201);
        } catch (\Exception $e) {
            DB::connection('mysql')->rollBack();
            DB::connection('mysql_en')->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to create post: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $uuid)
    {
        DB::beginTransaction();
        DB::connection('mysql_en')->beginTransaction();

        try {
            // -------------------------
            // 0) Validate Input
            // -------------------------
            $validated = $request->validate([
                'title_mm' => 'required|string|max:255',
                'introtext_mm' => 'nullable|string',
                'fulltext_mm' => 'nullable|string',
                'title_en' => 'nullable|string|max:255',
                'introtext_en' => 'nullable|string',
                'fulltext_en' => 'nullable|string',
                'catid' => 'nullable|integer|exists:categories,id',
                'images.*' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
                'existing_images.*' => 'nullable|string',
            ]);

            // -------------------------
            // 1) Upload Images (merge old + new)
            // -------------------------
            $imagePaths = $request->existing_images ?? [];

            if ($request->hasFile('images')) {
                $datePath = Carbon::now()->format('Y/m/d');

                foreach ($request->file('images') as $file) {
                    $path = $file->store("uploads/posts/{$datePath}", 'public');
                    $imagePaths[] = 'storage/' . $path;
                }
            }

            // -------------------------
            // 2) Update Myanmar Post
            // -------------------------
            $postMM = Post::where('uuid', $uuid)->firstOrFail();

            $postMM->update([
                'title' => $request->title_mm,
                'introtext' => $request->introtext_mm,
                'fulltext' => $request->fulltext_mm,
                'catid' => $request->catid,
                'images' => $imagePaths,
            ]);

            // -------------------------
            // 3) Determine if EN data exists
            // -------------------------
            $hasEN =
                filled($request->title_en) ||
                filled($request->introtext_en) ||
                filled($request->fulltext_en);

            // -------------------------
            // 4) Update or Create EN Post
            // -------------------------
            if ($hasEN) {
                $postEN = PostEN::on('mysql_en')->where('mm_post_uuid', $uuid)->first();

                if ($postEN) {
                    // Update existing EN post
                    $postEN->update([
                        'title' => $request->title_en ?? $request->title_mm,
                        'introtext' => $request->introtext_en,
                        'fulltext' => $request->fulltext_en,
                        'catid' => $request->catid,
                        'images' => $imagePaths,
                    ]);
                } else {
                    // Create new EN post (Auto Create)
                    $postEN = PostEN::on('mysql_en')->create([
                        'uuid' => (string) Str::uuid(),
                        'mm_post_uuid' => $uuid,
                        'title' => $request->title_en ?? $request->title_mm,
                        'introtext' => $request->introtext_en,
                        'fulltext' => $request->fulltext_en,
                        'catid' => $request->catid,
                        'images' => $imagePaths,
                        'state' => 1,
                        'created_by' => 1,
                        'published_at' => now(),
                        'alias' => Str::slug(Str::limit($request->title_en ?? $request->title_mm, 50, ''))
                            . '-' . substr((string) Str::uuid(), 0, 8),
                    ]);
                }
            }

            // -------------------------
            // 5) Commit Transaction
            // -------------------------
            DB::commit();
            DB::connection('mysql_en')->commit();

            return response()->json([
                'success' => true,
                'message' => $hasEN
                    ? 'Myanmar + English post updated successfully.'
                    : 'Myanmar post updated. (EN skipped)',
                'mm_uuid' => $postMM->uuid,
                'en_uuid' => $postEN->uuid ?? null,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            DB::connection('mysql_en')->rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to update post: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Post $post)
    {
        $post->delete();
        return response()->json(null, 204);
    }
}
