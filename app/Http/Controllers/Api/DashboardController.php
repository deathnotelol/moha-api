<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    // ===== Stats =====
    public function stats()
    {
        return response()->json([
            'posts' => Post::count(),
            'categories' => Category::count(),
            'users' => User::count(),
        ]);
    }

    // ===== Latest Posts =====
    public function latestPosts()
    {
        $posts = Post::with('category')
            ->latest()
            ->take(5)
            ->get()
            ->map(function ($post) {
                return [
                    'id' => $post->id,
                    'title' => $post->title,
                    'category' => $post->category?->title ?? 'N/A',
                    'created_at' => $post->created_at->format('Y-m-d H:i'),
                ];
            });

        return response()->json($posts);
    }

    // ===== Posts per month chart =====
    public function postsChart()
    {
        $data = Post::select(
            DB::raw("DATE_FORMAT(created_at, '%b %Y') as month"),
            DB::raw('COUNT(*) as posts')
        )
            ->groupBy('month')
            ->orderBy(DB::raw('MIN(created_at)'))
            ->get();

        return response()->json($data);
    }
}
