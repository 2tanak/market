<?php

namespace Modules\Blog\Model\Article;

use Modules\Blog\Events\ArticleSaving;
use Modules\Entity\Model\File\Model as File;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    use Presenter;

    protected $table = 'articles';

    protected $fillable = ['title', 'description', 'publish'];

    protected $dispatchesEvents = [
        'saving' => ArticleSaving::class,
    ];

    public function files()
    {
        return $this->morphMany(File::class, 'fileable');
    }

    public function transable(): MorphTo
    {

        return $this->morphTo();
    }
}
