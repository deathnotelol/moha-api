<?php

namespace App\Http\Controllers\Api\EN;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use App\Models\MenuEN;
use App\Models\PostEN;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MenuControllerEN extends Controller
{
    public function index()
    {
        $menus = MenuEN::with('children', 'post:uuid,title')
            ->whereNull('parent_id')
            ->orderBy('order')
            ->get();

        return $menus->map(fn($m) => $this->mapMenu($m));
    }

    public function store(Request $request)
    {
        $data = $request->only(['title', 'url', 'parent_id', 'order', 'active', 'post_uuid']);

        $v = Validator::make($data, [
            'title' => 'required|string|max:255',
            'post_uuid' => 'nullable|string',
            'url' => 'nullable|string|max:255',
            'parent_id' => 'nullable|integer',
            'order' => 'nullable|integer',
            'active' => 'nullable|boolean',
        ]);

        // custom check for post_uuid
        if (!empty($data['post_uuid'])) {
            $postExists = DB::connection('mysql_en')
                ->table('posts')
                ->where('uuid', $data['post_uuid'])
                ->exists();
            if (!$postExists) {
                return response()->json(['errors' => ['post_uuid' => ['The selected post uuid is invalid.']]], 422);
            }
        }

        // custom check for parent_id
        if (!empty($data['parent_id'])) {
            $parentExists = DB::connection('mysql_en')
                ->table('menus')
                ->where('id', $data['parent_id'])
                ->exists();
            if (!$parentExists) {
                return response()->json(['errors' => ['parent_id' => ['The selected parent menu is invalid.']]], 422);
            }
        }

        if ($v->fails())
            return response()->json(['errors' => $v->errors()], 422);

        if (!empty($data['post_uuid'])) {
            $data['url'] = '/posts/' . $data['post_uuid'];
        }

        $menu = MenuEN::create($data);
        return response()->json($menu, 201);
    }

    public function update(Request $request, MenuEN $menu)
    {
        $data = $request->only(['title', 'url', 'parent_id', 'order', 'active', 'post_uuid']);

        $v = Validator::make($data, [
            'title' => 'required|string|max:255',
            'post_uuid' => 'nullable|string',
            'url' => 'nullable|string|max:255',
            'parent_id' => 'nullable|integer',
            'order' => 'nullable|integer',
            'active' => 'nullable|boolean',
        ]);

        // custom check for post_uuid
        if (!empty($data['post_uuid'])) {
            $postExists = DB::connection('mysql_en')
                ->table('posts')
                ->where('uuid', $data['post_uuid'])
                ->exists();
            if (!$postExists) {
                return response()->json(['errors' => ['post_uuid' => ['The selected post uuid is invalid.']]], 422);
            }
        }

        // custom check for parent_id
        if (!empty($data['parent_id'])) {
            $parentExists = DB::connection('mysql_en')
                ->table('menus')
                ->where('id', $data['parent_id'])
                ->exists();
            if (!$parentExists) {
                return response()->json(['errors' => ['parent_id' => ['The selected parent menu is invalid.']]], 422);
            }
        }

        if ($v->fails())
            return response()->json(['errors' => $v->errors()], 422);

        if (!empty($data['post_uuid'])) {
            $data['url'] = '/posts/' . $data['post_uuid'];
        }

        $menu->update($data);
        return response()->json($menu);
    }

    public function destroy(MenuEN $menu)
    {
        $menu->delete();
        return response()->json(null, 204);
    }

    public function show(MenuEN $menu)
    {
        return response()->json(
            $menu->load('post')
        );
    }

    public function reorder(Request $request)
    {
        $tree = $request->all();
        try {
            $this->updateTreeRecurse($tree, null, 1);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['message' => 'Reordered']);
    }

    protected function updateTreeRecurse($nodes, $parentId = null, $depth = 1)
    {
        if ($depth > 4)
            throw new \Exception('Maximum depth 4 exceeded');
        if (!is_array($nodes))
            return;

        foreach ($nodes as $index => $node) {
            if (!isset($node['id']))
                continue;

            $menu = MenuEN::find($node['id']);
            if (!$menu)
                continue;

            $menu->parent_id = $parentId;
            $menu->order = $index;
            $menu->save();

            if (!empty($node['children']) && is_array($node['children'])) {
                $this->updateTreeRecurse($node['children'], $node['id'], $depth + 1);
            }
        }
    }

    public function bulkUpdate(Request $request)
    {
        $items = $request->input('items', []);

        $map = [];
        foreach ($items as $it) {
            $map[$it['id']] = $it['parent_id'] ?? null;
        }

        foreach (array_keys($map) as $id) {
            $depth = 0;
            $seen = [];
            $cur = $id;

            while (isset($map[$cur]) && $map[$cur] !== null) {
                if (in_array($cur, $seen)) {
                    return response()->json(['message' => 'Cycle detected'], 422);
                }
                $seen[] = $cur;
                $cur = $map[$cur];
                $depth++;

                if ($depth > 4)
                    return response()->json(['message' => 'Maximum depth 4 exceeded'], 422);
            }
        }

        foreach ($items as $it) {
            MenuEN::where('id', $it['id'])->update([
                'parent_id' => $it['parent_id'] ?? null,
                'order' => $it['order'] ?? 0,
                'post_uuid' => $it['post_uuid'] ?? null,
            ]);
        }

        return response()->json(['message' => 'Bulk update applied']);
    }

    private function mapMenu($menu)
    {
        return [
            'id' => $menu->id,
            'title' => $menu->title,
            'url' => $menu->url,
            'parent_id' => $menu->parent_id,
            'order' => $menu->order,
            'active' => $menu->active,
            'post_uuid' => $menu->post_uuid,
            'post_title' => $menu->post?->title,
            'children' => $menu->children->map(fn($c) => $this->mapMenu($c)),
        ];
    }
}
