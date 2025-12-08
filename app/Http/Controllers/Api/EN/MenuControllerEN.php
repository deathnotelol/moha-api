<?php

namespace App\Http\Controllers\Api\EN;

use App\Http\Controllers\Controller;
use App\Models\MenuEN;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MenuControllerEN extends Controller
{
    // GET /api/en/menus  => nested tree
    public function index()
    {
        $menus = MenuEN::with(['children', 'post'])->orderBy('order')->get();
        $tree = $this->buildTree($menus->toArray());
        return response()->json($tree);
    }

    protected function buildTree(array $elements, $parentId = null)
    {
        $branch = [];
        foreach ($elements as $element) {
            $pid = $element['parent_id'] ?? null;
            if ($pid == $parentId) {
                $children = $this->buildTree($elements, $element['id']);
                $element['children'] = $children ?: [];
                $branch[] = $element;
            }
        }
        usort($branch, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
        return $branch;
    }

    public function store(Request $request)
    {
        $data = $request->only(['title','url','parent_id','order','active','post_id']);
        $v = Validator::make($data, [
            'title' => 'required|string|max:255',
            'url' => 'nullable|string|max:255',
            'parent_id' => 'nullable|exists:menus,id',
            'order' => 'nullable|integer',
            'active' => 'nullable|boolean',
            'post_id' => 'nullable|integer'
        ]);
        if ($v->fails()) return response()->json(['errors'=>$v->errors()],422);

        $menu = MenuEN::create($data);
        return response()->json($menu,201);
    }

    public function show(MenuEN $menu)
    {
        return response()->json($menu);
    }

    public function update(Request $request, MenuEN $menu)
    {
        $data = $request->only(['title','url','parent_id','order','active','post_id']);
        $v = Validator::make($data, [
            'title'=>'sometimes|required|string|max:255',
            'url'=>'nullable|string|max:255',
            'parent_id'=>'nullable|exists:menus,id',
            'order'=>'nullable|integer',
            'active'=>'nullable|boolean',
            'post_id'=>'nullable|integer'
        ]);
        if ($v->fails()) return response()->json(['errors'=>$v->errors()],422);

        if (isset($data['parent_id']) && $data['parent_id'] !== null) {
            if ($data['parent_id']==$menu->id) return response()->json(['message'=>'Cannot set parent to self'],422);
            if ($this->isDescendant($data['parent_id'],$menu->id)) return response()->json(['message'=>'Cannot set parent to descendant'],422);
        }

        $menu->update($data);
        return response()->json($menu);
    }

    public function destroy(MenuEN $menu)
    {
        $menu->delete();
        return response()->json(null,204);
    }

    public function reorder(Request $request)
    {
        $tree = $request->all();
        try {
            $this->updateTreeRecurse($tree,null,1);
        } catch (\Exception $e) {
            return response()->json(['message'=>$e->getMessage()],422);
        }
        return response()->json(['message'=>'Reordered']);
    }

    protected function updateTreeRecurse($nodes,$parentId=null,$depth=1)
    {
        if($depth>4) throw new \Exception('Maximum depth 4 exceeded');
        if(!is_array($nodes)) return;
        foreach($nodes as $index=>$node){
            if(!isset($node['id'])) continue;
            $menu = MenuEN::find($node['id']);
            if(!$menu) continue;
            $menu->parent_id=$parentId;
            $menu->order=$index;
            $menu->save();
            if(!empty($node['children']) && is_array($node['children'])){
                $this->updateTreeRecurse($node['children'],$node['id'],$depth+1);
            }
        }
    }

    public function bulkUpdate(Request $request)
    {
        $items = $request->input('items',[]);
        $map=[];
        foreach($items as $it) $map[$it['id']]=$it['parent_id']??null;

        foreach(array_keys($map) as $id){
            $depth=0; $seen=[];
            $cur=$id;
            while(isset($map[$cur]) && $map[$cur]!==null){
                if(in_array($cur,$seen)) return response()->json(['message'=>'Cycle detected in menu parents'],422);
                $seen[]=$cur;
                $cur=$map[$cur];
                $depth++;
                if($depth>4) return response()->json(['message'=>'Maximum depth 4 exceeded'],422);
            }
        }

        foreach($items as $it){
            MenuEN::where('id',$it['id'])->update([
                'parent_id'=>$it['parent_id']??null,
                'order'=>$it['order']??0,
            ]);
        }

        return response()->json(['message'=>'Bulk update applied']);
    }

    protected function isDescendant($possibleDescendantId,$ancestorId)
    {
        $current = MenuEN::find($possibleDescendantId);
        $visited = [];
        while($current){
            if(in_array($current->id,$visited)) return false;
            $visited[]=$current->id;
            if($current->parent_id===null) return false;
            if($current->parent_id==$ancestorId) return true;
            $current=$current->parent;
        }
        return false;
    }
}
