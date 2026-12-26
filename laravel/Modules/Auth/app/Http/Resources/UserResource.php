<?php

namespace Modules\Auth\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Modules\Auth\Model\Permission\Model as Permission;

class UserResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $actionOrder = ['view' => 1, 'create' => 2, 'update' => 3, 'delete' => 4];

        $permissions = ($this->hasRole('admin')
            ? Permission::pluck('name')
            : $this->getAllPermissions()->pluck('name')
        )
            ->groupBy(fn (string $name) => Str::after($name, '_'))
            ->sortKeys()
            ->map(fn ($group) => $group
                ->sortBy(fn (string $name) => $actionOrder[Str::before($name, '_')] ?? 99)
                ->values()
            );

        return [
            'id' => $this->id,
            'name' => $this->name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'blocked' => $this->blocked,
            'email_verified_at' => $this->email_verified_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'roles' => $this->getRoleNames()->values(),
            'permissions' => $permissions,
        ];
    }
}
