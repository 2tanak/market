<?php

namespace Modules\Entity\Actions\Base;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Entity\Jobs\DeleteFilesJob;

class DeleteAction
{
    protected $model = false;

    protected $request = false;

    public function __construct(Model $model, Request $request)
    {
        $this->model = $model;
        $this->request = $request;
    }

    public function run()
    {
        DB::transaction(function () {
            $filesByDisk = [];

            if (method_exists($this->model, 'files')) {
                foreach ($this->model->files as $file) {
                    $disk = $file->disk ?: 'public';
                    foreach ([$file->original_path, $file->large_path, $file->medium_path, $file->small_path] as $path) {
                        if ($path) {
                            $filesByDisk[$disk][$path] = $path;
                        }
                    }
                }

                $this->model->files()->delete();
            }

            $this->model->delete();

            if ($filesByDisk !== []) {
                DeleteFilesJob::dispatch(array_map('array_values', $filesByDisk))->afterCommit();
            }
        });
    }
}
