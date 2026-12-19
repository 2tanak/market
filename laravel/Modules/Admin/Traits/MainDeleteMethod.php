<?php

namespace Modules\Admin\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

trait MainDeleteMethod
{
    public function destroy(Request $request, Model $item)
    {
        $this->authorize('delete', $item);

        try {
            $action = new $this->action_delete($item, $request);
            $action->run();

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'deleted',
                    'id' => $item->id,
                ]);
            }

            return redirect()->route($this->route_path.'.index')->with('success', trans('admin::notifications.deleted_model'));
        } catch (QueryException $e) {
            if ($request->expectsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
