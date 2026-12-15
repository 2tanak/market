<?php

namespace Modules\Auth\Model\Users;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Modules\Auth\database\factories\UserFactory;
use Modules\Auth\Events\UserSaving;
use Modules\Entity\Contracts\UniversalModelInterface;
use Modules\Entity\Model\File\Model as File;
use Modules\Entity\Traits\FilterModel;
use Modules\Entity\Traits\UniversalLogic;
use Spatie\Permission\Traits\HasRoles;

class Model extends Authenticatable implements UniversalModelInterface
{
    use FilterModel, HasApiTokens, HasFactory, HasRoles, Notifiable, Presenter, UniversalLogic;

    protected $table = 'users';
    // protected $appends = ['input_name','input_title'];

    protected function filterClass()
    {
        return Filter::class;
    }

    protected $fillable = [
        'id',
        'first_name',
        'last_name',
        'email',
        'name',
        'phone',
        'blocked',
        'password',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $dispatchesEvents = [
        'saved' => UserSaving::class,
    ];

    public function files(): MorphMany
    {
        return $this->morphMany(File::class, 'fileable');
    }

    /**
     * Переопределяем привязку фабрики.
     * Исправлен синтаксис инициализации фабрики модуля.
     */
    protected static function newFactory(): UserFactory
    {
        return new UserFactory;
    }

    public function setPasswordAttribute($value)
    {
        $this->attributes['password'] = Hash::make($value);
    }
}
