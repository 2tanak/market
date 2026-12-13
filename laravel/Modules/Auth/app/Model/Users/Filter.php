<?php

namespace Modules\Auth\Model\Users;

use Modules\Entity\Services\ModelFilter;

class Filter extends ModelFilter
{
    public function filter()
    {
        if ($this->request->filled('id')) {
            $id = trim((string) $this->request->get('id'));

            if (ctype_digit($id)) {
                $this->query->where('id', (int) $id);
            } else {
                $this->query->whereRaw('1 = 0');
            }
        }

        if ($this->request->filled('q')) {
            $term = trim((string) $this->request->get('q'));

            if ($term !== '') {
                $this->query->where(function ($query) use ($term) {
                    $query->where('first_name', 'like', '%' . $term . '%')
                        ->orWhere('name', 'like', '%' . $term . '%')
                        ->orWhere('last_name', 'like', '%' . $term . '%');

                    if (ctype_digit($term)) {
                        $query->orWhere('id', (int) $term);
                    }
                });
            }
        }
    }
}
